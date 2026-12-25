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
 * Tests for the import of points from the Level Up XP block. Most of them need the block and are skipped without it.
 *
 * @package    format_pathway
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_pathway\local\xpimport
 * @covers     \format_pathway\local\levelupxp
 * @covers     \format_pathway\event\xp_imported
 * @covers     \format_pathway\event\xp_import_removed
 */
final class xpimport_test extends \advanced_testcase {
    /**
     * Skips a test when the block is missing.
     */
    private function require_block(): void {
        if (!levelupxp::is_installed()) {
            $this->markTestSkipped('The Level Up XP block is not installed.');
        }
    }

    /**
     * Gives a learner points through the block itself.
     *
     * @param int $courseid Course id.
     * @param int $userid User id.
     * @param int $points Points.
     */
    private function give_points(int $courseid, int $userid, int $points): void {
        \block_xp\di::get('course_world_factory')->get_world($courseid)->get_store()->increase($userid, $points);
    }

    /**
     * A course with three learners: Ann has points and earned XP, Bob has points only, Cy has neither.
     *
     * @return array course, learners.
     */
    private function create_setup(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1]);
        $learners = [];
        foreach (['Ann', 'Bob', 'Cy'] as $first) {
            $learners[$first] = $generator->create_and_enrol(
                $course,
                'student',
                ['firstname' => $first, 'lastname' => 'Learner']
            );
        }
        $course = get_course($course->id);
        $this->give_points((int) $course->id, (int) $learners['Ann']->id, 200);
        $this->give_points((int) $course->id, (int) $learners['Bob']->id, 301);
        (new manager($course, (int) $learners['Ann']->id))->award_xp(0, 10, 'completion');
        return [$course, $learners];
    }

    /**
     * Summary of a learner.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $user The learner.
     * @return array
     */
    private function summary(\stdClass $course, \stdClass $user): array {
        return (new manager($course, (int) $user->id))->get_summary();
    }

    /**
     * Points are converted within limits.
     */
    public function test_convert(): void {
        $this->assertSame(100, xpimport::convert(100, 100));
        $this->assertSame(151, xpimport::convert(301, 50));
        $this->assertSame(0, xpimport::convert(-5, 100));
        $this->assertSame(1, xpimport::convert(100, 0));
        $this->assertSame(1000, xpimport::convert(100, 99999));
        $this->assertSame(xpimport::MAX_XP, xpimport::convert(PHP_INT_MAX, 1000));
        $this->assertSame(xpimport::MODE_ADD, xpimport::clean_mode('other'));
        $this->assertSame(xpimport::MODE_NEW, xpimport::clean_mode('new'));
    }

    /**
     * Without the block there is nothing to import, and no error.
     */
    public function test_without_block(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        unset_config('version', 'block_xp');
        $course = $this->getDataGenerator()->create_course(['format' => 'pathway']);
        $importer = new xpimport(get_course($course->id));
        $this->assertFalse(levelupxp::is_installed());
        $this->assertFalse(levelupxp::has_points((int) $course->id));
        $this->assertFalse($importer->can_import());
        $this->assertSame([], $importer->get_rows(0, 100, xpimport::MODE_ADD));
        $this->assertSame(0, $importer->import(0, 100, xpimport::MODE_ADD));
    }

    /**
     * The preview shows what the import then does, and the block keeps its points.
     */
    public function test_import(): void {
        global $DB;
        $this->require_block();
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $learners] = $this->create_setup();
        $importer = new xpimport($course);
        $before = levelupxp::get_points((int) $course->id);

        $rows = $importer->get_rows(0, 50, xpimport::MODE_ADD);
        $this->assertSame(['Ann Learner', 'Bob Learner'], array_column($rows, 'name'));
        $this->assertSame([200, 301], array_column($rows, 'points'));
        $this->assertSame([10, 0], array_column($rows, 'earned'));
        $this->assertSame([110, 151], array_column($rows, 'total'));
        $this->assertSame([2, 2], array_column($rows, 'level'));

        $sink = $this->redirectEvents();
        $this->assertSame(2, $importer->import(0, 50, xpimport::MODE_ADD));
        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\format_pathway\event\xp_imported::class, $events[0]);
        $this->assertSame(['learners' => 2, 'percent' => 50], $events[0]->other);
        $this->assertStringContainsString('2 learners', $events[0]->get_description());

        foreach ($rows as $row) {
            $this->assertSame($row['total'], (new manager($course, $row['userid']))->get_summary()['xp']);
        }
        $this->assertSame(0, $this->summary($course, $learners['Cy'])['xp']);
        $this->assertSame($before, levelupxp::get_points((int) $course->id));

        // Again with other options: the amount is replaced, not added.
        $importer->import(0, 100, xpimport::MODE_ADD);
        $this->assertSame(210, $this->summary($course, $learners['Ann'])['xp']);
        $this->assertSame(2, $DB->count_records('format_pathway_xp', ['courseid' => $course->id, 'reason' => 'import']));
        $this->assertSame([200, 301], array_column($importer->get_rows(0, 100, xpimport::MODE_ADD), 'imported'));
    }

    /**
     * On request, learners who earned XP in Pathway are left out.
     */
    public function test_import_new_only(): void {
        $this->require_block();
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $learners] = $this->create_setup();
        $importer = new xpimport($course);
        $this->assertSame([true, false], array_column($importer->get_rows(0, 100, xpimport::MODE_NEW), 'skipped'));
        $this->assertSame(1, $importer->import(0, 100, xpimport::MODE_NEW));
        $this->assertSame(10, $this->summary($course, $learners['Ann'])['xp']);
        $this->assertSame(301, $this->summary($course, $learners['Bob'])['xp']);
        // An import alone does not count as earned XP.
        $this->assertSame(1, $importer->import(0, 100, xpimport::MODE_NEW));
    }

    /**
     * Imported XP raises the total and the level, but is no activity of today.
     */
    public function test_imported_xp_is_not_earned_today(): void {
        $this->require_block();
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $learners] = $this->create_setup();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        groups_add_member($group->id, $learners['Bob']->id);
        $teamwork = new teamwork($course);
        $teamwork->create_challenge('Sprint', time() - HOURSECS, time() + WEEKSECS, 500, 200);
        $bob = new manager($course, (int) $learners['Bob']->id);
        $bob->set_board(true, 'Bobby');
        (new xpimport($course))->import(0, 100, xpimport::MODE_ADD);

        $summary = $bob->get_summary();
        $this->assertSame(301, $summary['xp']);
        $this->assertSame(3, $summary['level']);
        $this->assertSame(0, $summary['xptoday']);
        $this->assertSame(0, $summary['streak']);
        $this->assertSame(0, $summary['beststreak']);
        $this->assertFalse($summary['donetoday']);

        $board = $bob->get_leaderboard();
        $this->assertSame(0, $board['weekly'][0]['xp']);
        $this->assertSame(301, $board['alltime'][0]['xp']);

        $challenge = $teamwork->get_challenge_list()[0];
        $this->assertSame(10, $challenge['totalxp']);

        $all = (new dashboard($course))->get_all();
        $rows = array_column($all['learners'], null, 'name');
        $this->assertSame(10, $all['summary']['xpweek']);
        $this->assertSame(301, $rows['Bob Learner']['xp']);
        $this->assertSame('', $rows['Bob Learner']['lastactive']);
        $this->assertTrue($rows['Bob Learner']['isneverstarted']);
        $this->assertFalse($rows['Ann Learner']['isneverstarted']);
    }

    /**
     * Removing an import leaves earned XP alone, also for people who left the course.
     */
    public function test_undo(): void {
        $this->require_block();
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $learners] = $this->create_setup();
        $importer = new xpimport($course);
        $importer->import(0, 100, xpimport::MODE_ADD);
        $instance = array_values(enrol_get_instances($course->id, true))[0];
        enrol_get_plugin('manual')->unenrol_user($instance, $learners['Bob']->id);

        $sink = $this->redirectEvents();
        $this->assertSame(2, $importer->count_imported(0));
        $this->assertSame(2, $importer->undo(0));
        $this->assertInstanceOf(\format_pathway\event\xp_import_removed::class, $sink->get_events()[0]);
        $this->assertSame(0, $importer->count_imported(0));
        $this->assertSame(10, $this->summary($course, $learners['Ann'])['xp']);
        $this->assertSame(0, $importer->undo(0));
    }

    /**
     * A group limits the preview, the import and the removal; no group means nobody.
     */
    public function test_groups(): void {
        $this->require_block();
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $learners] = $this->create_setup();
        $generator = $this->getDataGenerator();
        $own = (int) $generator->create_group(['courseid' => $course->id])->id;
        groups_add_member($own, $learners['Bob']->id);
        $importer = new xpimport($course);

        $this->assertSame([], $importer->get_rows(dashboard::NO_GROUP, 100, xpimport::MODE_ADD));
        $this->assertSame(0, $importer->import(dashboard::NO_GROUP, 100, xpimport::MODE_ADD));
        $this->assertSame(['Bob Learner'], array_column($importer->get_rows($own, 100, xpimport::MODE_ADD), 'name'));
        $this->assertSame(1, $importer->import($own, 100, xpimport::MODE_ADD));
        $this->assertSame(10, $this->summary($course, $learners['Ann'])['xp']);

        $importer->import(0, 100, xpimport::MODE_ADD);
        $this->assertSame(0, $importer->count_imported(dashboard::NO_GROUP));
        $this->assertSame(0, $importer->undo(dashboard::NO_GROUP));
        $this->assertSame(1, $importer->undo($own));
        $this->assertSame(1, $importer->count_imported(0));
    }

    /**
     * The import needs the right to manage Pathway and the right to see the points in the block.
     */
    public function test_permissions(): void {
        global $DB;
        $this->require_block();
        $this->resetAfterTest();
        [$course, $learners] = $this->create_setup();
        $generator = $this->getDataGenerator();
        $editor = $generator->create_and_enrol($course, 'editingteacher');
        $tutor = $generator->create_and_enrol($course, 'teacher');
        $importer = new xpimport($course);
        foreach ([[$editor, true], [$tutor, false], [$learners['Ann'], false]] as [$user, $expected]) {
            $this->setUser($user);
            $this->assertSame($expected, $importer->can_import());
        }
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        $context = \context_course::instance($course->id);
        assign_capability('block/xp:viewreport', CAP_PROHIBIT, $roleid, $context->id, true);
        $this->setUser($editor);
        $this->assertFalse($importer->can_import());
    }

    /**
     * Points of the whole site cannot be assigned to a course.
     */
    public function test_sitewide_points(): void {
        $this->require_block();
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course] = $this->create_setup();
        $this->assertTrue(levelupxp::has_points((int) $course->id));
        set_config('context', CONTEXT_SYSTEM, 'block_xp');
        $this->assertFalse(levelupxp::has_points((int) $course->id));
        $this->assertFalse((new xpimport($course))->can_import());
        $this->assertSame(0, (new xpimport($course))->import(0, 100, xpimport::MODE_ADD));
    }
}
