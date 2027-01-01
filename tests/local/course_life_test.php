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
 * Courses as they change during a term: hidden and restricted units, another format and back, copies, many units.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_pathway\local\manager
 * @covers     \format_pathway\output\courseformat\content
 * @covers     \format_pathway\output\mobile
 */
#[\PHPUnit\Framework\Attributes\CoversClass(manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\format_pathway\output\courseformat\content::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\format_pathway\output\mobile::class)]
final class course_life_test extends \advanced_testcase {
    /**
     * A course with one page in each unit, and a learner.
     *
     * @param int $units Number of units.
     * @return array course, learner, cm ids.
     */
    private function create_setup(int $units): array {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1, 'numsections' => $units]);
        $cmids = [];
        for ($i = 1; $i <= $units; $i++) {
            course_update_section($course, get_fast_modinfo($course)->get_section_info($i), ['name' => "Unit $i secret"]);
            $options = ['course' => $course->id, 'name' => "Page $i secret", 'completion' => COMPLETION_TRACKING_MANUAL];
            $cmids[] = (int) $generator->create_module('page', $options, ['section' => $i])->cmid;
        }
        return [get_course($course->id), $generator->create_and_enrol($course, 'student'), $cmids];
    }

    /**
     * What a person reads on the course page and in the app.
     *
     * @param \stdClass $course Course.
     * @param \stdClass $user Person.
     * @return string
     */
    private function read(\stdClass $course, \stdClass $user): string {
        global $PAGE;
        $this->setUser($user);
        $PAGE = new \moodle_page();
        $PAGE->set_course(get_course($course->id));
        $PAGE->set_url('/course/view.php', ['id' => $course->id]);
        $format = course_get_format($course->id);
        $content = $format->get_output_classname('content');
        $output = $format->get_renderer($PAGE);
        $app = \format_pathway\output\mobile::mobile_course_overview(['courseid' => $course->id]);
        return $output->render(new $content($format)) . json_encode($app);
    }

    /**
     * Hidden units, hidden activities and restrictions that hide everything are neither named nor counted for learners.
     */
    public function test_hidden_things(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->create_setup(5);
        foreach ($cmids as $cmid) {
            (new manager($course, (int) $learner->id))->add_review($cmid);
        }
        $modinfo = get_fast_modinfo($course);
        $later = json_encode(\core_availability\tree::get_root_json(
            [\availability_date\condition::get_json('>=', time() + WEEKSECS)],
            \core_availability\tree::OP_AND,
            false
        ));
        course_update_section($course, $modinfo->get_section_info(1), ['visible' => 0]);
        course_update_section($course, $modinfo->get_section_info(2), ['availability' => $later]);
        set_coursemodule_visible($cmids[2], 0);
        $DB->set_field('course_modules', 'availability', $later, ['id' => $cmids[3]]);
        rebuild_course_cache($course->id, true);

        $seen = $this->read($course, $learner);
        for ($i = 1; $i <= 4; $i++) {
            $this->assertStringNotContainsString("Page $i secret", $seen);
        }
        $this->assertStringNotContainsString('Unit 1 secret', $seen);
        $this->assertStringContainsString('Page 5 secret', $seen);
        $path = (new manager(get_course($course->id), (int) $learner->id))->get_path();
        $this->assertSame([1, 0], [$path['total'], $path['done']]);
    }

    /**
     * Completions of the time in another format count as done after the way back, and what was earned before is still there.
     */
    public function test_other_format_and_back(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->create_setup(3);
        $complete = function (int $cmid) use ($course, $learner): void {
            $completion = new \completion_info(get_course($course->id));
            $completion->update_state(get_fast_modinfo($course->id)->get_cm($cmid), COMPLETION_COMPLETE, $learner->id);
        };
        $this->setUser($learner);
        $complete($cmids[0]);
        $before = (new manager(get_course($course->id), (int) $learner->id))->get_summary()['xp'];
        $this->assertGreaterThan(0, $before);

        update_course((object) ['id' => $course->id, 'format' => 'topics']);
        $complete($cmids[1]);
        update_course((object) ['id' => $course->id, 'format' => 'pathway']);

        $manager = new manager(get_course($course->id), (int) $learner->id);
        $this->assertSame([3, 2], [$manager->get_path()['total'], $manager->get_path()['done']]);
        $this->assertSame('Page 3 secret', $manager->get_path()['next']['name']);
        $this->assertSame($before, $manager->get_summary()['xp']);
        $complete($cmids[2]);
        $this->assertGreaterThan($before, (new manager(get_course($course->id), (int) $learner->id))->get_summary()['xp']);
        $this->assertSame(2, $DB->count_records('format_pathway_xp', ['userid' => $learner->id]));
    }

    /**
     * The course page needs as many queries with sixty units as with ten.
     */
    public function test_many_units(): void {
        global $DB;
        $this->resetAfterTest();
        $queries = [];
        foreach ([10, 60] as $units) {
            [$course, $learner] = $this->create_setup($units);
            $this->read($course, $learner);
            $start = $DB->perf_get_reads();
            $this->assertStringContainsString("Unit $units secret", $this->read($course, $learner));
            $queries[] = $DB->perf_get_reads() - $start;
        }
        $this->assertLessThanOrEqual($queries[0] + 5, $queries[1]);
    }
}
