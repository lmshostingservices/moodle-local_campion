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
 * Admin settings for local_campion.
 *
 * @package   local_campion
 * @copyright 2026 LMS Labs
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Required for LOCAL_CAMPION_DEFAULT_SCOPE below. A local plugin's lib.php is not
// loaded on every request, and an undefined constant here is a fatal error on the
// settings page rather than a missing default.
require_once($CFG->dirroot . '/local/campion/lib.php');

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_campion', get_string('pluginname', 'local_campion'));

    $ADMIN->add('localplugins', $settings);

    // Management page
    // manage.php calls admin_externalpage_setup('local_campion_manage'), which requires the
    // page to be registered here. Without this the whole management UI (products, users,
    // subscriptions and the activity log) has no menu entry and cannot be opened directly.
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_campion_manage',
        get_string('manage', 'local_campion'),
        new moodle_url('/local/campion/manage.php')
    ));

    // Enable / disable.
    $settings->add(new admin_setting_configcheckbox(
        'local_campion/enabled',
        get_string('enabled', 'local_campion'),
        get_string('enabled_desc', 'local_campion'),
        1
    ));

    // Demo mode
    // Lets an administrator or a reviewer try sign-in and resource launch without a Campion
    // account. Off by default; only reserved example.com/.org/.net addresses can sign in.
    $settings->add(new admin_setting_configcheckbox(
        'local_campion/demomode',
        get_string('demomode', 'local_campion'),
        get_string('demomode_desc', 'local_campion'),
        0
    ));

    // Section heading.
    $settings->add(new admin_setting_heading(
        'local_campion/heading',
        get_string('settings_heading', 'local_campion'),
        get_string('settings_heading_desc', 'local_campion')
    ));

    // Campion IAM OAuth credentials.
    $settings->add(new admin_setting_configtext(
        'local_campion/client_id',
        get_string('client_id', 'local_campion'),
        get_string('client_id_desc', 'local_campion'),
        '',
        PARAM_TEXT
    ));

    $settings->add(new admin_setting_configpasswordunmask(
        'local_campion/client_secret',
        get_string('client_secret', 'local_campion'),
        get_string('client_secret_desc', 'local_campion'),
        ''
    ));

    $settings->add(new admin_setting_configtext(
        'local_campion/iam_url',
        get_string('iam_url', 'local_campion'),
        get_string('iam_url_desc', 'local_campion'),
        'https://iam.campion.com.au',
        PARAM_URL
    ));

    // Provisioning API key.
    $settings->add(new admin_setting_configpasswordunmask(
        'local_campion/provision_api_key',
        get_string('api_key', 'local_campion'),
        get_string('api_key_desc', 'local_campion'),
        ''
    ));

    // Allowed ACARA IDs
    // Provisioning calls naming an ACARA ID outside this list are rejected with 422. Leave
    // blank to accept any ACARA ID, which is the pre-1.0.9 behaviour.
    $settings->add(new admin_setting_configtextarea(
        'local_campion/allowed_acara_ids',
        get_string('allowed_acara_ids', 'local_campion'),
        get_string('allowed_acara_ids_desc', 'local_campion'),
        '',
        PARAM_TEXT
    ));

    // ISBN validation.
    $settings->add(new admin_setting_configcheckbox(
        'local_campion/validate_isbn',
        get_string('validate_isbn', 'local_campion'),
        get_string('validate_isbn_desc', 'local_campion'),
        1
    ));

    // Auto-create Moodle accounts on first SSO.
    $settings->add(new admin_setting_configcheckbox(
        'local_campion/sso_autocreate',
        get_string('sso_autocreate', 'local_campion'),
        get_string('sso_autocreate_desc', 'local_campion'),
        0
    ));

    // OAuth scope
    // Campion IAM rejects an authorisation request that carries no scope.
    $settings->add(new admin_setting_configtext(
        'local_campion/oauth_scope',
        get_string('oauth_scope', 'local_campion'),
        get_string('oauth_scope_desc', 'local_campion'),
        LOCAL_CAMPION_DEFAULT_SCOPE,
        PARAM_TEXT
    ));

    // Note: "Log in with Campion" option on the Moodle login page.
    $settings->add(new admin_setting_configcheckbox(
        'local_campion/show_login_button',
        get_string('show_login_button', 'local_campion'),
        get_string('show_login_button_desc', 'local_campion'),
        1
    ));

    // School ACARA ID (default for this site)
    // Used only when a provisioning call supplies no acaraId of its own. Multi-campus
    // installations should send acaraId per user rather than relying on this.
    $settings->add(new admin_setting_configtext(
        'local_campion/acara_id',
        get_string('acara_id', 'local_campion'),
        get_string('acara_id_desc', 'local_campion'),
        '',
        PARAM_ALPHANUMEXT
    ));

    // Endpoint info (read-only display).
    global $CFG;
    $ssourl      = $CFG->wwwroot . '/local/campion/sso.php';
    $apiurl      = $CFG->wwwroot . '/local/campion/api.php';

    $manageurl = new moodle_url('/local/campion/manage.php');
    $settings->add(new admin_setting_description(
        'local_campion/manage_link',
        get_string('manage', 'local_campion'),
        html_writer::link(
            $manageurl,
            get_string('manage_link_text', 'local_campion'),
            ['class' => 'btn btn-primary']
        ) .
        '<br><small>' . get_string('manage_link_desc', 'local_campion') . '</small>'
    ));

    $settings->add(new admin_setting_description(
        'local_campion/sso_endpoint_info',
        get_string('sso_endpoint', 'local_campion'),
        '<code>' . htmlspecialchars($ssourl) . '</code><br><small>' .
        get_string('sso_endpoint_desc', 'local_campion') . '</small>'
    ));

    $settings->add(new admin_setting_description(
        'local_campion/provision_endpoint_info',
        get_string('provision_endpoint', 'local_campion'),
        '<code>' . htmlspecialchars($apiurl) . '</code><br><small>' .
        get_string('provision_endpoint_desc', 'local_campion') . '</small>'
    ));
}
