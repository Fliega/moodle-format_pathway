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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace format_pathway\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for the Pathway course format.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var string[] Tables holding user data, all keyed by courseid and userid. */
    private const TABLES = [
        'format_pathway_xp', 'format_pathway_review', 'format_pathway_plan', 'format_pathway_badge', 'format_pathway_board',
    ];

    /**
     * Describes the stored personal data.
     *
     * @param collection $collection The collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('format_pathway_xp', [
            'courseid' => 'privacy:metadata:xp:courseid',
            'userid' => 'privacy:metadata:xp:userid',
            'cmid' => 'privacy:metadata:xp:cmid',
            'xp' => 'privacy:metadata:xp:xp',
            'bonusxp' => 'privacy:metadata:xp:bonusxp',
            'reason' => 'privacy:metadata:xp:reason',
            'timecreated' => 'privacy:metadata:xp:timecreated',
        ], 'privacy:metadata:xp');
        $collection->add_database_table('format_pathway_review', [
            'courseid' => 'privacy:metadata:review:courseid',
            'userid' => 'privacy:metadata:review:userid',
            'cmid' => 'privacy:metadata:review:cmid',
            'box' => 'privacy:metadata:review:box',
            'nextreview' => 'privacy:metadata:review:nextreview',
            'reason' => 'privacy:metadata:review:reason',
            'timecreated' => 'privacy:metadata:review:timecreated',
            'timemodified' => 'privacy:metadata:review:timemodified',
        ], 'privacy:metadata:review');
        $collection->add_database_table('format_pathway_plan', [
            'courseid' => 'privacy:metadata:plan:courseid',
            'userid' => 'privacy:metadata:plan:userid',
            'targetdate' => 'privacy:metadata:plan:targetdate',
            'dailygoal' => 'privacy:metadata:plan:dailygoal',
            'timecreated' => 'privacy:metadata:plan:timecreated',
            'timemodified' => 'privacy:metadata:plan:timemodified',
        ], 'privacy:metadata:plan');
        $collection->add_database_table('format_pathway_badge', [
            'courseid' => 'privacy:metadata:badge:courseid',
            'userid' => 'privacy:metadata:badge:userid',
            'badgekey' => 'privacy:metadata:badge:badgekey',
            'timecreated' => 'privacy:metadata:badge:timecreated',
        ], 'privacy:metadata:badge');
        $collection->add_database_table('format_pathway_board', [
            'courseid' => 'privacy:metadata:board:courseid',
            'userid' => 'privacy:metadata:board:userid',
            'nickname' => 'privacy:metadata:board:nickname',
            'timecreated' => 'privacy:metadata:board:timecreated',
        ], 'privacy:metadata:board');
        $collection->add_user_preference(\format_pathway\local\digest::PREFERENCE, 'privacy:metadata:preference:digestsent');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        return $collection;
    }

    /**
     * Contexts holding data for a user.
     *
     * @param int $userid The user.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $parts = [];
        $params = ['contextlevel' => CONTEXT_COURSE];
        foreach (self::TABLES as $index => $table) {
            $parts[] = 'SELECT courseid FROM {' . $table . '} WHERE userid = :userid' . $index;
            $params['userid' . $index] = $userid;
        }
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN (" . implode(' UNION ', $parts) . ") u ON u.courseid = ctx.instanceid
                 WHERE ctx.contextlevel = :contextlevel";
        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, $params);
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist The userlist to add to.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_course) {
            return;
        }
        foreach (self::TABLES as $table) {
            $userlist->add_from_sql('userid', 'SELECT userid FROM {' . $table . '} WHERE courseid = :courseid', [
                'courseid' => $context->instanceid,
            ]);
        }
    }

    /**
     * Exports a user's data.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_course) {
                continue;
            }
            $key = ['courseid' => $context->instanceid, 'userid' => $userid];
            $data = ['xp' => [], 'weakspots' => [], 'plan' => null, 'badges' => [], 'leaderboard' => null];
            foreach ($DB->get_records('format_pathway_xp', $key, 'id ASC') as $record) {
                $data['xp'][] = [
                    'cmid' => (int) $record->cmid,
                    'xp' => (int) $record->xp,
                    'bonusxp' => (int) $record->bonusxp,
                    'reason' => $record->reason,
                    'timecreated' => transform::datetime($record->timecreated),
                ];
            }
            foreach ($DB->get_records('format_pathway_review', $key, 'id ASC') as $record) {
                $data['weakspots'][] = [
                    'cmid' => (int) $record->cmid,
                    'box' => (int) $record->box,
                    'nextreview' => transform::datetime($record->nextreview),
                    'reason' => $record->reason,
                    'timecreated' => transform::datetime($record->timecreated),
                    'timemodified' => transform::datetime($record->timemodified),
                ];
            }
            if ($plan = $DB->get_record('format_pathway_plan', $key)) {
                $data['plan'] = [
                    'targetdate' => transform::datetime($plan->targetdate),
                    'dailygoal' => (int) $plan->dailygoal,
                    'timecreated' => transform::datetime($plan->timecreated),
                    'timemodified' => transform::datetime($plan->timemodified),
                ];
            }
            foreach ($DB->get_records('format_pathway_badge', $key, 'id ASC') as $record) {
                $data['badges'][] = [
                    'badge' => $record->badgekey,
                    'timecreated' => transform::datetime($record->timecreated),
                ];
            }
            if ($board = $DB->get_record('format_pathway_board', $key)) {
                $data['leaderboard'] = ['nickname' => $board->nickname, 'timecreated' => transform::datetime($board->timecreated)];
            }
            writer::with_context($context)->export_data([get_string('pluginname', 'format_pathway')], (object) $data);
        }
    }

    /**
     * Deletes all users' data in a context.
     *
     * @param \context $context The context.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if (!$context instanceof \context_course) {
            return;
        }
        foreach (self::TABLES as $table) {
            $DB->delete_records($table, ['courseid' => $context->instanceid]);
        }
    }

    /**
     * Deletes one user's data in the approved contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_course) {
                continue;
            }
            foreach (self::TABLES as $table) {
                $DB->delete_records($table, ['courseid' => $context->instanceid, 'userid' => $userid]);
            }
        }
    }

    /**
     * Deletes several users' data in a context.
     *
     * @param approved_userlist $userlist Approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if (!$context instanceof \context_course || !$userlist->count()) {
            return;
        }
        [$insql, $inparams] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        foreach (self::TABLES as $table) {
            $DB->delete_records_select(
                $table,
                "courseid = :courseid AND userid $insql",
                ['courseid' => $context->instanceid] + $inparams
            );
        }
    }

    /**
     * Exports the user's preferences.
     *
     * @param int $userid The user.
     */
    public static function export_user_preferences(int $userid): void {
        $sent = get_user_preferences(\format_pathway\local\digest::PREFERENCE, null, $userid);
        if ($sent !== null) {
            writer::export_user_preference(
                'format_pathway',
                \format_pathway\local\digest::PREFERENCE,
                transform::datetime((int) $sent),
                get_string('privacy:metadata:preference:digestsent', 'format_pathway')
            );
        }
    }
}
