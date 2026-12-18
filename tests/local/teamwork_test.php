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
 * Tests for team challenges.
 *
 * @package    format_pathway
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_pathway\local\teamwork
 */
final class teamwork_test extends \advanced_testcase {
    /**
     * Creates a course with a learner in each of two groups.
     *
     * @return array course, learners (a, b, c), groups (one, two), cm id.
     */
    private function create_setup(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1]);
        $page = $generator->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $learners = [];
        foreach (['a', 'b', 'c'] as $key) {
            $learners[$key] = $generator->create_user();
            $generator->enrol_user($learners[$key]->id, $course->id, 'student');
        }
        $one = $generator->create_group(['courseid' => $course->id, 'name' => 'Otters']);
        $two = $generator->create_group(['courseid' => $course->id, 'name' => 'Foxes']);
        $generator->create_group_member(['groupid' => $one->id, 'userid' => $learners['a']->id]);
        $generator->create_group_member(['groupid' => $one->id, 'userid' => $learners['b']->id]);
        $generator->create_group_member(['groupid' => $two->id, 'userid' => $learners['c']->id]);
        return [get_course($course->id), $learners, [$one, $two], (int) $page->cmid];
    }

    /**
     * Challenges are validated, listed and deleted.
     */
    public function test_create_and_delete(): void {
        $this->resetAfterTest();
        [$course] = $this->create_setup();
        $teamwork = new teamwork($course);
        $now = time();

        $id = $teamwork->create_challenge('  Sprint  ', $now - HOURSECS, $now + DAYSECS, 100);
        $list = $teamwork->get_challenge_list();
        $this->assertCount(1, $list);
        $this->assertSame('Sprint', $list[0]['name']);
        $this->assertTrue($list[0]['isactive']);

        $teamwork->delete_challenge($id);
        $this->assertCount(0, $teamwork->get_challenge_list());
    }

    /**
     * Invalid challenges are rejected.
     *
     * @dataProvider invalid_provider
     * @param string $name Name.
     * @param int $start Start offset in seconds from now.
     * @param int $end End offset in seconds from now.
     * @param int $goal Goal.
     */
    public function test_invalid_challenge(string $name, int $start, int $end, int $goal): void {
        $this->resetAfterTest();
        [$course] = $this->create_setup();
        $this->expectException(\moodle_exception::class);
        (new teamwork($course))->create_challenge($name, time() + $start, time() + $end, $goal);
    }

    /**
     * Data for test_invalid_challenge.
     *
     * @return array
     */
    public static function invalid_provider(): array {
        return [
            'no name' => ['  ', 0, DAYSECS, 100],
            'ends before it starts' => ['Sprint', DAYSECS, 0, 100],
            'no goal' => ['Sprint', 0, DAYSECS, 0],
        ];
    }

    /**
     * Only a running challenge is active.
     */
    public function test_active_challenge(): void {
        $this->resetAfterTest();
        [$course] = $this->create_setup();
        $teamwork = new teamwork($course);
        $now = time();
        $teamwork->create_challenge('Past', $now - 3 * DAYSECS, $now - DAYSECS, 100);
        $teamwork->create_challenge('Future', $now + DAYSECS, $now + 2 * DAYSECS, 100);
        $this->assertNull($teamwork->get_active_challenge());

        $teamwork->create_challenge('Now', $now - DAYSECS, $now + DAYSECS, 100);
        $this->assertSame('Now', $teamwork->get_active_challenge()->name);
        $this->assertSame('Now', $teamwork->get_active_view(0)['name']);
    }

    /**
     * Class progress and team standings only count XP inside the window.
     */
    public function test_progress(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learners, , $cmid] = $this->create_setup();
        $now = time();
        (new manager($course, (int) $learners['a']->id))->award_xp($cmid, 30, 'completion');
        (new manager($course, (int) $learners['b']->id))->award_xp($cmid, 10, 'completion');
        (new manager($course, (int) $learners['c']->id))->award_xp($cmid, 15, 'completion');
        $DB->insert_record('format_pathway_xp', (object) [
            'courseid' => $course->id, 'userid' => $learners['c']->id, 'cmid' => $cmid,
            'xp' => 500, 'reason' => 'review', 'timecreated' => $now - 10 * DAYSECS,
        ]);

        $teamwork = new teamwork($course);
        $teamwork->create_challenge('Sprint', $now - DAYSECS, $now + DAYSECS, 110);
        $progress = $teamwork->get_active_view((int) $learners['a']->id);

        $this->assertSame(55, $progress['totalxp']);
        $this->assertSame(50, $progress['goalpct']);
        $this->assertFalse($progress['goalreached']);
        $this->assertSame(['Otters', 'Foxes'], array_column($progress['teams'], 'name'));
        $this->assertSame([40, 15], array_column($progress['teams'], 'xp'));
        $this->assertSame([1, 2], array_column($progress['teams'], 'rank'));
        $this->assertSame([true, false], array_column($progress['teams'], 'ismine'));
        $this->assertSame([2, 1], array_column($progress['teams'], 'members'));

        $teamwork->create_challenge('Small', $now - DAYSECS, $now + HOURSECS, 50);
        $this->assertTrue($teamwork->get_active_view((int) $learners['c']->id)['goalreached']);
    }
}
