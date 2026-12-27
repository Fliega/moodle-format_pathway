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

namespace format_pathway;

use core\event\course_deleted;
use core\event\course_module_completion_updated;
use core\event\course_module_deleted;
use core\event\course_reset_ended;
use core\event\user_graded;
use format_pathway\local\cleanup;
use format_pathway\local\manager;

/**
 * Event observers that feed the game layer.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Awards XP and manages weak spots when a learner's completion state changes.
     *
     * @param course_module_completion_updated $event The event.
     */
    public static function completion_updated(course_module_completion_updated $event): void {
        global $DB;
        $course = $DB->get_record('course', ['id' => $event->courseid, 'format' => 'pathway']);
        if (!$course || empty($event->relateduserid)) {
            return;
        }
        (new manager($course, (int) $event->relateduserid))->handle_completion((int) $event->contextinstanceid);
    }

    /**
     * Updates the weak spots when an activity is graded or regraded after its completion.
     *
     * @param user_graded $event The event.
     */
    public static function user_graded(user_graded $event): void {
        global $DB;
        $course = $DB->get_record('course', ['id' => $event->courseid, 'format' => 'pathway']);
        if (!$course || empty($event->relateduserid)) {
            return;
        }
        $fields = 'id, itemtype, itemmodule, iteminstance, itemnumber';
        $item = $DB->get_record('grade_items', ['id' => $event->other['itemid']], $fields);
        if ($item && $item->itemtype === 'mod' && (int) $item->itemnumber === 0) {
            (new manager($course, (int) $event->relateduserid))->handle_grade($item->itemmodule, (int) $item->iteminstance);
        }
    }

    /**
     * Starts again without XP, weak spots and achievements after a course reset that deleted the completion data.
     *
     * @param course_reset_ended $event The event.
     */
    public static function course_reset(course_reset_ended $event): void {
        if (!empty($event->other['reset_options']['reset_completion'])) {
            cleanup::reset_progress((int) $event->courseid);
        }
    }

    /**
     * Cleans up the review queue when an activity is deleted.
     *
     * @param course_module_deleted $event The event.
     */
    public static function module_deleted(course_module_deleted $event): void {
        global $DB;
        $DB->delete_records('format_pathway_review', ['cmid' => $event->objectid]);
    }

    /**
     * Removes Pathway data of a deleted course, also when the course no longer uses this format.
     *
     * @param course_deleted $event The event.
     */
    public static function course_deleted(course_deleted $event): void {
        cleanup::delete_course_data((int) $event->objectid);
    }
}
