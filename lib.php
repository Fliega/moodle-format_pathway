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
 * Course format library for the Pathway course format.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/format/lib.php');

/**
 * Pathway course format: sections become units on a winding, game-like trail.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class format_pathway extends core_courseformat\base {
    /**
     * The format uses sections.
     *
     * @return bool
     */
    public function uses_sections() {
        return true;
    }

    /**
     * The format uses the course index.
     *
     * @return bool
     */
    public function uses_course_index() {
        return true;
    }

    /**
     * The format does not use indentation.
     *
     * @return bool
     */
    public function uses_indentation(): bool {
        return false;
    }

    /**
     * The format supports course format components (reactive editing).
     *
     * @return bool
     */
    public function supports_components() {
        return true;
    }

    /**
     * The course editor of Moodle needs this for moving, hiding, duplicating and deleting on the page.
     *
     * @return stdClass
     */
    public function supports_ajax() {
        $support = new stdClass();
        $support->capable = true;
        return $support;
    }

    /**
     * Returns the display name of the given section.
     *
     * @param int|stdClass|section_info $section Section object or number.
     * @return string
     */
    public function get_section_name($section) {
        $section = $this->get_section($section);
        if ((string) $section->name !== '') {
            return format_string($section->name, true, ['context' => context_course::instance($this->courseid)]);
        }
        return $this->get_default_section_name($section);
    }

    /**
     * Returns the default name of a section.
     *
     * @param int|stdClass|section_info $section Section object or number.
     * @return string
     */
    public function get_default_section_name($section) {
        $section = $this->get_section($section);
        if ((int) $section->sectionnum === 0) {
            return get_string('section0name', 'format_pathway');
        }
        return get_string('unitname', 'format_pathway', $section->sectionnum);
    }

    /**
     * The URL to view a section (the course page with an anchor).
     *
     * @param int|stdClass $section Section object or number.
     * @param array $options Options, 'sr' overrides the section.
     * @return moodle_url
     */
    public function get_view_url($section, $options = []) {
        if (array_key_exists('sr', $options)) {
            $sectionno = $options['sr'];
        } else if (is_object($section)) {
            $sectionno = $section->section;
        } else {
            $sectionno = $section;
        }
        $url = new moodle_url('/course/view.php', ['id' => $this->get_course()->id]);
        if ($sectionno !== null && $sectionno !== '') {
            $url->set_anchor('section-' . $sectionno);
        }
        return $url;
    }

    /**
     * Whether this format allows to delete sections.
     *
     * Do not call this function directly, instead use course_can_delete_section().
     *
     * @param int|stdClass|section_info $section Section object or number.
     * @return bool
     */
    public function can_delete_section($section) {
        return true;
    }

    /**
     * Removes Pathway data when the course is deleted or its contents are reset by a restore.
     */
    public function delete_format_data() {
        parent::delete_format_data();
        \format_pathway\local\cleanup::delete_course_data((int) $this->get_courseid());
    }

    /**
     * Course-level format options.
     *
     * @param bool $foreground Whether the options are needed for the edit form.
     * @return array
     */
    public function course_format_options($foreground = false) {
        $options = [
            'reviewthreshold' => ['default' => 70, 'type' => PARAM_INT],
            'lockpath' => ['default' => 0, 'type' => PARAM_INT],
            'defaultgoal' => ['default' => 30, 'type' => PARAM_INT],
            'leaderboard' => ['default' => 1, 'type' => PARAM_INT],
            'reviewdigest' => ['default' => 1, 'type' => PARAM_INT],
        ];
        if ($foreground) {
            $thresholds = [];
            foreach ([50, 60, 70, 80, 90] as $percent) {
                $thresholds[$percent] = $percent . '%';
            }
            $goals = [];
            foreach ([10, 20, 30, 50, 100] as $xp) {
                $goals[$xp] = get_string('xpvalue', 'format_pathway', $xp);
            }
            $options['reviewthreshold'] += [
                'label' => new lang_string('reviewthreshold', 'format_pathway'),
                'help' => 'reviewthreshold',
                'help_component' => 'format_pathway',
                'element_type' => 'select',
                'element_attributes' => [$thresholds],
            ];
            $options['lockpath'] += [
                'label' => new lang_string('lockpath', 'format_pathway'),
                'help' => 'lockpath',
                'help_component' => 'format_pathway',
                'element_type' => 'select',
                'element_attributes' => [[0 => get_string('no'), 1 => get_string('yes')]],
            ];
            $options['defaultgoal'] += [
                'label' => new lang_string('defaultgoal', 'format_pathway'),
                'help' => 'defaultgoal',
                'help_component' => 'format_pathway',
                'element_type' => 'select',
                'element_attributes' => [$goals],
            ];
            $options['leaderboard'] += [
                'label' => new lang_string('leaderboard', 'format_pathway'),
                'help' => 'leaderboard',
                'help_component' => 'format_pathway',
                'element_type' => 'select',
                'element_attributes' => [[0 => get_string('no'), 1 => get_string('yes')]],
            ];
            $options['reviewdigest'] += [
                'label' => new lang_string('reviewdigest', 'format_pathway'),
                'help' => 'reviewdigest',
                'help_component' => 'format_pathway',
                'element_type' => 'select',
                'element_attributes' => [[0 => get_string('no'), 1 => get_string('yes')]],
            ];
        }
        return $options;
    }
}

/**
 * Adds the teacher dashboard to the course navigation.
 *
 * @param navigation_node $navigation The course navigation node.
 * @param stdClass $course The course.
 * @param context $context The course context.
 */
function format_pathway_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context) {
    if ($course->format !== 'pathway' || !has_capability('format/pathway:viewdashboard', $context)) {
        return;
    }
    $navigation->add(
        get_string('dashboard', 'format_pathway'),
        new moodle_url('/course/format/pathway/dashboard.php', ['courseid' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'pathwaydashboard',
        new pix_icon('i/report', '')
    );
}

/**
 * Implements the inplace_editable callback for editing unit names.
 *
 * @param string $itemtype Type of the editable item.
 * @param int $itemid Section id.
 * @param mixed $newvalue New value.
 * @return \core\output\inplace_editable|null
 */
function format_pathway_inplace_editable($itemtype, $itemid, $newvalue) {
    global $DB, $CFG;
    require_once($CFG->dirroot . '/course/lib.php');
    if ($itemtype === 'sectionname' || $itemtype === 'sectionnamenl') {
        $section = $DB->get_record_sql(
            'SELECT s.* FROM {course_sections} s JOIN {course} c ON s.course = c.id WHERE s.id = ? AND c.format = ?',
            [$itemid, 'pathway'],
            MUST_EXIST
        );
        return course_get_format($section->course)->inplace_editable_update_section_name($section, $itemtype, $newvalue);
    }
    return null;
}
