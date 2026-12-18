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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teamwork {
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
     * @return int The new challenge id.
     */
    public function create_challenge(string $name, int $timestart, int $timeend, int $goalxp): int {
        global $DB;
        $name = \core_text::substr(trim($name), 0, 100);
        if ($name === '' || $timeend <= $timestart || $goalxp < 1) {
            throw new \moodle_exception('invalidchallenge', 'format_pathway');
        }
        return $DB->insert_record('format_pathway_challenge', (object) [
            'courseid' => $this->course->id,
            'name' => $name,
            'timestart' => $timestart,
            'timeend' => $timeend,
            'goalxp' => $goalxp,
            'timecreated' => time(),
        ]);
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
     * Class total and team standings for a challenge.
     *
     * @param stdClass $challenge The challenge record.
     * @param int $userid The viewing learner, used to highlight their team.
     * @return array
     */
    public function get_progress(stdClass $challenge, int $userid): array {
        global $DB;
        $window = ['start' => (int) $challenge->timestart, 'end' => (int) $challenge->timeend];
        $total = (int) $DB->get_field_sql(
            'SELECT COALESCE(SUM(xp), 0) FROM {format_pathway_xp}
              WHERE courseid = :courseid AND timecreated >= :start AND timecreated <= :end',
            ['courseid' => $this->course->id] + $window
        );

        $sql = "SELECT g.id, g.name, COALESCE(SUM(x.xp), 0) AS totalxp, COUNT(DISTINCT gm.userid) AS members
                  FROM {groups} g
                  JOIN {groups_members} gm ON gm.groupid = g.id
             LEFT JOIN {format_pathway_xp} x
                       ON x.userid = gm.userid AND x.courseid = g.courseid
                          AND x.timecreated >= :start AND x.timecreated <= :end
                 WHERE g.courseid = :courseid
              GROUP BY g.id, g.name
              ORDER BY totalxp DESC, g.name ASC";
        $groups = $DB->get_records_sql($sql, ['courseid' => $this->course->id] + $window);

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
        return [
            'id' => (int) $challenge->id,
            'name' => format_string($challenge->name, true, ['context' => $context]),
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
                'name' => format_string($record->name, true, ['context' => $context]),
                'start' => userdate((int) $record->timestart, $format),
                'end' => userdate((int) $record->timeend, $format),
                'goalxp' => (int) $record->goalxp,
                'totalxp' => $progress['totalxp'],
                'goalpct' => $progress['goalpct'],
                'status' => get_string('challenge' . $status, 'format_pathway'),
                'isactive' => $status === 'active',
            ];
        }
        return $rows;
    }
}
