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

use format_pathway\task\send_review_digests;

/**
 * Tests for the daily review reminders.
 *
 * @package    format_pathway
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_pathway\local\digest
 * @covers     \format_pathway\task\send_review_digests
 */
final class digest_test extends \advanced_testcase {
    /**
     * Creates a Pathway course with one activity and a learner whose review of it is due.
     *
     * @param array $courseoptions Extra course settings.
     * @return array course, learner, page.
     */
    private function seed(array $courseoptions = []): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1] + $courseoptions);
        $learner = $generator->create_user();
        $generator->enrol_user($learner->id, $course->id, 'student');
        $page = $generator->create_module('page', [
            'course' => $course->id,
            'name' => 'Fractions recap',
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        (new manager(get_course($course->id), (int) $learner->id))->add_review((int) $page->cmid);
        return [$course, $learner, $page];
    }

    /**
     * A learner with a due review gets one message listing it, and no second one within the same day.
     */
    public function test_sends_once_a_day(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        [$course, $learner, $page] = $this->seed(['fullname' => 'Biology & Chemistry']);
        $sink = $this->redirectMessages();

        $this->assertSame(1, (new digest())->send_all(time()));
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertEquals($learner->id, $messages[0]->useridto);
        $this->assertSame('format_pathway', $messages[0]->component);
        $this->assertSame('You have 1 review due', $messages[0]->subject);
        $this->assertStringContainsString('Fractions recap', $messages[0]->fullmessage);
        $this->assertStringContainsString('Biology & Chemistry', $messages[0]->fullmessage);
        $this->assertSame('Biology & Chemistry', $messages[0]->contexturlname);
        $this->assertStringContainsString('id=' . $page->cmid, $messages[0]->fullmessagehtml);
        $this->assertStringContainsString('/course/view.php?id=' . $course->id, $messages[0]->contexturl);

        $sink->clear();
        $this->assertSame(0, (new digest())->send_all(time() + HOURSECS));
        $this->assertCount(0, $sink->get_messages());

        // The next day the review is still due, so the learner is reminded again.
        $this->assertSame(1, (new digest())->send_all(time() + DAYSECS));
        $this->assertCount(1, $sink->get_messages());
        $sink->close();
    }

    /**
     * Reviews that are not due yet are left out.
     */
    public function test_skips_reviews_not_due(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        [, $learner] = $this->seed();
        $DB->set_field('format_pathway_review', 'nextreview', time() + DAYSECS, ['userid' => $learner->id]);
        $sink = $this->redirectMessages();

        $this->assertSame(0, (new digest())->send_all(time()));
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    /**
     * Teachers can switch reminders off for a course.
     */
    public function test_respects_course_setting(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->seed(['reviewdigest' => 0]);
        $sink = $this->redirectMessages();

        $this->assertSame(0, (new digest())->send_all(time()));
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    /**
     * Nobody is reminded of a hidden course. Shown again, it causes one message and not one for each day before.
     *
     * @dataProvider hidden_course_provider
     * @param bool $category Whether the category is hidden instead of the course.
     */
    public function test_skips_hidden_courses(bool $category): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $parent = $this->getDataGenerator()->create_category();
        [$course] = $this->seed(['category' => $parent->id]);
        $show = function (bool $visible) use ($category, $course, $parent): void {
            if ($category) {
                $item = \core_course_category::get($parent->id);
                $visible ? $item->show() : $item->hide();
            } else {
                course_change_visibility($course->id, $visible);
            }
        };
        $sink = $this->redirectMessages();

        $show(false);
        foreach ([0, 1, 2, 3] as $day) {
            $this->assertSame(0, (new digest())->send_all(time() + $day * DAYSECS));
        }
        $this->assertCount(0, $sink->get_messages());

        $show(true);
        $this->assertSame(1, (new digest())->send_all(time() + 4 * DAYSECS));
        $this->assertSame(0, (new digest())->send_all(time() + 4 * DAYSECS + HOURSECS));
        $this->assertCount(1, $sink->get_messages());
        $sink->close();
    }

    /**
     * What is hidden.
     *
     * @return array
     */
    public static function hidden_course_provider(): array {
        return ['course' => [false], 'category' => [true]];
    }

    /**
     * Learners who left the course get no reminder for it.
     */
    public function test_skips_unenrolled_learners(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        [$course, $learner] = $this->seed();
        $enrol = enrol_get_plugin('manual');
        $instance = enrol_get_instances($course->id, true);
        $enrol->unenrol_user(reset($instance), $learner->id);
        $sink = $this->redirectMessages();

        $this->assertSame(0, (new digest())->send_all(time()));
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    /**
     * Reviews from several courses go into one message.
     */
    public function test_combines_courses(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        [, $learner] = $this->seed();
        $generator = $this->getDataGenerator();
        $second = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1]);
        $generator->enrol_user($learner->id, $second->id, 'student');
        $quiz = $generator->create_module('page', ['course' => $second->id, 'name' => 'Decimals check']);
        (new manager(get_course($second->id), (int) $learner->id))->add_review((int) $quiz->cmid);
        $sink = $this->redirectMessages();

        $this->assertSame(1, (new digest())->send_all(time()));
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('You have 2 reviews due', $messages[0]->subject);
        $this->assertStringContainsString('Decimals check', $messages[0]->fullmessage);
        $sink->close();
    }

    /**
     * The scheduled task sends the reminders.
     */
    public function test_task(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->seed();
        $sink = $this->redirectMessages();

        ob_start();
        (new send_review_digests())->execute();
        $output = ob_get_clean();

        $this->assertStringContainsString('Review reminders sent: 1', $output);
        $this->assertCount(1, $sink->get_messages());
        $sink->close();
    }
}
