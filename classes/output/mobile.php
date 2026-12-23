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
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mobile {
    /**
     * Course tab: progress, weak spots due, badges and the active team challenge.
     *
     * @param array $args Arguments from the app, including courseid.
     * @return array Template definition for the app.
     */
    public static function mobile_course_overview(array $args): array {
        global $OUTPUT, $USER;

        $courseid = (int) $args['courseid'];
        $course = get_course($courseid);
        \core_external\external_api::validate_context(\context_course::instance($courseid));

        $data = ['courseid' => $courseid, 'ispathway' => $course->format === 'pathway'];
        if ($data['ispathway']) {
            $manager = new manager($course, (int) $USER->id);
            $participant = $manager->is_participant();
            $path = $manager->get_path();
            if ($participant) {
                $manager->check_achievements($path);
            }
            $items = $participant ? $manager->get_review_items() : [];
            $plan = $participant ? $manager->get_plan_view($path, $items) : null;
            $badges = $manager->get_badges();
            $challenge = (new teamwork($course))->get_active_view((int) $USER->id);

            $data += [
                'summary' => $manager->get_summary($plan ? (int) $plan['dailygoal'] : null),
                'hasnext' => $path['next'] !== null,
                'next' => $path['next'],
                'reviews' => array_values(array_filter($items, static fn(array $item): bool => $item['isdue'])),
                'earnedbadges' => array_values(array_filter(
                    $badges['items'],
                    static fn(array $badge): bool => $badge['earned']
                )),
                'badgesearned' => $badges['earned'],
                'badgestotal' => $badges['total'],
                'haschallenge' => $challenge !== null,
                'challenge' => $challenge,
            ];
            $data['hasreviews'] = !empty($data['reviews']);
            $data['hasearnedbadges'] = !empty($data['earnedbadges']);
        }

        return [
            'templates' => [
                ['id' => 'main', 'html' => $OUTPUT->render_from_template('format_pathway/mobile_course_overview', $data)],
            ],
            'javascript' => '',
            'otherdata' => '',
            'files' => [],
        ];
    }
}
