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
 * Tests for the class-wide teacher dashboard data.
 *
 * @package    format_pathway
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_pathway\local\dashboard
 * @covers     \format_pathway\local\export
 */
final class dashboard_test extends \advanced_testcase {
    /**
     * Creates a course with three learners and two pages, and seeds weak spots.
     *
     * @return array course, learners (a, b, c), cm ids.
     */
    private function create_setup(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1]);
        $cmids = [];
        for ($i = 0; $i < 2; $i++) {
            $page = $generator->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
            $cmids[] = (int) $page->cmid;
        }
        $learners = [];
        foreach (['a' => 'Ann', 'b' => 'Bob', 'c' => 'Cy'] as $key => $first) {
            $learners[$key] = $generator->create_user(['firstname' => $first, 'lastname' => 'Learner']);
            $generator->enrol_user($learners[$key]->id, $course->id, 'student');
        }
        $course = get_course($course->id);
        $managera = new manager($course, (int) $learners['a']->id);
        $managerb = new manager($course, (int) $learners['b']->id);
        $managera->add_review($cmids[0], 'failed');
        $managera->add_review($cmids[1], 'manual');
        $managerb->add_review($cmids[0], 'lowgrade');
        $managera->award_xp($cmids[0], 10, 'completion');
        return [$course, $learners, $cmids];
    }

    /**
     * Hotspots are ranked by the number of struggling learners.
     */
    public function test_hotspots(): void {
        $this->resetAfterTest();
        [$course, , $cmids] = $this->create_setup();
        $hotspots = (new dashboard($course))->get_hotspots();

        $this->assertCount(2, $hotspots);
        $this->assertSame($cmids[0], $hotspots[0]['cmid']);
        $this->assertSame(2, $hotspots[0]['learners']);
        $this->assertSame(66, $hotspots[0]['share']);
        $this->assertSame(1, $hotspots[0]['failed']);
        $this->assertSame(1, $hotspots[0]['lowgrade']);
        $this->assertSame(2, $hotspots[0]['due']);
        $this->assertSame(1, $hotspots[1]['manual']);
    }

    /**
     * Learners needing attention come first, with a status for each.
     */
    public function test_learners_and_summary(): void {
        $this->resetAfterTest();
        [$course] = $this->create_setup();
        $all = (new dashboard($course))->get_all();

        $this->assertSame(['Ann Learner', 'Bob Learner', 'Cy Learner'], array_column($all['learners'], 'name'));
        $this->assertSame([2, 1, 0], array_column($all['learners'], 'weak'));
        $this->assertSame([false, true, true], array_column($all['learners'], 'isneverstarted'));
        $this->assertSame(10, $all['learners'][0]['xp']);

        $this->assertSame(
            ['learners' => 3, 'withweak' => 2, 'due' => 3, 'inactive' => 2, 'xpweek' => 10],
            $all['summary']
        );
    }

    /**
     * Everything can be narrowed to a group.
     */
    public function test_group_filter(): void {
        $this->resetAfterTest();
        [$course, $learners] = $this->create_setup();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $learners['b']->id]);

        $dashboard = new dashboard($course);
        $hotspots = $dashboard->get_hotspots((int) $group->id);
        $this->assertCount(1, $hotspots);
        $this->assertSame(1, $hotspots[0]['learners']);
        $this->assertCount(1, $dashboard->get_learners((int) $group->id));
        $this->assertSame(0, $dashboard->get_all((int) $group->id)['summary']['xpweek']);
    }

    /**
     * With separate groups a teacher only gets the groups they are in, on the page and in the downloads.
     */
    public function test_separate_groups(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learners] = $this->create_setup();
        $generator = $this->getDataGenerator();
        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $course->id]);
        $course = get_course($course->id);
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $loner = $generator->create_and_enrol($course, 'teacher');
        $editor = $generator->create_and_enrol($course, 'editingteacher');
        $own = (int) $generator->create_group(['courseid' => $course->id])->id;
        $other = (int) $generator->create_group(['courseid' => $course->id])->id;
        foreach ([[$own, $teacher], [$own, $learners['b']], [$other, $learners['a']]] as [$groupid, $user]) {
            $generator->create_group_member(['groupid' => $groupid, 'userid' => $user->id]);
        }
        $dashboard = new dashboard($course);
        $export = new export($course);

        $this->setUser($teacher);
        $this->assertSame([$own], array_keys($dashboard->get_group_options()));
        foreach ([0, $own, $other] as $requested) {
            $groupid = $dashboard->get_visible_group($requested);
            $this->assertSame($own, $groupid);
            $this->assertSame(['Bob Learner'], array_column($dashboard->get_learners($groupid), 'name'));
            $this->assertSame(['Bob Learner'], array_column($export->get_rows(export::LEARNERS, $groupid), 0));
        }

        $this->setUser($loner);
        $groupid = $dashboard->get_visible_group($own);
        $this->assertSame(dashboard::NO_GROUP, $groupid);
        $all = $dashboard->get_all($groupid);
        $this->assertSame([], $all['learners']);
        $this->assertSame([], $all['hotspots']);
        $this->assertSame(0, $all['summary']['xpweek']);
        $this->assertSame([], $export->get_rows(export::HOTSPOTS, $groupid));

        $this->setUser($editor);
        $this->assertSame(0, $dashboard->get_visible_group(0));
        $this->assertSame($other, $dashboard->get_visible_group($other));
        $this->assertCount(3, $dashboard->get_learners(0));
    }

    /**
     * Groups a teacher may not know about are not offered.
     */
    public function test_hidden_group(): void {
        global $DB;
        $this->resetAfterTest();
        [$course] = $this->create_setup();
        $generator = $this->getDataGenerator();
        $hidden = (int) $generator->create_group(['courseid' => $course->id, 'visibility' => GROUPS_VISIBILITY_NONE])->id;
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        $context = \context_course::instance($course->id);
        assign_capability('moodle/course:viewhiddengroups', CAP_PROHIBIT, $roleid, $context->id, true);
        $this->setUser($teacher);
        $this->assertSame([0], array_keys((new dashboard($course))->get_group_options()));
        $this->assertSame(0, (new dashboard($course))->get_visible_group($hidden));
    }
}
