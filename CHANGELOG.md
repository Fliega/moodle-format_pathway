# Changelog

## 1.0.3 - 2027-01-01

- Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 1.0.2 - 2027-01-01

- When the login had ended, a nickname or a study plan was lost, because the page for the login opened. The text now stays,
  with a message, and can be sent after a login in another tab.
- Without a connection, and when the server does not answer for 30 seconds, one sentence below the button says so. Before, a
  technical error appeared, or the button stayed disabled for ever.
- A double click on *Save plan*, *Remove plan*, *Join leaderboard* or *Leave leaderboard* sends one request. Two requests at the
  same moment no longer end with a database error.
- Groups used only for messages no longer count as separate groups on the dashboard and the leaderboard.
- Weak spots by activity no longer count learners who have left the course or are suspended, and no longer show the names of
  hidden activities to people who may not see them.
- Names of challenges may contain `<`, as in "Week of p<0.05".
- Restoring a course brings goals, multipliers and levels of a changed backup file back into their limits.
- The privacy information names the time at which a study plan was made and an activity became a weak spot, and the export has
  both.
- Texts such as "1 lessons" and "1 members" are gone.

## 1.0.1 - 2026-12-26

- Teachers can move activities and units with the mouse and with *Move* in the menus again. The course editor did not
  start in this format, and *Move* ended with an error.
- Activities in subsections are stops on the path. Before, learners did not see them at all. In running courses with
  subsections the path gets longer, so the percentages of units and course go down until these activities are done. XP,
  levels and achievements stay. On a locked path, open activities in a subsection do not hold up the stops after it, so
  every stop that was open for a learner stays open.
- Text and media areas, and links that open directly, have the button *Mark as done* on the path. Before, learners could
  not complete them, and a locked path ended there.
- Review reminders are sent. The scheduled task stopped with an error on sites where nothing else had loaded the course
  library.
- A grade given after an activity was completed adds it to the weak spots, and a better grade removes it. Before, only
  the grade at the moment of completion counted. Hidden grades are still ignored.
- Resetting a course with its completion data also deletes XP, weak spots and achievements, so that the next learners or
  the same ones can earn them again. Imported XP, study plans and nicknames stay.
- Completing an activity in two windows at once gave its XP twice, and the course page could stop with a database error.
  The upgrade removes XP that was given twice.
- Nicknames may contain `<`, as in `n<30`.
- Figures, achievements and stops are readable in dark mode.
- No review reminders for hidden courses. Before, learners got names and links of activities that they could not open. When
  the course is shown again, each learner gets one message with everything that is due.

## 1.0.0

First stable release.

- The Moodle App shows the path: units, the state of every activity, links to open them, and buttons to add an activity
  to the weak spots or remove it. Before, the tab had an overview only.
- The *Pathway* tab appears only in courses with this format. Before, it was offered in every course.
- Names with curly brackets, such as `{{x}}`, are shown as written in the app.
- The plugin has its own icon.
- Teachers can import the points learners have in the Level Up XP block (`block_xp`) of the same course. The import is on
  the teacher dashboard when the block is installed and learners have points. It has a preview, a conversion rate and an
  option to leave out learners who already earned XP in Pathway.
- Imported XP counts for the total, the level and the all time leaderboard, not for streaks, daily goals, weekly figures
  and team challenges. A second import replaces the first, and an import can be removed again.
- Imports and removals appear in the course logs. Course backups with user data include imported XP.

## 0.6.4

- Grading a submission needs one query for the completion states of the learner instead of one for each activity.
- Digests no longer show codes such as `&amp;` in the names of courses and activities.
- The dashboard keeps its address when the login has expired, and the path stays inside the page on phones.

## 0.6.3

- Course backups with user data include the XP learners earned in activities that were deleted later. Before, this XP was
  missing in the restored course.
- Restoring an activity from the recycle bin links the XP learners kept to the restored activity. Before, they received
  it a second time.

## 0.6.2

- Teachers can delete a unit in the course editor: the actions menu of a section offers *Delete*. The first section
  stays protected.
- Deleting a unit removes its activities from the weak spots. Learners keep the XP and achievements they earned there.
- The teacher dashboard no longer lists an activity among the weak spots while the recycle bin is still deleting it.
- Added the texts for hiding and showing a section that the course editor asks the format for.

## 0.6.1

Security release. Updating is recommended for every site.

- Teacher dashboard and downloads respect separate groups: teachers without access to all groups only see learners of
  their own groups, and hidden groups are not offered.
- The leaderboard, study plan and review services need an active enrolment. Guests can no longer join the leaderboard,
  and people who left the course no longer appear on it. With separate groups it only shows members of your own groups.
- A review can be answered only once it is due, and an activity earns review XP at most once a day.
- XP and weak spots no longer depend on grades that are hidden from the learner.
- Team standings leave out hidden groups and groups that are not meant for activities. With separate groups learners only
  see their own team.
- The target date of a study plan can be at most two years ahead.
- Linking achievements to Moodle badges now also needs `moodle/badges:awardbadge`.

## 0.6.0

- Challenge XP multipliers: a team challenge can boost all XP earned inside its window by 1.5x, 2x or 3x. Learners see
  the boost on the challenge card on the trail and in the Moodle App; the dashboard lists it per challenge.
- If boosted challenges overlap, the highest multiplier applies.
- The XP ledger stores the bonus part separately (`bonusxp`), so the Perfectionist achievement is still based on the
  real result. Backup, restore and the privacy export include it.

## 0.5.0

- Review reminders: a daily scheduled task sends each learner one message listing the weak spots that are due, grouped
  by course. Delivered through Moodle messaging (email and notification by default), at most once a day.
- New course format option "Review reminders" to switch them off for a course.
- Privacy provider exports the time of the last reminder.

## 0.4.0

- Teacher dashboard: download the learner table and the weak spots by activity table as CSV, Excel, ODS or any other
  data format enabled on the site. The group filter applies, and cells that start like a spreadsheet formula are
  neutralised.

## 0.3.3

- Badge bridge only issues badges that belong to the course, even if a stored link points elsewhere.
- Tests for issuing a real Moodle course badge through the badge bridge.
- Added SECURITY.md, CONTRIBUTING.md, issue and pull request templates.

## 0.3.2

- Deleting a course now removes its Pathway data, also when the course was switched to another format first.
  Restoring a backup with "delete existing contents" clears it too.
- Upgrade step that removes Pathway rows left behind by courses deleted with earlier versions.
- Teacher dashboard says "1 review due" instead of "1 reviews due".
- JavaScript rebuilt with Moodle's Grunt build.
- README and guide rewritten.
- GitHub Actions: moodle-plugin-ci on Moodle 5.0 to 5.3, and a release workflow that tags, publishes and cleans up merged branches.
- Fixed a stylelint error in styles.css and two Behat steps that clicked a hidden link.

## 0.3.1

- Backup and restore support (`backup/moodle2`). Team challenges and the badge map are always included;
  XP, weak spots, study plans, earned achievements and leaderboard membership are included with user data.
  Activity-linked XP and weak spots follow the restored activity, and the badge map follows the restored course badge.
- PHPUnit coverage for backup and restore.
- Author and copyright headers normalised to `@author Fliega` and `@copyright 2026 Fliega {@link http://fliega.com}`.

## 0.3.0

- Class-wide teacher dashboard: weak spots by activity, learners needing attention, group filter.
- Team challenges: class XP goal in a time window, groups ranked as teams.
- Moodle App tab (progress, weak spot reviews, challenge, badges); web services enabled for the mobile service.
- Badge bridge: issue Moodle course badges when Pathway achievements are earned.
- New capabilities `format/pathway:viewdashboard` and `format/pathway:manage`.
- Upgrade step creating the challenge and badge map tables.

## 0.2.1

- Bootstrap 5 only: replaced deprecated Bootstrap 4 classes (form-group, custom-select, badge-*, sr-only, text-muted).
- Requires Moodle 5.0 or later.
- Fixed the course page crash caused by a non-existent format API call.

## 0.2.0

- Achievement badges (8 of them), awarded automatically and highlighted when new.
- Opt-in leaderboard (last 7 days and all time) with optional nicknames; teachers can switch it off per course.
- "Mark for review" button on every unlocked node, to add or remove a weak spot by hand.
- Compiled AMD module in `amd/build`.
- Behat feature file and more PHPUnit coverage; privacy provider covers the new tables.
- Upgrade step creating the badge and leaderboard tables.

## 0.1.0

- First release: trail view, XP, levels, streaks, daily goal, spaced-repetition weak spots, study plan, privacy API.
