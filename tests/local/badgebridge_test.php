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
}
