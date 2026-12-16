<div align="center">

# Moodle course format: Pathway map

### Turn any Moodle course into a learning trail people actually want to follow.

**XP · levels · streaks · badges · spaced-repetition weak spots · team challenges · a teacher dashboard that shows who needs you today**

![Moodle 5.0+](https://img.shields.io/badge/Moodle-5.0%2B-f98012?style=for-the-badge)
![Bootstrap 5](https://img.shields.io/badge/Bootstrap-5-7952b3?style=for-the-badge)
![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4?style=for-the-badge)
![License GPLv3+](https://img.shields.io/badge/license-GPL%20v3%2B-2ea44f?style=for-the-badge)
![Maturity alpha](https://img.shields.io/badge/maturity-alpha-orange?style=for-the-badge)

*A course format by [Fliega](https://github.com/Fliega)*

</div>

---

## 💡 The idea

Most courses are a long scroll of sections. Learners can't see where they are, what to do next, or why it matters,
and teachers can't see who is slipping until the exam.

**Pathway map replaces the scroll with a winding trail.** Every activity is a node. Finish one, earn XP, keep your streak,
and the next node lights up. Fail one, and it quietly joins a spaced-repetition queue so it comes back when you are about to
forget it. Meanwhile the teacher gets a single dashboard that says: *these learners need you, these activities trip everyone up.*

It is a **course format**, so there is nothing to bolt on. Pick it in Course settings, switch on activity completion, done.

```
        ✔ Welcome ───╮
                     ╰──● Fractions ──╮
                                      ╰── ◉ Quiz 1   ◀── you are here (pulsing)
              ╭───────────────────────╯
        🔒 Quiz 2 ──╮
                    ╰── 🔒 Final project
```

---

## 📸 See it in action

### The learner's page

Level, streak and daily goal on top, a big **Continue learning** button, weak spots due for review, and the badge shelf.

![Learner overview](docs/images/learner-overview.png)

### The trail

Completed, needs-review, up-next and available nodes, each with its own look. Locked nodes wait their turn.

<p align="center"><img src="docs/images/trail.png" alt="The winding trail" width="55%"></p>

### Team challenge, leaderboard and study plan

![Team challenge](docs/images/team-challenge.png)

![Leaderboard](docs/images/leaderboard.png)

![Study plan](docs/images/study-plan.png)

### The teacher dashboard

Who needs you today, which activities trip the class, and your running challenges.

![Teacher dashboard](docs/images/teacher-dashboard.png)

---

## ✨ Why learners love it

| | |
|---|---|
| 🛤️ **Always know what's next** | A single winding path. The up-next node pulses; locked, available, completed and needs-review nodes each look different. |
| ⚡ **XP and levels** | 10 to 25 XP per activity depending on the grade, awarded once. Levels give a sense of momentum. |
| 🔥 **Streaks** | Keep learning daily. A streak survives until the end of the day after your last active day, so one busy evening isn't punished. |
| 🎯 **Daily goal ring** | Today's XP against your own goal, at a glance. |
| 🏅 **8 achievements** | First step, On a roll, Week warrior, High flyer, Unit cleared, Perfectionist, Sharp memory, Course cleared. New ones glow for a day. |
| 🧠 **Weak spots that fix themselves** | Failed or low-scoring activities enter a Leitner queue (1, 3, 7, 14, 30 days). Tap *Got it* or *Still shaky*. Graduate an item and earn *Sharp memory*. |
| 🔖 **Mark for review** | See something you're unsure of? One button adds any node to your weak spots, by hand. |
| 📅 **Study plan** | Pick an exam date and a daily goal. Pathway spreads remaining lessons and reviews over the days left and gives you *today's mission*. |
| 🏆 **Opt-in leaderboard** | Weekly and all-time. Learners choose to join, and can use a nickname. Nobody is ranked against their will. |
| 👥 **Team challenges** | The whole class chases a shared XP goal. Groups become teams. Cooperative first, competitive when you want it. |
| 📱 **Moodle App tab** | Level, streak, daily goal, next step, reviews and badges in the official app. |

> **Designed for motivation, not pressure.** The leaderboard is opt-in, nicknames are allowed, learners only ever see class
> and group totals (never each other's individual XP), weak spots never block progress, and the pulsing node respects
> *prefers-reduced-motion*.

---

## 🧑‍🏫 Why teachers love it

### A dashboard that answers "who needs me today?"

- **Headline numbers:** learners, weak spots, reviews due, inactive for 7+ days (or not started), XP this week.
- **Weak spots by activity:** the activities most of the class struggles with, split into *failed*, *low grade*, *marked by the learner* and *due now*. Perfect material for a five minute recap.
- **Learner table, triage first:** not started, inactive, reviews due float to the top.
- **Group filter** for focusing on one class or cohort.

### Challenges in a minute

Name it, pick a start and end, set a class XP goal, click **Create challenge**. Learners instantly get a shared progress bar on
their trail and in the app. With Moodle groups, teams get a ranked standing. Schedule challenges ahead, and they appear when
they begin.

### Real Moodle badges, automatically

The **badge bridge** maps each Pathway achievement to an active Moodle course badge. When a learner earns the achievement,
the official badge is issued: it shows in their badge list and their Open Badges backpack. Never issued twice.

### You keep every tool you already use

In editing mode Pathway shows the standard Moodle course editor. Nothing is taken away from teachers.

---

## 🧩 Feature checklist

**Learner experience**

- [x] Winding trail, one node per completion-tracked activity
- [x] Node states: completed, up next, available, locked, needs review
- [x] XP (once per activity), levels, streaks, daily goal ring
- [x] 8 automatic achievement badges with "New!" highlight
- [x] Leitner spaced-repetition weak spots with XP for reviews
- [x] Manual "Mark for review" on every unlocked node
- [x] Study plan with target date, daily goal and today's mission
- [x] Opt-in leaderboard (7 days and all time) with nicknames
- [x] Team challenge card with shared progress
- [x] Optional *Lock the path* so activities unlock in order
- [x] Keyboard and screen reader friendly: every node announces its state

**Teacher tools**

- [x] Class dashboard: headline numbers, weak spots by activity, attention-first learner table
- [x] Group filter
- [x] Time-boxed team challenges with group standings
- [x] Badge bridge to Moodle course badges
- [x] Per-course settings: weak spot threshold, path locking, default daily goal, leaderboard on or off
- [x] Two capabilities: `format/pathway:viewdashboard`, `format/pathway:manage`

**Platform**

- [x] Moodle 5.0+, Bootstrap 5 only, PHP 8.2+
- [x] Moodle App tab via the mobile add-on mechanism
- [x] Privacy API provider (export and delete)
- [x] PHPUnit tests, Behat feature, GitHub Actions workflow for moodle-plugin-ci

---

## 🚀 Two minute setup

1. Copy the folder to `course/format/pathway` (`public/course/format/pathway` on Moodle 5.1+).
2. Visit **Site administration > Notifications** to run the upgrade.
3. In a course, set **Course format** to **Pathway map**.
4. Turn on **activity completion** and set a condition on each activity. Only tracked activities become nodes.
5. Optional: set the weak spot threshold (default 70%), path locking, default daily XP goal, leaderboard availability.

Want official badges? Enable course badges (Site administration > Badges > Badges settings), create a badge with manual criteria,
and map it on the Teacher dashboard.

---

## 🎬 A day in the life

**Maya, learner.** She opens the course on her phone. The ring says 20 of 30 XP today, her streak is at 6, and the next node
pulses. She finishes a quiz with 55%. It drops into her weak spots. Three days later Pathway nudges her: *Got it*. She
graduates the item, earns **Sharp memory**, and the official Moodle badge lands in her backpack.

**Mr. Okafor, teacher.** Monday morning, one glance at the dashboard: four learners haven't started, and "Fractions quiz" is the
activity most of the class marked as shaky. He spends ten minutes on fractions, then creates a **Revision week** challenge with a
2,000 XP class goal. By Friday the progress bar is full and the class has earned a pizza.

---

## 🔒 Privacy and ethics

- Leaderboard is **opt-in**, with nicknames.
- Learners see class and group **totals only**, never someone else's individual XP.
- Full Moodle **Privacy API** support: data export and deletion for XP, streaks, weak spots, plans, leaderboard choices.
- Weak spots **never block** progress, so a bad day doesn't lock a learner out.
- Respects *prefers-reduced-motion*.

---

## 🧭 Roadmap ideas

- CSV export of the dashboard
- Scheduled digests of reviews due
- Challenge XP multipliers
- A full Moodle App course format with the trail inside the app
- Behat coverage for the app tab and badge issuing

Have a wish? Open an issue at [github.com/Fliega](https://github.com/Fliega).

---

## ⚠️ Project status

Pathway map is in **alpha** (work in progress). It was developed and reviewed without proper testing (afterall, its a hobby project that was built with very limited freetime), so expect small fixes on the first, mainly in the badge bridge, the Moodle App template, and. Please report anything you hit.

---

## 📚 More documentation

- [Full guide: teacher guide, challenges, badge bridge, permissions](docs/GUIDE.md)
- [Changelog](CHANGES.md)

<div align="center">

**Made with care by [Fliega](https://github.com/Fliega)** · © 2026 Fliega · GPL v3 or later

</div>
