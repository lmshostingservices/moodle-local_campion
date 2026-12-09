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
 * Demo sign-in page that stands in for Campion when demo mode is on.
 *
 * Only reachable while demo mode is switched on. It signs in demo users at reserved
 * example.com, example.org and example.net addresses, by issuing a signed token and
 * handing it to sso.php, which verifies it exactly as it verifies a token from Campion.
 *
 * @package   local_campion
 * @copyright 2026 LMS Labs
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Commenting.InlineComment.NotCapital -- Marker for the LMS Labs release checks.
// pipeline-no-login: demo sign-in page for visitors who are not signed in yet; only works while demo mode is on.
// phpcs:ignore moodle.Files.RequireLogin.Missing -- Stands in for an outside sign-in page: the visitor is not signed in yet.
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_campion\local\demo;

$state = optional_param('state', '', PARAM_ALPHANUMEXT);
$nonce = optional_param('nonce', '', PARAM_ALPHANUMEXT);
$loginhint = optional_param('login_hint', '', PARAM_EMAIL);
$isbn = optional_param('isbn', '', PARAM_ALPHANUMEXT);

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/campion/demo_iam.php', array_filter([
    'state' => $state,
    'nonce' => $nonce,
    'login_hint' => $loginhint,
    'isbn' => $isbn,
])));
$PAGE->set_pagelayout('login');
$PAGE->set_title(get_string('demo_iam_title', 'local_campion'));
$PAGE->set_heading(get_string('demo_iam_title', 'local_campion'));

if (!local_campion_is_enabled() || !demo::is_enabled()) {
    throw new moodle_exception('demo_disabled', 'local_campion');
}

$error = '';
if (optional_param('signin', 0, PARAM_BOOL) && confirm_sesskey()) {
    $email = core_text::strtolower(trim(optional_param('email', '', PARAM_EMAIL)));
    $firstname = trim(optional_param('firstname', '', PARAM_TEXT));
    $lastname = trim(optional_param('lastname', '', PARAM_TEXT));

    if (!demo::is_demo_email($email)) {
        $error = get_string('demo_email_invalid', 'local_campion');
    } else {
        $token = demo::mint_token($email, $firstname, $lastname, $nonce, $isbn);
        local_campion_log('demo_signin', 'Demo sign-in page issued a token', $email);
        redirect(new moodle_url('/local/campion/sso.php', ['token' => $token, 'state' => $state]));
    }
}

// Provisioned demo users, offered as one-click choices.
$demousers = [];
foreach ($DB->get_records('local_campion_users', null, 'email ASC', 'id, email, firstname, lastname, role', 0, 50) as $u) {
    if (demo::is_demo_email($u->email)) {
        $demousers[] = $u;
    }
}

$hidden = function () use ($state, $nonce, $isbn) {
    $out = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $out .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'signin', 'value' => 1]);
    foreach (['state' => $state, 'nonce' => $nonce, 'isbn' => $isbn] as $name => $value) {
        if ($value !== '') {
            $out .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
        }
    }
    return $out;
};

echo $OUTPUT->header();

echo html_writer::start_div('local-campion-demo card p-4');
echo $OUTPUT->heading(get_string('demo_iam_title', 'local_campion'), 2);
echo $OUTPUT->notification(get_string('demo_iam_notice', 'local_campion'), 'warning', false);

if ($error !== '') {
    echo $OUTPUT->notification($error, 'error', false);
}

if ($isbn !== '') {
    echo html_writer::tag('p', get_string('demo_iam_resource', 'local_campion', s($isbn)));
}

if (!empty($demousers)) {
    echo html_writer::tag('h3', get_string('demo_iam_pick', 'local_campion'), ['class' => 'h5 mt-3']);
    echo html_writer::start_tag('ul', ['class' => 'list-unstyled']);
    foreach ($demousers as $u) {
        echo html_writer::start_tag('li', ['class' => 'mb-2']);
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out_omit_querystring()]);
        echo $hidden();
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'email', 'value' => $u->email]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'firstname', 'value' => $u->firstname]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'lastname', 'value' => $u->lastname]);
        $label = get_string('demo_iam_signinas', 'local_campion', (object)[
            'name' => s(trim($u->firstname . ' ' . $u->lastname)),
            'email' => s($u->email),
            'role' => s($u->role),
        ]);
        echo html_writer::tag('button', $label, [
            'type' => 'submit',
            'class' => 'btn btn-outline-primary btn-block w-100 text-start',
        ]);
        echo html_writer::end_tag('form');
        echo html_writer::end_tag('li');
    }
    echo html_writer::end_tag('ul');
}

echo html_writer::tag('h3', get_string('demo_iam_other', 'local_campion'), ['class' => 'h5 mt-3']);
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out_omit_querystring()]);
echo $hidden();
$fields = [
    'email' => ['email', $loginhint, 'ava.student@example.com'],
    'firstname' => ['text', '', ''],
    'lastname' => ['text', '', ''],
];
foreach ($fields as $name => [$type, $value, $placeholder]) {
    $id = 'local-campion-demo-' . $name;
    echo html_writer::start_div('mb-3');
    echo html_writer::label(get_string('demo_field_' . $name, 'local_campion'), $id, true, ['class' => 'form-label']);
    $attrs = ['type' => $type, 'name' => $name, 'id' => $id, 'class' => 'form-control', 'value' => $value];
    if ($placeholder !== '') {
        $attrs['placeholder'] = $placeholder;
    }
    if ($name === 'email') {
        $attrs['required'] = 'required';
    }
    echo html_writer::empty_tag('input', $attrs);
    echo html_writer::end_div();
}
echo html_writer::tag('button', get_string('demo_iam_submit', 'local_campion'), ['type' => 'submit', 'class' => 'btn btn-primary']);
echo html_writer::end_tag('form');
echo html_writer::end_div();

echo $OUTPUT->footer();
