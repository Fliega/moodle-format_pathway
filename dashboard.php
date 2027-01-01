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
 * Class-wide teacher dashboard: weak spots, learners, team challenges and the badge bridge.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use core\output\notification;
use format_pathway\form\badgemap_form;
use format_pathway\form\challenge_form;
use format_pathway\local\badgebridge;
use format_pathway\local\dashboard;
use format_pathway\local\engine;
use format_pathway\local\export;
use format_pathway\local\levelupxp;
use format_pathway\local\teamwork;
use format_pathway\local\xpimport;

$courseid = required_param('courseid', PARAM_INT);
$groupid = optional_param('group', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($courseid);
$PAGE->set_url('/course/format/pathway/dashboard.php', ['courseid' => $courseid]);
require_login($course);
$context = context_course::instance($courseid);
require_capability('format/pathway:viewdashboard', $context);
if ($course->format !== 'pathway') {
    throw new moodle_exception('notpathway', 'format_pathway', new moodle_url('/course/view.php', ['id' => $courseid]));
}
$canmanage = has_capability('format/pathway:manage', $context);

$dashboard = new dashboard($course);
$groupoptions = $dashboard->get_group_options();
$groupid = $dashboard->get_visible_group($groupid);

$baseurl = new moodle_url('/course/format/pathway/dashboard.php', ['courseid' => $courseid]);
$pageurl = new moodle_url($baseurl, $groupid > 0 ? ['group' => $groupid] : []);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('dashboard', 'format_pathway'));
$PAGE->set_heading($course->fullname);

$dataformat = optional_param('dataformat', '', PARAM_ALPHA);
if ($dataformat !== '') {
    require_sesskey();
    $table = required_param('export', PARAM_ALPHA);
    if (!export::is_valid_table($table)) {
        throw new moodle_exception('invalidparameter', 'debug');
    }
    $export = new export($course);
    \core\dataformat::download_data(
        $export->get_filename($table),
        $dataformat,
        $export->get_columns($table),
        $export->get_rows($table, $groupid)
    );
    exit;
}

$teamwork = new teamwork($course);

if ($canmanage && $action === 'deletechallenge') {
    $id = required_param('id', PARAM_INT);
    if (optional_param('confirm', 0, PARAM_BOOL)) {
        require_sesskey();
        $teamwork->delete_challenge($id);
        redirect($pageurl, get_string('challengedeleted', 'format_pathway'), null, notification::NOTIFY_SUCCESS);
    }
    $challenge = $DB->get_record('format_pathway_challenge', ['id' => $id, 'courseid' => $courseid], '*', MUST_EXIST);
    $confirmurl = new moodle_url($pageurl, ['action' => 'deletechallenge', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]);
    echo $OUTPUT->header();
    $name = teamwork::format_name((string) $challenge->name, $context);
    echo $OUTPUT->confirm(get_string('challengedeleteconfirm', 'format_pathway', $name), $confirmurl, $pageurl);
    echo $OUTPUT->footer();
    exit;
}

$challengeform = $canmanage ? new challenge_form($pageurl) : null;
if ($challengeform && ($data = $challengeform->get_data())) {
    $teamwork->create_challenge(
        $data->name,
        (int) $data->timestart,
        (int) $data->timeend,
        (int) $data->goalxp,
        (int) $data->multiplier
    );
    redirect($pageurl, get_string('challengecreated', 'format_pathway'), null, notification::NOTIFY_SUCCESS);
}

$bridge = new badgebridge($course);
$badgesenabled = badgebridge::badges_enabled();
$availablebadges = $badgesenabled ? $bridge->get_available_badges() : [];
$canmapbadges = $canmanage && $bridge->can_map();
$mapform = ($canmapbadges && $badgesenabled && $availablebadges) ?
    new badgemap_form($pageurl, ['badges' => $availablebadges, 'map' => $bridge->get_map()]) : null;
if ($mapform && ($data = $mapform->get_data())) {
    $map = [];
    foreach (engine::BADGES as $key) {
        $map[$key] = (int) ($data->{'map_' . $key} ?? 0);
    }
    $bridge->set_map($map);
    redirect($pageurl, get_string('badgemapsaved', 'format_pathway'), null, notification::NOTIFY_SUCCESS);
}

$groupselect = '';
if ($groupoptions && array_keys($groupoptions) !== [0]) {
    $groupselect = $OUTPUT->single_select(
        $baseurl,
        'group',
        $groupoptions,
        $groupid,
        null,
        null,
        ['label' => get_string('groupfilter', 'format_pathway')]
    );
}

$result = $dashboard->get_all($groupid);
$challenges = array_map(static function (array $row) use ($pageurl): array {
    $row['deleteurl'] = (new moodle_url($pageurl, ['action' => 'deletechallenge', 'id' => $row['id']]))->out(false);
    return $row;
}, $teamwork->get_challenge_list());

$downloadparams = ['courseid' => $courseid, 'group' => $groupid];
$downloadurl = $baseurl->out_omit_querystring();

echo $OUTPUT->header();
if ($groupid === dashboard::NO_GROUP) {
    echo $OUTPUT->notification(get_string('notingroup', 'format_pathway'), notification::NOTIFY_INFO);
}
echo $OUTPUT->render_from_template('format_pathway/dashboard', [
    'hotspotsdownload' => $OUTPUT->download_dataformat_selector(
        get_string('exporthotspots', 'format_pathway'),
        $downloadurl,
        'dataformat',
        $downloadparams + ['export' => export::HOTSPOTS]
    ),
    'learnersdownload' => $OUTPUT->download_dataformat_selector(
        get_string('exportlearners', 'format_pathway'),
        $downloadurl,
        'dataformat',
        $downloadparams + ['export' => export::LEARNERS]
    ),
    'groupselect' => $groupselect,
    'summary' => $result['summary'],
    'hotspots' => $result['hotspots'],
    'hashotspots' => !empty($result['hotspots']),
    'learners' => $result['learners'],
    'haslearners' => !empty($result['learners']),
    'challenges' => $challenges,
    'haschallenges' => !empty($challenges),
    'canmanage' => $canmanage,
]);

if ($canmanage) {
    echo $OUTPUT->heading(get_string('newchallenge', 'format_pathway'), 3);
    $challengeform->display();
}

if ($canmapbadges) {
    echo $OUTPUT->heading(get_string('badgebridge', 'format_pathway'), 3);
    echo html_writer::tag('p', get_string('badgebridgeintro', 'format_pathway'));
    if (!$badgesenabled) {
        echo $OUTPUT->notification(get_string('badgesdisabled', 'format_pathway'), notification::NOTIFY_WARNING);
    } else if (!$mapform) {
        echo $OUTPUT->notification(get_string('nobadgesincourse', 'format_pathway'), notification::NOTIFY_INFO);
    } else {
        $mapform->display();
    }
}

if ($canmanage) {
    $importer = new xpimport($course);
    if (($importer->can_import() && levelupxp::has_points($courseid)) || $importer->count_imported($groupid)) {
        echo $OUTPUT->heading(get_string('xpimport', 'format_pathway'), 3);
        echo html_writer::tag('p', get_string('xpimportdashboard', 'format_pathway'));
        $importurl = new moodle_url(
            '/course/format/pathway/xpimport.php',
            ['courseid' => $courseid] + ($groupid > 0 ? ['group' => $groupid] : [])
        );
        echo html_writer::link($importurl, get_string('xpimportopen', 'format_pathway'), ['class' => 'btn btn-secondary']);
    }
}
echo $OUTPUT->footer();
