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
 * Class-wide data for the teacher dashboard.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard {
    /** @var string Capability that identifies learners. */
    private const LEARNER_CAPABILITY = 'moodle/course:isincompletionreports';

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
     * Join restricting a query to the members of a group.
     *
     * @param int $groupid Group id, 0 for no restriction.
     * @param string $useralias Column holding the user id.
     * @param array $params Query parameters, extended when a group applies.
     * @return string
     */
    private function group_join(int $groupid, string $useralias, array &$params): string {
        if (!$groupid) {
            return '';
        }
        $params['dashgroupid'] = $groupid;
        return "JOIN {groups_members} dgm ON dgm.userid = $useralias AND dgm.groupid = :dashgroupid";
    }

    /**
     * Activities ranked by how many learners are struggling with them.
     *
     * @param int $groupid Restrict to a group, 0 for everyone.
     * @return array[]
     */
    public function get_hotspots(int $groupid = 0): array {
        global $DB;
        $params = ['courseid' => $this->course->id, 'now' => time()];
        $join = $this->group_join($groupid, 'r.userid', $params);
        $sql = "SELECT r.cmid, COUNT(DISTINCT r.userid) AS learners, AVG(r.box) AS avgbox,
                       SUM(CASE WHEN r.reason = 'failed' THEN 1 ELSE 0 END) AS failedcount,
                       SUM(CASE WHEN r.reason = 'lowgrade' THEN 1 ELSE 0 END) AS lowcount,
                       SUM(CASE WHEN r.reason = 'manual' THEN 1 ELSE 0 END) AS manualcount,
                       SUM(CASE WHEN r.nextreview <= :now THEN 1 ELSE 0 END) AS duecount
                  FROM {format_pathway_review} r $join
                 WHERE r.courseid = :courseid
              GROUP BY r.cmid
              ORDER BY learners DESC, r.cmid ASC";
        $records = $DB->get_records_sql($sql, $params);
        if (!$records) {
            return [];
        }

        $classsize = max(1, count_enrolled_users($this->context, self::LEARNER_CAPABILITY, $groupid));
        $cms = get_fast_modinfo($this->course)->get_cms();
        $rows = [];
        foreach ($records as $record) {
            if (!isset($cms[$record->cmid])) {
                continue;
            }
            $cm = $cms[$record->cmid];
            $rows[] = [
                'cmid' => (int) $record->cmid,
                'name' => $cm->get_formatted_name(),
                'url' => $cm->url ? $cm->url->out(false) : '',
                'learners' => (int) $record->learners,
                'share' => min(100, (int) floor($record->learners * 100 / $classsize)),
                'failed' => (int) $record->failedcount,
                'lowgrade' => (int) $record->lowcount,
                'manual' => (int) $record->manualcount,
                'due' => (int) $record->duecount,
                'avgbox' => round((float) $record->avgbox, 1),
            ];
        }
        return $rows;
    }

    /**
     * Learners with their XP, activity and weak spot counts; those needing attention come first.
     *
     * @param int $groupid Restrict to a group, 0 for everyone.
     * @return array[]
     */
    public function get_learners(int $groupid = 0): array {
        global $DB;
        $users = get_enrolled_users(
            $this->context,
            self::LEARNER_CAPABILITY,
            $groupid,
            'u.*',
            'u.lastname ASC, u.firstname ASC',
            0,
            0,
            true
        );
        if (!$users) {
            return [];
        }
        $xp = $DB->get_records_sql(
            'SELECT userid, SUM(xp) AS totalxp, MAX(timecreated) AS lastactive
               FROM {format_pathway_xp} WHERE courseid = :courseid GROUP BY userid',
            ['courseid' => $this->course->id]
        );
        $reviews = $DB->get_records_sql(
            'SELECT userid, COUNT(1) AS weak, SUM(CASE WHEN nextreview <= :now THEN 1 ELSE 0 END) AS due
               FROM {format_pathway_review} WHERE courseid = :courseid GROUP BY userid',
            ['courseid' => $this->course->id, 'now' => time()]
        );

        $weekago = time() - WEEKSECS;
        $rows = [];
        foreach ($users as $user) {
            $started = isset($xp[$user->id]);
            $last = $started ? (int) $xp[$user->id]->lastactive : 0;
            $due = isset($reviews[$user->id]) ? (int) $reviews[$user->id]->due : 0;
            $rows[] = [
                'userid' => (int) $user->id,
                'name' => fullname($user),
                'xp' => $started ? (int) $xp[$user->id]->totalxp : 0,
                'lastactive' => $started ? userdate($last, get_string('strftimedatefullshort', 'langconfig')) : '',
                'weak' => isset($reviews[$user->id]) ? (int) $reviews[$user->id]->weak : 0,
                'due' => $due,
                'hasdue' => $due > 0,
                'duelabel' => get_string($due === 1 ? 'statusdueone' : 'statusdue', 'format_pathway', $due),
                'isneverstarted' => !$started,
                'isinactive' => $started && $last < $weekago,
            ];
        }
        usort($rows, static function (array $a, array $b): int {
            return [$b['due'], $b['weak']] <=> [$a['due'], $a['weak']];
        });
        return $rows;
    }

    /**
     * Headline numbers.
     *
     * @param array $learners Result of get_learners().
     * @param int $groupid Restrict to a group, 0 for everyone.
     * @return array
     */
    public function get_summary(array $learners, int $groupid = 0): array {
        global $DB;
        $params = ['courseid' => $this->course->id, 'since' => time() - WEEKSECS];
        $join = $this->group_join($groupid, 'x.userid', $params);
        $xpweek = (int) $DB->get_field_sql(
            "SELECT COALESCE(SUM(x.xp), 0) FROM {format_pathway_xp} x $join
              WHERE x.courseid = :courseid AND x.timecreated >= :since",
            $params
        );
        return [
            'learners' => count($learners),
            'withweak' => count(array_filter($learners, static fn(array $row): bool => $row['weak'] > 0)),
            'due' => array_sum(array_column($learners, 'due')),
            'inactive' => count(array_filter(
                $learners,
                static fn(array $row): bool => $row['isinactive'] || $row['isneverstarted']
            )),
            'xpweek' => $xpweek,
        ];
    }

    /**
     * Everything the dashboard shows.
     *
     * @param int $groupid Restrict to a group, 0 for everyone.
     * @return array summary, hotspots and learners keys.
     */
    public function get_all(int $groupid = 0): array {
        $learners = $this->get_learners($groupid);
        return [
            'summary' => $this->get_summary($learners, $groupid),
            'hotspots' => $this->get_hotspots($groupid),
            'learners' => $learners,
        ];
    }
}
