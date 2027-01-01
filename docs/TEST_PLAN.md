# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Browser: ______  Site: ______

Copy this file, fill in the line above and tick the boxes in the copy. The numbers of the cases never change.

## Setup

- Moodle 5.0 to 5.3 with developer debugging, PHP 8.2 or later, PostgreSQL or MariaDB
- The plugin in `course/format/pathway` (`public/course/format/pathway` from Moodle 5.1 on)
- Completion tracking, restricted access, badges and course badges switched on for the site
- For TP-60 to TP-63: the block Level Up XP (`block_xp`)
- For TP-70 to TP-72: the Moodle App and the Moodle app web service
- Cron, or `php admin/cli/scheduled_task.php --execute='\format_pathway\task\send_review_digests'` by hand

Never use a site with real people. The script below creates accounts and grades.

## Test data

```bash
php public/course/format/pathway/tests/real/seed.php --password='<a password for the test accounts>'
```

The script refuses to run without developer debugging. `--learners=30` makes a small course for the short round.

| What | Names and sizes |
| --- | --- |
| Course | `PATHTEST`, "Statistics A & B: p < 0.05 in practice", 8 units with a reading, an exercise and a report each |
| Learners | `pw_s1` to `pw_s300` in 6 groups. `pw_s1` is called `<b>Ann</b> Tag`, `pw_s2` has a quotation mark in the first name |
| Teachers | `pw_teacher` (editing), `pw_tutor` (non-editing, group Lab 1), `pw_nogroup` (non-editing, no group) |
| Others | `pw_outsider`, not enrolled |
| Special stops | "Watch the film" (text and media area) and "Data set" (URL) in unit 4, a subsection in unit 5, a hidden page in unit 2, a page with a date restriction in unit 3 |
| Progress | Completions, grades from 20 to 100, weak spots, nicknames, study plans and a challenge with 1.5 times XP |

To start again, delete the course and the users whose names start with `pw_`.

## Automatic tests

| What | Command, from the Moodle root | Passed when |
| --- | --- | --- |
| Unit tests | `vendor/bin/phpunit --testsuite format_pathway_testsuite` | no failure; the tests of the import are skipped without `block_xp` |
| One test | `vendor/bin/phpunit --filter test_grade_after_completion` | no failure |
| Browser | `php admin/tool/behat/cli/run.php --tags=@format_pathway` | all scenarios pass |
| Scripts in the browser | `node --test 'tests/js/*.test.mjs'` in the folder of the plugin, Node 22.15 or newer | no failure |
| Code style | `moodle-plugin-ci phpcs --max-warnings 0` | no output |
| JavaScript, styles | `moodle-plugin-ci grunt --max-lint-warnings 0` | `amd/build` unchanged |

## Short round

About 15 minutes.

- [ ] TP-01 `pw_s4` opens the course: level, streak, daily goal, *Continue learning* and the path are there.
- [ ] TP-02 *Continue learning* opens the first stop that is not done.
- [ ] TP-03 *Mark as done* on an exercise, back to the course: 10 XP more, the stop is green, the next one is highlighted.
- [ ] TP-04 *Mark for review* on a stop: message "Added to your weak spots", the stop is in the list with a date.
- [ ] TP-05 *Save nickname*: the learner is on the leaderboard with the nickname.
- [ ] TP-06 A study plan with a date in six weeks shows the work for each day.
- [ ] TP-07 `pw_teacher` opens *Teacher dashboard*: 300 learners, weak spots by activity, the learner table.
- [ ] TP-08 The same page as `pw_s4`: refused.
- [ ] TP-09 `pw_teacher` switches editing on and drags a reading into another unit. After a reload it is still there.
- [ ] TP-10 The course page at 390 pixels: nothing is wider than the page.
- [ ] TP-11 The same in dark mode: every text is readable.
- [ ] TP-12 Run the task *Send review reminders*: it ends without an error, and `pw_s4` has one message.

## Learners

- [ ] TP-20 **XP.** Complete activities with grades of 100, 95, 75 and 40 and one without a grade: 25, 20, 15, 10 and 10 XP.
  Take the completion back and complete again: no more XP. (`manager_test`, `engine_test`)
- [ ] TP-21 **Grade after the completion.** `pw_s5` marks "Report 6" as done, then `pw_teacher` grades it with 30. The report
  is a weak spot. A new grade of 90 takes it off. XP stays at the value of the completion. (`test_grade_after_completion`)
- [ ] TP-22 The same with the grade item hidden: the weak spots do not change.
- [ ] TP-23 A stop the learner marked for review stays in the list after a good grade.
- [ ] TP-34 **Hidden course.** Hide the course, or its category, and run *Send review reminders* on two days: no message. Show
  it again and run the task twice: `pw_s4` has one message. (`test_skips_hidden_courses`)
- [ ] TP-24 **Stops without a page.** "Watch the film" and "Data set" have the button *Mark as done* on the path. It gives XP,
  and *Continue learning* moves on. "Exercise 1" has no such button, because it is on its page. (Behat, `test_toggle_for_activities_without_page`)
- [ ] TP-25 **Subsection.** The activities of "Extra practice" are stops of unit 5, in the order of the course page. Hide the
  subsection as a teacher: they are gone for learners, and the total is lower. (`test_path_includes_subsections`)
- [ ] TP-26 A click on the subsection in the course index scrolls to its first stop.
- [ ] TP-27 **Reviews.** *Got it* on a due item: 5 XP and the next date in 3 days. *Still shaky*: next day. (`test_review_lifecycle`)
- [ ] TP-28 **Nickname** `n<30 & co`: saved and shown exactly like this. (`test_nickname_with_sign`)
- [ ] TP-29 Leave the leaderboard: the learner is not listed for others any more.
- [ ] TP-30 **Locked path.** Switch *Lock the path* on: stops after the next one have a lock, no link and no *Mark as done*.
  A weak spot does not block the way. In a unit with a subsection, the stop after the subsection opens without it.
  (`test_path_locking_with_subsection`)
- [ ] TP-31 "Hidden solution" is nowhere on the path. "Opens next month" has no link and no button.
- [ ] TP-32 **Two tabs.** Click *Mark as done* for the same activity in two tabs. XP counts once, and both pages load.
- [ ] TP-33 Click *Mark for review* three times quickly while the connection is slow: one request, one entry. The same
  with *Save plan* and *Join leaderboard*. (`pathway.test.mjs`, `test_saved_twice_at_once`)
- [ ] TP-35 A plan for tomorrow with one stop left: "Lessons: 1, reviews: 0", and no "1 lessons" anywhere.
- [ ] TP-36 `pw_s6` and `pw_s7` are only in a group with *Participation* switched off, and the course has separate groups:
  on the leaderboard each sees only the own name. (`test_leaderboard_messaging_group`)
- [ ] TP-37 Unit 1 hidden, unit 2 and a page of unit 4 opening next week, a page of unit 3 hidden: none of these activities
  is named or counted, neither on the path nor in the weak spots nor in the app. (`test_hidden_things`)

## Teachers

- [ ] TP-40 **Editing.** On the course page with editing on: drag an activity, drag a unit, use *Move* from the menu with the
  keyboard only, rename a unit, hide, show and duplicate an activity, add and delete a unit. Reload after each step. (Behat)
- [ ] TP-41 The same on the page of one unit.
- [ ] TP-42 **Groups.** `pw_tutor` sees the 50 learners of Lab 1 on the dashboard and in the downloads, also with the number of
  another group in the address. `pw_nogroup` sees nobody. (`dashboard_test`, `export_test`)
- [ ] TP-43 Download both tables as CSV, Excel, ODS and PDF. Names with Chinese, Arabic and Cyrillic letters are complete.
- [ ] TP-44 **Challenge.** Goal 500 XP, one week, 2 times XP. The end before the start is refused. Learners see the bar and the
  teams. XP during the challenge is doubled. (`teamwork_test`, Behat)
- [ ] TP-45 **Badge.** Link "First step" to an active course badge. The next learner who earns it has the badge, once.
- [ ] TP-46 Delete a unit with weak spots: they disappear for the learners, their XP stays. (`section_deletion_test`, Behat)
- [ ] TP-47 Call a challenge "Week of p<0.05 & more" and another one `<b>Ann</b>`: both names are complete on the dashboard, in
  the question before *Delete* and on the page of a learner. (`test_names`, Behat)
- [ ] TP-48 `pw_tutor` is in a group with *Participation* switched off: it is not in the group menu, and its members are not shown.
  (`test_messaging_groups`)
- [ ] TP-49 Suspend a learner with weak spots: the numbers of *Weak spots by activity* go down, and the share fits the number of
  learners above. (`test_hotspots_after_leaving`)

## Course administration

- [ ] TP-50 **Other formats.** Switch to weeks, social and single activity and back. Units, activities, XP and weak spots are
  the same as before. An activity completed in the other format counts as done, without XP.
  (`test_other_format_and_back`)
- [ ] TP-56 Change the multiplier in a backup file to 9000 and restore it: the challenge has no bonus.
  (`test_restore_of_impossible_values`)
- [ ] TP-51 **Backup** with user data, restored into a new course: XP, weak spots, plans, achievements and nicknames are the
  same for each learner. (`backup_restore_test`)
- [ ] TP-52 *Copy course* and *Import*: units, activities and the settings of the format are there, nothing of the learners.
- [ ] TP-53 **Reset** with *Delete all completion data*: XP, weak spots and achievements are gone, and learners can earn them
  again. Imported XP, study plans, nicknames and challenges stay. A reset without that box changes nothing. (`test_course_reset`)
- [ ] TP-54 Reset that also unenrols the learners: no rows of them are left.
- [ ] TP-55 Delete the course: no rows are left in the tables `format_pathway_*`. (`cleanup_test`)

## Import of points

- [ ] TP-60 The dashboard offers the import only when learners have points in the block of this course.
- [ ] TP-61 Preview with 50 %: half of the points, rounded. Import: the level changes, the streak and weekly figures do not.
- [ ] TP-62 Import again: the first import is replaced, not added.
- [ ] TP-63 Remove the import: everybody has the XP from before.

## Moodle App

- [ ] TP-70 The *Pathway* tab is there in this course and missing in a course with topics.
- [ ] TP-71 It lists the units with the activities of the subsection. Names with `&`, `<` and `{{x}}` are shown as written.
- [ ] TP-72 Add a stop to the weak spots and answer a review.

## Refused access

- [ ] TP-80 `pw_outsider` and a visitor who is not logged in cannot open the course, the dashboard or the import.
- [ ] TP-81 `pw_s4` calls `format_pathway_toggle_review` with an activity of another course or with 999999: refused.
- [ ] TP-82 A download address without the session key is refused.
- [ ] TP-83 A teacher without `moodle/badges:awardbadge` cannot change the badge links.

## When something fails

- [ ] TP-90 Type a nickname, log out in a second tab, then press *Join leaderboard*: a message says that the login has ended, and
  the nickname stays. Log in as the same person in the second tab and press again: it is saved. Log in as somebody else
  instead: nothing is sent. (Behat, `pathway.test.mjs`)
- [ ] TP-91 A connection that needs 6 seconds for each answer: the button is disabled until the answer is there. Without an
  answer, a message appears after 30 seconds. (`pathway.test.mjs`)
- [ ] TP-92 A linked badge without an image: achievements are still awarded, and the course page loads.
- [ ] TP-93 Open the dashboard, log out in another tab and press *Create challenge*: after the login the dashboard opens again.
  (Behat)

## Real test

A course in the size of a lecture, once for each release that changes the path, the rules or the reminders.

1. Seed 300 learners. Compare XP, done, weak spots and the next stop of every learner with own queries on
   `course_modules_completion`, `grade_grades` and `format_pathway_xp`. No difference is allowed.
2. Install the previous release, seed, upgrade. Compare level, XP, streak, weak spots, achievements and the state of
   every stop for all learners before and after. Only the fixed faults may differ.
3. Put 100,000 rows with 1,000 doubles into `format_pathway_xp` and run the upgrade twice.
4. Open the course page and mark activities as done with 20 requests of the same learner at once.
5. Run the reminder task alone, not through a page or a unit test.
6. Open a course with 150 units as a learner, as a teacher and with editing on.
7. Look at the course page, the dashboard and the import at 390, 768, 1366 and 1920 pixels, in light and dark mode.

Figures of version 1.0.1, December 2026, Moodle 5.3, PHP 8.3, PostgreSQL 18, Docker on an Apple M1 Max:

| What | Measured | Limit |
| --- | --- | --- |
| Learners whose path or XP differs from the own queries | 0 of 300 | 0 |
| Learners changed by the upgrade from 1.0.0 | 0 of 300 | 0 |
| Upgrade with 100,000 XP rows | 8 seconds, 1,000 doubles removed | 60 seconds |
| Reminders for 227 learners | 17 seconds | 5 minutes |
| Course page with 150 units, learner | 0.2 seconds, 0.7 MB | 1 second |
| The same with editing on | 1.5 seconds, 13 MB | 5 seconds |

## Tracing a bug

- An activity is missing on the path: does it have completion tracking, and can the learner see it?
- XP seems wrong: `format_pathway_xp` has one row for each award with the reason `completion`, `review` or `import`.
- A weak spot is missing or stays: compare the grade in the gradebook with the threshold in the course settings, and look
  whether the grade is hidden. `format_pathway_review.source` tells who added it; `manual` is never removed by a grade.
- No reminder: the course setting *Review reminders*, the message preferences of the learner, the log of the task, and the
  user preference with the time of the last reminder.
- Something fails after a click: the browser console and the answer of `lib/ajax/service.php`.

A report needs the versions of Moodle and the plugin, the role, the steps, the text of the error with developer debugging
on, and whether it also happens with the theme Boost.
