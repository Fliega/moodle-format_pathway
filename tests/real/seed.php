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
 * Creates the course and the people of the test plan (docs/TEST_PLAN.md). For test sites only.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/group/lib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');

[$options] = cli_get_params(['help' => false, 'password' => '', 'learners' => 300, 'units' => 8], ['h' => 'help']);
if ($options['help'] || $options['password'] === '') {
    cli_writeln('Usage: php seed.php --password=<password of the test accounts> [--learners=300] [--units=8]');
    exit(0);
}
if (empty($CFG->debugdeveloper)) {
    cli_error('Only for test sites: switch on developer debugging first.');
}
if ($DB->record_exists('course', ['shortname' => 'PATHTEST'])) {
    cli_error('The course PATHTEST exists already. Delete it and the users pw_* first.');
}
$learnercount = max(12, (int) $options['learners']);
$units = max(5, (int) $options['units']);

\core\session\manager::set_user(get_admin());
set_config('enablecompletion', 1);
set_config('enableavailability', 1);
$generator = new testing_data_generator();
mt_srand(42);

// People. The first names are awkward on purpose.
$hash = hash_internal_user_password($options['password']);
$firstnames = ['Anna', 'Zoë', 'Łukasz', 'Mehmet', 'Priya', 'Jürgen', 'Chloé', 'Søren', 'Ngọc', '王', 'محمد', 'Иван'];
$special = [1 => ['<b>Ann</b>', 'Tag'], 2 => ['Ann" onmouseover="alert(1)', 'Quote'], 3 => ['Maximiliana', 'von und zu Hohenlohe']];
$adduser = static function (string $username, string $first, string $last) use ($generator, $hash, $DB): int {
    $user = $generator->create_user(['username' => $username, 'email' => $username . '@example.com']);
    $DB->update_record('user', (object) [
        'id' => $user->id, 'firstname' => $first, 'lastname' => $last, 'password' => $hash,
    ]);
    return (int) $user->id;
};
$learners = [];
for ($i = 1; $i <= $learnercount; $i++) {
    [$first, $last] = $special[$i] ?? [$firstnames[$i % count($firstnames)], 'Learner ' . $i];
    $learners[$i] = $adduser('pw_s' . $i, $first, $last);
}
$teacher = $adduser('pw_teacher', 'Erika', 'Editing');
$tutor = $adduser('pw_tutor', 'Tom', 'Tutor');
$nogroup = $adduser('pw_nogroup', 'Nora', 'Nogroup');
$adduser('pw_outsider', 'Otto', 'Outsider');

// Course with separate groups. The last five learners are in no group.
$course = $generator->create_course([
    'shortname' => 'PATHTEST',
    'fullname' => 'Statistics A & B: p < 0.05 in practice',
    'format' => 'pathway',
    'numsections' => $units,
    'enablecompletion' => 1,
    'groupmode' => SEPARATEGROUPS,
    'startdate' => time() - 40 * DAYSECS,
]);
$generator->enrol_user($teacher, $course->id, 'editingteacher');
$generator->enrol_user($tutor, $course->id, 'teacher');
$generator->enrol_user($nogroup, $course->id, 'teacher');
$groups = [];
foreach (['Lab 1', 'Lab "B" & <i>co</i>', 'Lab 3', 'Lab 4', 'Lab 5', 'Lab 6'] as $name) {
    $groups[] = $generator->create_group(['courseid' => $course->id, 'name' => $name])->id;
}
groups_add_member($groups[0], $tutor);
foreach ($learners as $i => $userid) {
    $generator->enrol_user($userid, $course->id, 'student');
    if ($i <= $learnercount - 5) {
        groups_add_member($groups[($i - 1) % 6], $userid);
    }
}

// Activities: two readings and one graded assignment in each unit.
$manual = ['completion' => COMPLETION_TRACKING_MANUAL];
$viewed = ['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionview' => 1];
$graded = ['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionusegrade' => 1, 'grade' => 100];
$readings = [];
$assignments = [];
for ($unit = 1; $unit <= $units; $unit++) {
    $base = ['course' => $course->id, 'section' => $unit];
    $readings[] = $generator->create_module('page', $base + $viewed + ['name' => "Reading $unit: mean & median"])->cmid;
    $readings[] = $generator->create_module('page', $base + $manual + ['name' => "Exercise $unit: is p < 0.05?"])->cmid;
    $assignments[] = $generator->create_module('assign', $base + $graded + ['name' => "Report $unit"])->cmid;
}
$hidden = ['course' => $course->id, 'section' => 2, 'name' => 'Hidden solution', 'visible' => 0];
$generator->create_module('page', $hidden + $viewed);
$restriction = json_encode(\core_availability\tree::get_root_json([
    \availability_date\condition::get_json('>=', time() + 30 * DAYSECS),
]));
$generator->create_module('page', ['course' => $course->id, 'section' => 3, 'name' => 'Opens next month',
    'availability' => $restriction] + $viewed);
$generator->create_module('label', ['course' => $course->id, 'section' => 4,
    'name' => 'Watch the film', 'intro' => 'Watch the film & take notes'] + $manual);
$generator->create_module('url', ['course' => $course->id, 'section' => 4, 'name' => 'Data set'] + $manual);
if (core_component::get_component_directory('mod_subsection')) {
    $subsection = $generator->create_module('subsection', ['course' => $course->id, 'section' => 5, 'name' => 'Extra practice']);
    $delegated = $DB->get_record('course_sections', ['component' => 'mod_subsection', 'itemid' => $subsection->id]);
    foreach ([1, 2] as $number) {
        $generator->create_module('page', ['course' => $course->id, 'section' => $delegated->section,
            'name' => "Practice in a subsection $number"] + $manual);
    }
}
$DB->set_field('course_sections', 'visible', 0, ['course' => $course->id, 'section' => $units]);
rebuild_course_cache($course->id, true);

// Progress: a tenth has not started, the others are at different places. Grades go through the assignment.
$course = get_course($course->id);
$completion = new completion_info($course);
$modinfo = get_fast_modinfo($course);
foreach ($learners as $i => $userid) {
    if ($i % 10 === 0) {
        continue;
    }
    $reach = 1 + ($i * 5 + intdiv($i, 7)) % ($units - 1);
    for ($index = 0; $index < $reach; $index++) {
        $completion->update_state($modinfo->get_cm($readings[2 * $index]), COMPLETION_COMPLETE, $userid, true);
        $completion->update_state($modinfo->get_cm($readings[2 * $index + 1]), COMPLETION_COMPLETE, $userid);
        if ($i % 3 !== 0 || $index < $reach - 1) {
            $cm = $modinfo->get_cm($assignments[$index]);
            $assign = new assign(\context_module::instance($cm->id), $cm, $course);
            $assign->save_grade($userid, (object) [
                'grade' => [100, 95, 82, 64, 35][($i + $index) % 5],
                'attemptnumber' => -1,
                'addattempt' => 0,
                'workflowstate' => '',
                'applytoall' => 0,
            ]);
        }
    }
}

// Spread the points over the last 35 days, so that streaks and the weekly figures have something to show.
foreach ($DB->get_records('format_pathway_xp', ['courseid' => $course->id], 'id', 'id, userid') as $row) {
    $DB->set_field('format_pathway_xp', 'timecreated', time() - mt_rand(0, 35) * DAYSECS - mt_rand(0, 3600), ['id' => $row->id]);
}
foreach ($learners as $i => $userid) {
    $manager = new \format_pathway\local\manager($course, $userid);
    if ($i % 2) {
        $manager->set_board(true, $i % 4 === 1 ? 'Runner ' . $i : '');
    }
    if ($i % 5 === 1) {
        $manager->save_plan(time() + (5 + $i % 60) * DAYSECS, 30);
    }
}
$teamwork = new \format_pathway\local\teamwork($course);
$teamwork->create_challenge('Exam sprint & more', time() - 7 * DAYSECS, time() + 7 * DAYSECS, 5000, 150);
$teamwork->create_challenge('Warm-up', time() - 30 * DAYSECS, time() - 20 * DAYSECS, 1000);
purge_all_caches();

cli_writeln("Course {$course->id} (PATHTEST): {$learnercount} learners pw_s1 to pw_s{$learnercount}, " .
    'pw_teacher, pw_tutor (Lab 1), pw_nogroup, pw_outsider.');
cli_writeln('Points: ' . $DB->count_records('format_pathway_xp', ['courseid' => $course->id]) .
    ', reviews: ' . $DB->count_records('format_pathway_review', ['courseid' => $course->id]));
