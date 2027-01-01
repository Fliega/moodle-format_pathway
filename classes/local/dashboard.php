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
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard {
    /** @var string Capability that identifies learners. */
    private const LEARNER_CAPABILITY = 'moodle/course:isincompletionreports';

    /** @var int Group id for a teacher who may not see any group: every table stays empty. */
    public const NO_GROUP = -1;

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
     * The groups the current user may choose from, with everyone (0) first when that is allowed.
     *
     * With separate groups, teachers who cannot access all groups only get their own ones.
     *
     * @return string[] Group names keyed by group id, empty when the user may not see anybody.
     */
    public function get_group_options(): array {
        global $USER;
        $separate = (int) groups_get_course_groupmode($this->course) === SEPARATEGROUPS &&
            !has_capability('moodle/site:accessallgroups', $this->context);
        $options = $separate ? [] : [0 => get_string('allparticipants')];
        foreach (groups_get_all_groups($this->course->id, $separate ? (int) $USER->id : 0, 0, 'g.*', false, true) as $group) {
            $options[(int) $group->id] = format_string($group->name, true, ['context' => $this->context]);
        }
        return $options;
    }

    /**
     * The group to show: the requested one if the current user may see it, otherwise the first choice they have.
     *
     * @param int $requested Requested group id, 0 for everyone.
     * @return int Group id, 0 for everyone or NO_GROUP.
     */
    public function get_visible_group(int $requested): int {
        $options = $this->get_group_options();
        if (isset($options[$requested])) {
            return $requested;
        }
        return $options ? (int) array_key_first($options) : self::NO_GROUP;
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
     * @param int $groupid Restrict to a group, 0 for everyone, NO_GROUP for nobody.
     * @return array[]
     */
    public function get_hotspots(int $groupid = 0): array {
        global $DB;
        if ($groupid === self::NO_GROUP) {
            return [];
        }
        // The same people as in the table of learners: who has left or is suspended is not counted.
        [$people, $params] = get_enrolled_sql($this->context, self::LEARNER_CAPABILITY, $groupid, true);
        $params += ['courseid' => $this->course->id, 'now' => time()];
        $sql = "SELECT r.cmid, COUNT(DISTINCT r.userid) AS learners, AVG(r.box) AS avgbox,
                       SUM(CASE WHEN r.reason = 'failed' THEN 1 ELSE 0 END) AS failedcount,
                       SUM(CASE WHEN r.reason = 'lowgrade' THEN 1 ELSE 0 END) AS lowcount,
                       SUM(CASE WHEN r.reason = 'manual' THEN 1 ELSE 0 END) AS manualcount,
                       SUM(CASE WHEN r.nextreview <= :now THEN 1 ELSE 0 END) AS duecount
                  FROM {format_pathway_review} r
                  JOIN ($people) people ON people.id = r.userid
                 WHERE r.courseid = :courseid
              GROUP BY r.cmid
              ORDER BY learners DESC, r.cmid ASC";
        $records = $DB->get_records_sql($sql, $params);
        if (!$records) {
            return [];
        }

        $classsize = max(1, count_enrolled_users($this->context, self::LEARNER_CAPABILITY, $groupid, true));
        $cms = get_fast_modinfo($this->course)->get_cms();
        $rows = [];
        foreach ($records as $record) {
            // With the recycle bin on, a deleted activity stays in the course until a task has removed it.
            if (!isset($cms[$record->cmid]) || $cms[$record->cmid]->deletioninprogress) {
                continue;
            }
            $cm = $cms[$record->cmid];
            if (!$cm->uservisible) {
                // Not everybody who may open the dashboard may know about hidden activities.
                continue;
            }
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
     * The learners of the course with an active enrolment, sorted by name.
     *
     * @param int $groupid Restrict to a group, 0 for everyone, NO_GROUP for nobody.
     * @return stdClass[] User records keyed by id.
     */
    public function get_learner_users(int $groupid = 0): array {
        if ($groupid === self::NO_GROUP) {
            return [];
        }
        return get_enrolled_users(
            $this->context,
            self::LEARNER_CAPABILITY,
            $groupid,
            'u.*',
            'u.lastname ASC, u.firstname ASC, u.id ASC',
            0,
            0,
            true
        );
    }

    /**
     * Learners with their XP, activity and weak spot counts; those needing attention come first.
     *
     * @param int $groupid Restrict to a group, 0 for everyone, NO_GROUP for nobody.
     * @return array[]
     */
    public function get_learners(int $groupid = 0): array {
        global $DB;
        if ($groupid === self::NO_GROUP) {
            return [];
        }
        $users = $this->get_learner_users($groupid);
        if (!$users) {
            return [];
        }
        $xp = $DB->get_records_sql(
            'SELECT userid, SUM(xp) AS totalxp, MAX(CASE WHEN reason <> :import THEN timecreated ELSE 0 END) AS lastactive
               FROM {format_pathway_xp} WHERE courseid = :courseid GROUP BY userid',
            ['courseid' => $this->course->id, 'import' => xpimport::REASON]
        );
        $reviews = $DB->get_records_sql(
            'SELECT userid, COUNT(1) AS weak, SUM(CASE WHEN nextreview <= :now THEN 1 ELSE 0 END) AS due
               FROM {format_pathway_review} WHERE courseid = :courseid GROUP BY userid',
            ['courseid' => $this->course->id, 'now' => time()]
        );

        $weekago = time() - WEEKSECS;
        $rows = [];
        foreach ($users as $user) {
            // Imported XP is part of the total, but says nothing about activity in this course.
            $last = isset($xp[$user->id]) ? (int) $xp[$user->id]->lastactive : 0;
            $started = $last > 0;
            $due = isset($reviews[$user->id]) ? (int) $reviews[$user->id]->due : 0;
            $rows[] = [
                'userid' => (int) $user->id,
                'name' => fullname($user),
                'xp' => isset($xp[$user->id]) ? (int) $xp[$user->id]->totalxp : 0,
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
     * @param int $groupid Restrict to a group, 0 for everyone, NO_GROUP for nobody.
     * @return array
     */
    public function get_summary(array $learners, int $groupid = 0): array {
        global $DB;
        $params = ['courseid' => $this->course->id, 'since' => time() - WEEKSECS, 'import' => xpimport::REASON];
        $join = $this->group_join($groupid, 'x.userid', $params);
        $xpweek = (int) $DB->get_field_sql(
            "SELECT COALESCE(SUM(x.xp), 0) FROM {format_pathway_xp} x $join
              WHERE x.courseid = :courseid AND x.timecreated >= :since AND x.reason <> :import",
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
     * @param int $groupid Restrict to a group, 0 for everyone, NO_GROUP for nobody.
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
