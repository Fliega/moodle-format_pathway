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

namespace format_pathway\local;

/**
 * Removes Pathway data that belongs to a course.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup {
    /** @var string[] Every plugin table that stores rows per course. */
    public const COURSE_TABLES = [
        'format_pathway_xp',
        'format_pathway_review',
        'format_pathway_plan',
        'format_pathway_badge',
        'format_pathway_board',
        'format_pathway_challenge',
        'format_pathway_badgemap',
    ];

    /**
     * Deletes what learners earned in a course that was reset, and everything of people who are no longer enrolled.
     *
     * Imported XP and study plans of people who stay in the course do not come from its completion data and are kept.
     *
     * @param int $courseid Course id.
     */
    public static function reset_progress(int $courseid): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('format_pathway_review', ['courseid' => $courseid]);
        $DB->delete_records('format_pathway_badge', ['courseid' => $courseid]);
        $DB->delete_records_select(
            'format_pathway_xp',
            'courseid = :courseid AND reason <> :import',
            ['courseid' => $courseid, 'import' => xpimport::REASON]
        );
        foreach (['format_pathway_xp', 'format_pathway_plan', 'format_pathway_board'] as $table) {
            $DB->delete_records_select(
                $table,
                'courseid = :courseid AND userid NOT IN (
                    SELECT ue.userid FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid WHERE e.courseid = :enrolcourseid
                )',
                ['courseid' => $courseid, 'enrolcourseid' => $courseid]
            );
        }
        $transaction->allow_commit();
    }

    /**
     * Deletes all Pathway rows of one course: learner progress, challenges and the badge map.
     *
     * @param int $courseid Course id.
     */
    public static function delete_course_data(int $courseid): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        foreach (self::COURSE_TABLES as $table) {
            $DB->delete_records($table, ['courseid' => $courseid]);
        }
        $transaction->allow_commit();
    }
}
