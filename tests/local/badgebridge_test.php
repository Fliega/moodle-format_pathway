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

namespace format_pathway\local;

/**
 * Tests for the Moodle badge bridge.
 *
 * @package    format_pathway
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_pathway\local\badgebridge
 */
final class badgebridge_test extends \advanced_testcase {
    /**
     * Without any course badges there is nothing to map, and invalid ids are ignored.
     */
    public function test_empty_map(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['format' => 'pathway']);
        $bridge = new badgebridge($course);

        $this->assertSame([], $bridge->get_available_badges());
        $bridge->set_map(['firststep' => 12345]);
        $this->assertSame([], $bridge->get_map());
    }

    /**
     * Nothing is issued when badges are switched off or unmapped.
     */
    public function test_issue_is_a_no_op_without_mapping_or_badges(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['format' => 'pathway']);
        $user = $this->getDataGenerator()->create_user();
        $bridge = new badgebridge($course);

        $this->assertSame(0, $bridge->issue((int) $user->id, ['firststep']));

        set_config('enablebadges', 0);
        $this->assertFalse(badgebridge::badges_enabled());
        $this->assertSame(0, $bridge->issue((int) $user->id, ['firststep']));
    }

    /**
     * Earning achievements keeps working when the bridge is not configured.
     */
    public function test_earning_badges_without_bridge(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1]);
        $learner = $generator->create_user();
        $generator->enrol_user($learner->id, $course->id, 'student');
        $page = $generator->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $cm = get_fast_modinfo($course, $learner->id)->get_cm($page->cmid);
        (new \completion_info(get_course($course->id)))->update_state($cm, COMPLETION_COMPLETE, $learner->id);

        $this->assertTrue($DB->record_exists('format_pathway_badge', ['userid' => $learner->id, 'badgekey' => 'firststep']));
    }

    /**
     * Earning a mapped achievement issues the active Moodle course badge, once.
     */
    public function test_issue_mapped_course_badge(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/badgeslib.php');
        $this->resetAfterTest();
        set_config('enablebadges', 1);
        set_config('badges_allowcoursebadges', 1);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1]);
        $learner = $generator->create_user();
        $generator->enrol_user($learner->id, $course->id, 'student');
        $badge = $generator->get_plugin_generator('core_badges')->create_badge([
            'courseid' => $course->id,
            'type' => BADGE_TYPE_COURSE,
            'status' => BADGE_STATUS_ACTIVE,
        ]);
        $bridge = new badgebridge(get_course($course->id));
        $bridge->set_map(['firststep' => $badge->id]);
        $this->assertSame(['firststep' => (int) $badge->id], $bridge->get_map());

        $page = $generator->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $cm = get_fast_modinfo($course, $learner->id)->get_cm($page->cmid);
        (new \completion_info(get_course($course->id)))->update_state($cm, COMPLETION_COMPLETE, $learner->id);
        // The generated test badge has no image, so Moodle reports that it could not bake one.
        $this->resetDebugging();

        $this->assertTrue($DB->record_exists('badge_issued', ['badgeid' => $badge->id, 'userid' => $learner->id]));
        $this->assertSame(0, $bridge->issue((int) $learner->id, ['firststep']));
        $this->assertSame(1, $DB->count_records('badge_issued', ['badgeid' => $badge->id, 'userid' => $learner->id]));
    }

    /**
     * A badge map row that points at another course's badge is never issued.
     */
    public function test_issue_ignores_badge_of_another_course(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/badgeslib.php');
        $this->resetAfterTest();
        set_config('enablebadges', 1);
        set_config('badges_allowcoursebadges', 1);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway']);
        $other = $generator->create_course();
        $learner = $generator->create_user();
        $badge = $generator->get_plugin_generator('core_badges')->create_badge([
            'courseid' => $other->id,
            'type' => BADGE_TYPE_COURSE,
            'status' => BADGE_STATUS_ACTIVE,
        ]);
        $DB->insert_record('format_pathway_badgemap', (object) [
            'courseid' => $course->id, 'badgekey' => 'firststep', 'badgeid' => $badge->id,
        ]);

        $this->assertSame(0, (new badgebridge(get_course($course->id)))->issue((int) $learner->id, ['firststep']));
        $this->assertFalse($DB->record_exists('badge_issued', ['badgeid' => $badge->id]));
    }

    /**
     * Linking badges takes the permission to award them.
     */
    public function test_can_map(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['format' => 'pathway']);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $bridge = new badgebridge($course);
        $this->assertTrue($bridge->can_map());

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/badges:awardbadge', CAP_PROHIBIT, $roleid, \context_course::instance($course->id)->id, true);
        $this->assertFalse($bridge->can_map());
    }
}
