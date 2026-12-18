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

namespace format_pathway\form;

use format_pathway\local\engine;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Form mapping Pathway achievements to Moodle course badges.
 *
 * Custom data: badges (id => name of the active course badges) and map (achievement key => badge id).
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class badgemap_form extends \moodleform {
    /**
     * Defines the form.
     */
    protected function definition() {
        $mform = $this->_form;
        $options = [0 => get_string('badgemapnone', 'format_pathway')] + $this->_customdata['badges'];
        foreach (engine::BADGES as $key) {
            $field = 'map_' . $key;
            $mform->addElement('select', $field, get_string('badge_' . $key, 'format_pathway'), $options);
            $mform->setType($field, PARAM_INT);
            $mform->setDefault($field, $this->_customdata['map'][$key] ?? 0);
        }
        $this->add_action_buttons(false, get_string('savebadgemap', 'format_pathway'));
    }
}
