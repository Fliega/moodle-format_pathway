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
 * Web service: saves or removes the learner's study plan.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_plan extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'targetdate' => new external_value(PARAM_INT, 'Target timestamp, 0 removes the plan'),
            'dailygoal' => new external_value(PARAM_INT, 'Daily XP goal'),
        ]);
    }

    /**
     * Saves the plan.
     *
     * @param int $courseid Course id.
     * @param int $targetdate Target timestamp, 0 removes the plan.
     * @param int $dailygoal Daily XP goal.
     * @return array
     */
    public static function execute(int $courseid, int $targetdate, int $dailygoal): array {
        global $USER;
        ['courseid' => $courseid, 'targetdate' => $targetdate, 'dailygoal' => $dailygoal] = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'targetdate' => $targetdate, 'dailygoal' => $dailygoal]
        );
        $course = get_course($courseid);
        self::validate_context(\context_course::instance($courseid));
        $manager = new manager($course, (int) $USER->id);
        $manager->require_participant();
        $manager->save_plan($targetdate, $dailygoal);
        return ['saved' => $targetdate > 0];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'saved' => new external_value(PARAM_BOOL, 'True when a plan exists after the call'),
        ]);
    }
}
