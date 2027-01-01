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
 * Tests for the teacher dashboard export.
 *
 * @package    format_pathway
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_pathway\local\export
 */
final class export_test extends \advanced_testcase {
    /**
     * Cells that a spreadsheet would read as a formula are made harmless, and HTML is stripped.
     *
     * @dataProvider cell_provider
     * @param string $input Raw value.
     * @param string $expected Cleaned value.
     */
    public function test_clean_cell(string $input, string $expected): void {
        $this->assertSame($expected, export::clean_cell($input));
    }

    /**
     * Values for test_clean_cell().
     *
     * @return array[]
     */
    public static function cell_provider(): array {
        return [
            'plain' => ['Quiz one', 'Quiz one'],
            'formula' => ['=HYPERLINK("x")', "'=HYPERLINK(\"x\")"],
            'plus' => ['+1', "'+1"],
            'minus' => ['-2', "'-2"],
            'at' => ['@SUM(A1)', "'@SUM(A1)"],
            'html' => ['<span class="x">Fractions &amp; decimals</span>', 'Fractions & decimals'],
            'empty' => ['', ''],
        ];
    }

    /**
     * Only the two dashboard tables can be exported.
     */
    public function test_is_valid_table(): void {
        $this->assertTrue(export::is_valid_table(export::LEARNERS));
        $this->assertTrue(export::is_valid_table(export::HOTSPOTS));
        $this->assertFalse(export::is_valid_table('users'));
    }

    /**
     * Rows match the dashboard and have one cell per column.
     */
    public function test_rows(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'pathway', 'enablecompletion' => 1, 'shortname' => 'C1']);
        $learner = $generator->create_user(['firstname' => '=cmd', 'lastname' => 'Learner']);
        $idle = $generator->create_user(['firstname' => 'Idle', 'lastname' => 'Learner']);
        $generator->enrol_user($learner->id, $course->id, 'student');
        $generator->enrol_user($idle->id, $course->id, 'student');
        $page = $generator->create_module('page', [
            'course' => $course->id,
            'name' => 'Page one',
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $manager = new manager(get_course($course->id), (int) $learner->id);
        $manager->award_xp((int) $page->cmid, 20, 'completion');
        $manager->add_review((int) $page->cmid);

        $export = new export(get_course($course->id));

        $learners = $export->get_rows(export::LEARNERS);
        $this->assertCount(2, $learners);
        $this->assertCount(count($export->get_columns(export::LEARNERS)), $learners[0]);
        $this->assertSame("'=cmd Learner", $learners[0][0]);
        $this->assertSame(20, $learners[0][1]);
        $this->assertSame(1, $learners[0][3]);
        $this->assertStringContainsString('1 review due', $learners[0][5]);
        $this->assertSame('Not started', $learners[1][5]);

        $hotspots = $export->get_rows(export::HOTSPOTS);
        $this->assertCount(1, $hotspots);
        $this->assertCount(count($export->get_columns(export::HOTSPOTS)), $hotspots[0]);
        $this->assertSame('Page one', $hotspots[0][0]);
        $this->assertSame(1, $hotspots[0][1]);
        $this->assertSame(50, $hotspots[0][2]);

        $this->assertStringStartsWith('C1 - Learners - ', $export->get_filename(export::LEARNERS));
    }
}
