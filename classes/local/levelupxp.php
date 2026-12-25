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

/**
 * Reads points from the Level Up XP block (block_xp), when it is installed. Nothing is ever written there.
 *
 * The points are read from the table of the block and not through its classes: the table has kept its columns since the
 * first releases, and one query is enough for a whole class.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class levelupxp {
    /** @var string Table of the block with one row per course and user. */
    private const TABLE = 'block_xp';

    /**
     * Whether the block is installed, with its files and its table.
     *
     * @return bool
     */
    public static function is_installed(): bool {
        global $DB;
        return \core_component::get_component_directory('block_xp') !== null &&
            (bool) get_config('block_xp', 'version') &&
            $DB->get_manager()->table_exists(self::TABLE);
    }

    /**
     * Whether the block counts points for the whole site. They cannot be assigned to a course then.
     *
     * @return bool
     */
    public static function is_sitewide(): bool {
        return (int) get_config('block_xp', 'context') === CONTEXT_SYSTEM;
    }

    /**
     * Whether the current user may see the points of other people in the block.
     *
     * Older versions of the block have no capability for the report; managing the block was needed there.
     *
     * @param \context_course $context The course context.
     * @return bool
     */
    public static function can_view_points(\context_course $context): bool {
        $capability = get_capability_info('block/xp:viewreport') ? 'block/xp:viewreport' : 'block/xp:manage';
        return has_capability($capability, $context);
    }

    /**
     * Whether points can be read for a course at all: installed, and counted per course.
     *
     * @return bool
     */
    public static function is_usable(): bool {
        return self::is_installed() && !self::is_sitewide();
    }

    /**
     * Whether anybody has points in a course.
     *
     * @param int $courseid Course id.
     * @return bool
     */
    public static function has_points(int $courseid): bool {
        global $DB;
        return self::is_usable() &&
            $DB->record_exists_select(self::TABLE, 'courseid = :courseid AND xp > 0', ['courseid' => $courseid]);
    }

    /**
     * Points of everybody in a course.
     *
     * @param int $courseid Course id.
     * @return int[] Points keyed by user id, without people who have none.
     */
    public static function get_points(int $courseid): array {
        global $DB;
        if (!self::is_usable()) {
            return [];
        }
        return array_map('intval', $DB->get_records_select_menu(
            self::TABLE,
            'courseid = :courseid AND xp > 0',
            ['courseid' => $courseid],
            '',
            'userid, xp'
        ));
    }
}
