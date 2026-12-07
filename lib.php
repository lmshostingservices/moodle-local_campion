<?php
// This file is part of Moodle - http://moodle.org/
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

/**
 * Core library functions for local_campion.
 *
 * @package   local_campion
 * @copyright 2026 AI Grader
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Default OAuth scope requested at the authorisation endpoint.
 *
 * The standard OpenID Connect set: openid asks for an id_token, profile and email
 * for the name and address claims this plugin resolves an account from.
 */
define('LOCAL_CAMPION_DEFAULT_SCOPE', 'openid profile email');

// Credit unlock / feature gate
// ─────────────────────────────────────────────────────────────────.

/**
 * Returns true if the plugin is globally enabled via site settings.
 */
function local_campion_is_enabled() {
    $val = get_config('local_campion', 'enabled');
    return ($val === false) ? true : (bool)$val;
}

/**
 * Get Site ID (from central local_aiconfig if available).
 */
function local_campion_get_siteid() {
    $aiconfig = get_config('local_aiconfig', 'siteid');
    if (!empty($aiconfig)) {
        return $aiconfig;
    }
    return get_config('local_campion', 'siteid');
}

/**
 * Get API Key (from central local_aiconfig if available).
 */
function local_campion_get_apikey() {
    $aiconfig = get_config('local_aiconfig', 'apikey');
    if (!empty($aiconfig)) {
        return $aiconfig;
    }
    return get_config('local_campion', 'apikey');
}

/**
 * Verify credit unlock with AI Grader server. Fail-closed: deny if unreachable.
 *
 * @return bool
 * @param bool $forcerecheck
 */
function local_campion_check_unlock($forcerecheck = false) {
    static $cache = null;
    if ($cache !== null && !$forcerecheck) {
        return $cache;
    }

    $siteid = local_campion_get_siteid();
    $apikey = local_campion_get_apikey();

    if (empty($siteid) || empty($apikey)) {
        $cache = false;
        return false;
    }

    \core\session\manager::write_close();

    // Fails closed: anything other than a confirmed unlock denies access. The distinction
    // between "confirmed locked" and "could not verify" governs what the administrator is
    // told, not what they can reach — see local_campion_unlock_diagnostic().
    $result = local_campion_query_unlock($siteid, $apikey);
    $cache = ($result['state'] === 'activated');

    return $cache;
}

/**
 * The short plugin identifier the licence server knows this plugin by.
 *
 * Deliberately the bare name, not the Moodle component: the LMS Labs contract is that
 * 'campion' is the short id and 'local_campion' is its component.
 *
 * @return string
 */
function local_campion_unlock_plugin_id() {
    return 'campion';
}

/**
 * Ask the licence server whether this plugin is unlocked for this site.
 *
 * A status check only: a GET that spends no credits and must never become a purchase. The
 * API key travels in the Authorization header rather than the query string, so it cannot
 * reach web server logs, proxy logs or browser history.
 *
 * @param  string $siteid
 * @param  string $apikey
 * @return array  ['state' => string, 'http_code' => int, 'error' => ?string]
 *                state: activated | not_entitled | invalid_credentials | unverified
 */
function local_campion_query_unlock($siteid, $apikey) {
    $url = 'https://lms-labs.com/api/plugin-unlock/verify'
        . '?pluginId=' . rawurlencode(local_campion_unlock_plugin_id())
        . '&siteId=' . rawurlencode($siteid);

    $response = false;
    $httpcode = 0;
    $error = null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $apikey,
            'Accept: application/json',
        ]);
        $response = curl_exec($ch);
        $httpcode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($response === false) {
            $error = curl_error($ch);
        }
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => [
            'method'        => 'GET',
            'header'        => "Authorization: Bearer " . $apikey . "\r\nAccept: application/json\r\n",
            'timeout'       => 10,
            'ignore_errors' => true,
        ]]);
        $response = @file_get_contents($url, false, $ctx);
        if ($response !== false && isset($http_response_header)) {
            preg_match('/HTTP\\/\\S+\\s+(\\d+)/', $http_response_header[0], $m);
            $httpcode = isset($m[1]) ? (int)$m[1] : 0;
        }
    }

    $decoded = is_string($response) ? json_decode($response, true) : null;

    // Classify. An unreachable server, an unexpected status or a body we cannot parse all mean
    // "could not verify" — which is NOT the same as "confirmed unlicensed".
    if ($httpcode === 0) {
        $state = 'unverified';
    } else if ($httpcode === 401 || $httpcode === 403) {
        $state = 'invalid_credentials';
    } else if ($httpcode !== 200) {
        $state = 'unverified';
    } else if (!is_array($decoded) || !array_key_exists('unlocked', $decoded)) {
        $state = 'unverified';
    } else {
        $state = !empty($decoded['unlocked']) ? 'activated' : 'not_entitled';
    }

    return [
        'state'     => $state,
        'http_code' => $httpcode,
        'error'     => $error,
    ];
}

// Campion config helpers
// ─────────────────────────────────────────────────────────────────.

/**
 * Local campion get client id.
 */
function local_campion_get_client_id() {
    return get_config('local_campion', 'client_id');
}

/**
 * Local campion get client secret.
 */
function local_campion_get_client_secret() {
    return get_config('local_campion', 'client_secret');
}

/**
 * Local campion get iam url.
 */
function local_campion_get_iam_url() {
    $url = get_config('local_campion', 'iam_url');
    return $url ? rtrim($url, '/') : 'https://iam.campion.com.au';
}

/**
 * Local campion get provision api key.
 */
function local_campion_get_provision_api_key() {
    return get_config('local_campion', 'provision_api_key');
}

/**
 * Local campion get acara id.
 */
function local_campion_get_acara_id() {
    return get_config('local_campion', 'acara_id');
}

// JWT validation (Campion IAM → Moodle)
// ─────────────────────────────────────────────────────────────────.

/**
 * Decode and validate a JWT from Campion IAM.
 *
 * Security requirements from Campion documentation:
 *  - Must validate cryptographic signature using client_secret (HMAC-SHA256)
 *  - Must reject tokens older than 5 minutes (with 1-minute skew allowance)
 *  - Must reject replayed tokens (store JTI in DB for 6 minutes)
 *  - Must reject if user is already authenticated with a different account
 *
 * @param  string      $token  Raw JWT string
 * @param mixed|null $reason
 * @return array|false         Decoded payload array, or false on failure
 */
function local_campion_validate_jwt($token, &$reason = null) {
    global $DB;

    $reason = null;

    if (empty($token)) {
        $reason = 'No token supplied';
        return false;
    }

    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        // An opaque access token looks exactly like this. It is not an error in itself —
        // the caller may still resolve the user through the userinfo endpoint.
        $reason = 'Not a JWT (expected 3 dot-separated parts, got ' . count($parts) . ')';
        return false;
    }

    [$headerb64, $payloadb64, $sigb64] = $parts;

    // Check the algorithm before assuming HMAC. Computing an HMAC against an RS256 token
    // always fails the comparison, which previously surfaced as a bare "invalid token" with
    // nothing to indicate that the signing scheme was the problem.
    $header = json_decode(local_campion_base64url_decode($headerb64), true);
    $alg = is_array($header) && !empty($header['alg']) ? strtoupper($header['alg']) : '';

    if ($alg !== '' && $alg !== 'HS256') {
        $reason = 'Token is signed with ' . $alg . ', but this plugin verifies HS256 (HMAC '
                . 'with the OAuth client secret). An asymmetric algorithm needs the '
                . "provider's public keys, which its discovery document does not publish.";
        return false;
    }

    $secret = local_campion_get_client_secret();
    if (empty($secret)) {
        $reason = 'No OAuth client secret configured, so the signature cannot be verified';
        return false;
    }

    $expectedsig = hash_hmac('sha256', $headerb64 . '.' . $payloadb64, $secret, true);
    $providedsig = local_campion_base64url_decode($sigb64);

    if (!hash_equals($expectedsig, $providedsig)) {
        $reason = 'Signature does not match. The OAuth client secret configured here is '
                . 'probably not the one this token was signed with — check it is the '
                . 'production secret, not a test one.';
        return false;
    }

    $payloadjson = local_campion_base64url_decode($payloadb64);
    $payload     = json_decode($payloadjson, true);
    if (!is_array($payload)) {
        $reason = 'Token payload is not valid JSON';
        return false;
    }

    $now  = time();
    $iat  = isset($payload['iat']) ? (int)$payload['iat'] : 0;
    $exp  = isset($payload['exp']) ? (int)$payload['exp'] : ($iat + 300);
    $skew = 60;

    if ($now > ($exp + $skew)) {
        $reason = 'Token expired at ' . userdate($exp) . ' (now ' . userdate($now) . ')';
        return false;
    }
    if ($iat > ($now + $skew)) {
        $reason = 'Token issued in the future — check the clock on this server or the '
                . "provider's";
        return false;
    }

    $jti = isset($payload['jti']) ? $payload['jti'] : hash('sha256', $token);

    $DB->delete_records_select(
        'local_campion_jwt_nonces',
        'timecreated < :cutoff',
        ['cutoff' => $now - 360]
    );

    if ($DB->record_exists('local_campion_jwt_nonces', ['jti' => $jti])) {
        $reason = 'Token has already been used. Authorisation codes and tokens are '
                . 'single-use — start a fresh login rather than replaying a URL.';
        return false;
    }

    $DB->insert_record('local_campion_jwt_nonces', (object)[
        'jti'         => $jti,
        'timecreated' => $now,
    ]);

    return $payload;
}

/**
 * Pull an email address out of a set of OIDC claims.
 *
 * Providers differ on which claim carries it, so accept the common spellings rather than
 * failing on a token that does contain the address under another name.
 *
 * @param  array $claims
 * @return string Empty string if none found
 */
function local_campion_email_from_claims(array $claims) {
    foreach (
        ['email', 'mail', 'emailAddress', 'email_address', 'upn',
              'preferred_username', 'username', 'sub'] as $key
    ) {
        if (
            !empty($claims[$key]) && is_string($claims[$key])
                && filter_var(trim($claims[$key]), FILTER_VALIDATE_EMAIL)
        ) {
            return strtolower(trim($claims[$key]));
        }
    }
    return '';
}

/**
 * Fetch user claims from the provider's userinfo endpoint using an access token.
 *
 * Needed when the access token is opaque rather than a JWT, which is the normal OAuth 2.0
 * arrangement and what this provider's discovery document implies by publishing a userinfo
 * endpoint. Without this the plugin can only work with providers that happen to return a
 * readable JWT.
 *
 * @param  string      $accesstoken
 * @param  string|null $failure  Set to a human-readable reason on failure
 * @return array|false           Claims array, or false
 */
function local_campion_fetch_userinfo($accesstoken, &$failure = null) {
    $failure = null;

    $endpoints = local_campion_discover_endpoints();
    $url = !empty($endpoints['userinfo_endpoint'])
         ? $endpoints['userinfo_endpoint']
         : null;

    if (empty($url)) {
        $failure = 'The provider publishes no userinfo endpoint';
        return false;
    }

    $response = false;
    $httpcode = 0;
    $error = null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $accesstoken,
            'Accept: application/json',
        ]);
        $response = curl_exec($ch);
        $httpcode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($response === false) {
            $error = curl_error($ch);
        }
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => [
            'method'        => 'GET',
            'header'        => "Authorization: Bearer " . $accesstoken . "\r\nAccept: application/json\r\n",
            'timeout'       => 15,
            'ignore_errors' => true,
        ]]);
        $response = @file_get_contents($url, false, $ctx);
        if ($response !== false && isset($http_response_header)) {
            preg_match('/HTTP\\/\\S+\\s+(\\d+)/', $http_response_header[0], $m);
            $httpcode = isset($m[1]) ? (int)$m[1] : 0;
        }
    }

    $decoded = is_string($response) ? json_decode($response, true) : null;

    if ($httpcode !== 200 || !is_array($decoded)) {
        $failure = 'GET ' . $url . ' returned HTTP ' . $httpcode
                 . ($error ? ' (' . $error . ')' : '')
                 . (is_string($response) ? '; response: ' . substr($response, 0, 200) : '');
        return false;
    }

    return $decoded;
}

/**
 * URL-safe base64 decode.
 *
 * @param mixed $input
 */
function local_campion_base64url_decode($input) {
    $remainder = strlen($input) % 4;
    if ($remainder) {
        $input .= str_repeat('=', 4 - $remainder);
    }
    return base64_decode(strtr($input, '-_', '+/'));
}

// User management
// ─────────────────────────────────────────────────────────────────.

/**
 * Find or create a local_campion_users record for the given email.
 *
 * @param  string $email
 * @param  array  $data  Optional: firstname, lastname, school, yearlevel, role
 * @return object        The local_campion_users record
 */
function local_campion_get_or_create_campion_user($email, array $data = []) {
    global $DB;

    $email = strtolower(trim($email));
    $record = $DB->get_record('local_campion_users', ['email' => $email]);

    if (!$record) {
        $record = (object)[
            'email'       => $email,
            'firstname'   => $data['firstname'] ?? '',
            'lastname'    => $data['lastname'] ?? '',
            'school'      => $data['school'] ?? '',
            'acaraid'     => $data['acaraid'] ?? (local_campion_get_acara_id() ?: null),
            'yearlevel'   => $data['yearlevel'] ?? '',
            'role'        => $data['role'] ?? 'student',
            'campionid'   => $data['campionid'] ?? null,
            'sso_only'    => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $record->id = $DB->insert_record('local_campion_users', $record);
    }

    return $record;
}

/**
 * Validate an ISBN-13 or ISBN-10 check digit.
 *
 * Campion also issues internal product codes that are not ISBNs (for example CAMFTG00078ST),
 * so this only judges values that look like a 10- or 13-character book number. Anything else
 * returns false and is expected to be validated against the product catalogue instead.
 *
 * @param  string $isbn
 * @return bool   True if the value is a structurally valid ISBN-13 or ISBN-10
 */
function local_campion_validate_isbn($isbn) {
    $isbn = strtoupper(preg_replace('/[\s-]/', '', (string)$isbn));

    if (preg_match('/^\d{13}$/', $isbn)) {
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int)$isbn[$i] * (($i % 2 === 0) ? 1 : 3);
        }
        return ((10 - ($sum % 10)) % 10) === (int)$isbn[12];
    }

    if (preg_match('/^\d{9}[\dX]$/', $isbn)) {
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += (int)$isbn[$i] * (10 - $i);
        }
        $sum += ($isbn[9] === 'X') ? 10 : (int)$isbn[9];
        return ($sum % 11) === 0;
    }

    return false;
}

/**
 * Explain, step by step, why the credit-unlock check passes or fails.
 *
 * local_campion_check_unlock() returns only true or false, and the three ways it can fail —
 * no credentials, the licence server unreachable, or the server reporting the plugin locked —
 * all surface to the admin as the same "not activated" message. That makes a genuine
 * configuration problem indistinguishable from an outage.
 *
 * This runs the same sequence and reports what happened at each step. Secrets are masked:
 * only whether a value is present, and its first few characters, are ever returned.
 *
 * @return array Diagnostic detail, safe to return over the provisioning API
 */
function local_campion_unlock_diagnostic() {
    $siteid = local_campion_get_siteid();
    $apikey = local_campion_get_apikey();

    // Reports whether credentials exist and where they came from, never any part of their
    // value. A key fragment in an admin page, a JSON response or a log is still a leak.
    $out = [
        'state'       => null,
        'site_id'     => [
            'present' => !empty($siteid),
            'source'  => !empty(get_config('local_aiconfig', 'siteid')) ? 'local_aiconfig'
                       : (!empty(get_config('local_campion', 'siteid')) ? 'local_campion' : 'none'),
        ],
        'api_key'     => [
            'present' => !empty($apikey),
            'source'  => !empty(get_config('local_aiconfig', 'apikey')) ? 'local_aiconfig'
                       : (!empty(get_config('local_campion', 'apikey')) ? 'local_campion' : 'none'),
        ],
        'plugin_id'   => local_campion_unlock_plugin_id(),
        'http_status' => null,
        'headline'    => null,
        'action'      => null,
    ];

    if (empty($siteid) || empty($apikey)) {
        $missing = [];
        if (empty($siteid)) {
            $missing[] = 'Site ID';
        }
        if (empty($apikey)) {
            $missing[] = 'API key';
        }
        $out['state']    = 'missing_credentials';
        $out['headline'] = implode(' and ', $missing) . (count($missing) > 1 ? ' are' : ' is')
                         . ' not configured, so the licence server was never contacted.';
        $out['action']   = 'Configure the AI Central Config (local_aiconfig) plugin with this '
                         . "site's Site ID and API key.";
        return $out;
    }

    $r = local_campion_query_unlock($siteid, $apikey);
    $out['state']       = $r['state'];
    $out['http_status'] = $r['http_code'];

    switch ($r['state']) {
        case 'activated':
            $out['headline'] = 'Activated. The licence server confirms an entitlement for this site.';
            break;

        case 'not_entitled':
            $out['headline'] = 'No Campion entitlement was found for the configured account.';
            $out['action']   = 'Unlock Campion for this site in the Plugin Manager. Checking '
                             . 'status here does not purchase a licence, and nothing has been '
                             . 'charged.';
            break;

        case 'invalid_credentials':
            $out['headline'] = 'The licence server rejected the configured credentials (HTTP '
                             . (int)$r['http_code'] . ').';
            $out['action']   = 'Correct the Site ID and API key in AI Central Config. Do not '
                             . 'purchase another licence to resolve this — the account may '
                             . 'already hold one.';
            break;

        case 'unverified':
        default:
            $out['headline'] = 'Licence status could not be verified'
                             . ($r['http_code'] ? ' (HTTP ' . (int)$r['http_code'] . ')' : '')
                             . ($r['error'] ? ': ' . $r['error'] : '')
                             . '. This is not the same as being unlicensed.';
            $out['action']   = 'Check that this server can reach lms-labs.com, then check the '
                             . 'status again. Access stays closed until the status is '
                             . 'confirmed, but no entitlement has been lost.';
            break;
    }

    return $out;
}

/**
 * Fetch and cache the provider's OpenID Connect discovery document.
 *
 * The plugin previously assumed /oauth/token and /oauth/authorize. Campion IAM actually serves
 * /resource/oauth2/token and /resource/oauth2/authorise — note the British spelling — so those
 * guesses could never have worked. Rather than hard-code a second set of guesses, read the
 * endpoints the provider publishes. This also survives the provider moving them.
 *
 * Cached for an hour in plugin config; a failed fetch is not cached, so a transient outage
 * does not pin the plugin to the fallbacks.
 *
 * @param  bool  $forcerefresh Ignore the cache and re-fetch
 * @return array ['token_endpoint' => ?string, 'authorization_endpoint' => ?string,
 *                'source' => 'discovery'|'cache'|'fallback', 'error' => ?string]
 */
function local_campion_discover_endpoints($forcerefresh = false) {
    $iamurl = local_campion_get_iam_url();

    $fallback = [
        'token_endpoint'         => $iamurl . '/oauth/token',
        'authorization_endpoint' => $iamurl . '/oauth/authorize',
        'userinfo_endpoint'      => null,
        'source'                 => 'fallback',
        'error'                  => null,
    ];

    if (empty($iamurl)) {
        $fallback['error'] = 'No IAM URL configured';
        return $fallback;
    }

    // Serve from cache unless it is stale or a refresh was asked for.
    $cached = get_config('local_campion', 'oidc_cache');
    $cachedat = (int)get_config('local_campion', 'oidc_cache_time');
    $cachedfor = (string)get_config('local_campion', 'oidc_cache_iam');

    if (
        !$forcerefresh && !empty($cached) && $cachedfor === $iamurl
            && (time() - $cachedat) < HOURSECS
    ) {
        $decoded = json_decode($cached, true);
        if (is_array($decoded) && !empty($decoded['token_endpoint'])) {
            $decoded['source'] = 'cache';
            $decoded['error'] = null;
            return $decoded;
        }
    }

    $url = $iamurl . '/.well-known/openid-configuration';
    $response = false;
    $httpcode = 0;
    $error = null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
        $response = curl_exec($ch);
        $httpcode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($response === false) {
            $error = curl_error($ch);
        }
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true]]);
        $response = @file_get_contents($url, false, $ctx);
        if ($response !== false && isset($http_response_header)) {
            preg_match('/HTTP\/\S+\s+(\d+)/', $http_response_header[0], $m);
            $httpcode = isset($m[1]) ? (int)$m[1] : 0;
        }
    }

    $doc = is_string($response) ? json_decode($response, true) : null;

    if ($httpcode !== 200 || !is_array($doc) || empty($doc['token_endpoint'])) {
        $fallback['error'] = 'Discovery failed (HTTP ' . $httpcode . ')'
                           . ($error ? ': ' . $error : '')
                           . '. Falling back to the assumed endpoint paths, which may not be '
                           . 'the ones this provider uses.';
        return $fallback;
    }

    $result = [
        'token_endpoint'         => $doc['token_endpoint'],
        'authorization_endpoint' => !empty($doc['authorization_endpoint'])
                                  ? $doc['authorization_endpoint']
                                  : $fallback['authorization_endpoint'],
        'userinfo_endpoint'      => !empty($doc['userinfo_endpoint'])
                                  ? $doc['userinfo_endpoint']
                                  : null,
        'source'                 => 'discovery',
        'error'                  => null,
    ];

    set_config('oidc_cache', json_encode($result), 'local_campion');
    set_config('oidc_cache_time', time(), 'local_campion');
    set_config('oidc_cache_iam', $iamurl, 'local_campion');

    return $result;
}

/**
 * Report the SSO configuration, including the endpoints actually derived from it.
 *
 * The IAM URL is a base. Endpoints come from the provider's OIDC discovery document, so this
 * reports which ones are actually in use and whether they were discovered or fallen back to.
 * A value pasted with a path already on it breaks discovery too, so that is still flagged.
 * No secret values are included.
 *
 * @return array
 */
function local_campion_sso_config_report() {
    $iamurl = local_campion_get_iam_url();
    $parts  = parse_url($iamurl);
    $path   = isset($parts['path']) ? trim($parts['path'], '/') : '';

    global $CFG;

    $endpoints = local_campion_discover_endpoints();

    return [
        'iam_url'            => $iamurl,
        'endpoint_source'    => $endpoints['source'],
        'discovery_error'    => $endpoints['error'],
        'token_endpoint'     => $endpoints['token_endpoint'],
        'authorize_endpoint' => $endpoints['authorization_endpoint'],
        'redirect_uri'       => $CFG->wwwroot . '/local/campion/sso.php',
        'client_id_present'  => !empty(local_campion_get_client_id()),
        'client_secret_set'  => !empty(local_campion_get_client_secret()),
        'sso_autocreate'     => (bool)get_config('local_campion', 'sso_autocreate'),
        'warning'            => ($path !== '')
            ? 'The IAM URL contains a path ("/' . $path . '"). It should be the base URL only, '
            . 'for example https://iam.campion.com.au — the plugin appends '
            . '/.well-known/openid-configuration itself to discover the real OAuth endpoints. '
            . 'A path here breaks discovery and SSO fails.'
            : null,
    ];
}

/**
 * Whether ISBN check-digit validation is switched on.
 *
 * A Moodle admin_setting_configcheckbox default is only written to config when an
 * administrator saves the settings page. Until that happens get_config() returns false, which
 * would silently disable validation on a freshly upgraded site — the setting reads as "on" in
 * the admin UI while behaving as "off". Treat "never saved" as the documented default instead.
 *
 * @return bool
 */
function local_campion_isbn_validation_enabled() {
    $value = get_config('local_campion', 'validate_isbn');

    if ($value === false || $value === null || $value === '') {
        return true; // Documented default: on.
    }

    return (bool)$value;
}

/**
 * The ACARA IDs this Moodle site is permitted to provision for.
 *
 * Read from the "Allowed ACARA IDs" setting, falling back to the single default ACARA ID.
 * An empty result means no allow-list is configured and ACARA IDs are not checked, which
 * keeps existing single-campus sites working unchanged after upgrade.
 *
 * @return array Zero or more ACARA ID strings
 */
function local_campion_get_allowed_acara_ids() {
    $raw = (string)get_config('local_campion', 'allowed_acara_ids');

    if (trim($raw) === '') {
        $raw = (string)get_config('local_campion', 'acara_id');
    }

    $ids = preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY);

    return array_values(array_unique(array_map('trim', $ids ?: [])));
}

/**
 * Check an ACARA ID against the configured allow-list.
 *
 * @param  string $acaraid
 * @return bool   True if allowed, or if no allow-list is configured
 */
function local_campion_acara_id_allowed($acaraid) {
    $allowed = local_campion_get_allowed_acara_ids();

    if (empty($allowed)) {
        return true;
    }

    return in_array(trim((string)$acaraid), $allowed, true);
}

/**
 * Find a Campion user record, optionally scoped to a single campus.
 *
 * Campuses of the same school routinely share a name, so where an ACARA ID is supplied it is
 * the authoritative discriminator and the school name is ignored.
 *
 * @param  string      $email
 * @param  string|null $acaraid  ACARA ID to scope the lookup to, or null for any campus
 * @return object|null
 */
function local_campion_find_campion_user($email, $acaraid = null) {
    global $DB;

    $email  = strtolower(trim($email));
    $params = ['email' => $email];

    if ($acaraid !== null && trim((string)$acaraid) !== '') {
        $params['acaraid'] = trim((string)$acaraid);
    }

    return $DB->get_record('local_campion_users', $params) ?: null;
}

/**
 * Find the Moodle user record that corresponds to the given email.
 * Returns null if not found.
 *
 * @param  string       $email
 * @return object|null
 */
function local_campion_find_moodle_user($email) {
    global $DB;
    return $DB->get_record('user', ['email' => strtolower(trim($email)), 'deleted' => 0]) ?: null;
}

/**
 * Log a Campion event.
 *
 * @param string      $event   Event type (e.g. 'sso_login', 'create_user')
 * @param string      $detail  Human-readable detail
 * @param string|null $email
 * @param int|null    $userid  Moodle user id
 */
function local_campion_log($event, $detail, $email = null, $userid = null) {
    global $DB;

    $DB->insert_record('local_campion_logs', (object)[
        'userid'      => $userid,
        'email'       => $email,
        'event'       => $event,
        'detail'      => $detail,
        'ip'          => getremoteaddr(),
        'timecreated' => time(),
    ]);
}

// OAuth 2.0 helpers (Publisher-Initiated SSO)
// ─────────────────────────────────────────────────────────────────.

/**
 * Build the OAuth 2.0 authorisation URL to redirect the user to Campion IAM.
 *
 * @param  string $email      Pre-fill user email in Campion IAM
 * @param  string $state      Random CSRF state token
 * @param  string $redirecturi Our callback URL
 * @param array $extra
 * @return string
 */
function local_campion_build_auth_url($email, $state, $redirecturi, array $extra = []) {
    $clientidvar = local_campion_get_client_id();

    $params = [
        'response_type' => 'code',
        'client_id'     => $clientidvar,
        'redirect_uri'  => $redirecturi,
        'state'         => $state,
    ];

    // Required by Campion IAM, which rejects the request outright with
    // {"code":400,"error":"scope must be set."} when it is absent. Configurable
    // because the accepted set is the provider's to decide, not ours.
    $scope = local_campion_get_oauth_scope();
    if ($scope !== '') {
        $params['scope'] = $scope;
    }

    // Only hint at an identity when we actually have one. A login-page flow starts
    // from an anonymous visitor, and sending an empty hint asks Campion to pre-fill
    // its sign-in form with nothing, which some providers treat as an unknown user
    // rather than as no hint at all.
    //
    // Both names are sent: login_hint is the OpenID Connect standard, and username
    // is the parameter Campion's own authorise endpoint takes.
    if ($email !== '' && $email !== null) {
        $params['login_hint'] = $email;
        $params['username']   = $email;
    }

    // Campion's authorise endpoint accepts acaraId and nonce. Sent only when known —
    // an empty or guessed campus is worse than none.
    if (!empty($extra['acaraid'])) {
        $params['acaraId'] = $extra['acaraid'];
    }
    if (!empty($extra['nonce'])) {
        $params['nonce'] = $extra['nonce'];
    }

    $endpoints = local_campion_discover_endpoints();

    return $endpoints['authorization_endpoint'] . '?' . http_build_query($params);
}

/**
 * The OAuth scope to request at the authorisation endpoint.
 *
 * Campion IAM rejects an authorisation request with no scope. The default is the
 * standard OpenID Connect set that yields an id_token carrying the identity claims
 * this plugin reads. An administrator can override it if Campion asks for a
 * different set, without needing a new release.
 *
 * An unsaved setting reads as false rather than as its declared default, so an
 * unset value falls back to the default rather than sending nothing — sending
 * nothing is precisely the failure this guards against.
 *
 * @return string
 */
function local_campion_get_oauth_scope() {
    $scope = get_config('local_campion', 'oauth_scope');
    if ($scope === false || trim((string)$scope) === '') {
        return LOCAL_CAMPION_DEFAULT_SCOPE;
    }
    return trim((string)$scope);
}

/**
 * Is SSO configured well enough to be attempted?
 *
 * Checks only local configuration — no network call, so this is safe to call on
 * every page render. It deliberately does not verify the licence or reach Campion.
 *
 * @return bool
 */
function local_campion_sso_is_configured() {
    return (local_campion_get_client_id() !== false && local_campion_get_client_id() !== ''
        && local_campion_get_client_secret() !== false && local_campion_get_client_secret() !== ''
        && local_campion_get_iam_url() !== '');
}

/**
 * Should the "Log in with Campion" option appear on the Moodle login page?
 *
 * An unsaved checkbox reads as false from get_config(), not as its declared
 * default, so an unset value is treated as enabled — the same convention used by
 * local_campion_isbn_validation_enabled(). This only matters on a site that has
 * never opened the settings page; the option still shows nothing unless SSO is
 * configured, so an unconfigured site is unaffected either way.
 *
 * @return bool
 */
function local_campion_login_button_enabled() {
    $val = get_config('local_campion', 'show_login_button');
    return ($val === false) ? true : (bool)$val;
}

/**
 * Exchange an authorisation code for an access token (containing JWT).
 *
 * @param  string      $code        OAuth 2.0 authorisation code
 * @param  string      $redirecturi Our callback URL
 * @param mixed|null $failure
 * @return array|false              Token response array, or false on failure
 */
function local_campion_exchange_code($code, $redirecturi, &$failure = null) {
    $clientid     = local_campion_get_client_id();
    $clientsecret = local_campion_get_client_secret();
    $endpoints    = local_campion_discover_endpoints();
    $tokenurl     = $endpoints['token_endpoint'];

    $failure = null;

    $params = [
        'grant_type'    => 'authorization_code',
        'code'          => $code,
        'redirect_uri'  => $redirecturi,
        'client_id'     => $clientid,
        'client_secret' => $clientsecret,
    ];

    // RFC 6749 specifies form encoding, so try that first. Campion IAM answers 415
    // Unsupported Media Type to it and wants JSON, and other providers accept only one or the
    // other, so fall back rather than hard-coding either. Only a 415 triggers the retry: any
    // other status is a real answer and is reported as-is.
    $attempts = [
        ['content_type' => 'application/x-www-form-urlencoded', 'body' => http_build_query($params)],
        ['content_type' => 'application/json', 'body' => json_encode($params)],
    ];

    $lastfailure = null;

    foreach ($attempts as $attempt) {
        $result = local_campion_post_token_request($tokenurl, $attempt['body'], $attempt['content_type']);

        if ($result['http_code'] === 200 && !empty($result['decoded']['access_token'])) {
            return $result['decoded'];
        }

        $decoded = $result['decoded'];
        $lastfailure = [
            'endpoint'     => $tokenurl,
            'content_type' => $attempt['content_type'],
            'http_status'  => $result['http_code'],
            'curl_error'   => $result['error'],
            'response'     => is_array($decoded)
                            ? json_encode(array_intersect_key(
                                $decoded,
                                array_flip(['error', 'error_description', 'message'])
                            ))
                            : (is_string($result['raw']) ? substr($result['raw'], 0, 300) : null),
        ];

        // Only an unsupported media type is worth retrying in another encoding.
        if ($result['http_code'] !== 415) {
            break;
        }
    }

    $failure = $lastfailure;
    return false;
}

/**
 * POST one token request and return the raw outcome.
 *
 * Split out so the encoding fallback above can issue the same request two ways without
 * duplicating the transport handling.
 *
 * @param  string $url
 * @param  string $body
 * @param  string $contenttype
 * @return array  ['http_code' => int, 'raw' => mixed, 'decoded' => ?array, 'error' => ?string]
 */
function local_campion_post_token_request($url, $body, $contenttype) {
    $response = false;
    $httpcode = 0;
    $error = null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: ' . $contenttype,
            'Accept: application/json',
        ]);
        $response = curl_exec($ch);
        $httpcode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($response === false) {
            $error = curl_error($ch);
        }
        curl_close($ch);
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: " . $contenttype . "\r\nAccept: application/json\r\n",
                'content'       => $body,
                'timeout'       => 15,
                'ignore_errors' => true,
            ],
        ]);
        $response = @file_get_contents($url, false, $ctx);
        if ($response !== false && isset($http_response_header)) {
            preg_match('/HTTP\\/\\S+\\s+(\\d+)/', $http_response_header[0], $m);
            $httpcode = isset($m[1]) ? (int)$m[1] : 0;
        }
    }

    $decoded = is_string($response) ? json_decode($response, true) : null;

    return [
        'http_code' => $httpcode,
        'raw'       => $response,
        'decoded'   => is_array($decoded) ? $decoded : null,
        'error'     => $error,
    ];
}
