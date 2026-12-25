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

use stdClass;

/**
 * Imports the points learners have in the Level Up XP block into the XP ledger of a course.
 *
 * Every learner has at most one imported entry. It counts for the total, the level and the all time leaderboard, but it
 * was not earned on the day of the import: streaks, daily goals, weekly figures and team challenges leave it out.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class xpimport {
    /** @var string Reason of imported entries in the XP ledger. */
    public const REASON = 'import';

    /** @var string Import for every learner with points, in addition to the XP they earned in Pathway. */
    public const MODE_ADD = 'add';

    /** @var string Import only for learners who have not earned XP in Pathway yet. */
    public const MODE_NEW = 'new';

    /** @var int Highest conversion rate in percent. */
    public const MAX_PERCENT = 1000;

    /** @var int Highest amount of XP one learner can get from an import. */
    public const MAX_XP = 10000000;

    /** @var stdClass The course. */
    private stdClass $course;

    /** @var \context_course The course context. */
    private \context_course $context;

    /**
     * Constructor.
     *
     * @param stdClass $course The course record.
     */
    public function __construct(stdClass $course) {
        $this->course = $course;
        $this->context = \context_course::instance($course->id);
    }

    /**
     * Whether the current user may import, and points can be read.
     *
     * @return bool
     */
    public function can_import(): bool {
        return levelupxp::is_usable() && has_capability('format/pathway:manage', $this->context) &&
            levelupxp::can_view_points($this->context);
    }

    /**
     * Keeps a conversion rate within its limits.
     *
     * @param int $percent Requested rate in percent.
     * @return int
     */
    public static function clean_percent(int $percent): int {
        return min(max($percent, 1), self::MAX_PERCENT);
    }

    /**
     * Returns a known mode.
     *
     * @param string $mode Requested mode.
     * @return string One of the MODE constants.
     */
    public static function clean_mode(string $mode): string {
        return $mode === self::MODE_NEW ? self::MODE_NEW : self::MODE_ADD;
    }

    /**
     * Converts points of the block to XP.
     *
     * @param int $points Points in the block.
     * @param int $percent Conversion rate in percent.
     * @return int
     */
    public static function convert(int $points, int $percent): int {
        return (int) min(self::MAX_XP, round(max(0, $points) * self::clean_percent($percent) / 100));
    }

    /**
     * What an import would do for each learner with points in the block, sorted by name.
     *
     * @param int $groupid Restrict to a group, 0 for everyone, dashboard::NO_GROUP for nobody.
     * @param int $percent Conversion rate in percent.
     * @param string $mode One of the MODE constants.
     * @return array[] userid, name, points, earned, imported, import, total, level and skipped keys.
     */
    public function get_rows(int $groupid, int $percent, string $mode): array {
        $points = levelupxp::get_points((int) $this->course->id);
        if (!$points) {
            return [];
        }
        $ledger = $this->get_ledger();
        $rows = [];
        foreach ((new dashboard($this->course))->get_learner_users($groupid) as $user) {
            if (!isset($points[$user->id])) {
                continue;
            }
            $current = $ledger[$user->id] ?? null;
            $earned = $current ? (int) $current->earned : 0;
            $imported = $current ? (int) $current->imported : 0;
            $xp = self::convert($points[$user->id], $percent);
            $skipped = $xp === 0 || ($mode === self::MODE_NEW && $current && (int) $current->earnedcount > 0);
            $total = $earned + ($skipped ? $imported : $xp);
            $rows[] = [
                'userid' => (int) $user->id,
                'name' => fullname($user),
                'points' => $points[$user->id],
                'earned' => $earned,
                'imported' => $imported,
                'import' => $skipped ? 0 : $xp,
                'total' => $total,
                'level' => engine::level_for_xp($total)['level'],
                'skipped' => $skipped,
            ];
        }
        return $rows;
    }

    /**
     * Imports the points. A learner who already has an imported entry gets the new amount instead of a second entry.
     *
     * @param int $groupid Restrict to a group, 0 for everyone, dashboard::NO_GROUP for nobody.
     * @param int $percent Conversion rate in percent.
     * @param string $mode One of the MODE constants.
     * @return int Number of learners who got XP.
     */
    public function import(int $groupid, int $percent, string $mode): int {
        return $this->with_lock(function () use ($groupid, $percent, $mode): int {
            global $DB;
            $now = time();
            $entries = [];
            foreach ($this->get_rows($groupid, $percent, $mode) as $row) {
                if ($row['skipped']) {
                    continue;
                }
                $entries[$row['userid']] = (object) [
                    'courseid' => $this->course->id,
                    'userid' => $row['userid'],
                    'cmid' => 0,
                    'xp' => $row['import'],
                    'bonusxp' => 0,
                    'reason' => self::REASON,
                    'timecreated' => $now,
                ];
            }
            if (!$entries) {
                return 0;
            }
            $transaction = $DB->start_delegated_transaction();
            foreach (array_chunk(array_keys($entries), 1000) as $userids) {
                [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
                $DB->delete_records_select(
                    'format_pathway_xp',
                    "courseid = :courseid AND reason = :reason AND userid $insql",
                    ['courseid' => $this->course->id, 'reason' => self::REASON] + $params
                );
            }
            $DB->insert_records('format_pathway_xp', array_values($entries));
            $transaction->allow_commit();

            \format_pathway\event\xp_imported::create([
                'context' => $this->context,
                'other' => ['learners' => count($entries), 'percent' => self::clean_percent($percent)],
            ])->trigger();
            return count($entries);
        });
    }

    /**
     * Number of learners with imported XP.
     *
     * @param int $groupid Restrict to a group, 0 for everyone, dashboard::NO_GROUP for nobody.
     * @return int
     */
    public function count_imported(int $groupid): int {
        global $DB;
        [$select, $params] = $this->get_imported_select($groupid);
        return $DB->count_records_select('format_pathway_xp', $select, $params, 'COUNT(DISTINCT userid)');
    }

    /**
     * Removes imported XP again. XP earned in Pathway stays, and so do achievements.
     *
     * @param int $groupid Restrict to a group, 0 for everyone, dashboard::NO_GROUP for nobody.
     * @return int Number of learners whose imported XP was removed.
     */
    public function undo(int $groupid): int {
        return $this->with_lock(function () use ($groupid): int {
            global $DB;
            $count = $this->count_imported($groupid);
            if (!$count) {
                return 0;
            }
            [$select, $params] = $this->get_imported_select($groupid);
            $DB->delete_records_select('format_pathway_xp', $select, $params);
            \format_pathway\event\xp_import_removed::create([
                'context' => $this->context,
                'other' => ['learners' => $count],
            ])->trigger();
            return $count;
        });
    }

    /**
     * XP of everybody in the course, earned and imported apart.
     *
     * @return stdClass[] earned, earnedcount and imported fields, keyed by user id.
     */
    private function get_ledger(): array {
        global $DB;
        return $DB->get_records_sql(
            'SELECT userid,
                    SUM(CASE WHEN reason <> :reason1 THEN xp ELSE 0 END) AS earned,
                    SUM(CASE WHEN reason <> :reason2 THEN 1 ELSE 0 END) AS earnedcount,
                    SUM(CASE WHEN reason = :reason3 THEN xp ELSE 0 END) AS imported
               FROM {format_pathway_xp}
              WHERE courseid = :courseid
           GROUP BY userid',
            [
                'reason1' => self::REASON,
                'reason2' => self::REASON,
                'reason3' => self::REASON,
                'courseid' => $this->course->id,
            ]
        );
    }

    /**
     * Condition for the imported entries of a group. People who left the course are included.
     *
     * @param int $groupid Group id, 0 for everyone, dashboard::NO_GROUP for nobody.
     * @return array SQL and its parameters.
     */
    private function get_imported_select(int $groupid): array {
        $select = 'courseid = :courseid AND reason = :reason';
        $params = ['courseid' => $this->course->id, 'reason' => self::REASON];
        if ($groupid) {
            // The value for "no group" matches no group, so nobody is selected.
            $select .= ' AND userid IN (SELECT gm.userid FROM {groups_members} gm WHERE gm.groupid = :groupid)';
            $params['groupid'] = $groupid;
        }
        return [$select, $params];
    }

    /**
     * Runs one change at a time for each course, so that two teachers cannot create two entries for a learner.
     *
     * @param callable $work The change.
     * @return int Result of the change.
     */
    private function with_lock(callable $work): int {
        $lock = \core\lock\lock_config::get_lock_factory('format_pathway')->get_lock('xpimport_' . $this->course->id, 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }
}
