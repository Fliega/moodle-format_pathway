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
 * @copyright  2026 Fliega {@link http://fliega.com}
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
     * Lets time pass, so that the next review of the learner is due.
     *
     * @param \stdClass $learner The learner.
     */
    private function make_due(\stdClass $learner): void {
        global $DB;
        $DB->set_field('format_pathway_review', 'nextreview', time() - 1, ['userid' => $learner->id]);
        $DB->execute(
            'UPDATE {format_pathway_xp} SET timecreated = timecreated - :day WHERE userid = :userid',
            ['day' => DAYSECS, 'userid' => $learner->id]
        );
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

        $this->make_due($learner);
        $result = $manager->record_review_result($cmids[0], false);
        $this->assertSame(1, $result['box']);
        $this->assertSame(0, $result['xp']);

        for ($i = 0; $i < engine::MAX_BOX - 1; $i++) {
            $this->make_due($learner);
            $manager->record_review_result($cmids[0], true);
        }
        $this->make_due($learner);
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
     * Stops in a subsection open one after the other and do not hold up the stops after it.
     */
    public function test_path_locking_with_subsection(): void {
        global $DB;
        $this->resetAfterTest();
        \core\plugininfo\mod::enable_plugin('subsection', 1);
        [$course, $learner, $cmids] = $this->create_course(1);
        course_get_format($course)->update_course_format_options(['lockpath' => 1]);
        $generator = $this->getDataGenerator();
        $subsection = $generator->create_module('subsection', ['course' => $course->id]);
        $inner = $DB->get_field('course_sections', 'section', ['component' => 'mod_subsection', 'itemid' => $subsection->id]);
        foreach ([$inner, $inner, 0, 0] as $sectionnum) {
            $generator->create_module('page', [
                'course' => $course->id, 'section' => $sectionnum, 'completion' => COMPLETION_TRACKING_MANUAL,
            ]);
        }
        $manager = new manager(get_course($course->id), (int) $learner->id);
        $states = fn() => array_column($manager->get_path()['units'][0]['nodes'], 'state');
        $this->assertSame(['current', 'locked', 'locked', 'locked', 'locked'], $states());
        $this->complete($course, $learner, $cmids[0]);
        $this->assertSame(['done', 'current', 'locked', 'todo', 'locked'], $states());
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
        $actions = \core_courseformat\formatactions::cm($course);
        if (method_exists($actions, 'delete')) {
            $actions->delete($cmids[0]);
        } else {
            // Moodle 5.1 and earlier.
            course_delete_module($cmids[0]);
        }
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
            $this->make_due($learner);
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

    /**
     * A review counts once per due date, and starting over with a fresh mark earns nothing extra.
     */
    public function test_review_xp_cannot_be_repeated(): void {
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->create_course(1);
        $manager = new manager($course, (int) $learner->id);
        $manager->set_review_flag($cmids[0], true);
        $this->assertSame(engine::XP_REVIEW, $manager->record_review_result($cmids[0], true)['xp']);
        try {
            $manager->record_review_result($cmids[0], true);
            $this->fail('The review was counted twice.');
        } catch (\moodle_exception $e) {
            $this->assertSame('reviewnotdue', $e->errorcode);
        }

        $manager->set_review_flag($cmids[0], false);
        $manager->set_review_flag($cmids[0], true);
        $this->assertSame(0, $manager->record_review_result($cmids[0], true)['xp']);
        $this->assertSame(engine::XP_REVIEW, $manager->get_summary()['xp']);

        $this->make_due($learner);
        $this->assertSame(engine::XP_REVIEW, $manager->record_review_result($cmids[0], true)['xp']);
    }

    /**
     * Ways to hide a grade: table, value of its hidden field relative to now, and whether the learner can see the grade.
     *
     * @return array
     */
    public static function hidden_grade_provider(): array {
        return [
            'visible' => ['grade_grades', 0, true],
            'hidden grade' => ['grade_grades', 1, false],
            'grade hidden until tomorrow' => ['grade_grades', DAYSECS, false],
            'grade hidden until yesterday' => ['grade_grades', -DAYSECS, true],
            'hidden item' => ['grade_items', 1, false],
            'item hidden until tomorrow' => ['grade_items', DAYSECS, false],
        ];
    }

    /**
     * XP and weak spots do not give away a grade the learner cannot see yet.
     *
     * @dataProvider hidden_grade_provider
     * @param string $table Table with the hidden field.
     * @param int $hidden 0, 1 or an offset in seconds from now.
     * @param bool $visible Whether the learner can see the grade.
     */
    public function test_hidden_grades(string $table, int $hidden, bool $visible): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1]);
        course_get_format($course)->update_course_format_options(['reviewthreshold' => 90]);
        $learner = $generator->create_and_enrol($course, 'student');
        $assign = $generator->create_module('assign', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $item = \grade_item::fetch(['courseid' => $course->id, 'itemmodule' => 'assign', 'iteminstance' => $assign->id]);
        $item->update_final_grade($learner->id, 75);
        $value = abs($hidden) > 1 ? time() + $hidden : $hidden;
        $DB->set_field($table, 'hidden', $value, $table === 'grade_items' ? ['id' => $item->id] : ['itemid' => $item->id]);

        $this->complete(get_course($course->id), $learner, (int) $assign->cmid);
        $reasons = $DB->get_fieldset_select('format_pathway_review', 'reason', 'userid = ?', [$learner->id]);
        $this->assertSame($visible ? ['lowgrade'] : [], $reasons);
        $this->assertEquals(
            engine::xp_for_completion($visible ? 75.0 : null),
            $DB->get_field('format_pathway_xp', 'xp', ['userid' => $learner->id])
        );
    }

    /**
     * A target date in the far future is refused, and one stored earlier does not slow the page down.
     */
    public function test_plan_date_limit(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner] = $this->create_course(1);
        $manager = new manager($course, (int) $learner->id);
        $manager->save_plan(time() + 100 * DAYSECS, 30);
        try {
            $manager->save_plan(time() + 20 * YEARSECS, 30);
            $this->fail('The date was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('plantoofar', $e->errorcode);
        }
        $this->assertSame(101, $manager->get_plan_view($manager->get_path(), [])['daysleft']);

        $DB->set_field('format_pathway_plan', 'targetdate', time() + 200000 * DAYSECS, ['userid' => $learner->id]);
        $view = $manager->get_plan_view($manager->get_path(), []);
        $this->assertCount(7, $view['days']);
        $this->assertSame($view['daysleft'] - 7, $view['moredays']);
    }

    /**
     * People who left the course are not on the leaderboard and do not see it.
     */
    public function test_leaderboard_needs_active_enrolment(): void {
        $this->resetAfterTest();
        [$course, $learner] = $this->create_course(1);
        $generator = $this->getDataGenerator();
        $gone = $generator->create_and_enrol($course, 'student');
        $visitor = $generator->create_user();
        foreach ([$learner, $gone, $visitor, guest_user()] as $user) {
            (new manager($course, (int) $user->id))->set_board(true, 'User ' . $user->id);
        }
        $generator->enrol_user($gone->id, $course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);

        $board = (new manager($course, (int) $learner->id))->get_leaderboard();
        $this->assertSame(['User ' . $learner->id], array_column($board['alltime'], 'name'));
        foreach ([$gone, $visitor, guest_user()] as $user) {
            $board = (new manager($course, (int) $user->id))->get_leaderboard();
            $this->assertFalse($board['joined']);
            $this->assertSame([], $board['alltime']);
        }
    }

    /**
     * With separate groups the leaderboard stays inside the group.
     */
    public function test_leaderboard_separate_groups(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner] = $this->create_course(1);
        $generator = $this->getDataGenerator();
        $mate = $generator->create_and_enrol($course, 'student');
        $other = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        foreach ([$learner, $mate] as $user) {
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        }
        foreach ([$learner, $mate, $other] as $user) {
            (new manager($course, (int) $user->id))->set_board(true, 'User ' . $user->id);
        }
        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $course->id]);
        $course = get_course($course->id);

        $this->setUser($learner);
        $names = array_column((new manager($course, (int) $learner->id))->get_leaderboard()['alltime'], 'name');
        $this->assertEqualsCanonicalizing(['User ' . $learner->id, 'User ' . $mate->id], $names);
        $this->setUser($other);
        $names = array_column((new manager($course, (int) $other->id))->get_leaderboard()['alltime'], 'name');
        $this->assertSame(['User ' . $other->id], $names);
    }

    /**
     * Reading the trail and the XP of another person, as happens when a teacher grades, needs no own query per activity.
     */
    public function test_queries_do_not_grow_with_the_course(): void {
        global $DB;
        $this->resetAfterTest();
        $reads = [];
        foreach ([2, 12] as $pages) {
            [$course, $learner, $cmids] = $this->create_course($pages);
            foreach ($cmids as $cmid) {
                $this->complete($course, $learner, $cmid);
            }
            $this->setAdminUser();
            $manager = new manager($course, (int) $learner->id);
            $manager->get_path();

            $manager = new manager($course, (int) $learner->id);
            $before = $DB->perf_get_reads();
            $path = $manager->get_path();
            $summary = $manager->get_summary();
            $reads[] = $DB->perf_get_reads() - $before;
            $this->assertSame($pages, $path['done']);
            $this->assertSame(10 * $pages, $summary['xp']);
        }
        // Core checks the access flags of another person once per activity; nothing may come on top of that.
        $this->assertLessThanOrEqual(10, $reads[1] - $reads[0]);
    }

    /**
     * Activities in a subsection are stops of the unit that holds it, in course order.
     */
    public function test_path_includes_subsections(): void {
        global $DB;
        $this->resetAfterTest();
        \core\plugininfo\mod::enable_plugin('subsection', 1);
        [$course, $learner, $cmids] = $this->create_course(1);
        $generator = $this->getDataGenerator();
        $subsection = $generator->create_module('subsection', ['course' => $course->id, 'section' => 1, 'name' => 'Practice']);
        $inner = $DB->get_record('course_sections', ['component' => 'mod_subsection', 'itemid' => $subsection->id]);
        $base = ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL];
        $first = $generator->create_module('page', $base + ['section' => $inner->section, 'name' => 'Inner 1']);
        $second = $generator->create_module('page', $base + ['section' => $inner->section, 'name' => 'Inner 2']);
        $last = $generator->create_module('page', $base + ['section' => 1, 'name' => 'After']);

        $path = (new manager($course, (int) $learner->id))->get_path();
        $this->assertCount(2, $path['units']);
        $this->assertSame(4, $path['total']);
        $this->assertSame(
            [(int) $first->cmid, (int) $second->cmid, (int) $last->cmid],
            array_column($path['units'][1]['nodes'], 'cmid')
        );
        $this->assertSame([(int) $inner->section, 0, 0], array_column($path['units'][1]['nodes'], 'anchor'));

        // A hidden subsection hides its content.
        $DB->set_field('course_modules', 'visible', 0, ['id' => $subsection->cmid]);
        $DB->set_field('course_sections', 'visible', 0, ['id' => $inner->id]);
        rebuild_course_cache($course->id, true);
        $this->assertSame(2, (new manager($course, (int) $learner->id))->get_path()['total']);
        $this->assertNotEmpty($cmids);
    }

    /**
     * Only activities that cannot be marked as done elsewhere get the button on the path.
     */
    public function test_toggle_for_activities_without_page(): void {
        $this->resetAfterTest();
        [$course, $learner] = $this->create_course(1);
        $base = ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL];
        $label = $this->getDataGenerator()->create_module('label', $base + ['name' => 'A & B', 'intro' => 'A & B']);
        $manager = new manager($course, (int) $learner->id);

        $nodes = $manager->get_path()['units'][0]['nodes'];
        $this->assertNull($nodes[0]['togglebutton']);
        $this->assertSame((int) $label->cmid, $nodes[1]['togglebutton']['cmid']);
        $this->assertFalse($nodes[1]['togglebutton']['overallcomplete']);

        $this->complete($course, $learner, (int) $label->cmid);
        $this->assertTrue($manager->get_path()['units'][0]['nodes'][1]['togglebutton']['overallcomplete']);

        // Teachers are not tracked, and a locked stop cannot be completed yet.
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->assertNull((new manager($course, (int) $teacher->id))->get_path()['units'][0]['nodes'][1]['togglebutton']);
        course_get_format($course)->update_course_format_options(['lockpath' => 1]);
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->assertNull((new manager($course, (int) $other->id))->get_path()['units'][0]['nodes'][1]['togglebutton']);
    }

    /**
     * A grade that arrives after the completion decides about the weak spots, unless it is hidden. XP stays as awarded.
     */
    public function test_grade_after_completion(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        [$course, $learner] = $this->create_course(0);
        $assign = $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id, 'grade' => 100, 'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $manager = new manager($course, (int) $learner->id);
        $grade = static fn(int $value) => grade_update('mod/assign', $course->id, 'mod', 'assign', $assign->id, 0, [
            'userid' => $learner->id, 'rawgrade' => $value,
        ]);

        $grade(20);
        $this->assertSame([], $manager->get_review_items(), 'Not completed yet');
        $this->complete($course, $learner, (int) $assign->cmid);
        $grade(90);
        $this->assertSame([], $manager->get_review_items());
        $grade(30);
        $this->assertSame([(int) $assign->cmid], array_column($manager->get_review_items(), 'cmid'));
        $this->assertSame(10, $manager->get_summary()['xp']);
        $grade(95);
        $this->assertSame([], $manager->get_review_items());

        \grade_item::fetch(['courseid' => $course->id, 'itemmodule' => 'assign'])->set_hidden(1);
        $grade(10);
        $this->assertSame([], $manager->get_review_items(), 'A hidden grade must not show in the weak spots');

        // What learners marked themselves stays.
        \grade_item::fetch(['courseid' => $course->id, 'itemmodule' => 'assign'])->set_hidden(0);
        $manager->remove_review((int) $assign->cmid);
        $manager->add_review((int) $assign->cmid);
        $grade(99);
        $this->assertCount(1, $manager->get_review_items());
    }

    /**
     * Nicknames may contain a "less than" sign.
     */
    public function test_nickname_with_sign(): void {
        $this->resetAfterTest();
        [$course, $learner] = $this->create_course(1);
        $this->setUser($learner);
        $_POST['sesskey'] = sesskey();
        $result = \core_external\external_api::call_external_function('format_pathway_set_leaderboard', [
            'courseid' => $course->id, 'joined' => true, 'nickname' => ' n<30 & co ',
        ]);
        $this->assertFalse($result['error']);
        $this->assertSame('n<30 & co', (new manager($course, (int) $learner->id))->get_leaderboard()['nickname']);
    }

    /**
     * The course editor of Moodle only works in formats that support it.
     */
    public function test_supports_course_editor(): void {
        $this->resetAfterTest();
        [$course] = $this->create_course(0);
        $this->assertTrue(course_get_format($course)->supports_ajax()->capable);
        $this->assertTrue(course_get_format($course)->supports_components());
    }

    /**
     * A group that is only for messages shows nobody to each other on the leaderboard.
     */
    public function test_leaderboard_messaging_group(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner] = $this->create_course(1);
        $generator = $this->getDataGenerator();
        $mate = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id, 'participation' => 0]);
        foreach ([$learner, $mate] as $user) {
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
            (new manager($course, (int) $user->id))->set_board(true, 'User ' . $user->id);
        }
        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $course->id]);
        $course = get_course($course->id);

        $this->setUser($learner);
        $names = array_column((new manager($course, (int) $learner->id))->get_leaderboard()['alltime'], 'name');
        $this->assertSame(['User ' . $learner->id], $names);
    }

    /**
     * Two requests at the same moment both find nothing stored yet. The database lets one of them in, and nobody sees an error.
     */
    public function test_saved_twice_at_once(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->create_course(1);
        $manager = new manager($course, (int) $learner->id);
        $calls = [
            static fn() => $manager->add_review($cmids[0], 'manual'),
            static fn() => $manager->save_plan(time() + WEEKSECS, 45),
            static fn() => $manager->set_board(true, 'Ace'),
        ];
        array_walk($calls, static fn(\Closure $call) => $call());

        // A database that has not seen the first request yet when the second one looks.
        $real = $DB;
        $DB = new class ($real) {
            /**
             * Constructor.
             *
             * @param \moodle_database $real The database.
             */
            public function __construct(
                /** @var \moodle_database The database. */
                private \moodle_database $real
            ) {
            }

            /**
             * Passes everything on, except for the first look at the tables of the plugin.
             *
             * @param string $name Method.
             * @param array $args Arguments.
             * @return mixed
             */
            public function __call(string $name, array $args): mixed {
                $islook = in_array($name, ['record_exists', 'get_record'], true) && str_starts_with($args[0], 'format_pathway_');
                return $islook ? false : $this->real->$name(...$args);
            }
        };
        try {
            array_walk($calls, static fn(\Closure $call) => $call());
        } finally {
            $DB = $real;
        }
        foreach (['review', 'plan', 'board'] as $table) {
            $this->assertSame(1, $DB->count_records("format_pathway_$table", ['userid' => $learner->id]), $table);
        }
        $this->assertSame('Ace', $manager->get_leaderboard()['nickname']);
    }
}
