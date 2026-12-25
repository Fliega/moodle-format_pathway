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
 * Imports points from the Level Up XP block: options, preview, import and removal.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use core\output\notification;
use format_pathway\local\dashboard;
use format_pathway\local\levelupxp;
use format_pathway\local\xpimport;

$courseid = required_param('courseid', PARAM_INT);
$groupid = optional_param('group', 0, PARAM_INT);
$percent = xpimport::clean_percent(optional_param('percent', 100, PARAM_INT));
$mode = xpimport::clean_mode(optional_param('mode', xpimport::MODE_ADD, PARAM_ALPHA));
$action = optional_param('action', '', PARAM_ALPHA);
$page = max(0, optional_param('page', 0, PARAM_INT));
$perpage = 50;

$course = get_course($courseid);
$PAGE->set_url('/course/format/pathway/xpimport.php', ['courseid' => $courseid]);
require_login($course);
$context = context_course::instance($courseid);
require_capability('format/pathway:viewdashboard', $context);
require_capability('format/pathway:manage', $context);
if ($course->format !== 'pathway') {
    throw new moodle_exception('notpathway', 'format_pathway', new moodle_url('/course/view.php', ['id' => $courseid]));
}

$dashboard = new dashboard($course);
$groupoptions = $dashboard->get_group_options();
$groupid = $dashboard->get_visible_group($groupid);
$groupparams = $groupid > 0 ? ['group' => $groupid] : [];

$options = ['percent' => $percent, 'mode' => $mode];
$baseurl = new moodle_url('/course/format/pathway/xpimport.php', ['courseid' => $courseid]);
$pageurl = new moodle_url($baseurl, $groupparams + $options);
$dashboardurl = new moodle_url('/course/format/pathway/dashboard.php', ['courseid' => $courseid] + $groupparams);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('xpimport', 'format_pathway'));
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add(get_string('dashboard', 'format_pathway'), $dashboardurl);
$PAGE->navbar->add(get_string('xpimport', 'format_pathway'));

$importer = new xpimport($course);
$canimport = $importer->can_import();

if ($action === 'import' && $canimport) {
    require_sesskey();
    $count = $importer->import($groupid, $percent, $mode);
    redirect(
        $count ? $dashboardurl : $pageurl,
        get_string('xpimportdone', 'format_pathway', $count),
        null,
        $count ? notification::NOTIFY_SUCCESS : notification::NOTIFY_INFO
    );
}

if ($action === 'undo') {
    if (optional_param('confirm', 0, PARAM_BOOL)) {
        require_sesskey();
        $count = $importer->undo($groupid);
        redirect($pageurl, get_string('xpimportundone', 'format_pathway', $count), null, notification::NOTIFY_SUCCESS);
    }
    $confirmurl = new moodle_url($pageurl, ['action' => 'undo', 'confirm' => 1, 'sesskey' => sesskey()]);
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('xpimportundoconfirm', 'format_pathway', $importer->count_imported($groupid)),
        $confirmurl,
        $pageurl
    );
    echo $OUTPUT->footer();
    exit;
}

$groupselect = '';
if ($groupoptions && array_keys($groupoptions) !== [0]) {
    $groupselect = $OUTPUT->single_select(
        new moodle_url($baseurl, $options),
        'group',
        $groupoptions,
        $groupid,
        null,
        null,
        ['label' => get_string('groupfilter', 'format_pathway')]
    );
}

$problem = '';
if (!levelupxp::is_installed()) {
    $problem = get_string('xpimportnotinstalled', 'format_pathway');
} else if (levelupxp::is_sitewide()) {
    $problem = get_string('xpimportsitewide', 'format_pathway');
} else if (!$canimport) {
    $problem = get_string('xpimportnopermission', 'format_pathway');
}

$rows = $canimport ? $importer->get_rows($groupid, $percent, $mode) : [];
$importcount = count(array_filter($rows, static fn(array $row): bool => !$row['skipped']));
$importedcount = $importer->count_imported($groupid);
if ($page * $perpage >= count($rows)) {
    $page = 0;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('xpimport', 'format_pathway'));
if ($groupid === dashboard::NO_GROUP) {
    echo $OUTPUT->notification(get_string('notingroup', 'format_pathway'), notification::NOTIFY_INFO);
}
if ($problem !== '') {
    echo $OUTPUT->notification($problem, notification::NOTIFY_WARNING);
}
echo $OUTPUT->render_from_template('format_pathway/xpimport', [
    'actionurl' => $baseurl->out_omit_querystring(),
    'dashboardurl' => $dashboardurl->out(false),
    'courseid' => $courseid,
    'group' => $groupid,
    'percent' => $percent,
    'maxpercent' => xpimport::MAX_PERCENT,
    'mode' => $mode,
    'modeadd' => $mode === xpimport::MODE_ADD,
    'modenew' => $mode === xpimport::MODE_NEW,
    'sesskey' => sesskey(),
    'groupselect' => $groupselect,
    'canimport' => $canimport,
    'rows' => array_slice($rows, $page * $perpage, $perpage),
    'hasrows' => !empty($rows),
    'importcount' => $importcount,
    'hasimport' => $importcount > 0,
    'pagingbar' => $OUTPUT->paging_bar(count($rows), $page, $perpage, $pageurl),
    'importedcount' => $importedcount,
    'hasimported' => $importedcount > 0,
    'undourl' => (new moodle_url($pageurl, ['action' => 'undo']))->out(false),
]);
echo $OUTPUT->footer();
