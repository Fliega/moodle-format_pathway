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
 * Unit tests for the pure rules engine.
 *
 * @package    format_pathway
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_pathway\local\engine
 */
final class engine_test extends \basic_testcase {
    /**
     * Level thresholds grow by 50 XP per level.
     *
     * @dataProvider level_provider
     * @param int $xp Total XP.
     * @param int $level Expected level.
     * @param int $inlevel Expected XP inside the level.
     * @param int $needed Expected XP needed for the level.
     */
    public function test_level_for_xp(int $xp, int $level, int $inlevel, int $needed): void {
        $result = engine::level_for_xp($xp);
        $this->assertSame($level, $result['level']);
        $this->assertSame($inlevel, $result['xpinlevel']);
        $this->assertSame($needed, $result['xpforlevel']);
    }

    /**
     * Data for test_level_for_xp.
     *
     * @return array
     */
    public static function level_provider(): array {
        return [
            'start' => [0, 1, 0, 100],
            'almost level two' => [99, 1, 99, 100],
            'level two' => [100, 2, 0, 150],
            'level three' => [250, 3, 0, 200],
            'negative is clamped' => [-5, 1, 0, 100],
        ];
    }

    /**
     * Strong grades earn more XP.
     *
     * @dataProvider xp_provider
     * @param float|null $percent Grade percentage.
     * @param int $expected Expected XP.
     */
    public function test_xp_for_completion(?float $percent, int $expected): void {
        $this->assertSame($expected, engine::xp_for_completion($percent));
    }

    /**
     * Data for test_xp_for_completion.
     *
     * @return array
     */
    public static function xp_provider(): array {
        return [
            'no grade' => [null, 10],
            'low' => [40.0, 10],
            'good' => [75.0, 15],
            'great' => [95.0, 20],
            'perfect' => [100.0, 25],
        ];
    }

    /**
     * Streak maths, including the grace until the end of the next day.
     *
     * @dataProvider streak_provider
     * @param string[] $days Active days.
     * @param string $today Today.
     * @param array $expected Expected result.
     */
    public function test_streak(array $days, string $today, array $expected): void {
        $this->assertSame($expected, engine::streak($days, $today));
    }

    /**
     * Data for test_streak.
     *
     * @return array
     */
    public static function streak_provider(): array {
        return [
            'no activity' => [[], '2026-12-05', ['current' => 0, 'best' => 0, 'donetoday' => false]],
            'active today only' => [['2026-12-05'], '2026-12-05', ['current' => 1, 'best' => 1, 'donetoday' => true]],
            'three days running' => [
                ['2026-12-03', '2026-12-04', '2026-12-05', '2026-12-05'],
                '2026-12-05',
                ['current' => 3, 'best' => 3, 'donetoday' => true],
            ],
            'alive until end of today' => [
                ['2026-12-03', '2026-12-04'],
                '2026-12-05',
                ['current' => 2, 'best' => 2, 'donetoday' => false],
            ],
            'broken streak keeps best' => [
                ['2026-11-01', '2026-11-02', '2026-11-03', '2026-12-05'],
                '2026-12-05',
                ['current' => 1, 'best' => 3, 'donetoday' => true],
            ],
            'month boundary' => [
                ['2026-11-30', '2026-12-01'],
                '2026-12-01',
                ['current' => 2, 'best' => 2, 'donetoday' => true],
            ],
        ];
    }

    /**
     * Leitner boxes move up on success and reset on failure.
     */
    public function test_next_box_and_intervals(): void {
        $this->assertSame(2, engine::next_box(1, true));
        $this->assertSame(5, engine::next_box(5, true));
        $this->assertSame(1, engine::next_box(4, false));
        $this->assertSame(1, engine::interval_days(1));
        $this->assertSame(30, engine::interval_days(5));
        $this->assertSame(30, engine::interval_days(99));
        $this->assertSame(1, engine::interval_days(0));
    }

    /**
     * Node classification.
     *
     * @dataProvider classify_provider
     * @param array $input completed, failed, inreview, locked.
     * @param string $expected Expected state.
     */
    public function test_classify(array $input, string $expected): void {
        $this->assertSame($expected, engine::classify(...$input));
    }

    /**
     * Data for test_classify.
     *
     * @return array
     */
    public static function classify_provider(): array {
        return [
            'fresh' => [[false, false, false, false], 'todo'],
            'locked' => [[false, false, false, true], 'locked'],
            'done' => [[true, false, false, false], 'done'],
            'done stays done when lock flips' => [[true, false, false, true], 'done'],
            'failed' => [[false, true, false, false], 'weak'],
            'in review' => [[true, false, true, false], 'weak'],
        ];
    }

    /**
     * Weak spots do not block the path.
     */
    public function test_unlocks(): void {
        $this->assertTrue(engine::unlocks(null));
        $this->assertTrue(engine::unlocks('done'));
        $this->assertTrue(engine::unlocks('weak'));
        $this->assertFalse(engine::unlocks('todo'));
        $this->assertFalse(engine::unlocks('locked'));
    }

    /**
     * Study plans spread work evenly, earliest days first.
     */
    public function test_build_plan(): void {
        $this->assertSame([3, 3, 2, 2], engine::distribute(10, 4));
        $this->assertSame([0], engine::distribute(0, 0));
        $plan = engine::build_plan(10, 3, 4);
        $this->assertCount(4, $plan);
        $this->assertSame(['lessons' => 3, 'reviews' => 1], $plan[0]);
        $this->assertSame(['lessons' => 2, 'reviews' => 0], $plan[3]);
        $this->assertSame(10, array_sum(array_column($plan, 'lessons')));
        $this->assertSame(3, array_sum(array_column($plan, 'reviews')));
    }

    /**
     * Badge rules.
     */
    public function test_earned_badges(): void {
        $none = ['lessonsdone' => 0, 'totalnodes' => 4, 'level' => 1, 'beststreak' => 0,
            'unitscomplete' => 0, 'perfect' => 0, 'mastered' => 0];
        $this->assertSame([], engine::earned_badges($none));

        $some = ['lessonsdone' => 2, 'beststreak' => 3, 'perfect' => 1] + $none;
        $this->assertEqualsCanonicalizing(['firststep', 'onaroll', 'perfectionist'], engine::earned_badges($some));

        $all = ['lessonsdone' => 4, 'totalnodes' => 4, 'level' => 5, 'beststreak' => 7,
            'unitscomplete' => 1, 'perfect' => 1, 'mastered' => 1];
        $this->assertEqualsCanonicalizing(engine::BADGES, engine::earned_badges($all));

        $empty = ['lessonsdone' => 0, 'totalnodes' => 0] + $all;
        $this->assertNotContains('courseclear', engine::earned_badges($empty));
    }

    /**
     * Every badge has an icon.
     */
    public function test_badge_icons_cover_all_badges(): void {
        $this->assertEqualsCanonicalizing(engine::BADGES, array_keys(engine::BADGE_ICONS));
    }

    /**
     * Ties share a rank and the next rank skips ahead.
     */
    public function test_rank_rows(): void {
        $this->assertSame([7 => 1, 3 => 2, 9 => 2, 4 => 4], engine::rank_rows([7 => 50, 3 => 40, 9 => 40, 4 => 10]));
        $this->assertSame([], engine::rank_rows([]));
    }
}
