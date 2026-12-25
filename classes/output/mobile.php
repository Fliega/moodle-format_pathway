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

namespace format_pathway\output;

use format_pathway\local\manager;
use format_pathway\local\teamwork;

/**
 * Content for the Pathway tab in the Moodle App.
 *
 * The app compiles a template as Angular code, so names people have written must never be part of it: a name such as
 * {{1+1}} would be calculated. They travel as data, and the template only refers to them.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mobile {
    /** @var string[] Icon of the app for each state of a node. */
    private const STATE_ICONS = [
        'done' => 'fas-check',
        'weak' => 'fas-rotate-right',
        'locked' => 'fas-lock',
        'current' => 'fas-play',
        'todo' => 'fas-star',
    ];

    /**
     * Limits the tab to the courses of the user that have this format.
     *
     * @param array $args Arguments from the app, not used.
     * @return array Restriction for the app.
     */
    public static function mobile_init(array $args): array {
        global $USER;
        $courses = array_filter(
            enrol_get_users_courses((int) $USER->id, true, 'format'),
            static fn(\stdClass $course): bool => $course->format === 'pathway'
        );
        return [
            'templates' => [],
            'javascript' => '',
            'otherdata' => [],
            'files' => [],
            'restrict' => ['courses' => array_map('intval', array_column($courses, 'id'))],
        ];
    }

    /**
     * Course tab: progress, the trail, weak spots due, achievements and the active team challenge.
     *
     * @param array $args Arguments from the app, including courseid.
     * @return array Template definition for the app.
     */
    public static function mobile_course_overview(array $args): array {
        global $OUTPUT;

        $courseid = (int) $args['courseid'];
        \core_external\external_api::validate_context(\context_course::instance($courseid));
        $course = get_course($courseid);

        $ispathway = $course->format === 'pathway';
        $view = $ispathway ? self::get_view($course) : ['courseid' => $courseid];
        return [
            'templates' => [
                [
                    'id' => 'main',
                    'html' => $OUTPUT->render_from_template(
                        'format_pathway/mobile_course_overview',
                        ['ispathway' => $ispathway]
                    ),
                ],
            ],
            'javascript' => '',
            'otherdata' => ['view' => json_encode($view, JSON_INVALID_UTF8_SUBSTITUTE)],
            'files' => [],
        ];
    }

    /**
     * Everything the tab shows for the current user.
     *
     * @param \stdClass $course The course.
     * @return array
     */
    private static function get_view(\stdClass $course): array {
        global $USER;
        $manager = new manager($course, (int) $USER->id);
        $participant = $manager->is_participant();
        $path = $manager->get_path();
        if ($participant) {
            $manager->check_achievements($path);
        }
        $items = $participant ? $manager->get_review_items() : [];
        $plan = $participant ? $manager->get_plan_view($path, $items) : null;
        $badges = $manager->get_badges();
        $summary = $manager->get_summary($plan ? (int) $plan['dailygoal'] : null);

        return [
            'courseid' => (int) $course->id,
            'summary' => self::export_summary($summary),
            'next' => $path['next'],
            'allcomplete' => $path['units'] && $path['next'] === null && $path['total'] === $path['done'],
            'reviews' => array_values(array_map(
                static fn(array $item): array => ['cmid' => $item['cmid'], 'name' => $item['name']],
                array_filter($items, static fn(array $item): bool => $item['isdue'])
            )),
            'units' => array_map([self::class, 'export_unit'], $path['units']),
            'challenge' => self::export_challenge((new teamwork($course))->get_active_view((int) $USER->id)),
            'badgesearned' => get_string('badgesearned', 'format_pathway', $badges),
            'badges' => array_values(array_map(
                static fn(array $badge): array => [
                    'name' => $badge['name'],
                    'earned' => get_string('earnedon', 'format_pathway', $badge['earneddate']),
                ],
                array_filter($badges['items'], static fn(array $badge): bool => $badge['earned'])
            )),
        ];
    }

    /**
     * Texts for level, streak and daily goal.
     *
     * @param array $summary Result of manager::get_summary().
     * @return array
     */
    private static function export_summary(array $summary): array {
        return [
            'level' => get_string('level', 'format_pathway', $summary['level']),
            'levelnumber' => $summary['level'],
            'xptonext' => get_string('xptonext', 'format_pathway', $summary['xptonext']),
            'streak' => get_string('streakdays', 'format_pathway', $summary['streak']),
            'goal' => $summary['goalreached'] ? get_string('goalreached', 'format_pathway') :
                get_string('goalprogress', 'format_pathway', ['xp' => $summary['xptoday'], 'goal' => $summary['goal']]),
        ];
    }

    /**
     * One unit of the trail.
     *
     * @param array $unit Unit from manager::get_path().
     * @return array
     */
    private static function export_unit(array $unit): array {
        return [
            'name' => $unit['name'],
            'progress' => get_string('unitprogress', 'format_pathway', ['done' => $unit['done'], 'total' => $unit['total']]),
            'nodes' => array_map(static fn(array $node): array => [
                'cmid' => $node['cmid'],
                'name' => $node['name'],
                'url' => $node['hasurl'] ? $node['url'] : '',
                'icon' => self::STATE_ICONS[$node['state']],
                'statelabel' => $node['statelabel'],
                'classes' => 'pathway-app-node is-' . $node['state'] . ' pos-' . $node['pos'],
                'canflag' => $node['canflag'],
                'isflagged' => $node['isflagged'],
            ], $unit['nodes']),
        ];
    }

    /**
     * The active team challenge.
     *
     * @param array|null $challenge Result of teamwork::get_active_view().
     * @return array|null
     */
    private static function export_challenge(?array $challenge): ?array {
        if ($challenge === null) {
            return null;
        }
        return [
            'name' => $challenge['name'],
            'progress' => $challenge['goalreached'] ? get_string('challengereached', 'format_pathway') :
                get_string(
                    'challengeprogress',
                    'format_pathway',
                    ['xp' => $challenge['totalxp'], 'goal' => $challenge['goalxp']]
                ),
            'boost' => $challenge['hasboost'] ? get_string('challengeboost', 'format_pathway', $challenge['boost']) : '',
        ];
    }
}
