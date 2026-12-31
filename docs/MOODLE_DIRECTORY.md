# Listing for the Moodle Marketplace

## Name

Pathway Map: course format with points and spaced review

## Short summary

Moodle course format that shows all activities as one path, with progress, points (XP), streaks and spaced review of weak topics. Study plan for learners, dashboard for teachers, optional leaderboard. For Moodle 5.0 to 5.3.

## Description

What happens in your course after a weak quiz result? Usually nothing. The learner gets 62 percent in fractions, the activity is ticked as done, and next week it is decimals. In the exam the fractions are back.

Pathway Map is a course format, so it changes how the course page looks and what learners find there. All activities lie on one path, and the next one is marked. What went badly comes back for review. It suits courses that people work through in order, at school or on their own.

**The 62 percent, five reviews later**

You keep the threshold of 70 percent, so the fractions quiz joins the weak spots of this learner. The next day the course asks them to look at it again. They open it, practise, and press "Got it". Now it rests for 3 days, then 7, 14 and 30. If they press "Still shaky", it starts again with one day.

After the fifth good review it is off the list. That takes about eight weeks. If the learner repeats the quiz before that and gets a better grade, it leaves the list at once.

The learner judges the review, not Moodle. Somebody who presses "Got it" without looking fools only themselves.

**Points, for those who like them**

Finishing an activity gives 10 to 25 points, depending on the grade. The 62 percent were worth 10, and each good review adds 5. There are also levels, a daily goal and streaks.

Not everybody enjoys being compared. That is why nobody is on the leaderboard until they join it, and a nickname is enough. You can also switch it off and set a goal that the whole class reaches together.

**What you see as a teacher**

The dashboard starts with the learners who need you: not started yet, or quiet for a week. Below that you see which activity gives most people trouble. That is often the one to explain again in class.

For editing you use the normal course editor of Moodle. If the order matters, lock the path, and each activity opens when the one before it is done.

**Changing the format of a course**

You need Moodle 5.0 or later. After the installation there are no site settings to go through. Open the settings of a course, choose "Pathway map" as the format and turn on activity completion. Then give every activity a completion condition. This step is the one people forget: an activity without completion tracking does not appear on the path.

Your sections, activities and grades stay as they are, also if you go back to another format. Only the points and reviews belong to this one.

**Level Up XP and other formats**

Pathway Map works alone. If you have used the block Level Up XP (block_xp) in a course, you can take over the total points of each learner. This works only if the block counts points for each course, not for the whole site.

There are two related formats, format_skilltree with branches and format_atlas with several views of a course. They are separate, and you need neither of them for this one.

**In the Moodle App**

The app shows the path and the reviews. The study plan, where learners choose a target date and get their work spread over the days until then, is only in the browser. So is the leaderboard. I have checked what the server sends to the app, but not tried it in the app itself.

**What is stored about learners**

Points, reviews, study plans, achievements and the leaderboard nickname are kept in your Moodle. The Privacy API can export and delete them. Review reminders go out through Moodle, one a day at most, and each learner chooses between email and notification. No other service is involved.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Pathway Map. A trail of activities: a reading and an exercise are done, a quiz with 62 percent needs review and comes back after 1, 3, 7, 14 and 30 days, the next stop is marked, two more are locked.
2. The course page as a trail in Moodle. In the unit Genes and inheritance one reading is done, the quiz Mendel and his peas is next, two activities are still locked, and a quiz above is marked for review.
3. What a learner sees on top of the course: level, 7 day streak, daily goal, a Continue learning button, and the list of weak spots with the buttons Revisit, Got it and Still shaky.
4. The page for teachers: 18 learners, 15 with weak spots, 27 reviews due, 2 inactive, and a table that shows which activities most learners struggle with.
5. A team challenge with 1098 of 2000 points reached as a class, the standings of three teams, and a voluntary leaderboard with nicknames.
6. The same trail in the Moodle app on a phone, with activities that are completed, need review or are up next.

## Tags

course format, learning path, gamification, spaced repetition, streaks, activity completion, Moodle app, progress

## Links

- Source code: https://github.com/Fliega/moodle-format_pathway
- Documentation: https://github.com/Fliega/moodle-format_pathway#readme
- Issue tracker: https://github.com/Fliega/moodle-format_pathway/issues
