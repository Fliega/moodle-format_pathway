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

namespace format_pathway;

use core_course\task\course_delete_modules;
use format_pathway\local\dashboard;
use format_pathway\local\manager;

/**
 * Tests for deleting a unit (section) of a Pathway course.
 *
 * @package    format_pathway
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_pathway::can_delete_section
 * @covers     \format_pathway\observer::module_deleted
 * @covers     \format_pathway\local\dashboard::get_hotspots
 */
final class section_deletion_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
    }

    /**
     * Creates a course with one page in unit 1 and one in unit 2. The learner earned XP for both and has both in the
     * weak spots.
     *
     * @return array course, learner, course module ids of the two pages.
     */
    private function create_setup(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(
            ['format' => 'pathway', 'enablecompletion' => 1, 'numsections' => 2],
            ['createsections' => true]
        );
        $learner = $generator->create_and_enrol($course, 'student');
        $manager = new manager(get_course($course->id), (int) $learner->id);
        $cmids = [];
        foreach ([1, 2] as $section) {
            $page = $generator->create_module('page', [
                'course' => $course->id,
                'section' => $section,
                'completion' => COMPLETION_TRACKING_MANUAL,
            ]);
            $cmid = (int) $page->cmid;
            $manager->award_xp($cmid, 10, 'completion');
            $manager->add_review($cmid);
            $cmids[] = $cmid;
        }
        return [get_course($course->id), $learner, $cmids];
    }

    /**
     * Editing teachers can delete every unit but section 0; other roles cannot delete any.
     */
    public function test_who_can_delete_which_section(): void {
        [$course, $learner] = $this->create_setup();
        $generator = $this->getDataGenerator();

        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));
        $this->assertFalse(course_can_delete_section($course, 0));
        $this->assertTrue(course_can_delete_section($course, 1));
        $this->assertTrue(course_can_delete_section($course, 2));

        $this->setUser($generator->create_and_enrol($course, 'teacher'));
        $this->assertFalse(course_can_delete_section($course, 1));

        $this->setUser($learner);
        $this->assertFalse(course_can_delete_section($course, 1));
    }

    /**
     * Deleting a unit removes its activities from the weak spots, keeps the XP already earned and leaves the other
     * units alone.
     */
    public function test_delete_section_cleans_up(): void {
        global $DB;
        [$course, $learner, $cmids] = $this->create_setup();
        $this->setAdminUser();

        $this->assertTrue(course_delete_section($course, 1));

        $this->assertFalse($DB->record_exists('course_modules', ['id' => $cmids[0]]));
        $this->assertEquals(
            [$cmids[1]],
            $DB->get_fieldset_select('format_pathway_review', 'cmid', 'courseid = ?', [$course->id])
        );
        $manager = new manager($course, (int) $learner->id);
        $this->assertSame(20, $manager->get_summary()['xp']);
        $path = $manager->get_path();
        $this->assertCount(1, $path['units']);
        $this->assertSame(1, $path['units'][0]['sectionnum']);
        $this->assertSame($cmids[1], $path['units'][0]['nodes'][0]['cmid']);
    }

    /**
     * With the recycle bin on, activities are deleted by a task. Until it has run they are already gone for learners
     * and teachers, and afterwards their weak spots are removed.
     */
    public function test_delete_section_in_background(): void {
        global $DB;
        set_config('coursebinenable', 1, 'tool_recyclebin');
        [$course, $learner, $cmids] = $this->create_setup();
        $this->setAdminUser();

        $this->assertTrue(course_delete_section($course, 1, true, true));

        $this->assertEquals(1, $DB->get_field('course_modules', 'deletioninprogress', ['id' => $cmids[0]]));
        $manager = new manager($course, (int) $learner->id);
        $this->assertSame([$cmids[1]], array_column($manager->get_review_items(), 'cmid'));
        $this->assertSame(1, $manager->get_path()['total']);
        $this->assertSame([$cmids[1]], array_column((new dashboard($course))->get_hotspots(), 'cmid'));

        $this->runAdhocTasks(course_delete_modules::class);

        $this->assertFalse($DB->record_exists('course_modules', ['id' => $cmids[0]]));
        $this->assertFalse($DB->record_exists('format_pathway_review', ['cmid' => $cmids[0]]));
        $this->assertTrue($DB->record_exists('format_pathway_review', ['cmid' => $cmids[1]]));
    }
}
