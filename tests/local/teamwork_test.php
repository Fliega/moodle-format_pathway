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
 * @copyright  2026 Fliega {@link http://fliega.com}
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
     * Multipliers outside the allowed list are rejected.
     */
    public function test_invalid_multiplier(): void {
        $this->resetAfterTest();
        [$course] = $this->create_setup();
        $this->expectException(\moodle_exception::class);
        (new teamwork($course))->create_challenge('Sprint', time(), time() + DAYSECS, 100, 1000);
    }

    /**
     * Bonus XP is rounded and only added above 1x.
     *
     * @dataProvider bonus_provider
     * @param int $xp Base XP.
     * @param int $multiplier Multiplier in percent.
     * @param int $expected Expected bonus.
     */
    public function test_bonus_for(int $xp, int $multiplier, int $expected): void {
        $this->assertSame($expected, teamwork::bonus_for($xp, $multiplier));
    }

    /**
     * Data for test_bonus_for.
     *
     * @return array
     */
    public static function bonus_provider(): array {
        return [
            'no boost' => [15, 100, 0],
            'double' => [15, 200, 15],
            'one and a half rounds up' => [5, 150, 3],
            'triple' => [25, 300, 50],
            'no xp' => [0, 300, 0],
        ];
    }

    /**
     * The highest multiplier of the running challenges applies, only inside their windows.
     */
    public function test_active_multiplier(): void {
        $this->resetAfterTest();
        [$course] = $this->create_setup();
        $teamwork = new teamwork($course);
        $now = time();
        $this->assertSame(100, $teamwork->get_active_multiplier());

        $teamwork->create_challenge('Past', $now - 3 * DAYSECS, $now - DAYSECS, 100, 300);
        $teamwork->create_challenge('Plain', $now - DAYSECS, $now + DAYSECS, 100);
        $this->assertSame(100, $teamwork->get_active_multiplier());

        $teamwork->create_challenge('Boost', $now - DAYSECS, $now + DAYSECS, 100, 150);
        $teamwork->create_challenge('Big boost', $now - HOURSECS, $now + HOURSECS, 100, 200);
        $this->assertSame(200, $teamwork->get_active_multiplier());
        $this->assertSame(150, $teamwork->get_active_multiplier($now + 2 * HOURSECS));
        $this->assertSame(300, $teamwork->get_active_multiplier($now - 2 * DAYSECS));

        $list = $teamwork->get_challenge_list();
        $byname = array_combine(array_column($list, 'name'), $list);
        $this->assertTrue($byname['Big boost']['hasboost']);
        $this->assertSame('2x', $byname['Big boost']['boost']);
        $this->assertSame('1.5x', $byname['Boost']['boost']);
        $this->assertFalse($byname['Plain']['hasboost']);
    }

    /**
     * XP earned during a boosted challenge carries the bonus, which counts towards the goal
     * but not towards the Perfectionist achievement.
     */
    public function test_boosted_xp(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learners, , $cmid] = $this->create_setup();
        $teamwork = new teamwork($course);
        $now = time();
        $teamwork->create_challenge('Double week', $now - DAYSECS, $now + DAYSECS, 100, 200);

        $manager = new manager($course, (int) $learners['a']->id);
        $this->assertSame(30, $manager->award_xp($cmid, 15, 'completion'));
        $this->assertSame(10, $manager->award_xp(0, 5, 'review'));
        $this->assertSame(0, $manager->award_xp($cmid, 0, 'mastered'));

        $key = ['courseid' => $course->id, 'userid' => $learners['a']->id];
        $completion = $DB->get_record('format_pathway_xp', $key + ['reason' => 'completion'], '*', MUST_EXIST);
        $this->assertEquals(30, $completion->xp);
        $this->assertEquals(15, $completion->bonusxp);
        $mastered = $DB->get_record('format_pathway_xp', $key + ['reason' => 'mastered'], '*', MUST_EXIST);
        $this->assertEquals(0, $mastered->bonusxp);

        $progress = $teamwork->get_active_view((int) $learners['a']->id);
        $this->assertSame(40, $progress['totalxp']);
        $this->assertTrue($progress['hasboost']);

        // A boosted 15 XP completion reaches 30 XP but is not a perfect score.
        $path = $manager->get_path();
        $this->assertSame(0, $manager->get_stats($path)['perfect']);
        $other = new manager($course, (int) $learners['b']->id);
        $other->award_xp($cmid, engine::XP_PERFECT, 'completion');
        $this->assertSame(1, $other->get_stats($path)['perfect']);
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

    /**
     * Learners do not hear about hidden groups, and with separate groups only about their own.
     */
    public function test_teams_respect_group_settings(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learners] = $this->create_setup();
        $generator = $this->getDataGenerator();
        foreach (['Secret' => ['visibility' => GROUPS_VISIBILITY_NONE], 'Helpers' => ['participation' => 0]] as $name => $extra) {
            $group = $generator->create_group(['courseid' => $course->id, 'name' => $name] + $extra);
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $learners['a']->id]);
        }
        $now = time();
        (new teamwork($course))->create_challenge('Sprint', $now - DAYSECS, $now + DAYSECS, 100);
        $names = static fn(\stdClass $course, \stdClass $user): array =>
            array_column((new teamwork($course))->get_active_view((int) $user->id)['teams'], 'name');

        $this->setUser($learners['a']);
        $this->assertEqualsCanonicalizing(['Otters', 'Foxes'], $names($course, $learners['a']));

        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $course->id]);
        $course = get_course($course->id);
        $this->assertSame(['Otters'], $names($course, $learners['a']));
        $this->setUser($learners['c']);
        $this->assertSame(['Foxes'], $names($course, $learners['c']));

        $DB->delete_records('groups_members', ['userid' => $learners['c']->id]);
        $this->assertSame([], $names($course, $learners['c']));
    }

    /**
     * Names of challenges as people type them, and what the page shows.
     *
     * @return array
     */
    public static function name_provider(): array {
        $languages = '<span lang="en" class="multilang">Sprint</span><span lang="de" class="multilang">Lauf</span>';
        return [
            'less than' => ['Week of p<0.05 & n>30', 'Week of p&lt;0.05 &amp; n&gt;30'],
            'looks like a tag' => ['<b>Ann</b> "wins"', '&lt;b&gt;Ann&lt;/b&gt; &quot;wins&quot;'],
            'script' => ['<script>alert(1)</script>', '&lt;script&gt;alert(1)&lt;/script&gt;'],
            'languages' => [$languages, 'Sprint'],
        ];
    }

    /**
     * Names are complete and harmless everywhere.
     *
     * @dataProvider name_provider
     * @param string $name As typed.
     * @param string $html On the page.
     */
    public function test_names(string $name, string $html): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);
        [$course] = $this->create_setup();
        $values = ['name' => $name, 'timestart' => time() - HOURSECS, 'timeend' => time() + DAYSECS, 'goalxp' => 100];
        \format_pathway\form\challenge_form::mock_submit($values + ['multiplier' => 100]);
        $data = (new \format_pathway\form\challenge_form())->get_data();
        $this->assertSame($name, $data->name);

        $teamwork = new teamwork($course);
        $teamwork->create_challenge($data->name, time() - HOURSECS, time() + DAYSECS, 100);
        $this->assertSame($html, $teamwork->get_challenge_list()[0]['name']);
        $this->assertSame($html, $teamwork->get_active_view(0)['name']);
    }
}
