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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Form to create a team challenge.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class challenge_form extends \moodleform {
    /**
     * Defines the form.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('text', 'name', get_string('challengename', 'format_pathway'), ['size' => 40, 'maxlength' => 100]);
        // Names such as "p<0.05" stay as they are typed; they are escaped where they are shown.
        $mform->setType('name', PARAM_RAW_TRIMMED);
        $mform->addRule('name', null, 'required', null, 'client');

        $mform->addElement('date_time_selector', 'timestart', get_string('challengestart', 'format_pathway'));
        $mform->setDefault('timestart', time());

        $mform->addElement('date_time_selector', 'timeend', get_string('challengeend', 'format_pathway'));
        $mform->setDefault('timeend', time() + WEEKSECS);

        $mform->addElement('text', 'goalxp', get_string('challengegoalxp', 'format_pathway'), ['size' => 8]);
        $mform->setType('goalxp', PARAM_INT);
        $mform->setDefault('goalxp', 500);
        $mform->addRule('goalxp', null, 'required', null, 'client');
        $mform->addRule('goalxp', null, 'numeric', null, 'client');

        $options = [];
        foreach (\format_pathway\local\teamwork::MULTIPLIERS as $multiplier) {
            $options[$multiplier] = $multiplier === 100
                ? get_string('multipliernone', 'format_pathway')
                : \format_pathway\local\teamwork::multiplier_label($multiplier);
        }
        $mform->addElement('select', 'multiplier', get_string('challengemultiplier', 'format_pathway'), $options);
        $mform->setType('multiplier', PARAM_INT);
        $mform->setDefault('multiplier', 100);
        $mform->addHelpButton('multiplier', 'challengemultiplier', 'format_pathway');

        $this->add_action_buttons(false, get_string('createchallenge', 'format_pathway'));
    }

    /**
     * Validates the submitted data.
     *
     * @param array $data Submitted data.
     * @param array $files Uploaded files.
     * @return array Errors keyed by field.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (trim($data['name']) === '') {
            $errors['name'] = get_string('required');
        }
        if ($data['timeend'] <= $data['timestart']) {
            $errors['timeend'] = get_string('challengeenderror', 'format_pathway');
        }
        if ((int) $data['goalxp'] < 1) {
            $errors['goalxp'] = get_string('challengegoalerror', 'format_pathway');
        }
        if (!in_array((int) ($data['multiplier'] ?? 100), \format_pathway\local\teamwork::MULTIPLIERS, true)) {
            $errors['multiplier'] = get_string('invalidchallenge', 'format_pathway');
        }
        return $errors;
    }
}
