# Pathway Map course format for Moodle

A course format that presents a course as a single path of activities and adds progress tracking, spaced review of
difficult activities, study plans and a dashboard for teachers.

> Looking for a more advanced course format? Try [Skill tree](https://github.com/Fliega/moodle-format_skilltree)
> (`format_skilltree`), which shows sections as a map with prerequisites.

[![CI](https://github.com/Fliega/moodle-format_pathway/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-format_pathway/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-format_pathway?include_prereleases&label=release)](https://github.com/Fliega/moodle-format_pathway/releases)
![Moodle 5.0 to 5.3](https://img.shields.io/badge/Moodle-5.0%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Which format fits](#which-course-format-fits) · [Compatibility](#compatibility) · [Installation](#installation) · [Guide](docs/GUIDE.md) ·
[Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Course page of a learner with level, streak, daily goal, the next activity, activities due for review and achievements](docs/images/learner-overview.png)

## Overview

A course with many sections is usually shown as one long page. Learners lose their place, and teachers often notice who
has fallen behind only when assessment results arrive. Pathway Map shows learners one path with the next activity
highlighted. Activities that were failed or completed with a low grade enter a review queue and return after a few days.
Teachers see who has not started, who has become inactive and which activities cause difficulties for many learners.

The format builds on Moodle activity completion. Every activity with completion tracking becomes a stop on the path, and
in editing mode the standard Moodle course editor is shown. No other plugin or external service is needed.

## Features

### Learners

- One path through the course that distinguishes completed, next, available, locked and to be reviewed activities
- Experience points (XP), levels, streaks and a daily goal
- Review queue ("weak spots") with intervals of 1, 3, 7, 14 and 30 days; learners can also add activities themselves
- Study plan that spreads the remaining activities and reviews over the days up to a target date
- Eight achievements, which can be linked to Moodle course badges
- Optional leaderboard for the last 7 days and all time. Learners have to join it and can use a nickname.
- Review reminders, at most one message a day, by email or notification according to the preferences of the learner
- The path in the Moodle App, in a *Pathway* tab: open activities, mark them for review, answer reviews that are due, and
  see progress, the active challenge and achievements

### Teachers

- Dashboard with class figures, the activities that most learners struggle with, and a learner table that lists those
  who need attention first
- Group filter, and downloads as CSV, Excel, ODS and the other data formats enabled on the site
- Team challenges: a shared XP goal within a time window, with an optional multiplier of 1.5, 2 or 3. In courses with
  groups, each group is a team.
- Import of points from the [Level Up XP](https://github.com/FMCorz/moodle-block_xp) block (`block_xp`), if it is
  installed, with a preview and the option to remove the import again
- Optional path locking, so that activities unlock in order. Activities in the review queue do not block progress.

## Screenshots

The images were taken with an earlier release. Details such as icons and table columns differ in the current
version.

**Path with completed activities, an activity to review, the next activity and an available activity**

<img src="docs/images/trail.png" width="420" alt="Vertical path of five activities, each with an icon for its state and a link to mark it for review">

**Team challenge**

![Team challenge with the shared progress bar and the standings of the teams](docs/images/team-challenge.png)

**Leaderboard**

![Leaderboard with nicknames and XP for the last 7 days and all time](docs/images/leaderboard.png)

**Study plan**

![Study plan with target date, daily goal and the work for each day](docs/images/study-plan.png)

**Achievements**

![Eight achievements, four of them earned](docs/images/badges.png)

**Teacher dashboard**

![Teacher dashboard with class figures, weak spots by activity, the learner table and team challenges](docs/images/teacher-dashboard.png)

## Which course format fits

Three course formats by the same author cover different needs:

| You need | Format | What it offers | Moodle |
| --- | --- | --- | --- |
| Several views of one course, with insights for teachers | [Atlas](https://github.com/Fliega/moodle-format_atlas) | Cards, syllabus, timeline, focus view and skill map; mastery and review questions from quiz answers; rules between sections; master courses and learner records | 4.5 to 5.3 |
| A map of sections that teachers draw, with prerequisites | [Skill Tree](https://github.com/Fliega/moodle-format_skilltree) | Auto-Build from an existing course, side-quests, testing out, experience points, tiers with badges, map templates, a source for custom reports | 4.5 to 5.3 |
| One path of activities with points and rewards | **Pathway Map** (this format) | Experience points, levels, streaks, a review queue, study plans, an optional leaderboard, team challenges and a teacher dashboard | 5.0 to 5.3 |

They are separate plugins, and none of them needs another. Several can be installed on one site; each course uses one format.
Sections, activities, grades and completion stay when a course changes its format. Points, maps and settings of a format are
not carried over to another one. If only the look of the section list should change, formats such as Tiles, Grid or Onetopic
are enough.

## Compatibility

| | |
| --- | --- |
| Component | `format_pathway` |
| Install path | `course/format/pathway` |
| Moodle | 5.0 to 5.3 LTS |
| PHP | 8.2 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.0.1 (stable) |
| Dependencies | None. Optional: `block_xp`, to import its points (tested with 21.1) |

## Quality

Figures of version 1.0.1 on Moodle 5.3:

| What | How much |
| --- | --- |
| Unit tests | 145 tests with 615 checks, on PostgreSQL and MariaDB |
| Browser tests | 13 scenarios with 190 steps in Chrome |
| Trial with realistic data | 300 learners in 6 groups; path and XP compared with separate database queries, no difference |
| Large courses | Formats switched and courses edited with 1, 50 and 150 units |
| Upgrade | From 1.0.0 with 300 learners and 100,000 XP rows, 8 seconds |

The import was tried with version 21.1 of the Level Up XP block. The Moodle App itself was not used; the content for it was
checked on the server. The figures do not replace a trial on your own site. The [test plan](docs/TEST_PLAN.md) describes
how to repeat the tests.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-format_pathway/releases) and upload
   it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to `course/format/pathway`
   (`public/course/format/pathway` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. In the course settings, set *Course format* to *Pathway map*.
4. Enable activity completion in the course and set a completion condition for each activity. Only activities with
   completion tracking appear on the path.

To link achievements to Moodle badges, course badges have to be enabled under *Site administration > Badges > Badges
settings*. The [guide](docs/GUIDE.md#connecting-moodle-badges) describes the steps.

## Configuration

The plugin has no site settings. Teachers configure it in the course settings under *Course format*:

| Setting | Default | Purpose |
| --- | --- | --- |
| Weak spot threshold | 70% | Activities completed with a grade below this value join the review queue, as do failed ones |
| Lock the path | No | An activity unlocks once the previous one is completed. Activities in a subsection do not hold up those after it |
| Default daily XP goal | 30 XP | Goal for learners who have not set a study plan |
| Leaderboard | Yes | Learners can join the leaderboard |
| Review reminders | Yes | Learners receive a message when reviews are due |

Reminders are sent by the scheduled task *Send review reminders*, which runs daily between 07:00 and 08:00 server time.
Hidden courses are left out until they are shown again.

## Progress rules

- An activity gives XP once, on completion: 25 for a grade of 100%, 20 from 90%, 15 from 70%, and 10 otherwise or
  without a grade. A successful review gives 5 XP, at most once a day for each activity.
- A streak lasts until the end of the day after the last active day.
- *Got it* moves an item to the next review interval, and after the last interval it leaves the queue. *Still shaky*
  returns it to the first interval.
- A grade given or changed after the completion updates the review queue, not the XP.
- Grades that are hidden from the learner do not affect XP or the review queue.
- XP imported from the Level Up XP block counts for the total, the level and the all time leaderboard only.

The [guide](docs/GUIDE.md) lists the conditions of each achievement and the rules for challenges.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `format/pathway:viewdashboard` | Non-editing teacher, editing teacher, manager | Open the teacher dashboard |
| `format/pathway:manage` | Editing teacher, manager | Create and delete team challenges; import points, together with `block/xp:viewreport`; with `moodle/badges:awardbadge`, also link achievements to badges |

## Web services

The functions are available to AJAX calls and in the Moodle App service. They act for the current user only and need an
active enrolment in the course.

| Function | Purpose |
| --- | --- |
| `format_pathway_submit_review` | Record the result of a review |
| `format_pathway_save_plan` | Save or remove the study plan |
| `format_pathway_toggle_review` | Add an activity to the review queue, or remove it |
| `format_pathway_set_leaderboard` | Join or leave the leaderboard |

## Security and privacy

- The Privacy API is implemented for export and deletion of XP, review queue, study plan, achievements and leaderboard
  membership. The time of the last reminder is exported as a user preference.
- Members of the leaderboard see the nickname (or name) and XP of other members. Apart from that, learners see only
  totals of the class and of groups.
- With separate groups, learners see only members of their own groups on the leaderboard and only their own team.
  Teachers without access to all groups see only learners of their own groups on the dashboard and in downloads.
- Resetting a course with its completion data removes XP, review queue and achievements, except imported XP.
- Deleting a course removes its Pathway data, also if the course was switched to another format before.

## Backup and restore

Course backups always include team challenges and badge links. With user data they also include XP, review queue, study
plans, achievements and leaderboard membership, which are restored against the new copies of the activities. Course
copies work the same way.

## Accessibility

Every stop on the path announces its state to screen readers. The next stop is animated only if the browser does not ask
for reduced motion.

## Known limitations

- The study plan and the leaderboard are available in the browser only, not in the Moodle App.
- Activities without completion tracking do not appear on the path.
- The import from the Level Up XP block takes the total of each learner, not the history, rules, level names or badges
  of the block. It is not possible when the block counts points for the whole site.
- If several challenges run at the same time, learners see the one that ends first. The highest multiplier applies;
  multipliers are not combined.

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Tests: [test plan](docs/TEST_PLAN.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](http://fliega.com). Licensed under the [GNU General Public License v3 or
later](LICENSE). Provided without warranty; use at your own risk.
