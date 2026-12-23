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
 * Web service: records the result of a spaced review.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class submit_review extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'cmid' => new external_value(PARAM_INT, 'Course module id of the weak spot'),
            'remembered' => new external_value(PARAM_BOOL, 'Whether the learner remembered the material'),
        ]);
    }

    /**
     * Records the review result.
     *
     * @param int $courseid Course id.
     * @param int $cmid Course module id.
     * @param bool $remembered Whether the learner remembered the material.
     * @return array
     */
    public static function execute(int $courseid, int $cmid, bool $remembered): array {
        global $USER;
        ['courseid' => $courseid, 'cmid' => $cmid, 'remembered' => $remembered] = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'cmid' => $cmid, 'remembered' => $remembered]
        );
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, null, $courseid);
        self::validate_context($cm->context);
        $manager = new manager($course, (int) $USER->id);
        $manager->require_participant();
        return $manager->record_review_result($cmid, $remembered);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'box' => new external_value(PARAM_INT, 'New box, 1 to 5'),
            'nextreview' => new external_value(PARAM_INT, 'Timestamp of the next review, 0 when mastered'),
            'xp' => new external_value(PARAM_INT, 'XP awarded'),
            'mastered' => new external_value(PARAM_BOOL, 'Whether the item graduated from the queue'),
        ]);
    }
}
