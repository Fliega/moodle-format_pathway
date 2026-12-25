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
 * Backup support for the Pathway course format.
 *
 * @package    format_pathway
 * @category   backup
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds Pathway course settings and learner progress to course and activity backups.
 *
 * Course level: team challenges and the badge map (always), plus learner study plans, earned
 * achievements, leaderboard membership and XP without an activity when user data is included. That XP was
 * mostly earned in activities that have been deleted since.
 * Activity level: XP earned on the activity and its weak spot review state, when user data is included.
 *
 * @package    format_pathway
 * @category   backup
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_format_pathway_plugin extends backup_format_plugin {
    /**
     * Defines the course level structure.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element(null, $this->get_format_condition(), 'pathway');
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        $challenges = new backup_nested_element('pathway_challenges');
        $challenge = new backup_nested_element(
            'pathway_challenge',
            ['id'],
            ['name', 'timestart', 'timeend', 'goalxp', 'multiplier', 'timecreated']
        );
        $wrapper->add_child($challenges);
        $challenges->add_child($challenge);
        $challenge->set_source_table('format_pathway_challenge', ['courseid' => backup::VAR_COURSEID], 'id ASC');

        $badgemaps = new backup_nested_element('pathway_badgemaps');
        $badgemap = new backup_nested_element('pathway_badgemap', ['id'], ['badgekey', 'badgeid']);
        $wrapper->add_child($badgemaps);
        $badgemaps->add_child($badgemap);
        $badgemap->set_source_table('format_pathway_badgemap', ['courseid' => backup::VAR_COURSEID], 'id ASC');

        if (!$this->get_setting_value('users')) {
            return $plugin;
        }

        $xps = new backup_nested_element('pathway_xps');
        $xp = new backup_nested_element('pathway_xp', ['id'], ['userid', 'xp', 'bonusxp', 'reason', 'timecreated']);
        $wrapper->add_child($xps);
        $xps->add_child($xp);
        $xp->set_source_sql(
            // Activities that are still being deleted are not part of a backup, so their XP belongs here as well.
            'SELECT x.id, x.userid, x.xp, x.bonusxp, x.reason, x.timecreated
               FROM {format_pathway_xp} x
          LEFT JOIN {course_modules} cm ON cm.id = x.cmid AND cm.course = x.courseid AND cm.deletioninprogress = 0
              WHERE x.courseid = ? AND cm.id IS NULL
           ORDER BY x.id ASC',
            [backup::VAR_COURSEID]
        );
        $xp->annotate_ids('user', 'userid');

        $plans = new backup_nested_element('pathway_plans');
        $plan = new backup_nested_element(
            'pathway_plan',
            ['id'],
            ['userid', 'targetdate', 'dailygoal', 'timecreated', 'timemodified']
        );
        $wrapper->add_child($plans);
        $plans->add_child($plan);
        $plan->set_source_table('format_pathway_plan', ['courseid' => backup::VAR_COURSEID], 'id ASC');
        $plan->annotate_ids('user', 'userid');

        $badges = new backup_nested_element('pathway_badges');
        $badge = new backup_nested_element('pathway_badge', ['id'], ['userid', 'badgekey', 'timecreated']);
        $wrapper->add_child($badges);
        $badges->add_child($badge);
        $badge->set_source_table('format_pathway_badge', ['courseid' => backup::VAR_COURSEID], 'id ASC');
        $badge->annotate_ids('user', 'userid');

        $boards = new backup_nested_element('pathway_boards');
        $board = new backup_nested_element('pathway_board', ['id'], ['userid', 'nickname', 'timecreated']);
        $wrapper->add_child($boards);
        $boards->add_child($board);
        $board->set_source_table('format_pathway_board', ['courseid' => backup::VAR_COURSEID], 'id ASC');
        $board->annotate_ids('user', 'userid');

        return $plugin;
    }

    /**
     * Defines the activity level structure: learner XP and weak spots tied to one course module.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure() {
        $plugin = $this->get_plugin_element(null, $this->get_format_condition(), 'pathway');
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        if (!$this->get_setting_value('userinfo')) {
            return $plugin;
        }

        $xps = new backup_nested_element('pathway_xps');
        $xp = new backup_nested_element('pathway_xp', ['id'], ['userid', 'xp', 'bonusxp', 'reason', 'timecreated']);
        $wrapper->add_child($xps);
        $xps->add_child($xp);
        $xp->set_source_table('format_pathway_xp', ['cmid' => backup::VAR_MODID], 'id ASC');
        $xp->annotate_ids('user', 'userid');

        $reviews = new backup_nested_element('pathway_reviews');
        $review = new backup_nested_element(
            'pathway_review',
            ['id'],
            ['userid', 'box', 'nextreview', 'reason', 'timecreated', 'timemodified']
        );
        $wrapper->add_child($reviews);
        $reviews->add_child($review);
        $review->set_source_table('format_pathway_review', ['cmid' => backup::VAR_MODID], 'id ASC');
        $review->annotate_ids('user', 'userid');

        return $plugin;
    }
}
