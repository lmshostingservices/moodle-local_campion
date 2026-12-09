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
 * Publisher-Initiated SSO — redirects authenticated Moodle users to Campion.
 *
 * When a student clicks a Campion resource link inside Moodle, this page
 * initiates the OAuth 2.0 code flow by redirecting them to Campion IAM
 * with their email as a login_hint.
 *
 * @package   local_campion
 * @copyright 2026 LMS Labs
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/campion/launch.php'));

if (!local_campion_is_enabled()) {
    throw new moodle_exception('notunlocked', 'local_campion');
}

// CSRF state token — stored in the Moodle session for verification in the sso.php callback.
//
// This must be written BEFORE the licence check below, not after.
// local_campion_check_unlock() calls \core\session\manager::write_close() before
// its outbound request, and a write to $SESSION after that point is discarded —
// Moodle logs "mutated the session after it was closed" and the value is absent
// on the next request. sso.php reads an absent state as an IAM-initiated flow and
// skips verification, so for as long as the write happened after the gate the
// CSRF check was never actually performed on this flow.
global $SESSION, $DB;
$isbn = optional_param('isbn', '', PARAM_ALPHANUMEXT);
$state = bin2hex(random_bytes(16));
$SESSION->campion_oauth_state = $state;

// OpenID Connect replay protection: echoed back in the id_token's nonce claim and
// compared there. Written here with the state, before the session closes.
$nonce = bin2hex(random_bytes(16));
$SESSION->campion_oauth_nonce = $nonce;

// This user's own campus, falling back to the site default. Read before the
// licence gate, which closes the session and makes further writes unsafe.
$campionuser = $DB->get_record('local_campion_users', ['email' => $USER->email], 'id, acaraid');
$acaraid     = ($campionuser && !empty($campionuser->acaraid))
    ? $campionuser->acaraid
    : local_campion_get_acara_id();

// Licence gate — from here on the session is closed for writing.
if (!local_campion_check_unlock()) {
    throw new moodle_exception('notunlocked', 'local_campion');
}

$redirecturi = $CFG->wwwroot . '/local/campion/sso.php';
$authurl     = local_campion_build_auth_url($USER->email, $state, $redirecturi, [
    'nonce'   => $nonce,
    'acaraid' => $acaraid,
    'isbn'    => $isbn,
]);

local_campion_log(
    'sso_launch',
    'Publisher-initiated SSO — redirecting to Campion IAM',
    $USER->email,
    $USER->id
);

redirect($authurl);
