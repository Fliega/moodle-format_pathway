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

namespace format_pathway\backup;

use format_pathway\local\manager;
use format_pathway\local\teamwork;

/**
 * Backup and restore tests for the Pathway course format.
 *
 * @package    format_pathway
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_format_pathway_plugin
 * @covers     \restore_format_pathway_plugin
 */
final class backup_restore_test extends \advanced_testcase {
    /**
     * Loads the backup and restore libraries.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
    }

    /**
     * Seeds a Pathway course with one activity, one challenge and progress for one learner.
     *
     * @return array course, learner, page.
     */
    private function seed(): array {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1]);
        $learner = $generator->create_user();
        $generator->enrol_user($learner->id, $course->id, 'student');
        $page = $generator->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);

        (new teamwork(get_course($course->id)))->create_challenge('Sprint', time(), time() + WEEKSECS, 500, 150);
        $manager = new manager(get_course($course->id), (int) $learner->id);
        $manager->award_xp((int) $page->cmid, 40, 'completion');
        $manager->award_xp(0, 15, 'review');
        $manager->add_review((int) $page->cmid);
        $manager->save_plan(time() + WEEKSECS, 45);
        $manager->set_board(true, 'Ace');
        $DB->insert_record('format_pathway_badge', (object) [
            'courseid' => $course->id, 'userid' => $learner->id, 'badgekey' => 'firststep', 'timecreated' => time(),
        ]);
        $DB->insert_record('format_pathway_badgemap', (object) [
            'courseid' => $course->id, 'badgekey' => 'firststep', 'badgeid' => 987654,
        ]);
        return [$course, $learner, $page];
    }

    /**
     * Backs up a course and restores it into a new course.
     *
     * @param \stdClass $course Course to back up.
     * @param bool $users Whether user data is included.
     * @return int The new course id.
     */
    private function backup_and_restore(\stdClass $course, bool $users): int {
        global $USER;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($users);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $backupid = 'format_pathway_' . $course->id . '_' . (int) $users;
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($backupid));
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course($course->fullname, $course->shortname . '_r', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return (int) $newcourseid;
    }

    /**
     * Learner progress follows the course and is linked to the restored activity.
     */
    public function test_restore_with_user_data(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $learner, $page] = $this->seed();

        $newcourseid = $this->backup_and_restore($course, true);
        $newcm = array_values(get_fast_modinfo($newcourseid)->get_instances_of('page'))[0];
        $this->assertNotEquals((int) $page->cmid, (int) $newcm->id);

        $challenge = $DB->get_record('format_pathway_challenge', ['courseid' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame('Sprint', $challenge->name);
        $this->assertEquals(500, $challenge->goalxp);
        $this->assertEquals(150, $challenge->multiplier);

        $key = ['courseid' => $newcourseid, 'userid' => $learner->id];
        $this->assertTrue($DB->record_exists('format_pathway_xp', $key + ['cmid' => $newcm->id, 'reason' => 'completion']));
        $this->assertTrue($DB->record_exists('format_pathway_xp', $key + ['cmid' => 0, 'reason' => 'review']));
        // The seeded challenge runs at 1.5x: 40 + 20 and 15 + 8 XP, bonus kept on restore.
        $this->assertEquals(83, $DB->get_field('format_pathway_xp', 'SUM(xp)', $key));
        $this->assertEquals(28, $DB->get_field('format_pathway_xp', 'SUM(bonusxp)', $key));
        $this->assertTrue($DB->record_exists('format_pathway_review', $key + ['cmid' => $newcm->id]));
        $this->assertEquals(45, $DB->get_field('format_pathway_plan', 'dailygoal', $key, MUST_EXIST));
        $this->assertSame('Ace', $DB->get_field('format_pathway_board', 'nickname', $key, MUST_EXIST));
        $this->assertTrue($DB->record_exists('format_pathway_badge', $key + ['badgekey' => 'firststep']));

        // The mapped Moodle badge was not part of the backup, so the badge map row is dropped.
        $this->assertFalse($DB->record_exists('format_pathway_badgemap', ['courseid' => $newcourseid]));

        // The original course is untouched.
        $this->assertTrue($DB->record_exists('format_pathway_review', ['userid' => $learner->id, 'cmid' => $page->cmid]));
    }

    /**
     * The badge map follows the restored course badge.
     */
    public function test_badge_map_is_remapped(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['format' => 'pathway']);
        $badge = $this->getDataGenerator()->get_plugin_generator('core_badges')->create_badge([
            'courseid' => $course->id,
            'type' => BADGE_TYPE_COURSE,
        ]);
        $DB->insert_record('format_pathway_badgemap', (object) [
            'courseid' => $course->id, 'badgekey' => 'streak7', 'badgeid' => $badge->id,
        ]);

        $newcourseid = $this->backup_and_restore($course, false);

        $newbadgeid = $DB->get_field('badge', 'id', ['courseid' => $newcourseid], MUST_EXIST);
        $this->assertNotEquals((int) $badge->id, (int) $newbadgeid);
        $this->assertEquals(
            $newbadgeid,
            $DB->get_field('format_pathway_badgemap', 'badgeid', ['courseid' => $newcourseid, 'badgekey' => 'streak7'], MUST_EXIST)
        );
    }

    /**
     * Without user data only course settings are restored.
     */
    public function test_restore_without_user_data(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course] = $this->seed();

        $newcourseid = $this->backup_and_restore($course, false);

        $this->assertTrue($DB->record_exists('format_pathway_challenge', ['courseid' => $newcourseid]));
        foreach (['xp', 'review', 'plan', 'badge', 'board'] as $table) {
            $this->assertFalse($DB->record_exists('format_pathway_' . $table, ['courseid' => $newcourseid]), $table);
        }
    }
}
