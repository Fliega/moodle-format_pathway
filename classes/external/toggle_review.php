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

namespace format_pathway\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use format_pathway\local\manager;

/**
 * Web service: marks an activity for review, or removes the mark.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class toggle_review extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'flag' => new external_value(PARAM_BOOL, 'True to mark for review, false to remove the mark'),
        ]);
    }

    /**
     * Marks or unmarks the activity.
     *
     * @param int $courseid Course id.
     * @param int $cmid Course module id.
     * @param bool $flag True to mark for review.
     * @return array
     */
    public static function execute(int $courseid, int $cmid, bool $flag): array {
        global $USER;
        ['courseid' => $courseid, 'cmid' => $cmid, 'flag' => $flag] = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'cmid' => $cmid, 'flag' => $flag]
        );
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, null, $courseid);
        self::validate_context($cm->context);
        $manager = new manager($course, (int) $USER->id);
        $manager->require_participant();
        if (!$cm->uservisible) {
            throw new \moodle_exception('cannotflag', 'format_pathway');
        }
        $manager->set_review_flag($cmid, $flag);
        return ['flagged' => $flag];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'flagged' => new external_value(PARAM_BOOL, 'Whether the activity is now marked for review'),
        ]);
    }
}
