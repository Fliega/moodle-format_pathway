# Pathway map (format_pathway)

A course format for Moodle that lays a course out as a trail. Each activity with completion tracking is a stop on the
path, and learners collect XP, keep a streak going and come back to the things they got wrong.

![Moodle 5.0+](https://img.shields.io/badge/Moodle-5.0%2B-f98012)
![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
![License GPLv3+](https://img.shields.io/badge/license-GPL%20v3%2B-2ea44f)
![Maturity alpha](https://img.shields.io/badge/maturity-alpha-orange)
[![Moodle Plugin CI](https://github.com/Fliega/moodle-format_pathway/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-format_pathway/actions/workflows/ci.yml)

## Why I built it

A typical Moodle course is one long page of sections. Learners scroll, lose their place, and don't really know what to do
next. Teachers usually find out who has fallen behind when the test results come in.

Pathway tries to fix both. Learners see one path with the next step highlighted. If they fail an activity it goes into a
review queue and comes back a few days later. Teachers get a dashboard that lists who hasn't started, who has gone quiet,
and which activities most of the class is struggling with.

Because it is a course format, there's nothing else to install. Choose it in the course settings, turn on activity
completion, and that's it.

## Screenshots

The learner's page: level, streak and daily goal at the top, a "Continue learning" button, weak spots that are due for
review, and the badge shelf.

![Learner overview](docs/images/learner-overview.png)

The trail. Completed, needs review, up next and available stops each look different. Locked stops wait until the ones
before them are done (if path locking is on).

<p align="center"><img src="docs/images/trail.png" alt="The trail" width="55%"></p>

Team challenge, leaderboard and study plan:

![Team challenge](docs/images/team-challenge.png)

![Leaderboard](docs/images/leaderboard.png)

![Study plan](docs/images/study-plan.png)

The teacher dashboard:

![Teacher dashboard](docs/images/teacher-dashboard.png)

## What learners get

- **A clear next step.** One path, and the next stop pulses (unless the browser asks for reduced motion).
- **XP and levels.** 10 to 25 XP per activity depending on the grade, given once per activity.
- **Streaks.** A streak lasts until the end of the day after your last active day, so missing one evening doesn't reset it.
- **Daily goal.** A ring showing today's XP against your own target.
- **Eight achievements.** First step, On a roll, Week warrior, High flyer, Unit cleared, Perfectionist, Sharp memory and
  Course cleared. New ones are marked for a day.
- **Weak spots.** Failed or low-scoring activities go into a Leitner queue (1, 3, 7, 14 and 30 days). "Got it" moves an
  item along, "Still shaky" sends it back to the start. Any stop can also be added to the queue by hand.
- **Study plan.** Pick a target date and a daily goal, and Pathway spreads the remaining work over the days left.
- **Leaderboard, if you want it.** Weekly and all time. Learners have to opt in, and they can use a nickname.
- **Team challenges.** The class works towards one XP goal. If the course uses groups, each group is a team. A challenge
  can boost XP (1.5x, 2x or 3x) while it runs.
- **Review reminders.** One message a morning when weak spots are due, listing them by course. Learners choose email,
  notification or both in their Moodle notification preferences.
- **Moodle App.** A Pathway tab in the app with level, streak, daily goal, next step, reviews and badges.

A few things are deliberate. The leaderboard is opt-in. Learners only see class and group totals, never another learner's
XP. Weak spots never block progress, so one bad quiz doesn't lock anyone out.

## What teachers get

**Dashboard.** Headline numbers (learners, weak spots, reviews due, inactive for 7+ days, XP this week), a list of the
activities the class struggles with most (failed, low grade, marked by the learner, due now), and a learner table that
puts the people who need attention at the top. You can filter by group (with separate groups, teachers only see their own), and download both tables as CSV, Excel or
any other format your site has enabled.

**Challenges.** Give it a name, a start and end time and a class XP goal, and optionally an XP multiplier for a double
XP week. Learners see a shared progress bar and the boost on the trail and in the app. A challenge that starts later
shows up for learners when it begins.

**Moodle badges.** You can link each Pathway achievement to an active course badge. When a learner earns the achievement,
Moodle issues the badge, so it shows up in their badge list and backpack. A badge is never issued twice.

**Normal editing.** With editing on, you get the standard Moodle course editor.

## Installation

1. Copy the plugin to `course/format/pathway` (`public/course/format/pathway` on Moodle 5.1 and later).
2. Go to Site administration > Notifications and run the upgrade.
3. In a course, set the course format to "Pathway map".
4. Turn on activity completion and add a completion condition to each activity. Only tracked activities appear on the trail.
5. Optionally adjust the course format options: weak spot threshold (70% by default), path locking, default daily goal,
   whether the leaderboard is available, and whether review reminders are sent.

For Moodle badges, enable course badges (Site administration > Badges > Badges settings), create a course badge with
manual criteria, then link it on the teacher dashboard.

## Requirements

- Moodle 5.0 or later
- PHP 8.2 or later

## Capabilities

- `format/pathway:viewdashboard` opens the teacher dashboard (teachers, editing teachers, managers).
- `format/pathway:manage` creates and deletes challenges (editing teachers, managers). Together with
  `moodle/badges:awardbadge` it also allows editing the badge links.

## Privacy, backup and course deletion

- The privacy provider covers export and deletion of everything stored per learner: XP, weak spots, study plans,
  achievements and leaderboard membership, plus the time of the last review reminder.
- Course backups always include challenges and badge links. Learner progress is included when the backup includes user
  data, and it is restored against the new copies of the activities. Course copy works the same way.
- Deleting a course removes all of its Pathway data, even if the course was switched to another format first.

## Status

Pathway map is in alpha, so features and settings can still change between releases. Ideas and bug reports are welcome
in the issue tracker.

Use at your own risk.

## Ideas for later

- The trail inside the Moodle App, not just the overview tab

## More

- [Full guide](docs/GUIDE.md) (teacher guide, challenges, badges, permissions)
- [Changelog](CHANGELOG.md)
- [Contributing](CONTRIBUTING.md) and [security policy](SECURITY.md)

## Author and license

Written by [Fliega](https://github.com/Fliega). Copyright 2026 Fliega.
Licensed under the GNU GPL v3 or later, see [LICENSE](LICENSE).
