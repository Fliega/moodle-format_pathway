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
 * Team challenges: a class-wide XP goal in a time window, with groups ranked against each other.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teamwork {
    /** @var int[] Allowed XP multipliers in percent; 100 means no boost. */
    public const MULTIPLIERS = [100, 150, 200, 300];

    /** @var stdClass The course. */
    private stdClass $course;

    /**
     * Constructor.
     *
     * @param stdClass $course The course record.
     */
    public function __construct(stdClass $course) {
        $this->course = $course;
    }

    /**
     * Creates a challenge.
     *
     * @param string $name Challenge name.
     * @param int $timestart Start timestamp.
     * @param int $timeend End timestamp, after the start.
     * @param int $goalxp Class XP goal, at least 1.
     * @param int $multiplier XP multiplier in percent, one of {@see self::MULTIPLIERS}.
     * @return int The new challenge id.
     */
    public function create_challenge(string $name, int $timestart, int $timeend, int $goalxp, int $multiplier = 100): int {
        global $DB;
        $name = \core_text::substr(trim($name), 0, 100);
        if ($name === '' || $timeend <= $timestart || $goalxp < 1 || !in_array($multiplier, self::MULTIPLIERS, true)) {
            throw new \moodle_exception('invalidchallenge', 'format_pathway');
        }
        return $DB->insert_record('format_pathway_challenge', (object) [
            'courseid' => $this->course->id,
            'name' => $name,
            'timestart' => $timestart,
            'timeend' => $timeend,
            'goalxp' => $goalxp,
            'multiplier' => $multiplier,
            'timecreated' => time(),
        ]);
    }

    /**
     * Name of a challenge as HTML. Moodle would read "p<0.05" as the start of a tag and cut it there, so the name is escaped
     * first, unless it holds the tags of a text in several languages.
     *
     * @param string $name Name as it is stored.
     * @param \context $context Course context.
     * @return string
     */
    public static function format_name(string $name, \context $context): string {
        $islanguages = (bool) preg_match('~<(span|lang)\b[^>]*\blang=~i', $name);
        return format_string($islanguages ? $name : s($name), true, ['context' => $context]);
    }

    /**
     * Deletes a challenge of this course. Earned XP is not affected.
     *
     * @param int $id Challenge id.
     */
    public function delete_challenge(int $id): void {
        global $DB;
        $DB->delete_records('format_pathway_challenge', ['id' => $id, 'courseid' => $this->course->id]);
    }

    /**
     * The challenge running now, the one ending soonest if several overlap.
     *
     * @param int|null $time Time to check, now when omitted.
     * @return stdClass|null
     */
    public function get_active_challenge(?int $time = null): ?stdClass {
        global $DB;
        $time = $time ?? time();
        $records = $DB->get_records_select(
            'format_pathway_challenge',
            'courseid = :courseid AND timestart <= :start AND timeend >= :end',
            ['courseid' => $this->course->id, 'start' => $time, 'end' => $time],
            'timeend ASC, id ASC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : null;
    }

    /**
     * The XP multiplier in force, the highest of all running challenges.
     *
     * @param int|null $time Time to check, now when omitted.
     * @return int Multiplier in percent, 100 when no boost applies.
     */
    public function get_active_multiplier(?int $time = null): int {
        global $DB;
        $time = $time ?? time();
        $multiplier = $DB->get_field_sql(
            'SELECT MAX(multiplier) FROM {format_pathway_challenge}
              WHERE courseid = :courseid AND timestart <= :start AND timeend >= :end',
            ['courseid' => $this->course->id, 'start' => $time, 'end' => $time]
        );
        return max(100, (int) $multiplier);
    }

    /**
     * Adds the bonus of a multiplier to a base XP amount, rounded to whole XP.
     *
     * @param int $xp Base XP.
     * @param int $multiplier Multiplier in percent.
     * @return int Bonus XP, 0 when there is no boost.
     */
    public static function bonus_for(int $xp, int $multiplier): int {
        if ($xp <= 0 || $multiplier <= 100) {
            return 0;
        }
        return (int) round($xp * ($multiplier - 100) / 100);
    }

    /**
     * Display label for a multiplier, such as 1.5x.
     *
     * @param int $multiplier Multiplier in percent.
     * @return string
     */
    public static function multiplier_label(int $multiplier): string {
        return get_string('multipliervalue', 'format_pathway', format_float($multiplier / 100, 1, true, true));
    }

    /**
     * Class total and team standings for a challenge.
     *
     * @param stdClass $challenge The challenge record.
     * @param int $userid The viewing learner, used to highlight their team.
     * @return array
     */
    public function get_progress(stdClass $challenge, int $userid): array {
        global $DB;
        $window = [
            'start' => (int) $challenge->timestart,
            'end' => (int) $challenge->timeend,
            'import' => xpimport::REASON,
        ];
        $total = (int) $DB->get_field_sql(
            'SELECT COALESCE(SUM(xp), 0) FROM {format_pathway_xp}
              WHERE courseid = :courseid AND timecreated >= :start AND timecreated <= :end AND reason <> :import',
            ['courseid' => $this->course->id] + $window
        );

        $visible = array_keys($this->get_visible_groups($userid));
        [$insql, $inparams] = $DB->get_in_or_equal($visible, SQL_PARAMS_NAMED, 'team', true, 0);
        $sql = "SELECT g.id, g.name, COALESCE(SUM(x.xp), 0) AS totalxp, COUNT(DISTINCT gm.userid) AS members
                  FROM {groups} g
                  JOIN {groups_members} gm ON gm.groupid = g.id
             LEFT JOIN {format_pathway_xp} x
                       ON x.userid = gm.userid AND x.courseid = g.courseid
                          AND x.timecreated >= :start AND x.timecreated <= :end AND x.reason <> :import
                 WHERE g.courseid = :courseid AND g.id $insql
              GROUP BY g.id, g.name
              ORDER BY totalxp DESC, g.name ASC";
        $groups = $DB->get_records_sql($sql, ['courseid' => $this->course->id] + $window + $inparams);

        $mine = $DB->get_fieldset_sql(
            'SELECT g.id FROM {groups} g JOIN {groups_members} gm ON gm.groupid = g.id
              WHERE g.courseid = :courseid AND gm.userid = :userid',
            ['courseid' => $this->course->id, 'userid' => $userid]
        );
        $mine = array_map('intval', $mine);

        $xpbygroup = [];
        foreach ($groups as $group) {
            $xpbygroup[(int) $group->id] = (int) $group->totalxp;
        }
        $ranks = engine::rank_rows($xpbygroup);
        $context = \context_course::instance($this->course->id);
        $teams = [];
        foreach ($groups as $group) {
            $teams[] = [
                'rank' => $ranks[(int) $group->id],
                'name' => format_string($group->name, true, ['context' => $context]),
                'xp' => (int) $group->totalxp,
                'members' => (int) $group->members,
                'ismine' => in_array((int) $group->id, $mine, true),
            ];
        }

        $goal = max(1, (int) $challenge->goalxp);
        $multiplier = (int) $challenge->multiplier;
        return [
            'id' => (int) $challenge->id,
            'name' => self::format_name((string) $challenge->name, $context),
            'multiplier' => $multiplier,
            'hasboost' => $multiplier > 100,
            'boost' => self::multiplier_label($multiplier),
            'goalxp' => $goal,
            'totalxp' => $total,
            'goalpct' => min(100, (int) floor($total * 100 / $goal)),
            'goalreached' => $total >= $goal,
            'endsdate' => userdate((int) $challenge->timeend, get_string('strftimedatefullshort', 'langconfig')),
            'hasteams' => !empty($teams),
            'teams' => $teams,
        ];
    }

    /**
     * The groups that compete as teams, as far as the viewer may know about them.
     *
     * Groups that are hidden or not meant for activities are left out. With separate groups, learners only see their own.
     *
     * @param int $userid The viewing learner, 0 for no particular one.
     * @return stdClass[] Groups keyed by id.
     */
    private function get_visible_groups(int $userid): array {
        $separate = $userid && (int) groups_get_course_groupmode($this->course) === SEPARATEGROUPS &&
            !has_capability('moodle/site:accessallgroups', \context_course::instance($this->course->id), $userid);
        return groups_get_all_groups($this->course->id, $separate ? $userid : 0, 0, 'g.*', false, true);
    }

    /**
     * Progress of the active challenge for a learner.
     *
     * @param int $userid The learner.
     * @return array|null Null when no challenge is running.
     */
    public function get_active_view(int $userid): ?array {
        $challenge = $this->get_active_challenge();
        return $challenge ? $this->get_progress($challenge, $userid) : null;
    }

    /**
     * All challenges for the teacher dashboard, newest first.
     *
     * @return array[]
     */
    public function get_challenge_list(): array {
        global $DB;
        $now = time();
        $format = get_string('strftimedatetimeshort', 'langconfig');
        $context = \context_course::instance($this->course->id);
        $records = $DB->get_records(
            'format_pathway_challenge',
            ['courseid' => $this->course->id],
            'timestart DESC, id DESC'
        );
        $rows = [];
        foreach ($records as $record) {
            $progress = $this->get_progress($record, 0);
            $status = $now < $record->timestart ? 'upcoming' : ($now > $record->timeend ? 'ended' : 'active');
            $rows[] = [
                'id' => (int) $record->id,
                'name' => self::format_name((string) $record->name, $context),
                'start' => userdate((int) $record->timestart, $format),
                'end' => userdate((int) $record->timeend, $format),
                'goalxp' => (int) $record->goalxp,
                'hasboost' => $progress['hasboost'],
                'boost' => $progress['boost'],
                'totalxp' => $progress['totalxp'],
                'goalpct' => $progress['goalpct'],
                'status' => get_string('challenge' . $status, 'format_pathway'),
                'isactive' => $status === 'active',
            ];
        }
        return $rows;
    }
}
