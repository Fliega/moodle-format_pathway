# Pathway Map: reference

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
| Release | 1.0.3 (stable) |
| Dependencies | None. Optional: `block_xp`, to import its points (tested with 21.1) |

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

The [guide](GUIDE.md) lists the conditions of each achievement and the rules for challenges.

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
