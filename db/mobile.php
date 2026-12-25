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
 * Moodle App (mobile) support for the Pathway course format.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$addons = [
    'format_pathway' => [
        'handlers' => [
            'pathwayoverview' => [
                'delegate' => 'CoreCourseOptionsDelegate',
                'method' => 'mobile_course_overview',
                'displaydata' => [
                    'title' => 'mobiletab',
                    'icon' => 'trophy',
                    'class' => '',
                ],
                'init' => 'mobile_init',
                'restricttoenrolledcourses' => true,
                'styles' => [
                    'url' => (new moodle_url('/course/format/pathway/mobile.css'))->out(false),
                    'version' => '1',
                ],
                'priority' => 800,
            ],
        ],
        'lang' => [
            ['mobiletab', 'format_pathway'],
        ],
    ],
];
