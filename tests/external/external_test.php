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

namespace format_pathway\external;

use core_external\external_api;
use format_pathway\local\manager;

/**
 * Tests for the pathway web services.
 *
 * @package    format_pathway
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_pathway\external\submit_review
 * @covers     \format_pathway\external\save_plan
 * @covers     \format_pathway\external\set_leaderboard
 * @covers     \format_pathway\external\toggle_review
 */
final class external_test extends \advanced_testcase {
    /**
     * Submitting a review reschedules the weak spot.
     */
    public function test_submit_review(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1]);
        $learner = $generator->create_user();
        $generator->enrol_user($learner->id, $course->id, 'student');
        $page = $generator->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $this->setUser($learner);
        (new manager(get_course($course->id), (int) $learner->id))->add_review((int) $page->cmid);

        $result = submit_review::execute((int) $course->id, (int) $page->cmid, true);
        $result = external_api::clean_returnvalue(submit_review::execute_returns(), $result);
        $this->assertSame(2, $result['box']);
        $this->assertSame(5, $result['xp']);
        $this->assertFalse($result['mastered']);
    }

    /**
     * Saving and clearing a study plan.
     */
    public function test_save_plan(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway']);
        $learner = $generator->create_user();
        $generator->enrol_user($learner->id, $course->id, 'student');
        $this->setUser($learner);

        $result = save_plan::execute((int) $course->id, time() + WEEKSECS, 50);
        $this->assertTrue(external_api::clean_returnvalue(save_plan::execute_returns(), $result)['saved']);
        $this->assertSame(1, $DB->count_records('format_pathway_plan'));

        $result = save_plan::execute((int) $course->id, 0, 50);
        $this->assertFalse($result['saved']);
        $this->assertSame(0, $DB->count_records('format_pathway_plan'));
    }

    /**
     * Learners who are not enrolled cannot use the services.
     */
    public function test_requires_enrolment(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway']);
        $this->setUser($generator->create_user());
        $this->expectException(\require_login_exception::class);
        save_plan::execute((int) $course->id, time() + WEEKSECS, 30);
    }

    /**
     * Marking an activity for review and removing the mark.
     */
    public function test_toggle_review(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1]);
        $learner = $generator->create_user();
        $generator->enrol_user($learner->id, $course->id, 'student');
        $page = $generator->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $this->setUser($learner);
        $manager = new manager(get_course($course->id), (int) $learner->id);

        $result = toggle_review::execute((int) $course->id, (int) $page->cmid, true);
        $this->assertTrue(external_api::clean_returnvalue(toggle_review::execute_returns(), $result)['flagged']);
        $this->assertCount(1, $manager->get_review_items());

        toggle_review::execute((int) $course->id, (int) $page->cmid, false);
        $this->assertCount(0, $manager->get_review_items());
    }

    /**
     * Joining and leaving the leaderboard.
     */
    public function test_set_leaderboard(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway']);
        $learner = $generator->create_user();
        $generator->enrol_user($learner->id, $course->id, 'student');
        $this->setUser($learner);

        $result = set_leaderboard::execute((int) $course->id, true, 'Pathfinder');
        $this->assertTrue(external_api::clean_returnvalue(set_leaderboard::execute_returns(), $result)['joined']);
        $this->assertSame('Pathfinder', $DB->get_field('format_pathway_board', 'nickname', ['userid' => $learner->id]));

        set_leaderboard::execute((int) $course->id, false);
        $this->assertSame(0, $DB->count_records('format_pathway_board'));
    }

    /**
     * Calls that store something for the user.
     *
     * @return array
     */
    public static function service_provider(): array {
        return [
            'leaderboard' => [static fn(int $courseid, int $cmid) => set_leaderboard::execute($courseid, true)],
            'plan' => [static fn(int $courseid, int $cmid) => save_plan::execute($courseid, time() + WEEKSECS, 30)],
            'mark' => [static fn(int $courseid, int $cmid) => toggle_review::execute($courseid, $cmid, true)],
            'review' => [static fn(int $courseid, int $cmid) => submit_review::execute($courseid, $cmid, true)],
        ];
    }

    /**
     * Guest access to the course is not enough to take part.
     *
     * @dataProvider service_provider
     * @param callable $call Calls the service.
     */
    public function test_guests_cannot_take_part(callable $call): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['format' => 'pathway', 'enablecompletion' => 1]);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id,
            'completion' => COMPLETION_TRACKING_MANUAL]);
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['courseid' => $course->id, 'enrol' => 'guest']);
        foreach ([guest_user(), $this->getDataGenerator()->create_user()] as $visitor) {
            $this->setUser($visitor);
            try {
                $call((int) $course->id, (int) $page->cmid);
                $this->fail('The call was accepted.');
            } catch (\moodle_exception $e) {
                $this->assertSame('notparticipant', $e->errorcode);
            }
        }
    }
}
