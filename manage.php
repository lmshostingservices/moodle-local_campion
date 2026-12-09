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
 * Admin management page for local_campion.
 *
 * @package   local_campion
 * @copyright 2026 LMS Labs
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once(__DIR__ . '/lib.php');

require_login();
require_capability('moodle/site:config', context_system::instance());

admin_externalpage_setup('local_campion_manage');

$tab = optional_param('tab', 'overview', PARAM_ALPHANUMEXT);

global $DB, $OUTPUT, $CFG;

// Action: register or update a product.
$action = optional_param('action', '', PARAM_ALPHANUMEXT);
if ($action === 'save_product' && confirm_sesskey()) {
    $isbn        = required_param('isbn', PARAM_ALPHANUMEXT);
    $productname = optional_param('productname', '', PARAM_TEXT);
    $status      = optional_param('status', 'active', PARAM_ALPHANUMEXT);
    $now         = time();

    $existing = $DB->get_record('local_campion_products', ['isbn' => $isbn]);
    if ($existing) {
        $existing->productname  = $productname;
        $existing->status       = $status;
        $existing->timemodified = $now;
        $DB->update_record('local_campion_products', $existing);
    } else {
        $DB->insert_record('local_campion_products', (object)[
            'isbn'        => $isbn,
            'productname' => $productname,
            'status'      => $status,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }
    redirect(new moodle_url('/local/campion/manage.php', ['tab' => 'products']));
}

// Action: bulk import products
// Campion supplies its catalogue as a table, so accept a pasted block rather than forcing
// one form submission per product. Each line is "<code><tab or comma><name>"; duplicate
// codes update the existing row rather than erroring.
if ($action === 'bulk_products' && confirm_sesskey()) {
    $raw   = optional_param('bulkproducts', '', PARAM_TEXT);
    $now   = time();
    $added = 0;
    $updated = 0;
    $skipped = [];

    foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        // Split on tab, comma or two-or-more spaces — covers a paste from a table,
        // a spreadsheet or a CSV.
        $parts = preg_split('/\t|,|\s{2,}/', $line, 2);
        $first = trim($parts[0]);
        $second = isset($parts[1]) ? trim($parts[1]) : '';

        // Work out which column is the product code rather than assuming an order: Campion's
        // own catalogue lists the name first and the code second, while a form entry is the
        // other way round. A code never contains a space; a product name almost always does.
        if ($second !== '' && strpos($first, ' ') !== false && strpos($second, ' ') === false) {
            $rawcode = $second;
            $rawname = $first;
        } else {
            $rawcode = $first;
            $rawname = $second;
        }

        $code = clean_param($rawcode, PARAM_ALPHANUMEXT);
        $name = clean_param($rawname, PARAM_TEXT);

        // A "code" that lost characters to cleaning was prose, not a code — skip the line
        // rather than inventing a mangled product.
        if ($code !== $rawcode) {
            $skipped[] = $line;
            continue;
        }

        if ($code === '') {
            $skipped[] = $line;
            continue;
        }

        $existing = $DB->get_record('local_campion_products', ['isbn' => $code]);
        if ($existing) {
            if ($name !== '') {
                $existing->productname = $name;
            }
            $existing->status       = 'active';
            $existing->timemodified = $now;
            $DB->update_record('local_campion_products', $existing);
            $updated++;
        } else {
            $DB->insert_record('local_campion_products', (object)[
                'isbn'         => $code,
                'productname'  => ($name !== '') ? $name : $code,
                'status'       => 'active',
                'timecreated'  => $now,
                'timemodified' => $now,
            ]);
            $added++;
        }
    }

    $msg = get_string('products_imported', 'local_campion', (object)['added' => $added, 'updated' => $updated]);
    if (!empty($skipped)) {
        $msg .= ' ' . get_string('products_skipped', 'local_campion', count($skipped));
    }
    redirect(
        new moodle_url('/local/campion/manage.php', ['tab' => 'products']),
        $msg,
        null,
        empty($skipped) ? \core\output\notification::NOTIFY_SUCCESS
                        : \core\output\notification::NOTIFY_WARNING
    );
}

// Action: add demo records (demo mode only).
if ($action === 'demo_seed' && confirm_sesskey()) {
    if (!\local_campion\local\demo::is_enabled()) {
        throw new moodle_exception('demo_disabled', 'local_campion');
    }
    $added = \local_campion\local\demo::seed();
    redirect(
        new moodle_url('/local/campion/manage.php'),
        get_string('demo_seeded', 'local_campion', $added),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// Credit-unlock gate display
// "Check licence status again" must really re-query. check_unlock() memoises per request,
// which is fine, but an admin pressing re-check after fixing something upstream needs a
// genuine round trip rather than a repeat of the previous answer.
$recheck = optional_param('recheck', 0, PARAM_BOOL);
$unlocked = local_campion_check_unlock($recheck);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('manage_heading', 'local_campion'));

if (!$unlocked) {
    $diag = local_campion_unlock_diagnostic();

    // Distinguish the activation states. "Could not verify" is not "unlicensed", and a
    // credentials problem must not be presented as something a purchase would fix.
    $style = ($diag['state'] === 'unverified') ? 'warning' : 'error';
    echo $OUTPUT->notification($diag['headline'], $style);

    echo html_writer::start_tag('div', ['class' => 'alert alert-info']);
    if (!empty($diag['action'])) {
        $whattodo = html_writer::tag('strong', get_string('diag_whattodo', 'local_campion') . ' ');
        echo html_writer::tag('p', $whattodo . $diag['action']);
    }
    echo html_writer::start_tag('ul', ['class' => 'mb-2']);
    foreach (['site_id' => 'diag_siteid', 'api_key' => 'diag_apikey'] as $key => $label) {
        $value = $diag[$key]['present']
            ? get_string('diag_configured', 'local_campion', s($diag[$key]['source']))
            : html_writer::tag('strong', get_string('diag_notconfigured', 'local_campion'));
        echo html_writer::tag('li', get_string($label, 'local_campion') . ' ' . $value);
    }
    echo html_writer::tag('li', get_string('diag_pluginid', 'local_campion', s($diag['plugin_id'])));
    echo html_writer::tag('li', get_string('diag_server', 'local_campion') . ' '
        . ($diag['http_status'] === null ? get_string('diag_notcontacted', 'local_campion')
            : 'HTTP ' . (int)$diag['http_status']));
    echo html_writer::end_tag('ul');

    // Re-checking status is a GET against the licence server. It cannot spend credits, and
    // the wording avoids implying that it buys anything.
    $recheck = new moodle_url('/local/campion/manage.php', ['recheck' => 1]);
    echo html_writer::link(
        $recheck,
        get_string('diag_recheck', 'local_campion'),
        ['class' => 'btn btn-secondary btn-sm']
    );
    echo html_writer::tag(
        'p',
        get_string('diag_recheck_desc', 'local_campion'),
        ['class' => 'text-muted mt-2 mb-0']
    );
    echo html_writer::end_tag('div');

    echo $OUTPUT->footer();
    exit;
}

// Tab navigation.
$tabs = [
    'overview'      => get_string('tab_overview', 'local_campion'),
    'users'         => get_string('tab_users', 'local_campion'),
    'subscriptions' => get_string('tab_subscriptions', 'local_campion'),
    'products'      => get_string('tab_products', 'local_campion'),
    'logs'          => get_string('tab_logs', 'local_campion'),
];

$tabrow = [];
foreach ($tabs as $t => $label) {
    $url      = new moodle_url('/local/campion/manage.php', ['tab' => $t]);
    $tabrow[] = new tabobject($t, $url, $label);
}
echo $OUTPUT->tabtree($tabrow, $tab);

// Tab content
// ─────────────────────────────────────────────────────────────────.

if ($tab === 'overview') {
    $numusers = $DB->count_records('local_campion_users');
    $numsubs  = $DB->count_records('local_campion_subscriptions', ['status' => 'active']);
    $numprods = $DB->count_records('local_campion_products', ['status' => 'active']);

    $clientid  = local_campion_get_client_id();
    $iamurl    = local_campion_get_iam_url();
    $acaraid   = local_campion_get_acara_id();
    $ssourl    = $CFG->wwwroot . '/local/campion/sso.php';
    $apiurl    = $CFG->wwwroot . '/local/campion/api.php';
    $configured = !empty($clientid) && !empty(local_campion_get_client_secret());

    echo html_writer::start_tag('div', ['class' => 'row mb-4']);
    foreach (
        [
        [get_string('stat_users', 'local_campion'), $numusers, 'primary'],
        [get_string('stat_subscriptions', 'local_campion'), $numsubs, 'success'],
        [get_string('stat_products', 'local_campion'), $numprods, 'info'],
        ] as [$label, $val, $colour]
    ) {
        echo html_writer::start_tag('div', ['class' => 'col-md-4']);
        echo html_writer::start_tag('div', ['class' => "card border-$colour mb-3"]);
        echo html_writer::start_tag('div', ['class' => "card-body text-$colour"]);
        echo html_writer::tag('h5', $label, ['class' => 'card-title']);
        echo html_writer::tag('h2', $val);
        echo html_writer::end_tag('div');
        echo html_writer::end_tag('div');
        echo html_writer::end_tag('div');
    }
    echo html_writer::end_tag('div');

    echo html_writer::start_tag('div', ['class' => 'card mb-3']);
    echo html_writer::start_tag('div', ['class' => 'card-header']);
    echo html_writer::tag('h5', get_string('config_status', 'local_campion'), ['class' => 'm-0']);
    echo html_writer::end_tag('div');
    echo html_writer::start_tag('div', ['class' => 'card-body']);
    $badge = $configured
        ? html_writer::tag('span', get_string('config_ok', 'local_campion'), ['class' => 'badge badge-success bg-success'])
        : html_writer::tag('span', get_string('config_incomplete', 'local_campion'), ['class' => 'badge badge-warning bg-warning']);
    echo html_writer::tag('p', get_string('config_oauth', 'local_campion') . ' ' . $badge);
    echo html_writer::tag('p', get_string('iam_url', 'local_campion') . ': ' . html_writer::tag('code', s($iamurl)));
    $distinctacara = $DB->count_records_select('local_campion_users', "acaraid IS NOT NULL AND acaraid <> ''");
    echo html_writer::tag('p', get_string('acara_id', 'local_campion') . ': '
        . html_writer::tag('code', s($acaraid ?: get_string('config_acara_notset', 'local_campion'))));
    echo html_writer::tag('p', get_string('config_acara_users', 'local_campion') . ' '
        . html_writer::tag('code', $distinctacara . ' / ' . $numusers));
    echo html_writer::tag('p', get_string('config_ssourl', 'local_campion'));
    echo html_writer::tag('pre', htmlspecialchars($ssourl), ['class' => 'bg-light p-2']);
    echo html_writer::tag('p', get_string('config_apiurl', 'local_campion'));
    echo html_writer::tag('pre', htmlspecialchars($apiurl), ['class' => 'bg-light p-2']);
    $settingsurl = new moodle_url('/admin/settings.php', ['section' => 'local_campion']);
    echo html_writer::link(
        $settingsurl,
        get_string('config_gotosettings', 'local_campion'),
        ['class' => 'btn btn-outline-primary btn-sm']
    );
    echo html_writer::end_tag('div');
    echo html_writer::end_tag('div');

    if (\local_campion\local\demo::is_enabled()) {
        echo html_writer::start_tag('div', ['class' => 'card mb-3 border-warning']);
        echo html_writer::start_tag('div', ['class' => 'card-body']);
        echo html_writer::tag('h5', get_string('demomode', 'local_campion'), ['class' => 'card-title']);
        echo html_writer::tag('p', get_string('demo_manage_desc', 'local_campion'));
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out_omit_querystring(),
            'class' => 'd-inline']);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'demo_seed']);
        $seedlabel = get_string('demo_seed', 'local_campion');
        echo html_writer::tag('button', $seedlabel, ['type' => 'submit', 'class' => 'btn btn-warning btn-sm']);
        echo html_writer::end_tag('form');
        echo ' ' . html_writer::link(
            new moodle_url('/local/campion/demo_iam.php'),
            get_string('demo_open', 'local_campion'),
            ['class' => 'btn btn-outline-secondary btn-sm']
        );
        echo html_writer::end_tag('div');
        echo html_writer::end_tag('div');
    }
} else if ($tab === 'users') {
    $users = $DB->get_records('local_campion_users', null, 'timecreated DESC', '*', 0, 200);
    if (empty($users)) {
        echo $OUTPUT->notification(get_string('no_users', 'local_campion'), 'info');
    } else {
        $table = new html_table();
        $table->head = [
            get_string('col_email', 'local_campion'),
            get_string('col_firstname', 'local_campion'),
            get_string('col_lastname', 'local_campion'),
            get_string('col_school', 'local_campion'),
            get_string('col_acaraid', 'local_campion'),
            get_string('col_yearlevel', 'local_campion'),
            get_string('col_role', 'local_campion'),
            get_string('col_timecreated', 'local_campion'),
        ];
        $table->attributes = ['class' => 'generaltable table table-sm'];
        foreach ($users as $u) {
            $table->data[] = [
                htmlspecialchars($u->email),
                htmlspecialchars($u->firstname),
                htmlspecialchars($u->lastname),
                htmlspecialchars($u->school),
                htmlspecialchars($u->acaraid ?? ''),
                htmlspecialchars($u->yearlevel),
                htmlspecialchars($u->role),
                userdate($u->timecreated),
            ];
        }
        echo html_writer::table($table);
    }
} else if ($tab === 'subscriptions') {
    $sql = 'SELECT s.*, u.email, u.firstname, u.lastname
              FROM {local_campion_subscriptions} s
              JOIN {local_campion_users} u ON u.id = s.campionuserid
          ORDER BY s.timecreated DESC';
    $subs = $DB->get_records_sql($sql, [], 0, 500);

    if (empty($subs)) {
        echo $OUTPUT->notification(get_string('no_subscriptions', 'local_campion'), 'info');
    } else {
        $table = new html_table();
        $table->head = [
            get_string('col_email', 'local_campion'),
            get_string('col_isbn', 'local_campion'),
            get_string('col_product', 'local_campion'),
            get_string('col_period', 'local_campion'),
            get_string('col_status', 'local_campion'),
            get_string('col_timecreated', 'local_campion'),
        ];
        $table->attributes = ['class' => 'generaltable table table-sm'];
        foreach ($subs as $s) {
            $badgeclass = ($s->status === 'active') ? 'badge-success' : 'badge-secondary';
            $table->data[] = [
                htmlspecialchars($s->email),
                html_writer::tag('code', htmlspecialchars($s->isbn)),
                htmlspecialchars($s->productname),
                htmlspecialchars($s->subscriptionperiod),
                html_writer::tag('span', htmlspecialchars($s->status), ['class' => 'badge ' . $badgeclass]),
                userdate($s->timecreated),
            ];
        }
        echo html_writer::table($table);
    }
} else if ($tab === 'products') {
    // Add product form.
    echo html_writer::start_tag('div', ['class' => 'card mb-4']);
    echo html_writer::start_tag('div', ['class' => 'card-header']);
    echo html_writer::tag('h5', get_string('product_register', 'local_campion'), ['class' => 'm-0']);
    echo html_writer::end_tag('div');
    echo html_writer::start_tag('div', ['class' => 'card-body']);
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => '']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'save_product']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'tab', 'value' => 'products']);
    echo html_writer::start_div('form-group mb-3');
    echo html_writer::label(get_string('product_code', 'local_campion'), 'local-campion-isbn');
    echo html_writer::empty_tag('input', ['type' => 'text', 'name' => 'isbn', 'id' => 'local-campion-isbn',
        'class' => 'form-control', 'placeholder' => '9780140328721', 'required' => 'required']);
    echo html_writer::end_div();
    echo html_writer::start_div('form-group mb-3');
    echo html_writer::label(get_string('product_name', 'local_campion'), 'local-campion-productname');
    echo html_writer::empty_tag('input', ['type' => 'text', 'name' => 'productname', 'id' => 'local-campion-productname',
        'class' => 'form-control']);
    echo html_writer::end_div();
    $savelabel = get_string('product_save', 'local_campion');
    echo html_writer::tag('button', $savelabel, ['type' => 'submit', 'class' => 'btn btn-primary']);
    echo html_writer::end_tag('form');
    echo html_writer::end_tag('div');
    echo html_writer::end_tag('div');

    // Bulk import form.
    echo html_writer::start_tag('div', ['class' => 'card mb-4']);
    echo html_writer::start_tag('div', ['class' => 'card-header']);
    echo html_writer::tag('h5', get_string('product_bulk', 'local_campion'), ['class' => 'm-0']);
    echo html_writer::end_tag('div');
    echo html_writer::start_tag('div', ['class' => 'card-body']);
    echo html_writer::tag(
        'p',
        get_string('product_bulk_desc', 'local_campion'),
        ['class' => 'text-muted']
    );
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => '']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'bulk_products']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'tab', 'value' => 'products']);
    echo html_writer::tag('textarea', '', [
        'name'        => 'bulkproducts',
        'class'       => 'form-control',
        'rows'        => 8,
        'style'       => 'font-family: monospace;',
        'placeholder' => "9780140328721\tScience Year 7 Student Resources\n"
                       . "9780306406157\tMathematics Year 8 Student Resources",
    ]);
    $importlabel = get_string('product_import', 'local_campion');
    echo html_writer::tag('button', $importlabel, ['type' => 'submit', 'class' => 'btn btn-primary mt-2']);
    echo html_writer::end_tag('form');
    echo html_writer::end_tag('div');
    echo html_writer::end_tag('div');

    $products = $DB->get_records('local_campion_products', null, 'isbn ASC');
    if (empty($products)) {
        echo $OUTPUT->notification(get_string('no_products', 'local_campion'), 'info');
    } else {
        $table = new html_table();
        $table->head = [
            get_string('col_isbn', 'local_campion'),
            get_string('col_product', 'local_campion'),
            get_string('col_status', 'local_campion'),
        ];
        $table->attributes = ['class' => 'generaltable table table-sm'];
        foreach ($products as $p) {
            $badgeclass = ($p->status === 'active') ? 'badge-success' : 'badge-secondary';
            $table->data[] = [
                html_writer::tag('code', htmlspecialchars($p->isbn)),
                htmlspecialchars($p->productname),
                html_writer::tag('span', htmlspecialchars($p->status), ['class' => 'badge ' . $badgeclass]),
            ];
        }
        echo html_writer::table($table);
    }
} else if ($tab === 'logs') {
    $logs = $DB->get_records('local_campion_logs', null, 'timecreated DESC', '*', 0, 300);
    if (empty($logs)) {
        echo $OUTPUT->notification(get_string('no_logs', 'local_campion'), 'info');
    } else {
        $table = new html_table();
        $table->head = [
            get_string('col_time', 'local_campion'),
            get_string('col_email', 'local_campion'),
            get_string('col_event', 'local_campion'),
            get_string('col_detail', 'local_campion'),
            get_string('col_ip', 'local_campion'),
        ];
        $table->attributes = ['class' => 'generaltable table table-sm'];
        foreach ($logs as $log) {
            $table->data[] = [
                userdate($log->timecreated),
                htmlspecialchars($log->email ?? ''),
                html_writer::tag('code', htmlspecialchars($log->event)),
                htmlspecialchars($log->detail ?? ''),
                htmlspecialchars($log->ip ?? ''),
            ];
        }
        echo html_writer::table($table);
    }
}

echo $OUTPUT->footer();
