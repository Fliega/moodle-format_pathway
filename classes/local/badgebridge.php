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
 * Small bridge that issues Moodle course badges when a learner earns a Pathway achievement.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class badgebridge {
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
     * Whether Moodle badges and course badges are switched on for the site.
     *
     * @return bool
     */
    public static function badges_enabled(): bool {
        global $CFG;
        return !empty($CFG->enablebadges) && !empty($CFG->badges_allowcoursebadges);
    }

    /**
     * Whether the current user may decide which badges are issued. A link awards the badge, so it takes that permission.
     *
     * @return bool
     */
    public function can_map(): bool {
        return has_capability('moodle/badges:awardbadge', \context_course::instance($this->course->id));
    }

    /**
     * Active course badges that can be mapped.
     *
     * @return string[] Badge name keyed by badge id.
     */
    public function get_available_badges(): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/badgeslib.php');
        [$insql, $params] = $DB->get_in_or_equal([BADGE_STATUS_ACTIVE, BADGE_STATUS_ACTIVE_LOCKED], SQL_PARAMS_NAMED);
        $badges = $DB->get_records_select(
            'badge',
            "courseid = :courseid AND type = :type AND status $insql",
            ['courseid' => $this->course->id, 'type' => BADGE_TYPE_COURSE] + $params,
            'name ASC',
            'id, name'
        );
        $context = \context_course::instance($this->course->id);
        $options = [];
        foreach ($badges as $badge) {
            $options[(int) $badge->id] = format_string($badge->name, true, ['context' => $context]);
        }
        return $options;
    }

    /**
     * The saved mapping.
     *
     * @return int[] Moodle badge id keyed by Pathway achievement key.
     */
    public function get_map(): array {
        global $DB;
        return array_map('intval', $DB->get_records_menu(
            'format_pathway_badgemap',
            ['courseid' => $this->course->id],
            '',
            'badgekey, badgeid'
        ));
    }

    /**
     * Saves the mapping. Unknown achievements and badges that are not active course badges are dropped.
     *
     * @param int[] $map Moodle badge id (0 for none) keyed by achievement key.
     */
    public function set_map(array $map): void {
        global $DB;
        $available = $this->get_available_badges();
        foreach (engine::BADGES as $key) {
            $badgeid = (int) ($map[$key] ?? 0);
            $row = ['courseid' => $this->course->id, 'badgekey' => $key];
            $existing = $DB->get_record('format_pathway_badgemap', $row);
            if ($badgeid <= 0 || !isset($available[$badgeid])) {
                $DB->delete_records('format_pathway_badgemap', $row);
            } else if ($existing) {
                $existing->badgeid = $badgeid;
                $DB->update_record('format_pathway_badgemap', $existing);
            } else {
                $DB->insert_record('format_pathway_badgemap', (object) ($row + ['badgeid' => $badgeid]));
            }
        }
    }

    /**
     * Issues the mapped Moodle badges for newly earned achievements.
     *
     * @param int $userid The learner.
     * @param string[] $badgekeys Newly earned achievement keys.
     * @return int Number of Moodle badges issued.
     */
    public function issue(int $userid, array $badgekeys): int {
        global $CFG;
        if (!self::badges_enabled()) {
            return 0;
        }
        require_once($CFG->libdir . '/badgeslib.php');
        $map = $this->get_map();
        $class = class_exists('\\core_badges\\badge') ? '\\core_badges\\badge' : '\\badge';
        $issued = 0;
        foreach ($badgekeys as $key) {
            if (empty($map[$key])) {
                continue;
            }
            try {
                $badge = new $class($map[$key]);
                if ((int) $badge->courseid !== (int) $this->course->id) {
                    continue;
                }
                if ($badge->is_active() && !$badge->is_issued($userid)) {
                    $badge->issue($userid);
                    $issued++;
                }
            } catch (\Throwable $exception) {
                debugging(
                    'format_pathway could not issue badge ' . $map[$key] . ': ' . $exception->getMessage(),
                    DEBUG_DEVELOPER
                );
            }
        }
        return $issued;
    }
}
