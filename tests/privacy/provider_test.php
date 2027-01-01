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

namespace format_pathway\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use format_pathway\local\manager;

/**
 * Privacy provider tests.
 *
 * @package    format_pathway
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_pathway\privacy\provider
 */
final class provider_test extends provider_testcase {
    /**
     * Seeds a course with data for one learner.
     *
     * @return array course, learner.
     */
    private function seed(): array {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1]);
        $learner = $generator->create_user();
        $page = $generator->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $manager = new manager(get_course($course->id), (int) $learner->id);
        $manager->award_xp((int) $page->cmid, 10, 'completion');
        $manager->add_review((int) $page->cmid);
        $manager->save_plan(time() + WEEKSECS, 30);
        $manager->set_board(true, 'Ace');
        $DB->insert_record('format_pathway_badge', (object) [
            'courseid' => $course->id, 'userid' => $learner->id, 'badgekey' => 'firststep', 'timecreated' => time(),
        ]);
        return [$course, $learner];
    }

    /**
     * Metadata lists every table, the reminder preference and the messaging link.
     */
    public function test_get_metadata(): void {
        global $DB;
        $items = provider::get_metadata(new collection('format_pathway'))->get_collection();
        $this->assertCount(7, $items);
        foreach ($items as $item) {
            if ($item instanceof \core_privacy\local\metadata\types\database_table) {
                $columns = array_diff(array_keys($DB->get_columns($item->get_name())), ['id']);
                $this->assertEqualsCanonicalizing($columns, array_keys($item->get_privacy_fields()), $item->get_name());
            }
        }
    }

    /**
     * The time of the last review reminder is exported with the user's preferences.
     */
    public function test_export_user_preferences(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        set_user_preference(\format_pathway\local\digest::PREFERENCE, 1765000000, $user->id);

        provider::export_user_preferences((int) $user->id);

        $prefs = writer::with_context(\context_system::instance())->get_user_preferences('format_pathway');
        $this->assertObjectHasProperty(\format_pathway\local\digest::PREFERENCE, $prefs);
    }

    /**
     * Contexts and users are found.
     */
    public function test_contexts_and_users(): void {
        $this->resetAfterTest();
        [$course, $learner] = $this->seed();
        $context = \context_course::instance($course->id);

        $this->assertSame([$context->id], array_map('intval', provider::get_contexts_for_userid($learner->id)->get_contextids()));

        $userlist = new userlist($context, 'format_pathway');
        provider::get_users_in_context($userlist);
        $this->assertSame([(int) $learner->id], array_map('intval', $userlist->get_userids()));
    }

    /**
     * Data is exported.
     */
    public function test_export_user_data(): void {
        $this->resetAfterTest();
        [$course, $learner] = $this->seed();
        $context = \context_course::instance($course->id);
        provider::export_user_data(new approved_contextlist($learner, 'format_pathway', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'format_pathway')]);
        $this->assertCount(1, $data->xp);
        $this->assertCount(1, $data->weakspots);
        $this->assertSame(30, $data->plan['dailygoal']);
        $this->assertNotEmpty($data->plan['timecreated']);
        $this->assertNotEmpty($data->weakspots[0]['timecreated']);
        $this->assertCount(1, $data->badges);
        $this->assertSame('Ace', $data->leaderboard['nickname']);
    }

    /**
     * Deletion works per context, per user and per userlist.
     */
    public function test_delete(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner] = $this->seed();
        $context = \context_course::instance($course->id);

        provider::delete_data_for_user(new approved_contextlist($learner, 'format_pathway', [$context->id]));
        $this->assertSame(0, $DB->count_records('format_pathway_xp'));
        $this->assertSame(0, $DB->count_records('format_pathway_review'));
        $this->assertSame(0, $DB->count_records('format_pathway_plan'));
        $this->assertSame(0, $DB->count_records('format_pathway_badge'));
        $this->assertSame(0, $DB->count_records('format_pathway_board'));

        [$course, $learner] = $this->seed();
        $context = \context_course::instance($course->id);
        provider::delete_data_for_users(new approved_userlist($context, 'format_pathway', [$learner->id]));
        $this->assertSame(0, $DB->count_records('format_pathway_xp'));

        [$course] = $this->seed();
        provider::delete_data_for_all_users_in_context(\context_course::instance($course->id));
        $this->assertSame(0, $DB->count_records('format_pathway_plan'));
    }
}
