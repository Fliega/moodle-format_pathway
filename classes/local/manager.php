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

use completion_info;
use stdClass;

/**
 * Database-backed progress manager for one learner in one course.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manager {
    /** @var int How many days ahead the target date of a study plan may be. */
    public const MAX_PLAN_DAYS = 730;

    /** @var stdClass The course. */
    private stdClass $course;

    /** @var int The learner. */
    private int $userid;

    /** @var \DateTimeZone|null Timezone of the learner, read on first use. */
    private ?\DateTimeZone $timezone = null;

    /**
     * Constructor.
     *
     * @param stdClass $course The course record.
     * @param int $userid The learner.
     */
    public function __construct(stdClass $course, int $userid) {
        $this->course = $course;
        $this->userid = $userid;
    }

    /**
     * Whether the user takes part in the course: a real account with an active enrolment.
     *
     * @return bool
     */
    public function is_participant(): bool {
        return !isguestuser($this->userid) &&
            is_enrolled(\context_course::instance($this->course->id), $this->userid, '', true);
    }

    /**
     * Stops visitors: guests and people without an active enrolment have no progress of their own.
     */
    public function require_participant(): void {
        if (!$this->is_participant()) {
            throw new \moodle_exception('notparticipant', 'format_pathway');
        }
    }

    /**
     * Course format options with safe defaults.
     *
     * @return array threshold, lock, goal and board keys.
     */
    public function get_options(): array {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $options = course_get_format($this->course)->get_format_options();
        return [
            'threshold' => (int) ($options['reviewthreshold'] ?? 70),
            'lock' => !empty($options['lockpath']),
            'goal' => (int) ($options['defaultgoal'] ?? 30),
            'board' => (int) ($options['leaderboard'] ?? 1) === 1,
        ];
    }

    /**
     * Today's date for the learner as Y-m-d.
     *
     * @return string
     */
    public function get_today(): string {
        return $this->day_of(time());
    }

    /**
     * The last target date the study plan form offers, as Y-m-d.
     *
     * @return string
     */
    public function get_last_plan_day(): string {
        return $this->day_of(time() + (self::MAX_PLAN_DAYS - 1) * DAYSECS);
    }

    /**
     * Converts a timestamp to a Y-m-d day in the learner's timezone.
     *
     * @param int $time Unix timestamp.
     * @return string
     */
    private function day_of(int $time): string {
        if ($this->timezone === null) {
            $user = \core_user::get_user($this->userid);
            $this->timezone = new \DateTimeZone(\core_date::get_user_timezone($user));
        }
        return (new \DateTimeImmutable('@' . $time))->setTimezone($this->timezone)->format('Y-m-d');
    }

    /**
     * Completion helper for the course.
     *
     * @return completion_info
     */
    private function get_completion_info(): completion_info {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        return new completion_info($this->course);
    }

    /**
     * Completion states of the learner in this course, read at once.
     *
     * Core caches completion data of the current user only, so asking it for each activity costs a query
     * per activity whenever a teacher grades.
     *
     * @return array<int, int> Completion state keyed by course module id; activities without one are missing.
     */
    private function get_completion_states(): array {
        global $DB;
        return array_map('intval', $DB->get_records_sql_menu(
            'SELECT cmc.coursemoduleid, cmc.completionstate
               FROM {course_modules_completion} cmc
               JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
              WHERE cm.course = :courseid AND cmc.userid = :userid',
            ['courseid' => $this->course->id, 'userid' => $this->userid]
        ));
    }

    /**
     * Builds the trail: units with their nodes, plus the next node to play.
     *
     * @return array units, next, total and done keys.
     */
    public function get_path(): array {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        require_once($CFG->dirroot . '/course/lib.php');

        $result = ['units' => [], 'next' => null, 'total' => 0, 'done' => 0];
        $completion = $this->get_completion_info();
        if (!$completion->is_enabled()) {
            return $result;
        }

        $modinfo = get_fast_modinfo($this->course, $this->userid);
        $format = course_get_format($this->course);
        $options = $this->get_options();
        $inreview = $this->get_review_records();
        $states = $this->get_completion_states();
        $canflag = $this->is_participant();
        $cantoggle = $canflag && $completion->is_tracked_user($this->userid);
        $icons = [
            'done' => 'fa-check',
            'weak' => 'fa-rotate-right',
            'locked' => 'fa-lock',
            'current' => 'fa-play',
            'todo' => 'fa-star',
        ];

        // An open stop in a subsection holds up the rest of its subsection only, not the stops after it.
        $previous = null;
        $previousinmain = null;
        $index = 0;
        $number = 0;
        foreach ($modinfo->get_section_info_all() as $section) {
            if (!$section->uservisible || $section->is_delegated()) {
                continue;
            }
            $nodes = [];
            $anchor = 0;
            foreach ($this->get_section_cms($modinfo, $section) as $cm) {
                if (!$cm->uservisible || !$cm->is_visible_on_course_page() || $cm->completion == COMPLETION_TRACKING_NONE) {
                    continue;
                }
                $completionstate = $states[$cm->id] ?? COMPLETION_INCOMPLETE;
                $completed = in_array($completionstate, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS]);
                $failed = $completionstate === COMPLETION_COMPLETE_FAIL;
                $subsection = (int) $cm->sectionnum === (int) $section->section ? 0 : (int) $cm->sectionnum;
                $isfirst = $subsection && $subsection !== $anchor;
                $locked = $options['lock'] && !engine::unlocks($subsection && !$isfirst ? $previous : $previousinmain);
                $state = engine::classify($completed, $failed, isset($inreview[$cm->id]), $locked);
                $previous = $state;
                $previousinmain = $subsection ? $previousinmain : $state;
                $anchor = $subsection;

                if ($state === 'todo' && $result['next'] === null) {
                    $state = 'current';
                    $result['next'] = [
                        'name' => $cm->get_formatted_name(),
                        'url' => $cm->url ? $cm->url->out(false) : '',
                    ];
                }
                $url = $cm->url ? $cm->url->out(false) : '';
                $nodes[] = [
                    'cmid' => (int) $cm->id,
                    'name' => $cm->get_formatted_name(),
                    'url' => $url,
                    'hasurl' => $url !== '' && $state !== 'locked',
                    'iconurl' => $cm->get_icon_url()->out(false),
                    'state' => $state,
                    'statelabel' => get_string('state_' . $state, 'format_pathway'),
                    'badgeicon' => $icons[$state],
                    // The course index links to the anchor of a subsection.
                    'anchor' => $isfirst ? $subsection : 0,
                    'togglebutton' => $cantoggle && $state !== 'locked' && self::is_completed_on_course_page($cm) ?
                        self::export_toggle($cm, $completed) : null,
                    'isflagged' => isset($inreview[$cm->id]),
                    'canflag' => $canflag && $state !== 'locked',
                    'isdone' => $state === 'done',
                    'isweak' => $state === 'weak',
                    'islocked' => $state === 'locked',
                    'iscurrent' => $state === 'current',
                    'pos' => engine::WIGGLE[$index % count(engine::WIGGLE)],
                ];
                $index++;
            }
            if (!$nodes) {
                continue;
            }
            $number++;
            $finished = count(array_filter($nodes, static fn(array $node): bool => $node['isdone'] || $node['isweak']));
            $result['total'] += count($nodes);
            $result['done'] += $finished;
            $result['units'][] = [
                'number' => $number,
                'sectionnum' => (int) $section->section,
                'name' => $format->get_section_name($section),
                'nodes' => $nodes,
                'done' => $finished,
                'total' => count($nodes),
                'percent' => (int) floor($finished * 100 / count($nodes)),
                'iscomplete' => $finished === count($nodes),
            ];
        }
        return $result;
    }

    /**
     * Total XP, level, streak and daily goal progress.
     *
     * @param int|null $goal Daily goal override (from the study plan), null for the course default.
     * @return array
     */
    public function get_summary(?int $goal = null): array {
        $goal = $goal ?? $this->get_options()['goal'];
        ['total' => $total, 'days' => $byday] = $this->get_xp_totals();
        $today = $this->get_today();
        $xptoday = $byday[$today] ?? 0;
        $level = engine::level_for_xp($total);
        $streak = engine::streak(array_keys($byday), $today);

        return [
            'xp' => $total,
            'level' => $level['level'],
            'levelpercent' => $level['percent'],
            'xptonext' => $level['xpforlevel'] - $level['xpinlevel'],
            'streak' => $streak['current'],
            'beststreak' => $streak['best'],
            'hasstreak' => $streak['current'] > 0,
            'donetoday' => $streak['donetoday'],
            'xptoday' => $xptoday,
            'goal' => $goal,
            'goalpct' => min(100, (int) floor($xptoday * 100 / max(1, $goal))),
            'goalreached' => $xptoday >= $goal,
        ];
    }

    /**
     * Total XP, and the XP earned per day in the learner's timezone.
     *
     * Imported XP counts for the total only: it was not earned on the day of the import.
     *
     * @return array total and days keys; days holds XP keyed by Y-m-d.
     */
    private function get_xp_totals(): array {
        global $DB;
        $records = $DB->get_records(
            'format_pathway_xp',
            ['courseid' => $this->course->id, 'userid' => $this->userid],
            '',
            'id, xp, reason, timecreated'
        );
        $total = 0;
        $days = [];
        foreach ($records as $record) {
            $total += (int) $record->xp;
            if ($record->reason === xpimport::REASON) {
                continue;
            }
            $day = $this->day_of((int) $record->timecreated);
            $days[$day] = ($days[$day] ?? 0) + (int) $record->xp;
        }
        return ['total' => $total, 'days' => $days];
    }

    /**
     * Activities of a section in course order, including those in its subsections.
     *
     * @param \course_modinfo $modinfo Course structure for the learner.
     * @param \section_info $section The section.
     * @return \cm_info[] The activities; subsections are replaced by their content.
     */
    private function get_section_cms(\course_modinfo $modinfo, \section_info $section): array {
        $sections = $modinfo->get_sections();
        $cms = [];
        foreach ($sections[$section->section] ?? [] as $cmid) {
            $cm = $modinfo->get_cm($cmid);
            $subsection = $cm->get_delegated_section_info();
            if (!$subsection) {
                $cms[] = $cm;
            } else if ($cm->uservisible && $subsection->uservisible) {
                foreach ($sections[$subsection->section] ?? [] as $childid) {
                    $cms[] = $modinfo->get_cm($childid);
                }
            }
        }
        return $cms;
    }

    /**
     * Whether learners can mark an activity as done on the course page only, because it has no page of its own (text and
     * media area) or its link leads straight to the content (file, URL).
     *
     * @param \cm_info $cm The activity.
     * @return bool
     */
    private static function is_completed_on_course_page(\cm_info $cm): bool {
        if ((int) $cm->completion !== COMPLETION_TRACKING_MANUAL) {
            return false;
        }
        $class = \core_completion\activity_custom_completion::get_cm_completion_class($cm->modname);
        return !$cm->url || ($class && (new $class($cm, 0))->manual_completion_always_shown());
    }

    /**
     * Data for the button of Moodle that marks an activity as done.
     *
     * @param \cm_info $cm The activity.
     * @param bool $completed Whether the learner has completed it.
     * @return array
     */
    private static function export_toggle(\cm_info $cm, bool $completed): array {
        return [
            'cmid' => (int) $cm->id,
            'activityname' => format_string($cm->name, true, ['context' => $cm->context, 'escape' => false]),
            'istrackeduser' => true,
            'overallcomplete' => $completed,
            'overallincomplete' => !$completed,
            'withavailability' => false,
            'accessibledescription' => null,
        ];
    }

    /**
     * Runs work that must not happen twice for a learner, such as two pages opened at the same moment.
     *
     * @param callable $work Work to do while no other request of the learner does the same.
     * @return mixed Result of the work.
     */
    private function with_learner_lock(callable $work) {
        $factory = \core\lock\lock_config::get_lock_factory('format_pathway');
        $lock = $factory->get_lock('learner_' . $this->course->id . '_' . $this->userid, 10);
        try {
            return $work();
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
    }

    /**
     * Awards XP; completion XP is granted only once per activity.
     *
     * While a team challenge with a multiplier is running, the bonus is added to the award and
     * stored separately in bonusxp, so the base amount stays known.
     *
     * @param int $cmid Course module id.
     * @param int $xp Base XP to award.
     * @param string $reason Either completion or review.
     * @return int The XP actually awarded, bonus included.
     */
    public function award_xp(int $cmid, int $xp, string $reason): int {
        if ($reason === 'completion') {
            return $this->with_learner_lock(fn(): int => $this->store_xp($cmid, $xp, $reason));
        }
        return $this->store_xp($cmid, $xp, $reason);
    }

    /**
     * Stores an award, see award_xp().
     *
     * @param int $cmid Course module id.
     * @param int $xp Base XP to award.
     * @param string $reason Reason of the award.
     * @return int The XP actually awarded, bonus included.
     */
    private function store_xp(int $cmid, int $xp, string $reason): int {
        global $DB;
        $key = ['courseid' => $this->course->id, 'userid' => $this->userid, 'cmid' => $cmid, 'reason' => $reason];
        if ($reason === 'completion' && $DB->record_exists('format_pathway_xp', $key)) {
            return 0;
        }
        $now = time();
        $bonus = $xp > 0 ? teamwork::bonus_for($xp, (new teamwork($this->course))->get_active_multiplier($now)) : 0;
        $DB->insert_record('format_pathway_xp', (object) ($key + [
            'xp' => $xp + $bonus,
            'bonusxp' => $bonus,
            'timecreated' => $now,
        ]));
        return $xp + $bonus;
    }

    /**
     * Reacts to a completion change: awards XP, and queues or clears weak spots.
     *
     * @param int $cmid Course module id.
     * @return int XP awarded.
     */
    public function handle_completion(int $cmid): int {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $cm = get_fast_modinfo($this->course, $this->userid)->get_cm($cmid);
        $data = $this->get_completion_info()->get_data($cm, false, $this->userid);
        $state = (int) $data->completionstate;

        if ($state === COMPLETION_COMPLETE_FAIL) {
            $this->add_review($cmid, 'failed');
            return 0;
        }
        if ($state !== COMPLETION_COMPLETE && $state !== COMPLETION_COMPLETE_PASS) {
            return 0;
        }

        $percent = $this->get_grade_percentages()[$cm->modname . '_' . $cm->instance] ?? null;
        $awarded = $this->award_xp($cmid, engine::xp_for_completion($percent), 'completion');
        $this->update_review_by_grade($cmid, $percent);
        $this->check_achievements();
        return $awarded;
    }

    /**
     * Updates the review queue when a grade arrives or changes after the activity was completed.
     *
     * XP stays as awarded on completion.
     *
     * @param string $modname Module name.
     * @param int $instanceid Instance id of the activity.
     */
    public function handle_grade(string $modname, int $instanceid): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $cm = get_fast_modinfo($this->course, $this->userid)->get_instances_of($modname)[$instanceid] ?? null;
        $state = $cm ? $this->get_completion_states()[$cm->id] ?? null : null;
        $percent = $this->get_grade_percentages()[$modname . '_' . $instanceid] ?? null;
        if ($percent === null || !in_array($state, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true)) {
            return;
        }
        $this->update_review_by_grade((int) $cm->id, $percent);
    }

    /**
     * Puts a completed activity into the review queue, or takes it out, depending on the grade.
     *
     * @param int $cmid Course module id.
     * @param float|null $percent Grade in percent, null without a grade the learner may see.
     */
    private function update_review_by_grade(int $cmid, ?float $percent): void {
        if ($percent !== null && $percent < $this->get_options()['threshold']) {
            $this->add_review($cmid, 'lowgrade');
        } else {
            $this->remove_review($cmid, ['failed', 'lowgrade']);
        }
    }

    /**
     * The learner's grade percentage per activity. Grades the learner may not see yet are left out, because XP and
     * weak spots would give them away.
     *
     * @return float[] modname_instance => percentage.
     */
    private function get_grade_percentages(): array {
        global $DB;
        $sql = "SELECT gi.id, gi.itemmodule, gi.iteminstance, gi.grademin, gi.grademax, gg.finalgrade
                  FROM {grade_items} gi
                  JOIN {grade_grades} gg ON gg.itemid = gi.id AND gg.userid = :userid
                 WHERE gi.courseid = :courseid AND gi.itemtype = 'mod' AND gi.itemnumber = 0
                       AND gg.finalgrade IS NOT NULL AND gi.grademax > gi.grademin
                       AND gi.hidden <> 1 AND gi.hidden <= :itemnow AND gg.hidden <> 1 AND gg.hidden <= :gradenow";
        $now = time();
        $params = ['userid' => $this->userid, 'courseid' => $this->course->id, 'itemnow' => $now, 'gradenow' => $now];
        $grades = [];
        foreach ($DB->get_records_sql($sql, $params) as $item) {
            $grades[$item->itemmodule . '_' . $item->iteminstance] =
                ($item->finalgrade - $item->grademin) * 100 / ($item->grademax - $item->grademin);
        }
        return $grades;
    }

    /**
     * Queues an activity as a weak spot (no-op when already queued).
     *
     * @param int $cmid Course module id.
     * @param string $reason Why it was queued.
     */
    public function add_review(int $cmid, string $reason = 'manual'): void {
        global $DB;
        $key = ['userid' => $this->userid, 'cmid' => $cmid];
        if ($DB->record_exists('format_pathway_review', $key)) {
            return;
        }
        $now = time();
        $this->insert_once('format_pathway_review', $key, [
            'courseid' => $this->course->id,
            'box' => 1,
            'nextreview' => $now,
            'reason' => $reason,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * Inserts the one record a learner can have. After a double click or in two tabs, two requests find nothing at the same
     * time; the second one meets the unique key and changes the record of the first instead of failing.
     *
     * @param string $table Table.
     * @param array $key Fields of the unique key.
     * @param array $fields Other fields.
     */
    private function insert_once(string $table, array $key, array $fields): void {
        global $DB;
        try {
            $DB->insert_record($table, (object) ($key + $fields));
        } catch (\dml_write_exception $exception) {
            $id = $DB->get_field($table, 'id', $key);
            if (!$id) {
                throw $exception;
            }
            $DB->update_record($table, (object) (['id' => $id] + $fields));
        }
    }

    /**
     * Removes an activity from the weak spot queue.
     *
     * @param int $cmid Course module id.
     * @param string[] $reasons Only remove entries queued for these reasons; empty removes any entry.
     */
    public function remove_review(int $cmid, array $reasons = []): void {
        global $DB;
        $key = ['userid' => $this->userid, 'cmid' => $cmid];
        if (!$reasons) {
            $DB->delete_records('format_pathway_review', $key);
            return;
        }
        [$insql, $inparams] = $DB->get_in_or_equal($reasons, SQL_PARAMS_NAMED);
        $select = "userid = :userid AND cmid = :cmid AND reason $insql";
        $DB->delete_records_select('format_pathway_review', $select, $key + $inparams);
    }

    /**
     * Review queue records keyed by course module id.
     *
     * @return stdClass[]
     */
    private function get_review_records(): array {
        global $DB;
        return $DB->get_records(
            'format_pathway_review',
            ['courseid' => $this->course->id, 'userid' => $this->userid],
            'nextreview ASC, id ASC',
            'cmid, id, box, nextreview, reason'
        );
    }

    /**
     * Weak spots ready for display, due ones first.
     *
     * @return array[]
     */
    public function get_review_items(): array {
        $modinfo = get_fast_modinfo($this->course, $this->userid);
        $cms = $modinfo->get_cms();
        $now = time();
        $items = [];
        foreach ($this->get_review_records() as $record) {
            if (!isset($cms[$record->cmid]) || !$cms[$record->cmid]->uservisible) {
                continue;
            }
            $cm = $cms[$record->cmid];
            $box = (int) $record->box;
            $dots = [];
            for ($i = 1; $i <= engine::MAX_BOX; $i++) {
                $dots[] = ['on' => $i <= $box];
            }
            $url = $cm->url ? $cm->url->out(false) : '';
            $items[] = [
                'cmid' => (int) $cm->id,
                'name' => $cm->get_formatted_name(),
                'url' => $url,
                'hasurl' => $url !== '',
                'iconurl' => $cm->get_icon_url()->out(false),
                'box' => $box,
                'dots' => $dots,
                'isdue' => (int) $record->nextreview <= $now,
                'nextreviewdate' => userdate((int) $record->nextreview, get_string('strftimedatefullshort', 'langconfig')),
            ];
        }
        return $items;
    }

    /**
     * Records the outcome of a spaced review and reschedules the item. Only possible once the review is due.
     *
     * @param int $cmid Course module id.
     * @param bool $remembered Whether the learner remembered the material.
     * @return array box, nextreview, xp and mastered keys.
     */
    public function record_review_result(int $cmid, bool $remembered): array {
        // One at a time, so that parallel calls cannot count the same review twice.
        $factory = \core\lock\lock_config::get_lock_factory('format_pathway');
        $lock = $factory->get_lock('review_' . $this->userid . '_' . $cmid, 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            return $this->apply_review_result($cmid, $remembered);
        } finally {
            $lock->release();
        }
    }

    /**
     * Whether a review of this activity earned XP less than a day ago. Without this check, removing an activity from the
     * weak spots and adding it again would allow any number of reviews.
     *
     * @param int $cmid Course module id.
     * @param int $now Current time.
     * @return bool
     */
    private function has_recent_review_xp(int $cmid, int $now): bool {
        global $DB;
        return $DB->record_exists_select(
            'format_pathway_xp',
            'courseid = :courseid AND userid = :userid AND cmid = :cmid AND reason = :reason AND timecreated > :since',
            [
                'courseid' => $this->course->id,
                'userid' => $this->userid,
                'cmid' => $cmid,
                'reason' => 'review',
                'since' => $now - DAYSECS,
            ]
        );
    }

    /**
     * Does the work of record_review_result() while the lock is held.
     *
     * @param int $cmid Course module id.
     * @param bool $remembered Whether the learner remembered the material.
     * @return array box, nextreview, xp and mastered keys.
     */
    private function apply_review_result(int $cmid, bool $remembered): array {
        global $DB;
        $record = $DB->get_record('format_pathway_review', ['userid' => $this->userid, 'cmid' => $cmid]);
        if (!$record) {
            throw new \moodle_exception('noreviewitem', 'format_pathway');
        }
        $now = time();
        if ((int) $record->nextreview > $now) {
            throw new \moodle_exception('reviewnotdue', 'format_pathway');
        }
        $earnsxp = $remembered && !$this->has_recent_review_xp($cmid, $now);
        $xp = $earnsxp ? $this->award_xp($cmid, engine::XP_REVIEW, 'review') : 0;

        if ($remembered && (int) $record->box >= engine::MAX_BOX) {
            $DB->delete_records('format_pathway_review', ['id' => $record->id]);
            $this->award_xp($cmid, 0, 'mastered');
            $this->check_achievements();
            return ['box' => engine::MAX_BOX, 'nextreview' => 0, 'xp' => $xp, 'mastered' => true];
        }

        $record->box = engine::next_box((int) $record->box, $remembered);
        $record->nextreview = $now + engine::interval_days($record->box) * DAYSECS;
        $record->timemodified = $now;
        $DB->update_record('format_pathway_review', $record);
        $this->check_achievements();
        return ['box' => (int) $record->box, 'nextreview' => (int) $record->nextreview, 'xp' => $xp, 'mastered' => false];
    }

    /**
     * Saves or clears the study plan.
     *
     * @param int $targetdate Target timestamp, 0 or less removes the plan. At most MAX_PLAN_DAYS ahead.
     * @param int $dailygoal Daily XP goal.
     */
    public function save_plan(int $targetdate, int $dailygoal): void {
        global $DB;
        $key = ['courseid' => $this->course->id, 'userid' => $this->userid];
        if ($targetdate <= 0) {
            $DB->delete_records('format_pathway_plan', $key);
            return;
        }
        $now = time();
        if ($targetdate > $now + self::MAX_PLAN_DAYS * DAYSECS) {
            throw new \moodle_exception('plantoofar', 'format_pathway');
        }
        $dailygoal = max(5, min(1000, $dailygoal));
        $existing = $DB->get_record('format_pathway_plan', $key);
        if ($existing) {
            $existing->targetdate = $targetdate;
            $existing->dailygoal = $dailygoal;
            $existing->timemodified = $now;
            $DB->update_record('format_pathway_plan', $existing);
            return;
        }
        $this->insert_once('format_pathway_plan', $key, [
            'targetdate' => $targetdate,
            'dailygoal' => $dailygoal,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * The study plan ready for display.
     *
     * @param array $path Result of get_path().
     * @param array $reviewitems Result of get_review_items().
     * @return array|null Null when there is no plan.
     */
    public function get_plan_view(array $path, array $reviewitems): ?array {
        global $DB;
        $plan = $DB->get_record('format_pathway_plan', ['courseid' => $this->course->id, 'userid' => $this->userid]);
        if (!$plan) {
            return null;
        }
        $utc = new \DateTimeZone('UTC');
        $target = $this->day_of((int) $plan->targetdate);
        $diff = (int) (new \DateTimeImmutable($this->get_today(), $utc))
            ->diff(new \DateTimeImmutable($target, $utc))->format('%r%a');
        $view = [
            'targetvalue' => $target,
            'targetdate' => userdate((int) $plan->targetdate, get_string('strftimedaydate', 'langconfig')),
            'dailygoal' => (int) $plan->dailygoal,
            'daysleft' => $diff + 1,
            'overdue' => $diff < 0,
            'hasdays' => false,
            'days' => [],
            'today' => null,
        ];
        if ($view['overdue']) {
            return $view;
        }

        $lessons = 0;
        foreach ($path['units'] as $unit) {
            foreach ($unit['nodes'] as $node) {
                $lessons += ($node['isdone'] || $node['isweak']) ? 0 : 1;
            }
        }
        $days = engine::build_plan($lessons, count($reviewitems), min($view['daysleft'], self::MAX_PLAN_DAYS + 1));
        $now = time();
        foreach (array_slice($days, 0, 7, true) as $offset => $day) {
            $view['days'][] = $day + [
                'label' => userdate($now + $offset * DAYSECS, get_string('strftimedayshort', 'langconfig')),
                'istoday' => $offset === 0,
                'hastasks' => $day['lessons'] + $day['reviews'] > 0,
            ];
        }
        $view['hasdays'] = true;
        $view['today'] = $days[0] + ['hastasks' => $days[0]['lessons'] + $days[0]['reviews'] > 0];
        $view['moredays'] = max(0, $view['daysleft'] - 7);
        return $view;
    }

    /**
     * Adds or removes a manual weak spot flag.
     *
     * @param int $cmid Course module id.
     * @param bool $flag True to add the activity to the weak spots, false to remove it.
     */
    public function set_review_flag(int $cmid, bool $flag): void {
        if ($flag) {
            $this->add_review($cmid, 'manual');
        } else {
            $this->remove_review($cmid);
        }
    }

    /**
     * Numbers that drive the badge rules.
     *
     * @param array $path Result of get_path().
     * @return array
     */
    public function get_stats(array $path): array {
        global $DB;
        ['total' => $total, 'days' => $byday] = $this->get_xp_totals();
        $level = engine::level_for_xp($total);
        $streak = engine::streak(array_keys($byday), $this->get_today());
        $key = ['courseid' => $this->course->id, 'userid' => $this->userid];
        return [
            'lessonsdone' => $path['done'],
            'totalnodes' => $path['total'],
            'level' => $level['level'],
            'beststreak' => $streak['best'],
            'unitscomplete' => count(array_filter($path['units'], static fn(array $unit): bool => $unit['iscomplete'])),
            'perfect' => $DB->count_records_select(
                'format_pathway_xp',
                'courseid = :courseid AND userid = :userid AND reason = :reason AND xp - bonusxp >= :xp',
                $key + ['reason' => 'completion', 'xp' => engine::XP_PERFECT]
            ),
            'mastered' => $DB->count_records('format_pathway_xp', $key + ['reason' => 'mastered']),
        ];
    }

    /**
     * Awards any badges the learner has newly qualified for.
     *
     * @param array|null $path Result of get_path(), computed when omitted.
     * @return string[] Keys of the newly earned badges.
     */
    public function check_achievements(?array $path = null): array {
        $path = $path ?? $this->get_path();
        $earned = engine::earned_badges($this->get_stats($path));
        $new = $this->get_missing_badges($earned);
        if ($new) {
            // Look again inside of the lock: another page of the learner may have stored them meanwhile.
            $new = $this->with_learner_lock(fn(): array => $this->store_badges($this->get_missing_badges($earned)));
        }
        if ($new) {
            (new badgebridge($this->course))->issue($this->userid, $new);
        }
        return $new;
    }

    /**
     * Badges out of a list that the learner does not have yet.
     *
     * @param string[] $earned Badge keys.
     * @return string[]
     */
    private function get_missing_badges(array $earned): array {
        global $DB;
        $have = $DB->get_fieldset_select(
            'format_pathway_badge',
            'badgekey',
            'courseid = :courseid AND userid = :userid',
            ['courseid' => $this->course->id, 'userid' => $this->userid]
        );
        return array_values(array_diff($earned, $have));
    }

    /**
     * Stores new badges of the learner.
     *
     * @param string[] $badgekeys Badge keys.
     * @return string[] The same keys.
     */
    private function store_badges(array $badgekeys): array {
        global $DB;
        foreach ($badgekeys as $badgekey) {
            $DB->insert_record('format_pathway_badge', (object) [
                'courseid' => $this->course->id,
                'userid' => $this->userid,
                'badgekey' => $badgekey,
                'timecreated' => time(),
            ]);
        }
        return $badgekeys;
    }

    /**
     * Every badge with its earned state, ready for display.
     *
     * @return array items, earned and total keys.
     */
    public function get_badges(): array {
        global $DB;
        $earnedat = $DB->get_records_menu(
            'format_pathway_badge',
            ['courseid' => $this->course->id, 'userid' => $this->userid],
            '',
            'badgekey, timecreated'
        );
        $now = time();
        $items = [];
        foreach (engine::BADGES as $key) {
            $earned = isset($earnedat[$key]);
            $items[] = [
                'key' => $key,
                'name' => get_string('badge_' . $key, 'format_pathway'),
                'description' => get_string('badgehint_' . $key, 'format_pathway'),
                'icon' => engine::BADGE_ICONS[$key],
                'earned' => $earned,
                'earneddate' => $earned ? userdate((int) $earnedat[$key], get_string('strftimedatefullshort', 'langconfig')) : '',
                'isnew' => $earned && ($now - (int) $earnedat[$key]) < DAYSECS,
            ];
        }
        return ['items' => $items, 'earned' => count($earnedat), 'total' => count(engine::BADGES)];
    }

    /**
     * Joins, updates or leaves the leaderboard.
     *
     * @param bool $joined Whether the learner takes part.
     * @param string $nickname Optional nickname shown instead of the real name.
     */
    public function set_board(bool $joined, string $nickname = ''): void {
        global $DB;
        $key = ['courseid' => $this->course->id, 'userid' => $this->userid];
        if (!$joined) {
            $DB->delete_records('format_pathway_board', $key);
            return;
        }
        if (!$this->get_options()['board']) {
            throw new \moodle_exception('boarddisabled', 'format_pathway');
        }
        $nickname = \core_text::substr(trim(fix_utf8($nickname)), 0, 40);
        $existing = $DB->get_record('format_pathway_board', $key);
        if ($existing) {
            $existing->nickname = $nickname;
            $DB->update_record('format_pathway_board', $existing);
            return;
        }
        $this->insert_once('format_pathway_board', $key, ['nickname' => $nickname, 'timecreated' => time()]);
    }

    /**
     * The opt-in leaderboard. Only learners who joined can see it, and only joined learners appear. Both need an active
     * enrolment, and with separate groups learners only see members of their own groups.
     *
     * @return array enabled, joined, nickname, weekly and alltime keys.
     */
    public function get_leaderboard(): array {
        global $DB;
        $member = $this->is_participant() ?
            $DB->get_record('format_pathway_board', ['courseid' => $this->course->id, 'userid' => $this->userid]) : false;
        $result = [
            'enabled' => $this->get_options()['board'],
            'joined' => (bool) $member,
            'nickname' => $member ? $member->nickname : '',
            'weekly' => [],
            'alltime' => [],
        ];
        if ($result['enabled'] && $member) {
            $result['weekly'] = $this->get_board_rows(time() - WEEKSECS);
            $result['alltime'] = $this->get_board_rows(0);
        }
        return $result;
    }

    /**
     * Condition for the people the learner may see on the leaderboard, the learner included.
     *
     * @return array SQL for the user id column b.userid, and its parameters.
     */
    private function get_board_people_sql(): array {
        $context = \context_course::instance($this->course->id);
        $groupids = 0;
        if (
            (int) groups_get_course_groupmode($this->course) === SEPARATEGROUPS &&
            !has_capability('moodle/site:accessallgroups', $context, $this->userid)
        ) {
            $groupids = array_keys(groups_get_all_groups($this->course->id, $this->userid, 0, 'g.*', false, true));
            if (!$groupids) {
                return ['b.userid = :viewerid', ['viewerid' => $this->userid]];
            }
        }
        [$enrolledsql, $params] = get_enrolled_sql($context, '', $groupids, true);
        return ["(b.userid = :viewerid OR b.userid IN ($enrolledsql))", $params + ['viewerid' => $this->userid]];
    }

    /**
     * Ranked leaderboard rows for XP earned since a time: the top ten plus the current learner.
     *
     * @param int $since Only count XP earned at or after this timestamp.
     * @return array[]
     */
    private function get_board_rows(int $since): array {
        global $DB;
        [$peoplesql, $peopleparams] = $this->get_board_people_sql();
        // Imported XP belongs to the all time ranking only.
        $earnedsql = $since > 0 ? 'AND x.reason <> :import' : '';
        $peopleparams += $since > 0 ? ['import' => xpimport::REASON] : [];
        $sql = "SELECT b.userid, b.nickname, COALESCE(SUM(x.xp), 0) AS totalxp
                  FROM {format_pathway_board} b
                  JOIN {user} u ON u.id = b.userid AND u.deleted = 0
             LEFT JOIN {format_pathway_xp} x
                       ON x.courseid = b.courseid AND x.userid = b.userid AND x.timecreated >= :since $earnedsql
                 WHERE b.courseid = :courseid AND $peoplesql
              GROUP BY b.userid, b.nickname
              ORDER BY totalxp DESC, b.userid ASC";
        $records = $DB->get_records_sql($sql, ['since' => $since, 'courseid' => $this->course->id] + $peopleparams);
        if (!$records) {
            return [];
        }
        $xpbyuser = [];
        foreach ($records as $record) {
            $xpbyuser[(int) $record->userid] = (int) $record->totalxp;
        }
        $ranks = engine::rank_rows($xpbyuser);
        $fields = array_diff(\core_user\fields::for_name()->get_required_fields(), ['id']);
        $users = $DB->get_records_list('user', 'id', array_keys($xpbyuser), '', 'id, ' . implode(', ', $fields));

        $rows = [];
        foreach ($xpbyuser as $userid => $xp) {
            $nickname = $records[$userid]->nickname;
            $rows[] = [
                'rank' => $ranks[$userid],
                'name' => $nickname !== '' ? $nickname : fullname($users[$userid]),
                'xp' => $xp,
                'isme' => $userid === $this->userid,
            ];
        }
        $top = array_slice($rows, 0, 10);
        if (!in_array(true, array_column($top, 'isme'), true)) {
            $top = array_merge($top, array_filter($rows, static fn(array $row): bool => $row['isme']));
        }
        return $top;
    }
}
