<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Pathway Map. A trail of activities: a reading and an exercise are done, a quiz with 62 percent needs review and comes back after 1, 3, 7, 14 and 30 days, the next stop is marked, two more are locked."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-format_pathway/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/GUIDE.md#teacher-guide"><img src="docs/images/button-guide.svg" width="150" alt="Teacher guide"></a>
<a href="docs/reference.md#progress-rules"><img src="docs/images/button-rules.svg" width="164" alt="Points and rules"></a>
</p>

You got 62% in the quiz on fractions. In most courses that is the end of it: the box is ticked, the next topic begins. On
this path you go on too, but the quiz comes back.

| Review | 1st | 2nd | 3rd | 4th | 5th | then |
|---|---|---|---|---|---|---|
| Days to wait | 1 | 3 | 7 | 14 | 30 | off the list |

*Got it* moves an activity one step to the right. *Still shaky* sends it back to the start. The limit of 70% can be changed
for each course, and learners can add activities themselves.

Pathway Map is a course format for Moodle 5.0 to 5.3. It turns the activities of a course into one path, with the next one
always marked. **It needs activity completion:** what has no completion tracking is not on the path.

<details>
<summary><b>Points, streaks, leaderboard</b>: the leaderboard is only for those who join</summary>

<br>

A finished activity gives 10 to 25 points (XP) depending on the grade, a good review 5. There are levels, streaks, a daily
goal and eight achievements, which can be linked to course badges.

Learners join the leaderboard themselves and may use a nickname. Teachers can switch it off, or let teams or the whole
course work towards a shared goal.

</details>

<details>
<summary><b>What do teachers see?</b> Who has not started, who has gone quiet, and which activity trips up the class</summary>

<br>

The dashboard lists the learners who need attention first, and can be filtered by group and downloaded. In editing mode you
get the usual course editor of Moodle. An order can be enforced; activities waiting for review do not block it.

</details>

<details>
<summary><b>And before the exam?</b> A study plan up to a date that the learner chooses</summary>

<br>

What is left, and the reviews, are spread over the remaining days. One reminder a day at most, by email or notification,
as each learner prefers. The plan and the leaderboard are not in the Moodle App; the path and the reviews are.

</details>

<details>
<summary><b>Already using Level Up XP?</b> Its points can come along</summary>

<br>

Teachers can import the total of each learner from the `block_xp` block of the same course, with a preview and a way back.
History, rules and level names stay behind. It does not work if the block counts points for the whole site.
[Import step by step](docs/GUIDE.md#importing-points-from-the-level-up-xp-block)

</details>

<details>
<summary><b>Path, tree or atlas?</b> Three course formats by the same author</summary>

<br>

Pathway Map is one line from start to finish. [Skill Tree](https://github.com/Fliega/moodle-format_skilltree) branches, with
prerequisites that you draw. [Atlas](https://github.com/Fliega/moodle-format_atlas) shows a course in six views. The last two
also run on Moodle 4.5. [Compare them](docs/reference.md#which-course-format-fits)

</details>

### Start a path

1. Upload the [ZIP](https://github.com/Fliega/moodle-format_pathway/releases) under *Site administration > Plugins > Install
   plugins*, or copy it to `course/format/pathway` (below `public/` from Moodle 5.1 on).
2. In the course settings, choose the format *Pathway map*.
3. Switch on activity completion, and give each activity a completion condition.

## Quality

<details>
<summary>151 unit tests, and the path of 300 learners checked against the database. The Moodle App itself was not used.</summary>

<br>

| What | How much (version 1.0.2, Moodle 5.3; rows marked * are from 1.0.1) |
|---|---|
| Unit tests | 151 tests with 611 checks, PostgreSQL and MariaDB |
| Browser tests | 13 scenarios with 180 steps in Chrome |
| JavaScript tests | 16 tests in Node.js 22, among them a silent server and an ended login |
| Realistic trial * | 300 learners in 6 groups; path and points compared with separate database queries, no difference |
| Large courses * | formats switched and courses edited with 1, 50 and 150 units |
| Update * | from 1.0.0 with 300 learners and 100,000 rows of points in 8 seconds |

The import was last tried with version 1.0.1 and Level Up XP 21.1; its 7 unit tests and 2 browser scenarios need that plugin and are not in
the figures. For the Moodle App, only the content was checked on the server. The
figures do not replace a trial on your own site; the [test plan](docs/TEST_PLAN.md) shows how to repeat them.

</details>

---

[Reference](docs/reference.md) | [Guide](docs/GUIDE.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
