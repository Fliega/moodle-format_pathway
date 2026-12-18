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
 * Pure game and learning rules (no database access) so they are trivially unit-testable.
 *
 * @package    format_pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class engine {
    /** @var int XP granted for a successful spaced review. */
    public const XP_REVIEW = 5;

    /** @var int Highest Leitner box; remembering an item here graduates it. */
    public const MAX_BOX = 5;

    /** @var int XP granted for a perfect score; also used to detect perfect results. */
    public const XP_PERFECT = 25;

    /** @var string[] Badge keys in display order. */
    public const BADGES = [
        'firststep', 'onaroll', 'weekwarrior', 'levelfive', 'unitclear', 'perfectionist', 'sharpmemory', 'courseclear',
    ];

    /** @var string[] Font Awesome icon for each badge. */
    public const BADGE_ICONS = [
        'firststep' => 'fa-seedling',
        'onaroll' => 'fa-fire',
        'weekwarrior' => 'fa-bolt',
        'levelfive' => 'fa-gem',
        'unitclear' => 'fa-flag-checkered',
        'perfectionist' => 'fa-bullseye',
        'sharpmemory' => 'fa-brain',
        'courseclear' => 'fa-trophy',
    ];

    /** @var int[] Node horizontal positions used to make the trail wind. */
    public const WIGGLE = [2, 3, 4, 3, 2, 1, 0, 1];

    /**
     * Level data for a total amount of XP. Reaching level N+1 costs 100 + 50 * (N - 1) XP.
     *
     * @param int $xp Total XP.
     * @return array level, xpinlevel, xpforlevel and percent keys.
     */
    public static function level_for_xp(int $xp): array {
        $level = 1;
        $needed = 100;
        $remaining = max(0, $xp);
        while ($remaining >= $needed) {
            $remaining -= $needed;
            $level++;
            $needed += 50;
        }
        return [
            'level' => $level,
            'xpinlevel' => $remaining,
            'xpforlevel' => $needed,
            'percent' => (int) floor($remaining * 100 / $needed),
        ];
    }

    /**
     * XP for completing an activity, rewarding strong results.
     *
     * @param float|null $percent Grade percentage, null when the activity has no grade.
     * @return int
     */
    public static function xp_for_completion(?float $percent): int {
        if ($percent === null) {
            return 10;
        }
        if ($percent >= 100) {
            return self::XP_PERFECT;
        }
        if ($percent >= 90) {
            return 20;
        }
        if ($percent >= 70) {
            return 15;
        }
        return 10;
    }

    /**
     * Current and best streak from a list of active days.
     *
     * A streak stays alive until the end of the day after the last active day.
     *
     * @param string[] $days Active days as Y-m-d strings (duplicates allowed).
     * @param string $today Today as a Y-m-d string.
     * @return array current, best and donetoday keys.
     */
    public static function streak(array $days, string $today): array {
        $utc = new \DateTimeZone('UTC');
        $set = array_flip(array_unique($days));
        $donetoday = isset($set[$today]);

        $cursor = new \DateTimeImmutable($today, $utc);
        if (!$donetoday) {
            $cursor = $cursor->modify('-1 day');
        }
        $current = 0;
        while (isset($set[$cursor->format('Y-m-d')])) {
            $current++;
            $cursor = $cursor->modify('-1 day');
        }

        $sorted = array_keys($set);
        sort($sorted);
        $best = 0;
        $run = 0;
        $previous = null;
        foreach ($sorted as $day) {
            $consecutive = $previous !== null
                && (new \DateTimeImmutable($previous, $utc))->modify('+1 day')->format('Y-m-d') === $day;
            $run = $consecutive ? $run + 1 : 1;
            $best = max($best, $run);
            $previous = $day;
        }

        return ['current' => $current, 'best' => $best, 'donetoday' => $donetoday];
    }

    /**
     * Days until the next review for a Leitner box.
     *
     * @param int $box Box number, 1 to MAX_BOX.
     * @return int
     */
    public static function interval_days(int $box): int {
        $intervals = [1 => 1, 2 => 3, 3 => 7, 4 => 14, 5 => 30];
        return $intervals[min(max($box, 1), self::MAX_BOX)];
    }

    /**
     * The box an item moves to after a review.
     *
     * @param int $box Current box.
     * @param bool $remembered Whether the learner remembered the material.
     * @return int
     */
    public static function next_box(int $box, bool $remembered): int {
        return $remembered ? min($box + 1, self::MAX_BOX) : 1;
    }

    /**
     * State of a node on the trail.
     *
     * @param bool $completed Completed (passed).
     * @param bool $failed Completed with a failing result.
     * @param bool $inreview Currently in the weak spot queue.
     * @param bool $locked Locked by the path.
     * @return string One of done, weak, locked or todo.
     */
    public static function classify(bool $completed, bool $failed, bool $inreview, bool $locked): string {
        if ($failed || ($completed && $inreview)) {
            return 'weak';
        }
        if ($completed) {
            return 'done';
        }
        return $locked ? 'locked' : 'todo';
    }

    /**
     * Whether the next node is unlocked given the state of the previous one.
     *
     * Weak nodes unlock the path on purpose: learners keep momentum and the review queue brings weak spots back.
     *
     * @param string|null $previous State of the previous node, null for the first node.
     * @return bool
     */
    public static function unlocks(?string $previous): bool {
        return $previous === null || in_array($previous, ['done', 'weak'], true);
    }

    /**
     * Splits a total as evenly as possible over a number of slots, earliest slots first.
     *
     * @param int $total Items to distribute.
     * @param int $slots Number of slots.
     * @return int[]
     */
    public static function distribute(int $total, int $slots): array {
        $slots = max(1, $slots);
        $base = intdiv(max(0, $total), $slots);
        $extra = max(0, $total) % $slots;
        $result = [];
        for ($i = 0; $i < $slots; $i++) {
            $result[] = $base + ($i < $extra ? 1 : 0);
        }
        return $result;
    }

    /**
     * Builds a study plan spreading lessons and reviews over the days left.
     *
     * @param int $lessons Remaining lessons.
     * @param int $reviews Reviews in the queue.
     * @param int $days Days available, today included.
     * @return array[] One entry per day with lessons and reviews keys.
     */
    public static function build_plan(int $lessons, int $reviews, int $days): array {
        $lessonsperday = self::distribute($lessons, $days);
        $reviewsperday = self::distribute($reviews, $days);
        $plan = [];
        foreach ($lessonsperday as $index => $count) {
            $plan[] = ['lessons' => $count, 'reviews' => $reviewsperday[$index]];
        }
        return $plan;
    }

    /**
     * Badges a learner qualifies for.
     *
     * @param array $stats lessonsdone, totalnodes, level, beststreak, unitscomplete, perfect and mastered counts.
     * @return string[] Badge keys.
     */
    public static function earned_badges(array $stats): array {
        $rules = [
            'firststep' => $stats['lessonsdone'] >= 1,
            'onaroll' => $stats['beststreak'] >= 3,
            'weekwarrior' => $stats['beststreak'] >= 7,
            'levelfive' => $stats['level'] >= 5,
            'unitclear' => $stats['unitscomplete'] >= 1,
            'perfectionist' => $stats['perfect'] >= 1,
            'sharpmemory' => $stats['mastered'] >= 1,
            'courseclear' => $stats['totalnodes'] > 0 && $stats['lessonsdone'] >= $stats['totalnodes'],
        ];
        return array_keys(array_filter($rules));
    }

    /**
     * Competition ranks (1, 2, 2, 4) for XP totals already sorted from high to low.
     *
     * @param int[] $xpbyuser XP keyed by user id, sorted descending.
     * @return int[] Rank keyed by user id.
     */
    public static function rank_rows(array $xpbyuser): array {
        $ranks = [];
        $position = 0;
        $rank = 0;
        $previous = null;
        foreach ($xpbyuser as $userid => $xp) {
            $position++;
            if ($previous === null || (int) $xp !== $previous) {
                $rank = $position;
                $previous = (int) $xp;
            }
            $ranks[$userid] = $rank;
        }
        return $ranks;
    }
}
