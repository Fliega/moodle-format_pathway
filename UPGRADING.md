# Upgrading

Notes for site administrators and developers. Moodle runs the database upgrade steps automatically.

## 1.0.1

- The upgrade deletes the second and further rows of `format_pathway_xp` for the same learner, activity and course with the
  reason `completion`. The XP of the learners concerned is lower afterwards. No change to the database structure.
- Activities that were completed before their grade enter the weak spots only when they are graded again.
- Themes that override `templates/local/content.mustache` should add `anchor` and `togglebutton` from the new version.

## 1.0.0

- `format_pathway_xp.reason` can have the new value `import`: at most one row per learner and course, with `cmid` 0. Own
  reports on activity or XP over time should leave these rows out.
- `format/pathway:manage` also covers the import from the Level Up XP block and has the additional risk flag for data loss.
- New events `\format_pathway\event\xp_imported` and `\format_pathway\event\xp_import_removed`.
- The *Pathway* tab of the Moodle App has an `init` method and its own stylesheet (`mobile.css`). Themes or plugins that
  override `templates/mobile_course_overview.mustache` have to be adapted: data now comes from `CONTENT_OTHERDATA.view`.
- No change to the database structure. The Level Up XP block stays optional.

## 0.6.1

- Editing the badge links on the teacher dashboard needs `moodle/badges:awardbadge` in addition to `format/pathway:manage`.
  Editing teachers and managers have it by default.
- `manager::record_review_result()` throws `reviewnotdue` when the review is not due, and `manager::save_plan()` throws
  `plantoofar` for dates more than 730 days ahead.
- The web services throw `notparticipant` for users without an active enrolment.

## 0.6.0

- New field `format_pathway_challenge.multiplier` (XP multiplier in percent, 100 means none). Existing challenges get 100.
- New field `format_pathway_xp.bonusxp` (part of `xp` added by a multiplier). `xp` stays the total, so existing SUM
  queries keep working. Existing rows get 0.
- `teamwork::create_challenge()` takes an optional fifth argument `$multiplier`, one of `teamwork::MULTIPLIERS`.
- `manager::award_xp()` now returns the awarded XP including any bonus.
- Backups made with earlier versions restore with no multiplier and no bonus.

## 0.5.0

- New message provider `reviewdigest` and a daily scheduled task `send_review_digests`.
- New course format option `reviewdigest`.

## 0.3.2

- Upgrade step 2026121801 removes Pathway rows left behind by deleted courses.
