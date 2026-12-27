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

/**
 * Event observers for the Pathway course format.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\core\event\course_module_completion_updated',
        'callback' => '\format_pathway\observer::completion_updated',
    ],
    [
        'eventname' => '\core\event\user_graded',
        'callback' => '\format_pathway\observer::user_graded',
    ],
    [
        'eventname' => '\core\event\course_reset_ended',
        'callback' => '\format_pathway\observer::course_reset',
    ],
    [
        'eventname' => '\core\event\course_module_deleted',
        'callback' => '\format_pathway\observer::module_deleted',
    ],
    [
        'eventname' => '\core\event\course_deleted',
        'callback' => '\format_pathway\observer::course_deleted',
    ],
];
