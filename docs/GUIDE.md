# Pathway Map guide

Reference and teacher guide for the Pathway Map course format. Installation and requirements are described in the
[README](../README.md).

## Learner features

- **Path.** Every activity with completion tracking is a stop: completed, next, available, locked or to be reviewed. The
  next stop is animated unless the browser asks for reduced motion.
- **Subsections.** Their activities are stops of the unit that holds the subsection.
- **Activities without a page of their own**, such as text and media areas, have the button *Mark as done* on the path if
  learners complete them manually.
- **XP, levels and streaks.** XP is awarded once for each activity on completion, 10 to 25 depending on the grade. A
  streak lasts until the end of the day after the last active day.
- **Daily goal.** Shows the XP earned today against the goal of the learner.
- **Achievements.** Eight achievements are awarded automatically and highlighted as "New!" for a day:

  | Achievement | Condition |
  | --- | --- |
  | First step | The first activity is completed |
  | On a roll | A streak of 3 days |
  | Week warrior | A streak of 7 days |
  | High flyer | Level 5 is reached |
  | Unit cleared | Every activity in a unit is completed |
  | Perfectionist | A grade of 100% in an activity |
  | Sharp memory | An item passes the last review interval |
  | Course cleared | Every activity in the course is completed |

- **Leaderboard (opt-in).** Ranks XP for the last 7 days and for all time. Learners have to join to see it and to appear
  on it, and can choose a nickname instead of their real name. It lists enrolled people only, and with separate groups
  only the groups of the learner. Teachers can switch it off in the course format settings.
- **Weak spots.** Failed activities, and activities completed below the course threshold, enter a review queue with
  intervals of 1, 3, 7, 14 and 30 days (Leitner system). *Got it* moves an item to the next interval and earns XP, at
  most once a day for each activity. *Still shaky* returns it to the first interval. After the last interval the item
  leaves the queue.
  A grade that arrives or changes after the completion counts too: a low one adds the activity, a good one removes it.
- **Mark for review.** Learners can add any unlocked activity to the queue, or remove it. Items added this way are never
  cleared automatically.
- **Review reminders.** The scheduled task *Send review reminders* (daily between 07:00 and 08:00 server time) sends
  each learner one message that lists the reviews due, grouped by course, and never more than one a day. Learners choose
  email, notification or both under *Preferences > Notification preferences*. Teachers can switch reminders off under
  *Course format > Review reminders*.
- **Study plan.** Learners choose a target date, at most two years ahead, and a daily goal. The remaining activities and
  reviews are spread evenly over the days left, and the page shows the work for today.
- **Moodle App.** The *Pathway* tab shows the path with the state of every activity, level, streak, daily goal, the next
  activity, reviews that are due, the active challenge and earned achievements.

## Achievements and Moodle badges

A course format cannot add automatic criteria to Moodle badges. Pathway Map therefore has its own achievements, which
are stored in the plugin for each course.

Each achievement can be linked to an active course badge. When a learner earns the achievement, the plugin issues the
Moodle badge, which then appears in the badge list and backpack of the learner like any other badge. A badge is never
issued twice. Achievements work in the same way without linked badges.

Badges and course badges have to be enabled by an administrator under *Site administration > Badges > Badges settings*.

## Permissions

- `format/pathway:viewdashboard` (non-editing teachers, editing teachers, managers) opens the dashboard.
- `format/pathway:manage` (editing teachers, managers) creates and deletes challenges, and removes imported XP.
  Editing the badge links also needs `moodle/badges:awardbadge`, and importing points needs `block/xp:viewreport`.

## Moodle App

The tab uses the mobile add-on mechanism of Moodle (`db/mobile.php`, `classes/output/mobile.php`,
`templates/mobile_course_overview.mustache`) and the web services of the plugin, which are also enabled for the official
mobile service. The *Moodle app web service* has to be enabled on the site.

The app offers the *Pathway* tab beside the standard section view, only in courses with this format and for people who are
enrolled. Learners open activities from the path, add them to the weak spots or remove them, and answer reviews that are
due. Locked activities are shown without a link. Pull the page down to load the current state after completing an
activity. The study plan and the leaderboard are available in the browser only.

After a course is switched to or from this format, the tab appears or disappears the next time the app loads the site
data, at the latest after the next login in the app.

## Teacher guide

### Setting up a course

1. Create or open a course, and set *Course format* to *Pathway map* in the course settings.
2. Enable activity completion for the course and set a completion condition for each activity. Only activities with
   completion tracking become stops on the path.
3. In the course format options, choose the weak spot threshold (default 70%), whether to lock the path, the default
   daily XP goal, whether the leaderboard is available and whether review reminders are sent.

With editing turned on, the course page shows the standard Moodle course editor.

To delete a unit, open its actions menu there and select *Delete*. Its activities are deleted with it and disappear from
the weak spots of the learners; XP and achievements already earned remain. The first section cannot be deleted.

A course reset with *Delete all completion data* also deletes XP, weak spots and achievements. Imported XP, study plans,
nicknames and challenges stay. Data of people who are not enrolled any more is deleted.

### Creating a team challenge

A challenge is an XP goal for the whole class within a time window. It needs the capability `format/pathway:manage`,
which editing teachers and managers have by default.

1. Open the course and select *Teacher dashboard* above the path or in the course navigation.
2. Go to *New challenge* and fill in the form:

   | Field | Purpose |
   | --- | --- |
   | Challenge name | Shown to learners, up to 100 characters |
   | Starts, Ends | The time window. Only XP earned within it counts, and the end has to be after the start. |
   | Class XP goal | The XP the class has to reach together, at least 1 |
   | XP multiplier | None, 1.5x, 2x or 3x. Applies to every XP award within the window, so that 15 XP become 30 XP at 2x. |

3. Select *Create challenge*. While the window is open, learners see the challenge with a shared progress bar on the
   course page and in the Moodle App.

Rules for challenges:

- **Teams.** In courses with groups, each group is a team, and learners also see the standings with rank, members and
  total XP of each group. Without groups, the challenge is a common goal of the class. Hidden groups are left out, and
  with separate groups learners see only their own team. Groups are managed under *Participants > Groups*.
- **Start in the future.** The challenge is listed as *Upcoming* and appears to learners when it begins.
- **Overlap.** If several challenges are running, learners see the one that ends first. The highest multiplier of all
  running challenges applies; multipliers are not combined.
- **Multipliers and achievements.** The additional XP count for levels, the leaderboard and the goal of the challenge.
  The achievement *Perfectionist* is based on the XP before the multiplier. The additional part is stored separately for
  each XP entry and is included in backups.
- **Privacy.** The challenge shows totals of the class and of groups, not the XP of other learners.
- **Deleting.** *Delete* next to a challenge on the dashboard removes it. Earned XP is not affected.
- **Choosing a goal.** Learners earn 10 to 25 XP for each activity. As a guide, multiply the number of learners by the
  activities expected in the window and by 15.

### Reading the dashboard

- **Class figures:** learners, learners with weak spots, reviews due, learners who have been inactive for 7 days or more
  or have not started, and XP earned this week.
- **Weak spots by activity:** the activities that most learners struggle with, divided into failed, low grade, marked by
  the learner and due now.
- **Learners:** those who need attention are listed first. The group filter limits the page to one group. With separate
  groups, teachers who cannot access all groups see only learners of their own groups.
- **Downloads:** each table can be downloaded as CSV, Excel, ODS and in the other data formats enabled on the site. The
  download uses the selected group.

### Connecting Moodle badges

1. An administrator enables badges and course badges under *Site administration > Badges > Badges settings*.
2. Create a course badge with manual criteria and activate it.
3. On the teacher dashboard, go to *Badge bridge*, choose a Moodle badge for each achievement and save.

### Importing points from the Level Up XP block

If a course used the Level Up XP block (`block_xp`) before, its points can be added to the Pathway XP of the learners.

1. On the teacher dashboard, go to *Import from Level Up XP* and select *Open import*. This part appears only if the
   block is installed and somebody has points in the course.
2. Set the *Conversion rate (%)*. With 100, one point becomes one XP; with 50, two points become one XP. The levels of the
   block are not used: Pathway works out the level from the XP.
3. Under *Learners*, choose whether everybody with points gets XP, or only learners who have not earned XP in Pathway yet.
   Both plugins may have rewarded the same activity, so compare the columns.
4. Select *Update preview*, check the table and select *Import points*. The points are read again at that moment. Learners
   who earned points since the preview get the newer amount.

What to know about imported XP:

- It counts for the total, the level and the all time leaderboard. Streaks, daily goals, *XP this week*, the leaderboard
  of the last 7 days and team challenges leave it out, and a learner who only has imported XP is still *Not started*.
- A higher level can unlock the achievement *High flyer* and the Moodle badge linked to it when the learner next opens the
  course. Removing the import does not take them back.
- A second import replaces the imported XP of the learners it includes. It never adds up.
- *Remove imported XP* on the same page deletes it again. XP earned in Pathway stays.
- The group filter applies to the preview, the import and the removal. With separate groups, teachers who cannot access
  all groups import only for their own groups.
- The block is only read and keeps its points. If it stays in the course, both plugins go on counting separately.
- If the block counts points for the whole site, they cannot be assigned to a course, and the import is not available.

## Upgrading

Upgrades from earlier versions create missing tables automatically. See [UPGRADING.md](../UPGRADING.md) for changes
between releases.

## Building the JavaScript

The compiled files in `amd/build` are included. After changes to `amd/src/pathway.js`, rebuild them from the Moodle
root:

```
npx grunt amd --root=course/format/pathway
```

## Tests

- **PHPUnit** (`tests/`): rules engine, manager and observer, web services, privacy provider, badge links (including
  issuing a course badge), backup and restore, course and unit deletion, dashboard downloads, review reminders and
  the import of points (skipped without `block_xp`). Run them with `vendor/bin/phpunit --testsuite format_pathway_testsuite`.
- **Behat** (`tests/behat/`): deleting a unit as a teacher, empty path, XP and an achievement after completing an
  activity, marking for review and reviewing, joining the leaderboard, switching the leaderboard off, the teacher
  dashboard, a team challenge on the course page, and the import of points (skipped without `block_xp`).

Both run in continuous integration for every push to `main` and every pull request.

## Privacy

The plugin stores for each learner and course: the XP entries, the review queue, the study plan, achievements and
leaderboard membership with an optional nickname. XP imported from the Level Up XP block is an
entry like the others. All of it is declared in the privacy provider and covered by export
and deletion. Challenges and badge links are course settings without personal data.

Team standings show totals of groups. The teacher dashboard shows individual learners to users with the dashboard
capability. Members of the leaderboard see the nickname (or name) and XP of other members.

Review reminders are sent through the Moodle messaging system. The time of the last reminder is kept as a user
preference, so that nobody receives two in a day. When a course is deleted, its Pathway data is deleted too.

## Backup and restore

Course backups always include team challenges and badge links. With user data, they also include XP, weak spots, study
plans, achievements and leaderboard membership. XP and weak spots that belong to an activity are restored against the
new copy of that activity. XP from activities that were deleted before the backup is included as well, and so is imported XP. An activity
restored from the recycle bin gets the XP earned in it back. A badge link is kept only if the linked course badge was
restored too. When restoring into an existing course, an existing plan, leaderboard entry or achievement of a learner is
left unchanged.
