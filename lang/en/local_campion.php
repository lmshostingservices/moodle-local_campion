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
 * Language strings for local_campion.
 *
 * @package   local_campion
 * @copyright 2026 AI Grader
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['acara_id']                 = 'School ACARA ID';
$string['acara_id_desc']            = 'Default ACARA ID (Australian Curriculum and Reporting Authority identifier) for this site. Used only when a provisioning call does not supply its own <code>acaraId</code>. If you provision multiple campuses to this site, leave this blank and send <code>acaraId</code> with each user instead — campuses of the same school often share a name, and the ACARA ID is what tells them apart.';
$string['allowed_acara_ids']        = 'Allowed ACARA IDs';
$string['allowed_acara_ids_desc']   = 'ACARA IDs this site may provision for, one per line or comma separated. A provisioning call naming an ACARA ID outside this list is rejected. Leave blank to accept any ACARA ID. If blank, the single Default ACARA ID below is used as the list instead.';
$string['api_invalid_key']          = 'Invalid API key';
$string['api_key']                  = 'Provisioning API Key';
$string['api_key_desc']             = 'The API key Campion uses to authenticate provisioning calls (CreateUser, CreateSubscription, etc.).';
$string['api_missing_params']       = 'Missing required parameters';
$string['api_product_not_found']    = 'Product not found';
$string['api_success']              = 'Success';
$string['api_user_exists']          = 'User already exists';
$string['api_user_not_found']       = 'User not found';
$string['client_id']                = 'OAuth 2.0 Client ID';
$string['client_id_desc']           = 'The Client ID provided by Campion IAM for your Moodle installation.';
$string['client_secret']            = 'OAuth 2.0 Client Secret';
$string['client_secret_desc']       = 'The Client Secret provided by Campion IAM. Keep this confidential.';
$string['col_acaraid']              = 'ACARA ID';
$string['col_detail']               = 'Detail';
$string['col_email']                = 'Email';
$string['col_event']                = 'Event';
$string['col_firstname']            = 'First Name';
$string['col_isbn']                 = 'ISBN';
$string['col_lastname']             = 'Last Name';
$string['col_period']               = 'Period';
$string['col_product']              = 'Product';
$string['col_role']                 = 'Role';
$string['col_school']               = 'School';
$string['col_status']               = 'Status';
$string['col_timecreated']          = 'Created';
$string['col_yearlevel']            = 'Year Level';
$string['enabled']                  = 'Enable Campion Integration';
$string['enabled_desc']             = 'Globally enable or disable the Campion integration. Disabling this stops all SSO redirects and provisioning API calls.';
$string['iam_url']                  = 'Campion IAM URL';
$string['iam_url_desc']             = 'The base URL of the Campion IAM platform (e.g. https://iam.campion.com.au).';
$string['launch_resource']          = 'Launch Resource';
$string['manage']                   = 'Campion Integration Manager';
$string['manage_desc']              = 'Manage Campion Education SSO and provisioning from this page.';
$string['manage_heading']           = 'Campion Integration Manager';
$string['manage_link_desc']         = 'Register products and ISBNs, view provisioned users and subscriptions, and review the activity log.';
$string['manage_link_text']         = 'Open Campion Manager';
$string['no_logs']                  = 'No activity logged yet.';
$string['no_products']              = 'No products registered yet.';
$string['no_resources']             = 'No Campion resources have been assigned to your account.';
$string['no_subscriptions']         = 'No subscriptions found.';
$string['no_users']                 = 'No Campion users have been provisioned yet.';
$string['notunlocked']              = 'Campion Integration is not activated. Please unlock it from the AI Grader Plugin Manager.';
$string['oauth_scope']              = 'OAuth scope';
$string['oauth_scope_desc']         = 'The scope requested when sending a user to Campion to sign in. Campion rejects a sign-in request that carries no scope, with "scope must be set". The default suits OpenID Connect; change it only if Campion asks for a different set.';
$string['pluginname']               = 'Campion Integration';
$string['pluginname_desc']          = 'Integrates Campion Education IAM Single Sign-On and publisher provisioning API with Moodle.';
$string['privacy:metadata:local_campion_logs']                         = 'Activity log for Campion SSO and provisioning events.';
$string['privacy:metadata:local_campion_logs:detail']                  = 'Event detail.';
$string['privacy:metadata:local_campion_logs:event']                   = 'Event type.';
$string['privacy:metadata:local_campion_subscriptions']                = 'Campion resource subscription records.';
$string['privacy:metadata:local_campion_subscriptions:isbn']           = 'ISBN of the subscribed resource.';
$string['privacy:metadata:local_campion_subscriptions:status']         = 'Subscription status.';
$string['privacy:metadata:local_campion_subscriptions:subscriptionperiod'] = 'Subscription period.';
$string['privacy:metadata:local_campion_users']                        = 'Information about Campion-provisioned users.';
$string['privacy:metadata:local_campion_users:acaraid']                = 'ACARA school/campus identifier.';
$string['privacy:metadata:local_campion_users:email']                  = 'User email address.';
$string['privacy:metadata:local_campion_users:firstname']              = 'User first name.';
$string['privacy:metadata:local_campion_users:lastname']               = 'User last name.';
$string['privacy:metadata:local_campion_users:role']                   = 'Role (student/teacher).';
$string['privacy:metadata:local_campion_users:school']                 = 'School name.';
$string['privacy:metadata:local_campion_users:yearlevel']              = 'Year level.';
$string['provision_endpoint']       = 'Provisioning API Endpoint';
$string['provision_endpoint_desc']  = 'Share this URL with Campion for automated account provisioning (CreateUser, CreateSubscription, etc.).';
$string['resources']                = 'My Campion Resources';
$string['resources_desc']           = 'Click any resource below to launch it directly in Campion myConnect using your school login.';
$string['settings_heading']         = 'Campion Integration Settings';
$string['settings_heading_desc']    = 'Configure your Campion IAM OAuth 2.0 credentials and provisioning API settings. Contact Campion Education to obtain these values.';
$string['show_login_button']        = 'Show "Log in with Campion" on the login page';
$string['show_login_button_desc']   = 'Add a Campion sign-in option to the Moodle login page, so a user who goes straight to Moodle can authenticate with their Campion credentials instead of a Moodle password. The option only appears once the OAuth client ID, client secret and IAM URL are all set. Turn this off if users should only ever arrive from the Campion platform.';
$string['sso_autocreate']           = 'Create Moodle accounts on first SSO login';
$string['sso_autocreate_desc']      = 'When a user arrives via Campion SSO with a verified token but has no Moodle account, create one automatically. The account has no usable password and is reachable only through Campion SSO. Leave disabled if Moodle accounts are provisioned by your own enrolment process, in which case SSO for an unknown user fails with an error instead.';
$string['sso_endpoint']             = 'SSO Callback Endpoint';
$string['sso_endpoint_desc']        = 'Share this URL with Campion as your OAuth 2.0 redirect URI for IAM-initiated SSO.';
$string['sso_invalid_token']        = 'Invalid or expired authentication token from Campion IAM. Please try again.';
$string['sso_login_button']         = 'Log in with Campion';
$string['sso_login_disabled']       = 'The Campion integration is disabled on this site, so Campion sign-in is not available. Please log in with your Moodle account or contact your administrator.';
$string['sso_login_error']          = 'An error occurred during Campion SSO login. Please try again.';
$string['sso_login_notconfigured']  = 'Campion sign-in is not fully configured on this site yet. Please log in with your Moodle account or contact your administrator.';
$string['sso_no_email']             = 'No email address was provided in the Campion authentication token.';
$string['sso_nonce_mismatch']       = 'The login response did not match the request that started it. Please return to Campion and try again.';
$string['sso_state_mismatch']       = 'The login request could not be verified. Please return to Moodle and launch the resource again.';
$string['sso_token_replayed']       = 'This authentication token has already been used. Please return to Campion and try again.';
$string['sso_user_not_found']       = 'Your account was not found in this Moodle installation. Please contact your administrator.';
$string['sso_userinfo']             = "Identity resolved from the provider's userinfo endpoint.";
$string['status_active']            = 'Active';
$string['status_inactive']          = 'Inactive';
$string['status_student']           = 'Student';
$string['status_teacher']           = 'Teacher';
$string['tab_logs']                 = 'Activity Log';
$string['tab_overview']             = 'Overview';
$string['tab_products']             = 'Products / ISBNs';
$string['tab_subscriptions']        = 'Subscriptions';
$string['tab_users']                = 'Provisioned Users';
$string['unlockplugin']             = 'Unlock Campion Integration';
$string['validate_isbn']            = 'Validate ISBNs';
$string['validate_isbn_desc']       = 'Reject subscriptions whose ISBN fails check-digit validation. This applies only when no product catalogue has been loaded — when products exist, the catalogue is authoritative and unknown ISBNs are rejected regardless of this setting.';
