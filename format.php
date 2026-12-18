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
 * Renders the course page for the Pathway course format.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$format = course_get_format($course);
$course = $format->get_course();
course_create_sections_if_missing($course, 0);

$renderer = $PAGE->get_renderer('format_pathway');
$outputclass = \format_pathway\output\courseformat\content::class;
$widget = new $outputclass($format);
echo $renderer->render($widget);

if (!$format->show_editor()) {
    $PAGE->requires->js_call_amd('format_pathway/pathway', 'init', [(int) $course->id]);
}
