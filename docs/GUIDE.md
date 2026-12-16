# Pathway map (format_pathway)

A Moodle course format that turns a course into a Duolingo-style learning trail.
Units become banners, completion-tracked activities become nodes on a winding path, and learners get
XP, levels, streaks, badges, an opt-in leaderboard, spaced-repetition weak spots and a study plan.

## Features

- **Winding trail.** Every completion-tracked activity is a node: completed, up next, available, locked or needs review.
  The up-next node pulses (unless the user prefers reduced motion).
- **XP, levels and streaks.** XP is awarded once per activity on completion (10 to 25 depending on the grade).
  A streak stays alive until the end of the day after the last active day.
- **Daily goal ring.** Today's XP against the learner's goal.
- **Badges.** Eight achievements, awarded automatically and highlighted as "New!" for a day:

  | Badge | Earned when |
  | --- | --- |
  | First step | You complete your first activity |
  | On a roll | You reach a 3 day streak |
  | Week warrior | You reach a 7 day streak |
  | High flyer | You reach level 5 |
  | Unit cleared | You finish every activity in a unit |
  | Perfectionist | You score 100% on an activity |
  | Sharp memory | A weak spot graduates through reviews |
  | Course cleared | You finish every activity in the course |

- **Leaderboard (opt-in).** Ranks XP for the last 7 days and all time. Learners must join to see it and to appear on it,
  and can pick a nickname instead of their real name. Teachers can switch it off per course (Course format settings).
- **Weak spots.** Failed activities, and activities completed below the course threshold, enter a Leitner queue
  (1, 3, 7, 14, 30 days). "Got it" moves an item up a box and earns XP, "Still shaky" resets it, and after the last box
  it graduates.
- **Mark for review.** Every unlocked node has a button to add an activity to your weak spots by hand, or remove it.
  Manual marks are never cleared automatically.
- **Study plan.** Pick a target date and a daily goal. Remaining lessons and reviews are spread evenly over the days left,
  with a "today's mission" line.
- **Teacher dashboard.** A class-wide view (course navigation, or the "Teacher dashboard" button on the trail) with headline
  numbers, the activities most learners struggle with (failed, low grade, marked by learner, due now), and a learner table
  that puts those needing attention first (not started, inactive for 7+ days, reviews due). Filter by group.
- **Team challenges.** Teachers set a time-boxed class XP goal. Learners see a shared progress bar, and Moodle groups
  become teams ranked by XP earned inside the window. Without groups it is a purely cooperative class goal.
- **Moodle App.** A "Pathway" tab in the app shows level, streak, daily goal, what to do next, weak spots to review
  ("Got it" / "Still shaky"), the active challenge and earned badges.
- **Badge bridge.** Map each Pathway achievement to an active Moodle course badge; the official badge is issued automatically
  when the learner earns the achievement.
- **Optional locking.** Turn on "Lock the path" so activities unlock in order. Weak spots never block progress.
- **Editing mode** shows the standard Moodle course editor, so teachers keep all their usual tools.
- Keyboard and screen reader friendly: every node announces its state.

### About badges and the badge bridge

Moodle's core badges cannot be extended with new automatic criteria by a course format, so Pathway ships its own
achievement badges, which live in the plugin and are per course.

The **badge bridge** connects the two. On the teacher dashboard, pick an active course badge for any achievement.
When a learner earns that achievement, Pathway issues the Moodle badge (so it appears in their badge list and Open Badges
backpack like any other). Set up the course badge with manual criteria; Pathway does the issuing.

Requirements: badges and course badges must be enabled by an administrator
(Site administration > Badges > Badges settings). A badge is never issued twice, and earning achievements
works the same with or without the bridge.

### Permissions

- `format/pathway:viewdashboard` (teachers, editing teachers, managers) opens the dashboard.
- `format/pathway:manage` (editing teachers, managers) creates and deletes challenges and edits the badge bridge.

### Moodle App

The tab uses Moodle's mobile add-on mechanism (`db/mobile.php`, `classes/output/mobile.php`,
`templates/mobile_course_overview.mustache`) and the existing web services, which are now enabled for the official mobile
service. The course itself still opens in the app's standard section view; the trail is a web experience.
Make sure the "Moodle app web service" is enabled on your site.

## Teacher guide

### Setting up a course

1. Create or open a course, and set **Course format** to "Pathway map" (Course settings > Course format).
2. Turn on **activity completion** for the course and set a completion condition on each activity. Only activities with
   completion tracking become nodes on the trail.
3. In the course format options choose the weak spot threshold (default 70%), whether to lock the path, the default daily
   XP goal, and whether the leaderboard is available.

### Creating a team challenge

A challenge is a class-wide XP goal inside a time window. You need the `format/pathway:manage` capability, which editing
teachers and managers have by default.

1. Open the course and click **Teacher dashboard** (a button at the top of the trail, and also in the course navigation).
2. Scroll to **New challenge**.
3. Fill in the form:

   | Field | What it does |
   | --- | --- |
   | Challenge name | Shown to learners, up to 100 characters. |
   | Starts / Ends | The time window. Only XP earned inside it counts, and the end must be after the start. |
   | Class XP goal | The XP the whole class must reach together, at least 1. |

4. Click **Create challenge**. While the window is open, every learner sees a "Team challenge" card on their trail and in the
   Moodle App tab, with a shared progress bar toward the goal.

Good to know:

- **Teams.** If the course has Moodle groups, each group becomes a team and learners also see team standings (rank, members and
  total XP per group). Without groups it is a purely cooperative class goal. Create groups under Participants > Groups.
- **Schedule ahead.** A challenge starting in the future is listed as Upcoming and appears to learners when it begins.
- **Overlap.** If several challenges are running, learners see the one ending soonest.
- **Privacy.** Learners only see class and group totals, never other learners' individual XP.
- **Deleting.** Use **Delete** next to a challenge on the dashboard. Earned XP is not affected.
- **Picking a goal.** A rough guide: learners earn 10 to 25 XP per activity, so goal = learners x activities you expect them to
  complete in the window x about 15.

### Reading the dashboard

- **Headline numbers:** learners, how many have weak spots, reviews due, learners inactive for 7+ days (or not started), and
  XP earned this week.
- **Weak spots by activity:** the activities most learners are struggling with, split into failed, low grade, marked by the
  learner, and due now. These are good candidates to revisit in class.
- **Learners:** those needing attention come first. Use the group filter to focus on one group.

### Connecting Moodle badges

1. A site administrator enables badges and course badges (Site administration > Badges > Badges settings).
2. Create a course badge, give it manual criteria, and activate it.
3. On the Teacher dashboard, scroll to **Badge bridge**, choose a Moodle badge for each Pathway achievement, and save.

## Requirements

Moodle 5.0 or later (Bootstrap 5), PHP 8.2 or later. Activity completion must be enabled in the course and set on the activities.

## Install

1. Copy this folder to `course/format/pathway` (`public/course/format/pathway` on Moodle 5.1 and later).
2. Run the upgrade (Site administration > Notifications).
3. In a course, set Course format to "Pathway map".

Upgrading from 0.1.0 creates the badge and leaderboard tables automatically.

## The compiled JavaScript

`amd/build/pathway.min.js` is included and loads as is. It was produced with esbuild and wrapped in Moodle's AMD format,
not by Moodle's own Grunt pipeline, so it will not be byte-identical to what `grunt amd` generates and Moodle CI's
"grunt" step may report a difference. Regenerate it once from your Moodle root and commit the result:

```
npm install
npx grunt amd --root=course/format/pathway
```

The source map shipped here is a placeholder; Grunt replaces it with a real one.

## Tests and quality tooling

- **PHPUnit** (`tests/`): rules engine, manager and observer, web services, privacy provider.
- **Behat** (`tests/behat/pathway.feature`): empty trail, XP and badge after completing an activity, mark for review and
  practise, joining the leaderboard, teachers disabling the leaderboard, the teacher dashboard, and creating a team challenge.
  The Moodle App tab and the actual issuing of a Moodle badge are not covered by automated tests and need a manual check.
- **CI**: `.github/workflows/ci.yml` runs [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) on Moodle 5.0 and
  5.1: phplint, phpmd, phpcs (moodle standard), phpdoc, validate, savepoints, mustache, grunt, PHPUnit and Behat.

These tests were written without access to a running Moodle, so run them once and expect to adjust a selector or a
line of code here and there, especially in the Behat steps.

## Privacy

Stored per learner and course: XP ledger, weak spot queue, study plan, badges and leaderboard membership (with optional nickname).
Challenges and the badge bridge hold course settings only, no personal data. Team standings show group totals, never
individual learners' XP; the teacher dashboard shows individuals to users with the dashboard capability.
All of it is declared in the privacy provider and covered by export and deletion. Leaderboard members only ever see
other members' nickname (or name) and XP.

## Ideas for next steps

A full Moodle App course format with the trail, CSV export of the dashboard, scheduled digests of due reviews,
and challenge XP multipliers.

## Author and copyright

Copyright 2026 [Fliega](https://github.com/Fliega).

## License

GNU GPL v3 or later (http://www.gnu.org/copyleft/gpl.html).
