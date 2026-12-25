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

namespace format_pathway\event;

/**
 * Points from the Level Up XP block were imported into a course.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class xp_imported extends \core\event\base {
    /**
     * Sets the fixed properties.
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventxpimported', 'format_pathway');
    }

    /**
     * Description for the logs.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' imported Level Up XP points for {$this->other['learners']} learners " .
            "at {$this->other['percent']}% in the course with id '$this->courseid'.";
    }

    /**
     * Page of the import.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/course/format/pathway/xpimport.php', ['courseid' => $this->courseid]);
    }

    /**
     * The extra data holds no ids.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
