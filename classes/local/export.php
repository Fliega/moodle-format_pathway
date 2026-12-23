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
 * Turns the teacher dashboard tables into rows for Moodle's dataformat download (CSV, Excel, ODS and so on).
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class export {
    /** @var string The learner table. */
    public const LEARNERS = 'learners';

    /** @var string The weak spots by activity table. */
    public const HOTSPOTS = 'hotspots';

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
     * Whether a table name can be exported.
     *
     * @param string $table Table name.
     * @return bool
     */
    public static function is_valid_table(string $table): bool {
        return in_array($table, [self::LEARNERS, self::HOTSPOTS], true);
    }

    /**
     * Column headings for a table.
     *
     * @param string $table Table name.
     * @return string[]
     */
    public function get_columns(string $table): array {
        $keys = $table === self::LEARNERS ?
            ['colname', 'colxp', 'collastactive', 'colweak', 'coldue', 'colstatus'] :
            ['colactivity', 'collearners', 'colshare', 'colfailed', 'collowgrade', 'colmanual', 'coldue', 'colstrength'];
        return array_map(static fn(string $key): string => get_string($key, 'format_pathway'), $keys);
    }

    /**
     * Rows for a table, in the same order as on the dashboard.
     *
     * @param string $table Table name.
     * @param int $groupid Restrict to a group, 0 for everyone, dashboard::NO_GROUP for nobody.
     * @return array[]
     */
    public function get_rows(string $table, int $groupid = 0): array {
        $dashboard = new dashboard($this->course);
        if ($table === self::LEARNERS) {
            return array_map([$this, 'learner_row'], $dashboard->get_learners($groupid));
        }
        return array_map([$this, 'hotspot_row'], $dashboard->get_hotspots($groupid));
    }

    /**
     * Download file name without extension.
     *
     * @param string $table Table name.
     * @return string
     */
    public function get_filename(string $table): string {
        $name = get_string($table === self::LEARNERS ? 'learnersattn' : 'hotspots', 'format_pathway');
        return clean_filename($this->course->shortname . ' - ' . $name . ' - ' . userdate(time(), '%Y-%m-%d'));
    }

    /**
     * Makes a text cell safe for spreadsheets: plain text, and no leading character that starts a formula.
     *
     * @param string $value Cell text, possibly with HTML.
     * @return string
     */
    public static function clean_cell(string $value): string {
        $value = trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $value = "'" . $value;
        }
        return $value;
    }

    /**
     * One learner row.
     *
     * @param array $learner Row from dashboard::get_learners().
     * @return array
     */
    private function learner_row(array $learner): array {
        $status = [];
        if ($learner['isneverstarted']) {
            $status[] = get_string('statusneverstarted', 'format_pathway');
        }
        if ($learner['isinactive']) {
            $status[] = get_string('statusinactive', 'format_pathway');
        }
        if ($learner['hasdue']) {
            $status[] = $learner['duelabel'];
        }
        return [
            self::clean_cell($learner['name']),
            $learner['xp'],
            self::clean_cell($learner['lastactive']),
            $learner['weak'],
            $learner['due'],
            implode(', ', $status),
        ];
    }

    /**
     * One weak spots by activity row.
     *
     * @param array $hotspot Row from dashboard::get_hotspots().
     * @return array
     */
    private function hotspot_row(array $hotspot): array {
        return [
            self::clean_cell($hotspot['name']),
            $hotspot['learners'],
            $hotspot['share'],
            $hotspot['failed'],
            $hotspot['lowgrade'],
            $hotspot['manual'],
            $hotspot['due'],
            $hotspot['avgbox'],
        ];
    }
}
