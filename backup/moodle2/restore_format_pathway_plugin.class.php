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

/**
 * Restore support for the Pathway course format.
 *
 * @package    format_pathway
 * @category   backup
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores Pathway course settings and learner progress written by backup_format_pathway_plugin.
 *
 * Rows that would break a unique key in the target course (restoring into an existing course)
 * are skipped, so the learner keeps the record already in place. Badge map rows are restored
 * with the original badge id and remapped once course badges have been restored.
 *
 * @package    format_pathway
 * @category   backup
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_format_pathway_plugin extends restore_format_plugin {
    /** @var string Backup ids item name used to remap badge map rows after restore. */
    public const BADGEMAP_ITEM = 'format_pathway_badgemap';

    /**
     * Defines the course level paths.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        $paths = [
            new restore_path_element($this->get_namefor('challenge'), $this->get_pathfor('/pathway_challenges/pathway_challenge')),
            new restore_path_element($this->get_namefor('badgemap'), $this->get_pathfor('/pathway_badgemaps/pathway_badgemap')),
        ];
        if ($this->get_setting_value('users')) {
            $paths[] = new restore_path_element($this->get_namefor('coursexp'), $this->get_pathfor('/pathway_xps/pathway_xp'));
            $paths[] = new restore_path_element($this->get_namefor('plan'), $this->get_pathfor('/pathway_plans/pathway_plan'));
            $paths[] = new restore_path_element($this->get_namefor('badge'), $this->get_pathfor('/pathway_badges/pathway_badge'));
            $paths[] = new restore_path_element($this->get_namefor('board'), $this->get_pathfor('/pathway_boards/pathway_board'));
        }
        return $paths;
    }

    /**
     * Defines the activity level paths.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        if (!$this->get_setting_value('userinfo')) {
            return [];
        }
        return [
            new restore_path_element($this->get_namefor('modulexp'), $this->get_pathfor('/pathway_xps/pathway_xp')),
            new restore_path_element($this->get_namefor('review'), $this->get_pathfor('/pathway_reviews/pathway_review')),
        ];
    }

    /**
     * Restores one team challenge.
     *
     * @param array|stdClass $data Backup data.
     */
    public function process_format_pathway_challenge($data) {
        global $DB;
        $data = (object) $data;
        // A file can come from anywhere, so nothing gets in that the form would refuse.
        $multiplier = (int) ($data->multiplier ?? 100);
        $DB->insert_record('format_pathway_challenge', (object) [
            'courseid' => $this->task->get_courseid(),
            'name' => \core_text::substr((string) $data->name, 0, 100),
            'timestart' => $this->apply_date_offset($data->timestart),
            'timeend' => $this->apply_date_offset($data->timeend),
            'goalxp' => max(1, (int) $data->goalxp),
            'multiplier' => in_array($multiplier, \format_pathway\local\teamwork::MULTIPLIERS, true) ? $multiplier : 100,
            'timecreated' => (int) $data->timecreated,
        ]);
    }

    /**
     * Restores one badge map row with its original badge id; remapped in after_restore_course().
     *
     * @param array|stdClass $data Backup data.
     */
    public function process_format_pathway_badgemap($data) {
        global $DB;
        $data = (object) $data;
        $courseid = $this->task->get_courseid();
        if ($DB->record_exists('format_pathway_badgemap', ['courseid' => $courseid, 'badgekey' => $data->badgekey])) {
            return;
        }
        $newid = $DB->insert_record('format_pathway_badgemap', (object) [
            'courseid' => $courseid,
            'badgekey' => $data->badgekey,
            'badgeid' => (int) $data->badgeid,
        ]);
        $this->set_mapping(self::BADGEMAP_ITEM, $data->id, $newid);
    }

    /**
     * Restores one XP ledger entry without an activity, mostly earned in an activity that was deleted later.
     *
     * @param array|stdClass $data Backup data.
     */
    public function process_format_pathway_coursexp($data) {
        $this->restore_xp((object) $data, 0);
    }

    /**
     * Restores one learner study plan.
     *
     * @param array|stdClass $data Backup data.
     */
    public function process_format_pathway_plan($data) {
        global $DB;
        $data = (object) $data;
        if (!$userid = $this->get_mappingid('user', $data->userid)) {
            return;
        }
        $courseid = $this->task->get_courseid();
        if ($DB->record_exists('format_pathway_plan', ['courseid' => $courseid, 'userid' => $userid])) {
            return;
        }
        $DB->insert_record('format_pathway_plan', (object) [
            'courseid' => $courseid,
            'userid' => $userid,
            'targetdate' => $data->targetdate ? $this->apply_date_offset($data->targetdate) : 0,
            'dailygoal' => max(5, min(1000, (int) $data->dailygoal)),
            'timecreated' => (int) $data->timecreated,
            'timemodified' => (int) $data->timemodified,
        ]);
    }

    /**
     * Restores one earned achievement.
     *
     * @param array|stdClass $data Backup data.
     */
    public function process_format_pathway_badge($data) {
        global $DB;
        $data = (object) $data;
        if (!$userid = $this->get_mappingid('user', $data->userid)) {
            return;
        }
        $record = ['courseid' => $this->task->get_courseid(), 'userid' => $userid, 'badgekey' => $data->badgekey];
        if ($DB->record_exists('format_pathway_badge', $record)) {
            return;
        }
        $DB->insert_record('format_pathway_badge', (object) ($record + ['timecreated' => (int) $data->timecreated]));
    }

    /**
     * Restores one leaderboard membership.
     *
     * @param array|stdClass $data Backup data.
     */
    public function process_format_pathway_board($data) {
        global $DB;
        $data = (object) $data;
        if (!$userid = $this->get_mappingid('user', $data->userid)) {
            return;
        }
        $courseid = $this->task->get_courseid();
        if ($DB->record_exists('format_pathway_board', ['courseid' => $courseid, 'userid' => $userid])) {
            return;
        }
        $DB->insert_record('format_pathway_board', (object) [
            'courseid' => $courseid,
            'userid' => $userid,
            'nickname' => \core_text::substr((string) $data->nickname, 0, 40),
            'timecreated' => (int) $data->timecreated,
        ]);
    }

    /**
     * Restores one XP ledger entry earned on the activity being restored.
     *
     * @param array|stdClass $data Backup data.
     */
    public function process_format_pathway_modulexp($data) {
        $data = (object) $data;
        if (!$this->reattach_xp($data)) {
            $this->restore_xp($data, (int) $this->task->get_moduleid());
        }
    }

    /**
     * Learners keep the XP of a deleted activity. When that activity comes back into the same course, for example from
     * the recycle bin, the entry is linked to the restored activity instead of being added a second time.
     *
     * @param stdClass $data Backup data.
     * @return bool Whether an existing entry was linked.
     */
    protected function reattach_xp(stdClass $data): bool {
        global $DB;
        $oldcmid = (int) $this->task->get_old_moduleid();
        $userid = $this->get_mappingid('user', $data->userid);
        if (!$userid || !$this->task->is_samesite() || $DB->record_exists('course_modules', ['id' => $oldcmid])) {
            return false;
        }
        $entries = $DB->get_records('format_pathway_xp', [
            'courseid' => $this->task->get_courseid(),
            'userid' => $userid,
            'cmid' => $oldcmid,
            'reason' => $data->reason,
            'timecreated' => (int) $data->timecreated,
        ], 'id ASC', 'id', 0, 1);
        if (!$entries) {
            return false;
        }
        $DB->set_field('format_pathway_xp', 'cmid', (int) $this->task->get_moduleid(), ['id' => key($entries)]);
        return true;
    }

    /**
     * Restores the weak spot review state of one learner on the activity being restored.
     *
     * @param array|stdClass $data Backup data.
     */
    public function process_format_pathway_review($data) {
        global $DB;
        $data = (object) $data;
        if (!$userid = $this->get_mappingid('user', $data->userid)) {
            return;
        }
        $cmid = (int) $this->task->get_moduleid();
        if ($DB->record_exists('format_pathway_review', ['userid' => $userid, 'cmid' => $cmid])) {
            return;
        }
        $DB->insert_record('format_pathway_review', (object) [
            'courseid' => $this->task->get_courseid(),
            'userid' => $userid,
            'cmid' => $cmid,
            'box' => max(1, min(\format_pathway\local\engine::MAX_BOX, (int) $data->box)),
            'nextreview' => $data->nextreview ? $this->apply_date_offset($data->nextreview) : 0,
            'reason' => $data->reason,
            'timecreated' => (int) $data->timecreated,
            'timemodified' => (int) $data->timemodified,
        ]);
    }

    /**
     * Points restored badge map rows at the restored course badges, dropping rows whose badge was not restored.
     */
    protected function after_restore_course() {
        global $DB;
        $items = $DB->get_records(
            'backup_ids_temp',
            ['backupid' => $this->get_restoreid(), 'itemname' => self::BADGEMAP_ITEM],
            '',
            'id, newitemid'
        );
        foreach ($items as $item) {
            if (!$row = $DB->get_record('format_pathway_badgemap', ['id' => $item->newitemid])) {
                continue;
            }
            $newbadgeid = $this->get_mappingid('badge', $row->badgeid);
            if ($newbadgeid) {
                $DB->set_field('format_pathway_badgemap', 'badgeid', $newbadgeid, ['id' => $row->id]);
            } else {
                $DB->delete_records('format_pathway_badgemap', ['id' => $row->id]);
            }
        }
    }

    /**
     * Inserts one XP ledger entry for a mapped learner; completion XP is kept once per activity. Entries without an
     * activity come from different deleted activities, so all of them are kept, except for XP imported from the Level Up XP
     * block: a learner has one such entry at most.
     *
     * @param stdClass $data Backup data.
     * @param int $cmid New course module id, or 0 for XP without an activity.
     */
    protected function restore_xp(stdClass $data, int $cmid): void {
        global $DB;
        if (!$userid = $this->get_mappingid('user', $data->userid)) {
            return;
        }
        $record = [
            'courseid' => $this->task->get_courseid(),
            'userid' => $userid,
            'cmid' => $cmid,
            'reason' => $data->reason,
        ];
        if ($cmid && $data->reason === 'completion' && $DB->record_exists('format_pathway_xp', $record)) {
            return;
        }
        if ($data->reason === \format_pathway\local\xpimport::REASON && $DB->record_exists('format_pathway_xp', $record)) {
            return;
        }
        $DB->insert_record('format_pathway_xp', (object) ($record + [
            'xp' => (int) $data->xp,
            'bonusxp' => (int) ($data->bonusxp ?? 0),
            'timecreated' => (int) $data->timecreated,
        ]));
    }
}
