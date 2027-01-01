@format @format_pathway
Feature: The pathway map shows progress, rewards and weak spots
  In order to stay motivated and revisit what I find hard
  As a learner
  I need a trail with XP, badges, a leaderboard and weak spot reviews

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Sam       | Learner  | student1@example.com |
      | teacher1 | Tina      | Teacher  | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | format  | enablecompletion |
      | Course 1 | C1        | pathway | 1                |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | name     | intro | course | idnumber | completion |
      | page     | Page one | Intro | C1     | page1    | 1          |
      | page     | Page two | Intro | C1     | page2    | 1          |

  Scenario: A new learner sees an empty trail
    When I am on the "C1" "course" page logged in as "student1"
    Then I should see "Level 1"
    And I should see "0 day streak"
    And I should see "0 of 30 XP today"
    And I should see "Page one"
    And I should see "Page two"
    And I should see "Continue learning"
    And I should not see "Earned"

  @javascript
  Scenario: Completing an activity earns XP, a streak and a badge
    Given I am on the "Page one" "page activity" page logged in as "student1"
    When I press "Mark as done"
    And I am on the "C1" "course" page
    Then I should see "10 of 30 XP today"
    And I should see "1 day streak"
    And I should see "1 of 2 complete"
    And I should see "Earned"

  @javascript
  Scenario: A learner marks an activity for review and practises it
    Given I am on the "C1" "course" page logged in as "student1"
    And I should not see "Weak spots"
    When I press "Mark for review"
    Then I should see "Added to your weak spots"
    And I should see "Weak spots"
    And I should see "Got it"
    When I press "Got it"
    Then I should see "Review saved"
    And I should see "Next review:"

  @javascript
  Scenario: A learner joins the leaderboard with a nickname
    Given I am on the "C1" "course" page logged in as "student1"
    And I click on "Leaderboard" "text"
    And I should not see "Last 7 days"
    When I set the field "Nickname (optional)" to "Pathfinder"
    And I press "Join leaderboard"
    Then I should see "Leaderboard updated"
    And I should see "Last 7 days"
    And I should see "Pathfinder"

  @javascript
  Scenario: Teachers can switch the leaderboard off
    Given I am on the "C1" "course editing" page logged in as "teacher1"
    And I expand all fieldsets
    When I set the field "Leaderboard" to "No"
    And I press "Save and display"
    And I log out
    And I am on the "C1" "course" page logged in as "student1"
    Then I should see "Page one"
    And I should not see "Leaderboard"

  @javascript
  Scenario: Teachers see class-wide weak spots
    Given I am on the "C1" "course" page logged in as "student1"
    And I press "Mark for review"
    And I should see "Added to your weak spots"
    And I log out
    When I am on the "C1" "course" page logged in as "teacher1"
    And I click on "Teacher dashboard" "link" in the "region-main" "region"
    Then I should see "Weak spots by activity"
    And I should see "Page one"
    And I should see "Sam Learner"
    And I should see "Download learners"
    And I should see "Download weak spots by activity"

  @javascript
  Scenario: A team challenge appears on the learner trail
    Given I am on the "C1" "course" page logged in as "teacher1"
    And I click on "Teacher dashboard" "link" in the "region-main" "region"
    When I set the field "Challenge name" to "Sprint week"
    And I set the field "Class XP goal" to "300"
    And I set the field "XP multiplier" to "2x"
    And I press "Create challenge"
    Then I should see "Challenge created"
    And I should see "Sprint week"
    And "2x" "text" should exist in the "Sprint week" "table_row"
    And I log out
    And I am on the "C1" "course" page logged in as "student1"
    And I should see "Team challenge"
    And I should see "0 of 300 XP as a class"
    And I should see "2x XP while this challenge runs"

  @javascript
  Scenario: A learner marks an activity without a page of its own as done
    Given the following "activities" exist:
      | activity | name     | intro          | course | idnumber | completion |
      | label    | The film | Watch the film | C1     | label1   | 1          |
    And I am on the "C1" "course" page logged in as "student1"
    When I press "Mark as done"
    Then I should see "1 of 3 complete"
    And I should see "10 of 30 XP today"

  @javascript
  Scenario: A teacher moves an activity to another unit
    Given I am on the "C1" "course" page logged in as "teacher1"
    And I turn editing mode on
    When I open "Page one" actions menu
    And I click on "Move" "link" in the "Page one" activity
    And I click on "Unit 2" "link" in the "Move activity" "dialogue"
    Then I should see "Page one" in the "Unit 2" "section"
    And I should not see "Page one" in the "Start here" "section"

  Scenario: After a long break a teacher logs in and is back at the dashboard
    Given the following "users" exist:
      | username        | firstname | lastname |
      | marybrindlewood | Mary      | Brindle  |
    And the following "course enrolments" exist:
      | user            | course | role           |
      | marybrindlewood | C1     | editingteacher |
    And I am on the "C1" "course" page logged in as "marybrindlewood"
    And I click on "Teacher dashboard" "link" in the "region-main" "region"
    When the session of "marybrindlewood" ends for the pathway format
    And I press "Create challenge"
    And I set the field "Username" to "marybrindlewood"
    And I set the field "Password" to "marybrindlewood"
    And I press "Log in"
    Then I should see "Weak spots by activity"
    When I set the field "Challenge name" to "Week of p<0.05 & more"
    And I press "Create challenge"
    Then I should see "Challenge created"
    And I should see "Week of p<0.05 & more"
    When I click on "Delete" "link" in the "Week of p<0.05 & more" "table_row"
    Then I should see "Week of p<0.05 & more"

  @javascript
  Scenario: A learner whose login has ended keeps the nickname
    Given the following "users" exist:
      | username        | firstname | lastname |
      | marybrindlewood | Mary      | Brindle  |
    And the following "course enrolments" exist:
      | user            | course | role    |
      | marybrindlewood | C1     | student |
    And I am on the "C1" "course" page logged in as "marybrindlewood"
    And I click on "Leaderboard" "text"
    And I set the field "Nickname (optional)" to "n<30 & co"
    When the session of "marybrindlewood" ends for the pathway format
    And I press "Join leaderboard"
    Then I should see "Your login has ended, so nothing was saved."
    And the field "Nickname (optional)" matches value "n<30 & co"
