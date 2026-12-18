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
 * Tests for the database-backed manager and the completion observer.
 *
 * @package    format_pathway
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_pathway\local\manager
 * @covers     \format_pathway\observer
 */
final class manager_test extends \advanced_testcase {
    /**
     * Creates a pathway course with manually completable pages and an enrolled learner.
     *
     * @param int $pages Number of pages.
     * @return array course, learner, page cm ids.
     */
    private function create_course(int $pages = 3): array {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1]);
        $learner = $generator->create_user();
        $generator->enrol_user($learner->id, $course->id, 'student');
        $cmids = [];
        for ($i = 0; $i < $pages; $i++) {
            $page = $generator->create_module('page', [
                'course' => $course->id,
                'completion' => COMPLETION_TRACKING_MANUAL,
            ]);
            $cmids[] = (int) $page->cmid;
        }
        return [get_course($course->id), $learner, $cmids];
    }

    /**
     * Marks an activity complete through the real completion API.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $learner The learner.
     * @param int $cmid Course module id.
     */
    private function complete(\stdClass $course, \stdClass $learner, int $cmid): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $cm = get_fast_modinfo($course, $learner->id)->get_cm($cmid);
        (new \completion_info($course))->update_state($cm, COMPLETION_COMPLETE, $learner->id);
    }

    /**
     * Completing an activity awards XP exactly once, via the observer.
     */
    public function test_completion_awards_xp_once(): void {
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->create_course();
        $manager = new manager($course, (int) $learner->id);

        $this->complete($course, $learner, $cmids[0]);
        $this->assertSame(10, $manager->get_summary()['xp']);

        $this->assertSame(0, $manager->handle_completion($cmids[0]));
        $this->assertSame(10, $manager->get_summary()['xp']);
    }

    /**
     * Courses in other formats are ignored by the observer.
     */
    public function test_observer_ignores_other_formats(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'topics', 'enablecompletion' => 1]);
        $learner = $generator->create_user();
        $generator->enrol_user($learner->id, $course->id);
        $page = $generator->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);

        $this->complete(get_course($course->id), $learner, (int) $page->cmid);
        $this->assertSame(0, $DB->count_records('format_pathway_xp'));
    }

    /**
     * Weak spots follow a Leitner schedule and graduate after the last box.
     */
    public function test_review_lifecycle(): void {
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->create_course(1);
        $manager = new manager($course, (int) $learner->id);

        $manager->add_review($cmids[0], 'manual');
        $manager->add_review($cmids[0], 'manual');
        $items = $manager->get_review_items();
        $this->assertCount(1, $items);
        $this->assertTrue($items[0]['isdue']);

        $result = $manager->record_review_result($cmids[0], true);
        $this->assertSame(2, $result['box']);
        $this->assertSame(engine::XP_REVIEW, $result['xp']);
        $this->assertFalse($manager->get_review_items()[0]['isdue']);

        $result = $manager->record_review_result($cmids[0], false);
        $this->assertSame(1, $result['box']);
        $this->assertSame(0, $result['xp']);

        for ($i = 0; $i < engine::MAX_BOX - 1; $i++) {
            $manager->record_review_result($cmids[0], true);
        }
        $result = $manager->record_review_result($cmids[0], true);
        $this->assertTrue($result['mastered']);
        $this->assertCount(0, $manager->get_review_items());
    }

    /**
     * Reviewing something that is not queued is an error.
     */
    public function test_review_unknown_item(): void {
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->create_course(1);
        $this->expectException(\moodle_exception::class);
        (new manager($course, (int) $learner->id))->record_review_result($cmids[0], true);
    }

    /**
     * A locked path reveals one node at a time.
     */
    public function test_path_locking(): void {
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->create_course();
        course_get_format($course)->update_course_format_options(['lockpath' => 1]);
        $manager = new manager(get_course($course->id), (int) $learner->id);

        $states = fn() => array_column($manager->get_path()['units'][0]['nodes'], 'state');
        $this->assertSame(['current', 'locked', 'locked'], $states());

        $this->complete($course, $learner, $cmids[0]);
        $this->assertSame(['done', 'current', 'locked'], $states());
        $this->assertSame(1, $manager->get_path()['done']);
    }

    /**
     * Without locking every unfinished node is available.
     */
    public function test_path_without_locking(): void {
        $this->resetAfterTest();
        [$course, $learner] = $this->create_course();
        $path = (new manager($course, (int) $learner->id))->get_path();
        $this->assertSame(['current', 'todo', 'todo'], array_column($path['units'][0]['nodes'], 'state'));
        $this->assertNotNull($path['next']);
    }

    /**
     * A queued weak spot shows on the trail and clears once it graduates.
     */
    public function test_weak_node_on_path(): void {
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->create_course(1);
        $manager = new manager($course, (int) $learner->id);
        $this->complete($course, $learner, $cmids[0]);
        $manager->add_review($cmids[0]);
        $this->assertSame('weak', $manager->get_path()['units'][0]['nodes'][0]['state']);
        $manager->remove_review($cmids[0]);
        $this->assertSame('done', $manager->get_path()['units'][0]['nodes'][0]['state']);
    }

    /**
     * Study plans round-trip and spread the remaining work over the days left.
     */
    public function test_plan(): void {
        $this->resetAfterTest();
        [$course, $learner] = $this->create_course();
        $manager = new manager($course, (int) $learner->id);
        $this->assertNull($manager->get_plan_view($manager->get_path(), []));

        $manager->save_plan(time() + 4 * DAYSECS, 50);
        $view = $manager->get_plan_view($manager->get_path(), []);
        $this->assertSame(50, $view['dailygoal']);
        $this->assertSame(5, $view['daysleft']);
        $this->assertFalse($view['overdue']);
        $this->assertSame(1, $view['today']['lessons']);
        $this->assertSame(50, $manager->get_summary(50)['goal']);

        $manager->save_plan(time() - 3 * DAYSECS, 30);
        $this->assertTrue($manager->get_plan_view($manager->get_path(), [])['overdue']);

        $manager->save_plan(0, 30);
        $this->assertNull($manager->get_plan_view($manager->get_path(), []));
    }

    /**
     * Streaks count consecutive days of XP in the learner's timezone.
     */
    public function test_summary_streak_and_goal(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->create_course(2);
        $manager = new manager($course, (int) $learner->id);
        $DB->insert_record('format_pathway_xp', (object) [
            'courseid' => $course->id,
            'userid' => $learner->id,
            'cmid' => $cmids[0],
            'xp' => 10,
            'reason' => 'completion',
            'timecreated' => time() - DAYSECS,
        ]);
        $manager->award_xp($cmids[1], 30, 'completion');

        $summary = $manager->get_summary(30);
        $this->assertSame(40, $summary['xp']);
        $this->assertSame(2, $summary['streak']);
        $this->assertTrue($summary['donetoday']);
        $this->assertTrue($summary['goalreached']);
        $this->assertSame(100, $summary['goalpct']);
    }

    /**
     * Deleting an activity removes it from weak spots.
     */
    public function test_module_deleted_cleans_reviews(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->create_course(1);
        (new manager($course, (int) $learner->id))->add_review($cmids[0]);
        course_delete_module($cmids[0], false);
        $this->assertSame(0, $DB->count_records('format_pathway_review'));
    }

    /**
     * Learners can flag any activity and unflag it again.
     */
    public function test_review_flag(): void {
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->create_course(2);
        $manager = new manager($course, (int) $learner->id);

        $manager->set_review_flag($cmids[1], true);
        $nodes = $manager->get_path()['units'][0]['nodes'];
        $this->assertFalse($nodes[0]['isflagged']);
        $this->assertTrue($nodes[1]['isflagged']);
        $this->assertTrue($nodes[1]['canflag']);
        $this->assertCount(1, $manager->get_review_items());

        $manager->set_review_flag($cmids[1], false);
        $this->assertCount(0, $manager->get_review_items());
    }

    /**
     * A manual flag survives completing the activity; low-grade flags are cleared.
     */
    public function test_manual_flag_survives_completion(): void {
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->create_course(1);
        $manager = new manager($course, (int) $learner->id);
        $manager->set_review_flag($cmids[0], true);
        $this->complete($course, $learner, $cmids[0]);
        $this->assertCount(1, $manager->get_review_items());
        $this->assertSame('weak', $manager->get_path()['units'][0]['nodes'][0]['state']);
    }

    /**
     * Badges are awarded once, as the learner progresses.
     */
    public function test_badges(): void {
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->create_course(2);
        $manager = new manager($course, (int) $learner->id);
        $earned = static fn(array $badges): array => array_column(
            array_filter($badges['items'], static fn(array $badge): bool => $badge['earned']),
            'key'
        );

        $this->assertSame(0, $manager->get_badges()['earned']);
        $this->assertSame(8, $manager->get_badges()['total']);

        $this->complete($course, $learner, $cmids[0]);
        $this->assertSame(['firststep'], $earned($manager->get_badges()));
        $this->assertSame([], $manager->check_achievements());

        $this->complete($course, $learner, $cmids[1]);
        $this->assertEqualsCanonicalizing(
            ['firststep', 'unitclear', 'courseclear'],
            $earned($manager->get_badges())
        );
    }

    /**
     * Mastering a weak spot earns the Sharp memory badge.
     */
    public function test_mastering_earns_badge(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->create_course(1);
        $manager = new manager($course, (int) $learner->id);
        $manager->add_review($cmids[0]);
        for ($i = 0; $i < engine::MAX_BOX; $i++) {
            $manager->record_review_result($cmids[0], true);
        }
        $this->assertTrue($DB->record_exists('format_pathway_badge', ['userid' => $learner->id, 'badgekey' => 'sharpmemory']));
    }

    /**
     * The leaderboard is opt-in, ranks by period and hides everyone who did not join.
     */
    public function test_leaderboard(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learnera, $cmids] = $this->create_course(1);
        $learnerb = $this->getDataGenerator()->create_user(['firstname' => 'Bea', 'lastname' => 'Brown']);
        $learnerc = $this->getDataGenerator()->create_user();
        foreach ([$learnerb, $learnerc] as $user) {
            $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        }
        $managera = new manager($course, (int) $learnera->id);
        $managerb = new manager($course, (int) $learnerb->id);
        $managerc = new manager($course, (int) $learnerc->id);

        $managera->award_xp($cmids[0], 30, 'completion');
        $managerb->award_xp($cmids[0], 10, 'completion');
        $managerc->award_xp($cmids[0], 999, 'completion');
        $DB->insert_record('format_pathway_xp', (object) [
            'courseid' => $course->id, 'userid' => $learnerb->id, 'cmid' => $cmids[0],
            'xp' => 100, 'reason' => 'review', 'timecreated' => time() - 10 * DAYSECS,
        ]);

        $this->assertSame([], $managera->get_leaderboard()['weekly']);
        $this->assertFalse($managera->get_leaderboard()['joined']);

        $managera->set_board(true, '  Ace  ');
        $managerb->set_board(true);

        $board = $managera->get_leaderboard();
        $this->assertTrue($board['joined']);
        $this->assertSame('Ace', $board['nickname']);
        $this->assertSame(['Ace', fullname($learnerb)], array_column($board['weekly'], 'name'));
        $this->assertSame([1, 2], array_column($board['weekly'], 'rank'));
        $this->assertSame([110, 30], array_column($board['alltime'], 'xp'));
        $this->assertSame(fullname($learnerb), $board['alltime'][0]['name']);
        $this->assertTrue($board['weekly'][0]['isme']);

        $managerb->set_board(false);
        $this->assertCount(1, $managera->get_leaderboard()['alltime']);
        $this->assertFalse($managerc->get_leaderboard()['joined']);
    }

    /**
     * Teachers can switch the leaderboard off.
     */
    public function test_leaderboard_disabled(): void {
        $this->resetAfterTest();
        [$course, $learner] = $this->create_course(1);
        course_get_format($course)->update_course_format_options(['leaderboard' => 0]);
        $manager = new manager(get_course($course->id), (int) $learner->id);
        $this->assertFalse($manager->get_leaderboard()['enabled']);
        $this->expectException(\moodle_exception::class);
        $manager->set_board(true, 'Nope');
    }
}
