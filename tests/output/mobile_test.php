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

namespace format_pathway\output;

use format_pathway\local\manager;

/**
 * Tests for the Pathway tab in the Moodle App.
 *
 * @package    format_pathway
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_pathway\output\mobile
 */
final class mobile_test extends \advanced_testcase {
    /**
     * Calls a method the way the app does.
     *
     * @param string $method Method of the output class.
     * @param array $args Arguments.
     * @return array Result, with other data keyed by name.
     */
    private function call(string $method, array $args = []): array {
        $list = [];
        foreach ($args as $name => $value) {
            $list[] = ['name' => $name, 'value' => $value];
        }
        $result = \tool_mobile\external::get_content('format_pathway', $method, $list);
        $result = \core_external\external_api::clean_returnvalue(\tool_mobile\external::get_content_returns(), $result);
        $result['otherdata'] = array_column($result['otherdata'], 'value', 'name');
        return $result;
    }

    /**
     * The tab holds the trail with the state of every activity. Names stay out of the template.
     */
    public function test_trail(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1, 'lockpath' => 1]);
        $cmids = [];
        foreach (['First {{1+1}}', 'A & B', 'Third p<0.05', 'Last'] as $name) {
            $page = $generator->create_module(
                'page',
                ['course' => $course->id, 'name' => $name, 'completion' => COMPLETION_TRACKING_MANUAL]
            );
            $cmids[] = (int) $page->cmid;
        }
        $learner = $generator->create_and_enrol($course, 'student');
        $this->setUser($learner);
        $course = get_course($course->id);
        $completion = new \completion_info($course);
        $completion->update_state(get_fast_modinfo($course)->get_cm($cmids[0]), COMPLETION_COMPLETE, $learner->id);
        (new manager($course, (int) $learner->id))->add_review($cmids[0]);

        $result = $this->call('mobile_course_overview', ['courseid' => $course->id]);
        $html = $result['templates'][0]['html'];
        $this->assertStringNotContainsString('{{', $html);
        $this->assertStringNotContainsString('A &amp; B', $html);

        $view = json_decode($result['otherdata']['view'], true);
        $this->assertSame((int) $course->id, $view['courseid']);
        $this->assertSame('Level 1', $view['summary']['level']);
        $this->assertSame('A &amp; B', $view['next']['name']);
        $this->assertCount(1, $view['units']);
        $this->assertSame('1 of 4 complete', $view['units'][0]['progress']);
        $nodes = $view['units'][0]['nodes'];
        $this->assertSame($cmids, array_column($nodes, 'cmid'));
        $this->assertStringContainsString('{{1+1}}', $nodes[0]['name']);
        $this->assertSame(['Needs review', 'Up next', 'Locked', 'Locked'], array_column($nodes, 'statelabel'));
        $this->assertSame([true, false, false, false], array_column($nodes, 'isflagged'));
        $this->assertSame([true, true, false, false], array_column($nodes, 'canflag'));
        $this->assertStringContainsString('/mod/page/view.php', $nodes[1]['url']);
        $this->assertSame('', $nodes[2]['url']);
        $this->assertSame([$cmids[0]], array_column($view['reviews'], 'cmid'));
        $this->assertSame('First step', $view['badges'][0]['name']);
        $this->assertNull($view['challenge']);
    }

    /**
     * Hidden activities are not part of the data, and a course without completion gives an empty trail.
     */
    public function test_hidden_and_empty(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1]);
        $generator->create_module(
            'page',
            ['course' => $course->id, 'name' => 'Secret', 'visible' => 0, 'completion' => COMPLETION_TRACKING_MANUAL]
        );
        $this->setUser($generator->create_and_enrol($course, 'student'));
        $result = $this->call('mobile_course_overview', ['courseid' => $course->id]);
        $this->assertStringNotContainsString('Secret', json_encode($result));
        $this->assertSame([], json_decode($result['otherdata']['view'], true)['units']);
    }

    /**
     * The tab is offered in the Pathway courses of the user only.
     */
    public function test_init(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $pathway = $generator->create_course(['format' => 'pathway']);
        $topics = $generator->create_course(['format' => 'topics']);
        $generator->create_course(['format' => 'pathway']);
        $learner = $generator->create_and_enrol($pathway, 'student');
        $generator->enrol_user($learner->id, $topics->id, 'student');
        $this->setUser($learner);
        $this->assertSame([(int) $pathway->id], $this->call('mobile_init')['restrict']['courses']);

        $this->setUser($generator->create_user());
        $this->assertSame([], $this->call('mobile_init')['restrict']['courses']);
    }

    /**
     * People without access to the course get nothing.
     */
    public function test_access(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['format' => 'pathway']);
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\require_login_exception::class);
        $this->call('mobile_course_overview', ['courseid' => $course->id]);
    }
}
