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

use core\message\message;
use core_user;
use moodle_url;
use stdClass;

/**
 * Builds and sends the daily list of weak spots that are due for review.
 *
 * Each learner gets at most one message a day, covering every Pathway course where reminders are on.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class digest {
    /** @var string User preference holding when the last reminder was sent. */
    public const PREFERENCE = 'format_pathway_digestsent';

    /** @var int Minimum time between two reminders for the same learner. */
    public const MIN_GAP = 20 * HOURSECS;

    /** @var array Course format options by course id, filled on demand. */
    private array $enabled = [];

    /**
     * Sends reminders to every learner with reviews due.
     *
     * @param int $now Current time.
     * @return int Number of messages sent.
     */
    public function send_all(int $now): int {
        $sent = 0;
        foreach ($this->get_due($now) as $userid => $courses) {
            if ($this->send_to_user((int) $userid, $courses, $now)) {
                $sent++;
            }
        }
        return $sent;
    }

    /**
     * Due reviews in visible Pathway courses, grouped by learner and course.
     *
     * @param int $now Current time.
     * @return array[] Lists of course module ids, keyed by user id and course id.
     */
    public function get_due(int $now): array {
        global $DB;
        $records = $DB->get_recordset_sql(
            "SELECT r.id, r.userid, r.courseid, r.cmid
               FROM {format_pathway_review} r
               JOIN {course} c ON c.id = r.courseid AND c.format = :format AND c.visible = 1
               JOIN {user} u ON u.id = r.userid AND u.deleted = 0 AND u.suspended = 0
              WHERE r.nextreview <= :now
           ORDER BY r.userid, r.courseid, r.nextreview, r.id",
            ['format' => 'pathway', 'now' => $now]
        );
        $due = [];
        foreach ($records as $record) {
            if ($this->is_enabled((int) $record->courseid)) {
                $due[(int) $record->userid][(int) $record->courseid][] = (int) $record->cmid;
            }
        }
        $records->close();
        return $due;
    }

    /**
     * Sends one reminder to a learner, unless one went out recently or nothing visible is due.
     *
     * @param int $userid The learner.
     * @param array $courses Lists of course module ids keyed by course id.
     * @param int $now Current time.
     * @return bool Whether a message was sent.
     */
    public function send_to_user(int $userid, array $courses, int $now): bool {
        $last = (int) get_user_preferences(self::PREFERENCE, 0, $userid);
        if ($last > $now - self::MIN_GAP) {
            return false;
        }
        $sections = [];
        $total = 0;
        foreach ($courses as $courseid => $cmids) {
            $section = $this->course_section((int) $courseid, $userid, $cmids);
            if ($section) {
                $sections[] = $section;
                $total += count($section['activities']);
            }
        }
        if (!$total) {
            return false;
        }

        $user = core_user::get_user($userid, '*', MUST_EXIST);
        $message = $this->build_message($user, $sections, $total);
        if (!message_send($message)) {
            return false;
        }
        set_user_preference(self::PREFERENCE, $now, $userid);
        return true;
    }

    /**
     * Whether reminders are switched on for a course.
     *
     * @param int $courseid Course id.
     * @return bool
     */
    private function is_enabled(int $courseid): bool {
        global $CFG;
        // The task can be the first one to need the course library.
        require_once($CFG->dirroot . '/course/lib.php');
        if (!array_key_exists($courseid, $this->enabled)) {
            $options = course_get_format($courseid)->get_format_options();
            $this->enabled[$courseid] = !empty($options['reviewdigest']);
        }
        return $this->enabled[$courseid];
    }

    /**
     * The activities of one course that the learner can open, if they are still an active participant.
     *
     * @param int $courseid Course id.
     * @param int $userid The learner.
     * @param int[] $cmids Due course module ids.
     * @return array|null Course name, URL and activities, or null when there is nothing to show.
     */
    private function course_section(int $courseid, int $userid, array $cmids): ?array {
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        if (!$context || !is_enrolled($context, $userid, '', true)) {
            return null;
        }
        $modinfo = get_fast_modinfo($courseid, $userid);
        $cms = $modinfo->get_cms();
        $activities = [];
        foreach ($cmids as $cmid) {
            if (isset($cms[$cmid]) && $cms[$cmid]->uservisible && $cms[$cmid]->url) {
                $activities[] = [
                    'name' => $cms[$cmid]->get_formatted_name(),
                    'url' => $cms[$cmid]->url->out(false),
                ];
            }
        }
        if (!$activities) {
            return null;
        }
        $course = $modinfo->get_course();
        return [
            'courseid' => $courseid,
            'name' => format_string($course->fullname, true, ['context' => $context]),
            'url' => (new moodle_url('/course/view.php', ['id' => $courseid]))->out(false),
            'activities' => $activities,
        ];
    }

    /**
     * Builds the message.
     *
     * @param stdClass $user The learner.
     * @param array[] $sections Result of course_section() for each course.
     * @param int $total Number of activities due.
     * @return message
     */
    private function build_message(stdClass $user, array $sections, int $total): message {
        $subject = $total === 1 ?
            get_string('digestsubjectone', 'format_pathway') :
            get_string('digestsubject', 'format_pathway', $total);
        $intro = get_string('digestintro', 'format_pathway');

        $text = $intro . "\n";
        $html = \html_writer::tag('p', s($intro));
        foreach ($sections as $section) {
            $text .= "\n" . html_to_text($section['name'], 0, false) . "\n";
            $items = '';
            foreach ($section['activities'] as $activity) {
                $text .= '- ' . html_to_text($activity['name'], 0, false) . ': ' . $activity['url'] . "\n";
                $items .= \html_writer::tag('li', \html_writer::link($activity['url'], $activity['name']));
            }
            $html .= \html_writer::tag('h4', \html_writer::link($section['url'], $section['name']));
            $html .= \html_writer::tag('ul', $items);
        }

        $message = new message();
        $message->component = 'format_pathway';
        $message->name = 'reviewdigest';
        $message->userfrom = core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $subject;
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = $html;
        $message->smallmessage = $subject;
        $message->notification = 1;
        if (count($sections) === 1) {
            $message->courseid = $sections[0]['courseid'];
            $message->contexturl = $sections[0]['url'];
            $message->contexturlname = html_to_text($sections[0]['name'], 0, false);
        } else {
            $message->courseid = SITEID;
            $message->contexturl = (new moodle_url('/my/courses.php'))->out(false);
            $message->contexturlname = get_string('mycourses');
        }
        return $message;
    }
}
