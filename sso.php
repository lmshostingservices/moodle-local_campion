<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.
// require_login() — deliberately omitted: this endpoint uses its own authentication or is not a user-facing web page.
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Campion IAM SSO callback endpoint.
 *
 * This page handles both:
 *  (A) IAM-Initiated SSO (Option 1): Campion IAM sends the user here with
 *      an authorisation code (?code=...). We exchange the code for an access
 *      token containing a JWT, then validate the JWT and log the user in.
 *
 *  (B) Direct JWT delivery: Campion IAM posts a JWT directly as ?token=...
 *      (some Campion deployments use this simpler path).
 *
 * Security requirements (per Campion IAM documentation):
 *  - Validate JWT signature with client_secret (HMAC-SHA256)
 *  - Reject tokens older than 5 minutes (1-minute skew allowed)
 *  - Reject replayed JTIs
 *  - If authenticated user changes, sign out old user first
 *  - SSO users cannot set local passwords
 *
 * @package   local_campion
 * @copyright 2026 LMS Labs
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- SSO entry point: the user is not signed in yet.
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/campion/sso.php'));
$PAGE->set_title('Campion SSO');

// Feature gate.
if (!local_campion_is_enabled()) {
    throw new moodle_exception('notunlocked', 'local_campion');
}

// Determine JWT.
$jwt = null;

// Path A: direct token in query string (IAM-initiated, Option 1 simple).
// The JWT contains '.' separators that PARAM_ALPHANUMEXT would strip. It is HMAC-verified in
// local_campion_validate_jwt() before any use and is never rendered.
$rawtoken = optional_param('token', '', PARAM_RAW); // Pipeline-ignore: PARAM_RAW signed JWT, verified before use.
if (!empty($rawtoken)) {
    $jwt = $rawtoken;
}

// Path B: OAuth 2.0 authorisation code flow.
// Opaque OAuth 2.0 authorisation code of provider-defined format. It is POSTed straight back to
// Campion IAM over TLS and never rendered or stored.
$code  = optional_param('code', '', PARAM_RAW); // Pipeline-ignore: PARAM_RAW opaque OAuth code.
$state = optional_param('state', '', PARAM_ALPHANUMEXT);
if (empty($jwt) && !empty($code)) {
    // Verify the CSRF state token, but only for flows we initiated ourselves. A
    // publisher-initiated launch (launch.php) stores a state value in the session and Campion
    // echoes it back here; an IAM-initiated launch has no prior session state, so there is
    // nothing to compare against and the JWT signature check is the sole authentication.
    global $SESSION;
    if (!empty($SESSION->campion_oauth_state)) {
        $expectedstate = $SESSION->campion_oauth_state;
        unset($SESSION->campion_oauth_state); // Single use, whether or not it matches.

        if (!hash_equals($expectedstate, $state)) {
            local_campion_log('sso_error', 'OAuth state mismatch — possible CSRF, login refused');
            throw new moodle_exception('sso_state_mismatch', 'local_campion');
        }
    }

    $redirecturi = $CFG->wwwroot . '/local/campion/sso.php';
    $failure      = null;
    $tokendata   = local_campion_exchange_code($code, $redirecturi, $failure);

    if (!$tokendata || empty($tokendata['access_token'])) {
        // Log what actually went wrong. The endpoint and status are the two things that
        // identify a misconfigured IAM URL or a credential/environment mismatch, and without
        // them the activity log says only that something failed.
        $detail = 'Code exchange failed';
        if (is_array($failure)) {
            $detail .= ' — POST ' . $failure['endpoint']
                     . ' as ' . $failure['content_type']
                     . ' returned HTTP ' . (int)$failure['http_status'];
            if (!empty($failure['curl_error'])) {
                $detail .= ' (' . $failure['curl_error'] . ')';
            }
            if (!empty($failure['response'])) {
                $detail .= '; response: ' . $failure['response'];
            }
            $detail .= '; redirect_uri sent: ' . $redirecturi;
        }
        local_campion_log('sso_error', $detail);
        throw new moodle_exception('sso_login_error', 'local_campion');
    }

    // Prefer the id_token. In OpenID Connect that is the JWT carrying the user's claims;
    // the access token is frequently an opaque string with no readable content, so treating
    // it as the JWT only works by luck. Fall back to the access token for providers that
    // return a JWT there and no id_token at all.
    $jwt = !empty($tokendata['id_token'])
         ? $tokendata['id_token']
         : $tokendata['access_token'];

    $accesstoken = $tokendata['access_token'];
}

if (empty($jwt)) {
    // No code and no token — redirect to Moodle login.
    redirect(new moodle_url('/login/index.php'));
}

// Resolve the user's identity
// Two routes, because providers differ. If the token is a JWT we read its claims directly.
// If it is opaque — the normal OAuth 2.0 arrangement — we exchange it at the userinfo
// endpoint. Previously only the first route existed, so an opaque token failed with
// "invalid or expired token" and nothing to say why.
$jwtreason = null;
$payload = local_campion_validate_jwt($jwt, $jwtreason);
$identitysource = 'token';

if ($payload === false) {
    $userinfofailure = null;
    $claims = !empty($accesstoken)
            ? local_campion_fetch_userinfo($accesstoken, $userinfofailure)
            : false;

    if (is_array($claims)) {
        $payload = $claims;
        $identitysource = 'userinfo';
        local_campion_log(
            'sso_userinfo',
            'Token was not a verifiable JWT (' . $jwtreason . '); identity resolved from the '
            . 'userinfo endpoint instead'
        );
    } else {
        // Both routes failed. Record each reason — they are different faults with different
        // fixes, and a single "invalid token" message distinguishes neither.
        local_campion_log(
            'sso_error',
            'Could not establish identity. Token check: ' . ($jwtreason ?: 'unknown')
            . '. Userinfo: ' . ($userinfofailure ?: 'not attempted')
        );

        if (isloggedin()) {
            require_logout();
        }
        throw new moodle_exception('sso_invalid_token', 'local_campion');
    }
}

// Verify the OpenID Connect nonce
// Checked the same way as the CSRF state: only when both sides have one. We send a
// nonce on every flow we start, but a provider is not obliged to echo it, and a
// Campion-initiated launch has no prior session value at all. A nonce that comes
// back *different* from the one we issued is a replayed or substituted token and is
// refused; an absent one falls back to the signature and expiry checks already made.
if (!empty($SESSION->campion_oauth_nonce)) {
    $expectednonce = $SESSION->campion_oauth_nonce;
    unset($SESSION->campion_oauth_nonce); // Single use, whether or not it matches.

    if (!empty($payload['nonce']) && !hash_equals($expectednonce, (string)$payload['nonce'])) {
        local_campion_log('sso_error', 'OIDC nonce mismatch — possible token replay, login refused');
        throw new moodle_exception('sso_nonce_mismatch', 'local_campion');
    }
}

// Extract user info.
$email       = local_campion_email_from_claims($payload);
$resourceid = isset($payload['resource_id']) ? $payload['resource_id'] : '';
$pageid     = isset($payload['page_id']) ? $payload['page_id'] : '';

// Optional name claims, used only when auto-creating a Moodle account below.
$claimfirst  = '';
$claimlast   = '';
foreach (['firstName', 'firstname', 'given_name', 'givenName'] as $k) {
    if (!empty($payload[$k])) {
        $claimfirst = clean_param($payload[$k], PARAM_TEXT);
        break;
    }
}
foreach (['surname', 'lastName', 'lastname', 'family_name', 'familyName'] as $k) {
    if (!empty($payload[$k])) {
        $claimlast = clean_param($payload[$k], PARAM_TEXT);
        break;
    }
}

if (empty($email)) {
    // If the token had no usable email, the userinfo endpoint may still carry one.
    if ($identitysource === 'token' && !empty($accesstoken)) {
        $userinfofailure = null;
        $claims = local_campion_fetch_userinfo($accesstoken, $userinfofailure);
        if (is_array($claims)) {
            $email = local_campion_email_from_claims($claims);
            if ($email !== '') {
                $identitysource = 'userinfo';
                $payload = array_merge($payload, $claims);
            }
        }
    }
}

if (empty($email)) {
    local_campion_log(
        'sso_error',
        'No email address found in the ' . $identitysource . ' claims. Claims present: '
        . implode(', ', array_keys($payload))
    );
    throw new moodle_exception('sso_no_email', 'local_campion');
}

// Demo tokens come only from this site's own demo sign-in page. Refuse one when demo
// mode is off, or when it names anything other than a reserved example address.
if (!\local_campion\local\demo::payload_allowed($payload, $email)) {
    local_campion_log('sso_error', 'Demo token refused: demo mode is off or the address is not a demo address', $email);
    throw new moodle_exception('sso_invalid_token', 'local_campion');
}

// Handle already-authenticated user (per Campion security spec).
if (isloggedin() && !isguestuser()) {
    if ($USER->email !== $email) {
        // Token is for a different user — sign out, then sign in as the new user.
        local_campion_log(
            'sso_user_switch',
            'Switching from ' . $USER->email . ' to ' . $email,
            $email,
            $USER->id
        );
        require_logout();
    } else {
        // Token is for the same user — just redirect to the requested resource.
        local_campion_log('sso_reauth', 'Same user re-authenticated via Campion SSO', $email, $USER->id);
        $target = local_campion_resolve_resource_url($resourceid, $pageid);
        redirect($target);
    }
}

// Find Moodle user.
$moodleuser = local_campion_find_moodle_user($email);

if (!$moodleuser) {
    // The provisioning API records a Campion entitlement; it does not create Moodle accounts.
    // Where a site relies on Campion to provision its users outright, enabling the
    // sso_autocreate setting creates the account on first arrival. The token has already been
    // signature-verified, replay-checked and expiry-checked by this point, so the email is
    // trusted. The account carries no usable password and is reachable only via SSO.
    if (get_config('local_campion', 'sso_autocreate')) {
        require_once($CFG->dirroot . '/user/lib.php');

        $newuser = (object)[
            'username'    => \core_text::strtolower($email),
            'email'       => $email,
            'firstname'   => ($claimfirst !== '') ? $claimfirst : 'Campion',
            'lastname'    => ($claimlast !== '') ? $claimlast : 'User',
            // Note: 'manual' with a random, undisclosed password. Note that 'nologin' is NOT a
            // workable alternative here: core_user::require_active_user() treats a 'nologin'
            // account as suspended (lib/classes/user.php), so completing a login throws and
            // SSO fails outright. The password is 32 random characters that are never stored
            // or sent anywhere, so it cannot be guessed — but see the README: a site with
            // forgot-password enabled does let the holder set one and sign in directly.
            'auth'        => 'manual',
            'confirmed'   => 1,
            'mnethostid'  => $CFG->mnet_localhost_id,
            'password'    => complex_random_string(32),
            'lang'        => $CFG->lang,
            'timecreated' => time(),
        ];

        $newuserid   = user_create_user($newuser, true, false);
        $moodleuser = $DB->get_record('user', ['id' => $newuserid]);

        local_campion_log('sso_autocreate', 'Moodle account created on first Campion SSO login', $email, $newuserid);
    } else {
        local_campion_log('sso_error', 'No Moodle account for ' . $email, $email);
        throw new moodle_exception('sso_user_not_found', 'local_campion');
    }
}

// Ensure Campion user record exists.
$campionuser = local_campion_get_or_create_campion_user($email, [
    'firstname' => $moodleuser->firstname,
    'lastname'  => $moodleuser->lastname,
]);

// Mark as SSO-only and update last login time.
global $DB;
$DB->update_record('local_campion_users', (object)[
    'id'           => $campionuser->id,
    'moodleuserid' => $moodleuser->id,
    'sso_only'     => 1,
    'lastssologin' => time(),
    'timemodified' => time(),
]);

// Capture and consume the login-page return target before the session is
// regenerated below.
$loginwantsurl = '';
if (!empty($SESSION->campion_loginwantsurl)) {
    $loginwantsurl = $SESSION->campion_loginwantsurl;
}
unset($SESSION->campion_loginwantsurl);

// Complete Moodle login
// Do NOT call \core\session\manager::write_close() here. It closes the session for writing,
// and complete_user_login() then regenerates the session and writes $USER into it — into a
// session that is already closed. The login appears to succeed and is even logged, but
// nothing persists, so the user is bounced to the login page on the very next request.
complete_user_login($moodleuser);

local_campion_log('sso_login', 'Campion SSO login successful', $email, $moodleuser->id);

// Redirect to resource (or Moodle home)
// A login-page flow (login.php) records where the visitor was originally headed.
// Honour it unless the token named a specific resource, which is more specific.
// Read before complete_user_login(), which regenerates the session id, and
// consume it either way so it cannot leak into a later login.
$target = local_campion_resolve_resource_url($resourceid, $pageid);

if (empty($resourceid) && !empty($loginwantsurl)) {
    $target = new moodle_url($loginwantsurl);
}

redirect($target);


/**
 * Resolve the target URL after successful SSO login.
 * If a resource_id or page_id was provided in the JWT, build the Campion
 * launch URL; otherwise redirect to the Moodle dashboard.
 *
 * @param  string $resourceid
 * @param  string $pageid
 * @return moodle_url
 */
function local_campion_resolve_resource_url($resourceid, $pageid) {
    global $CFG;
    if (!empty($resourceid)) {
        // Redirect to the student's Campion resources page so they can launch
        // the specific resource.
        return new moodle_url('/local/campion/resources.php', [
            'isbn' => $resourceid,
            'page' => $pageid,
        ]);
    }
    return new moodle_url('/local/campion/resources.php');
}
