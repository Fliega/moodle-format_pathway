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

namespace format_pathway\output\courseformat;

use core_courseformat\output\local\content as content_base;
use format_pathway\local\manager;
use format_pathway\local\teamwork;
use renderer_base;

/**
 * Course content widget. Students see the pathway; editors see the standard editing UI.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class content extends content_base {
    /**
     * Template name: the pathway for learners, the core template while editing.
     *
     * @param renderer_base $renderer The renderer.
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        if ($this->format->show_editor()) {
            return parent::get_template_name($renderer);
        }
        return 'format_pathway/local/content';
    }

    /**
     * Exports the template context.
     *
     * @param renderer_base $output The renderer.
     * @return \stdClass|array
     */
    public function export_for_template(renderer_base $output) {
        global $USER;
        if ($this->format->show_editor()) {
            return parent::export_for_template($output);
        }

        $course = $this->format->get_course();
        $manager = new manager($course, (int) $USER->id);
        $participant = $manager->is_participant();
        $path = $manager->get_path();
        $reviewitems = $participant ? $manager->get_review_items() : [];
        $plan = $participant ? $manager->get_plan_view($path, $reviewitems) : null;
        $summary = $manager->get_summary($plan ? (int) $plan['dailygoal'] : null);
        if ($participant) {
            $manager->check_achievements($path);
        }
        $badges = $manager->get_badges();
        $board = $manager->get_leaderboard();
        $challenge = (new teamwork($course))->get_active_view((int) $USER->id);

        $goal = (int) $summary['goal'];
        $goalvalues = array_unique(array_merge([10, 20, 30, 50, 100], [$goal]));
        sort($goalvalues);
        $goaloptions = array_map(static function (int $value) use ($goal): array {
            return ['value' => $value, 'selected' => $value === $goal];
        }, $goalvalues);

        return [
            'courseid' => (int) $course->id,
            'isparticipant' => $participant,
            'summary' => $summary,
            'units' => $path['units'],
            'hasunits' => !empty($path['units']),
            'next' => $path['next'],
            'hasnext' => $path['next'] !== null,
            'allcomplete' => !empty($path['units']) && $path['next'] === null && $path['total'] === $path['done'],
            'reviewitems' => $reviewitems,
            'hasreviews' => !empty($reviewitems),
            'duecount' => count(array_filter($reviewitems, static fn(array $item): bool => $item['isdue'])),
            'plan' => $plan,
            'hasplan' => $plan !== null,
            'plantarget' => $plan['targetvalue'] ?? '',
            'mindate' => $manager->get_today(),
            'maxdate' => $manager->get_last_plan_day(),
            'goaloptions' => $goaloptions,
            'badges' => $badges['items'],
            'badgesearned' => $badges['earned'],
            'badgestotal' => $badges['total'],
            'boardenabled' => $participant && $board['enabled'],
            'boardjoined' => $board['joined'],
            'boardnickname' => $board['nickname'],
            'weekly' => $board['weekly'],
            'alltime' => $board['alltime'],
            'haschallenge' => $challenge !== null,
            'challenge' => $challenge,
            'candashboard' => has_capability('format/pathway:viewdashboard', \context_course::instance($course->id)),
            'dashboardurl' => (new \moodle_url('/course/format/pathway/dashboard.php', ['courseid' => $course->id]))->out(false),
        ];
    }
}
