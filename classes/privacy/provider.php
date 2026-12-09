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
 * Privacy provider for local_campion.
 *
 * @package   local_campion
 * @copyright 2026 LMS Labs
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_campion\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Provider.
 *
 * @package    local_campion
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Get metadata.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_campion_users', [
            'email'     => 'privacy:metadata:local_campion_users:email',
            'firstname' => 'privacy:metadata:local_campion_users:firstname',
            'lastname'  => 'privacy:metadata:local_campion_users:lastname',
            'school'    => 'privacy:metadata:local_campion_users:school',
            'acaraid'   => 'privacy:metadata:local_campion_users:acaraid',
            'yearlevel' => 'privacy:metadata:local_campion_users:yearlevel',
            'role'      => 'privacy:metadata:local_campion_users:role',
        ], 'privacy:metadata:local_campion_users');

        $collection->add_database_table('local_campion_subscriptions', [
            'isbn'               => 'privacy:metadata:local_campion_subscriptions:isbn',
            'subscriptionperiod' => 'privacy:metadata:local_campion_subscriptions:subscriptionperiod',
            'status'             => 'privacy:metadata:local_campion_subscriptions:status',
        ], 'privacy:metadata:local_campion_subscriptions');

        $collection->add_database_table('local_campion_logs', [
            'userid' => 'privacy:metadata:local_campion_logs:userid',
            'email'  => 'privacy:metadata:local_campion_logs:email',
            'event'  => 'privacy:metadata:local_campion_logs:event',
            'detail' => 'privacy:metadata:local_campion_logs:detail',
            'ip'     => 'privacy:metadata:local_campion_logs:ip',
            'timecreated' => 'privacy:metadata:local_campion_logs:timecreated',
        ], 'privacy:metadata:local_campion_logs');

        // Signing in with Campion and launching a resource send the user's email address to
        // Campion's sign-in service as a login hint.
        $collection->add_external_location_link('campion_iam', [
            'email' => 'privacy:metadata:campion_iam:email',
        ], 'privacy:metadata:campion_iam');

        return $collection;
    }

    /**
     * Get contexts for userid.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();
        if (
            $DB->record_exists('local_campion_users', ['moodleuserid' => $userid])
            || $DB->record_exists('local_campion_logs', ['userid' => $userid])
        ) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Get users in context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if (!($context instanceof \context_system)) {
            return;
        }
        $sql = 'SELECT moodleuserid AS id FROM {local_campion_users} WHERE moodleuserid IS NOT NULL';
        $userlist->add_from_sql('id', $sql, []);
        $sql = 'SELECT userid AS id FROM {local_campion_logs} WHERE userid IS NOT NULL';
        $userlist->add_from_sql('id', $sql, []);
    }

    /**
     * Export user data.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $user = $contextlist->get_user();
        $context = \context_system::instance();
        $logs = $DB->get_records(
            'local_campion_logs',
            ['userid' => $user->id],
            'timecreated ASC',
            'id, email, event, detail, ip, timecreated'
        );
        if ($logs) {
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'local_campion'), get_string('tab_logs', 'local_campion')],
                (object)['logs' => array_values(array_map(function ($log) {
                    return [
                        'email' => $log->email,
                        'event' => $log->event,
                        'detail' => $log->detail,
                        'ip' => $log->ip,
                        'time' => \core_privacy\local\request\transform::datetime($log->timecreated),
                    ];
                }, $logs))]
            );
        }
        $cu   = $DB->get_record('local_campion_users', ['moodleuserid' => $user->id]);
        if (!$cu) {
            return;
        }
        $subs = $DB->get_records(
            'local_campion_subscriptions',
            ['campionuserid' => $cu->id],
            'timecreated ASC',
            'id, isbn, productname, subscriptionperiod, status'
        );
        if ($subs) {
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'local_campion'), get_string('tab_subscriptions', 'local_campion')],
                (object)['subscriptions' => array_values(array_map(function ($sub) {
                    return [
                        'isbn' => $sub->isbn,
                        'product' => $sub->productname,
                        'period' => $sub->subscriptionperiod,
                        'status' => $sub->status,
                    ];
                }, $subs))]
            );
        }
        writer::with_context($context)->export_data(
            [get_string('pluginname', 'local_campion')],
            (object)[
                'email'     => $cu->email,
                'firstname' => $cu->firstname,
                'lastname'  => $cu->lastname,
                'school'    => $cu->school,
                'acaraid'   => $cu->acaraid ?? null,
                'yearlevel' => $cu->yearlevel,
                'role'      => $cu->role,
            ]
        );
    }

    /**
     * Delete data for all users in context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if (!($context instanceof \context_system)) {
            return;
        }
        $DB->delete_records('local_campion_logs');
        $DB->delete_records('local_campion_subscriptions');
        $DB->delete_records('local_campion_users');
    }

    /**
     * Delete data for user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $user = $contextlist->get_user();
        $DB->delete_records('local_campion_logs', ['userid' => $user->id]);
        $cu   = $DB->get_record('local_campion_users', ['moodleuserid' => $user->id]);
        if (!$cu) {
            return;
        }
        $DB->delete_records('local_campion_subscriptions', ['campionuserid' => $cu->id]);
        $DB->delete_records('local_campion_users', ['id' => $cu->id]);
    }

    /**
     * Delete data for users.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        foreach ($userlist->get_userids() as $userid) {
            $DB->delete_records('local_campion_logs', ['userid' => $userid]);
            $cu = $DB->get_record('local_campion_users', ['moodleuserid' => $userid]);
            if (!$cu) {
                continue;
            }
            $DB->delete_records('local_campion_subscriptions', ['campionuserid' => $cu->id]);
            $DB->delete_records('local_campion_users', ['id' => $cu->id]);
        }
    }
}
