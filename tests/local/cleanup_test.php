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
 * Tests for removing Pathway data with its course.
 *
 * @package    format_pathway
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_pathway\local\cleanup
 * @covers     \format_pathway\observer::course_deleted
 * @covers     \format_pathway::delete_format_data
 */
final class cleanup_test extends \advanced_testcase {
    /**
     * Fills every Pathway table for one learner in a new course.
     *
     * @return \stdClass The course.
     */
    private function seed(): \stdClass {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1]);
        $learner = $generator->create_user();
        $generator->enrol_user($learner->id, $course->id, 'student');
        $page = $generator->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);

        (new teamwork(get_course($course->id)))->create_challenge('Sprint', time(), time() + WEEKSECS, 100);
        $manager = new manager(get_course($course->id), (int) $learner->id);
        $manager->award_xp((int) $page->cmid, 20, 'completion');
        $manager->add_review((int) $page->cmid);
        $manager->save_plan(time() + WEEKSECS, 30);
        $manager->set_board(true, 'Ace');
        $DB->insert_record('format_pathway_badge', (object) [
            'courseid' => $course->id, 'userid' => $learner->id, 'badgekey' => 'firststep', 'timecreated' => time(),
        ]);
        $DB->insert_record('format_pathway_badgemap', (object) [
            'courseid' => $course->id, 'badgekey' => 'firststep', 'badgeid' => 1,
        ]);
        foreach (cleanup::COURSE_TABLES as $table) {
            $this->assertTrue($DB->record_exists($table, ['courseid' => $course->id]), $table);
        }
        return $course;
    }

    /**
     * Asserts that no Pathway rows are left for a course.
     *
     * @param int $courseid Course id.
     */
    private function assert_no_course_data(int $courseid): void {
        global $DB;
        foreach (cleanup::COURSE_TABLES as $table) {
            $this->assertFalse($DB->record_exists($table, ['courseid' => $courseid]), $table);
        }
    }

    /**
     * Deleting a Pathway course removes all of its Pathway rows and leaves other courses alone.
     */
    public function test_delete_course(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->seed();
        $other = $this->seed();

        delete_course($course, false);

        $this->assert_no_course_data((int) $course->id);
        $this->assertTrue($DB->record_exists('format_pathway_plan', ['courseid' => $other->id]));
    }

    /**
     * Data is also removed when the course was switched to another format before deletion.
     */
    public function test_delete_course_after_format_change(): void {
        $this->resetAfterTest();
        $course = $this->seed();
        update_course((object) ['id' => $course->id, 'format' => 'topics']);

        delete_course($course->id, false);

        $this->assert_no_course_data((int) $course->id);
    }

    /**
     * Resetting course contents (as a restore with "delete contents" does) clears Pathway data.
     */
    public function test_remove_course_contents(): void {
        $this->resetAfterTest();
        $course = $this->seed();

        remove_course_contents($course->id, false, null, false);

        $this->assert_no_course_data((int) $course->id);
    }

    /**
     * A course reset that deletes completion data deletes what was earned with it, but not in other courses.
     */
    public function test_course_reset(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->seed();
        $other = $this->seed();
        $learner = $DB->get_field('format_pathway_xp', 'userid', ['courseid' => $course->id]);
        $gone = $this->getDataGenerator()->create_user();
        foreach ([$learner, $gone->id] as $userid) {
            $DB->insert_record('format_pathway_xp', (object) [
                'courseid' => $course->id, 'userid' => $userid, 'cmid' => 0, 'xp' => 50, 'bonusxp' => 0,
                'reason' => xpimport::REASON, 'timecreated' => time(),
            ]);
        }
        $reset = ['id' => $course->id, 'courseid' => $course->id, 'reset_start_date' => 0, 'reset_end_date' => 0];

        reset_course_userdata((object) ($reset + ['reset_notes' => 1]));
        $this->assertSame(1, $DB->count_records('format_pathway_review', ['courseid' => $course->id]));

        reset_course_userdata((object) ($reset + ['reset_completion' => 1]));
        foreach (['review', 'badge'] as $table) {
            $this->assertSame(0, $DB->count_records('format_pathway_' . $table, ['courseid' => $course->id]), $table);
            $this->assertSame(1, $DB->count_records('format_pathway_' . $table, ['courseid' => $other->id]), $table);
        }
        foreach (['plan', 'board', 'challenge', 'badgemap'] as $table) {
            $this->assertSame(1, $DB->count_records('format_pathway_' . $table, ['courseid' => $course->id]), $table);
        }
        $left = $DB->get_records('format_pathway_xp', ['courseid' => $course->id]);
        $this->assertSame([xpimport::REASON], array_column($left, 'reason'));
        $this->assertEquals([$learner], array_column($left, 'userid'));
    }

    /**
     * The upgrade removes only the second award of the same activity.
     */
    public function test_upgrade_removes_double_awards(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/course/format/pathway/db/upgrade.php');
        $this->resetAfterTest();
        $rows = [
            [1, 5, 100, 'completion'], [1, 5, 100, 'completion'], [1, 5, 101, 'completion'], [1, 6, 100, 'completion'],
            [2, 5, 100, 'completion'], [1, 5, 100, 'review'], [1, 5, 100, 'review'],
            [1, 5, 0, 'completion'], [1, 5, 0, 'completion'],
        ];
        $ids = [];
        foreach ($rows as [$courseid, $userid, $cmid, $reason]) {
            $ids[] = $DB->insert_record('format_pathway_xp', (object) [
                'courseid' => $courseid, 'userid' => $userid, 'cmid' => $cmid, 'xp' => 10, 'bonusxp' => 0,
                'reason' => $reason, 'timecreated' => time(),
            ]);
        }
        unset($ids[1]);
        foreach ([1, 2] as $run) {
            set_config('version', 2026122600, 'format_pathway');
            xmldb_format_pathway_upgrade(2026122600);
            $this->assertEquals(array_values($ids), array_keys($DB->get_records('format_pathway_xp', [], 'id')), "Run $run");
        }
    }
}
