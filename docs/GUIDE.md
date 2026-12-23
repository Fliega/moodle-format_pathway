# Pathway map (format_pathway)

A course format that lays a Moodle course out as a trail. Each unit gets a banner, each activity with completion
tracking is a stop on the path, and learners earn XP, levels, streaks and badges. There is also an opt-in leaderboard,
a review queue for weak spots and a study plan.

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
  and can pick a nickname instead of their real name. It lists enrolled people only, and with separate groups only your own groups. Teachers can switch it off per course (Course format settings).
- **Weak spots.** Failed activities, and activities completed below the course threshold, enter a Leitner queue
  (1, 3, 7, 14, 30 days). "Got it" moves an item up a box and earns XP (at most once a day per activity), "Still shaky" resets it, and after the last box
  it graduates.
- **Review reminders.** A scheduled task ("Send review reminders", daily at 07:00 server time) sends each learner
  one message listing the weak spots due, grouped by course. Several courses go into one message, and nobody gets more
  than one a day. Learners pick email and/or notification under Preferences > Notification preferences. Teachers can
  switch reminders off per course (Course format settings > Review reminders).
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
- `format/pathway:manage` (editing teachers, managers) creates and deletes challenges. Editing the badge bridge also needs
  `moodle/badges:awardbadge`.

### Moodle App

The tab uses Moodle's mobile add-on mechanism (`db/mobile.php`, `classes/output/mobile.php`,
`templates/mobile_course_overview.mustache`) and the plugin's web services, which are also enabled for the official mobile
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
   | XP multiplier | None, 1.5x, 2x or 3x. Every XP award inside the window is boosted, so 15 XP becomes 30 XP at 2x. |

4. Click **Create challenge**. While the window is open, every learner sees a "Team challenge" card on their trail and in the
   Moodle App tab, with a shared progress bar toward the goal.

Good to know:

- **Teams.** If the course has Moodle groups, each group becomes a team and learners also see team standings (rank, members and
  total XP per group). Without groups it is a purely cooperative class goal. Hidden groups are left out, and with
  separate groups learners only see their own team. Create groups under Participants > Groups.
- **Schedule ahead.** A challenge starting in the future is listed as Upcoming and appears to learners when it begins.
- **Overlap.** If several challenges are running, learners see the one ending soonest. The highest multiplier of all running
  challenges applies, boosts never stack.
- **Multipliers and achievements.** The bonus counts for levels, the leaderboard and the challenge goal. The Perfectionist
  achievement still looks at the base XP, so a boosted 15 XP completion does not count as a perfect score. Each XP entry
  keeps its bonus separately, and backups carry it along.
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
  With separate groups, teachers who cannot access all groups only see learners of their own groups.
- **Downloads:** below each table there is a download button for CSV, Excel, ODS and the other data formats enabled
  on your site. The download uses the group you have selected.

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

Upgrades from older versions create any missing tables automatically.

## Building the JavaScript

The compiled files in `amd/build` are included. If you change `amd/src/pathway.js`, rebuild from your Moodle root:

```
npx grunt amd --root=course/format/pathway
```

## Tests

- **PHPUnit** (`tests/`): rules engine, manager and observer, web services, privacy provider, badge bridge (including
  issuing a real course badge), backup and restore, course deletion, dashboard downloads and review reminders. Run them with `vendor/bin/phpunit --testsuite format_pathway_testsuite`.
- **Behat** (`tests/behat/pathway.feature`): empty trail, XP and a badge after completing an activity, mark for review
  and practise, joining the leaderboard, teachers turning the leaderboard off, the teacher dashboard, and creating a
  team challenge.

Both run on GitHub Actions for every push and pull request.

## Privacy

Stored per learner and course: XP ledger, weak spot queue, study plan, badges and leaderboard membership (with optional nickname).
Challenges and the badge bridge hold course settings only, no personal data. Team standings show group totals, never
individual learners' XP; the teacher dashboard shows individuals to users with the dashboard capability.
All of it is declared in the privacy provider and covered by export and deletion. Leaderboard members only ever see
other members' nickname (or name) and XP. Review reminders are sent through the Moodle messaging system, and
the time of the last one is kept as a user preference so nobody gets two in a day. When a course is deleted, all of its Pathway data goes with it.

## Backup and restore

Course backups always include team challenges and the badge links. With user data, they also include XP, weak spots,
study plans, earned achievements and leaderboard membership. XP and weak spots that belong to an activity are restored
against the new copy of that activity. A badge link is kept only if the linked course badge was restored too.
When restoring into an existing course, a learner's existing plan, leaderboard entry or achievement is left as it is.

## Ideas for later

XP multipliers for challenges, and the full trail inside the
Moodle App.

## Author and copyright

Written by [Fliega](https://github.com/Fliega). Copyright 2026 Fliega.

## License

GNU GPL v3 or later (http://www.gnu.org/copyleft/gpl.html).
