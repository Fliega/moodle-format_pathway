@format @format_pathway @block_xp
Feature: Teachers import points from the Level Up XP block
  In order to keep what learners have earned so far
  As a teacher
  I need to bring their Level Up XP points into Pathway

  Background:
    Given the "block_xp" plugin is installed
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Sam       | Learner  | student1@example.com |
      | teacher1 | Tina      | Teacher  | teacher1@example.com |
      | tutor1   | Tom       | Tutor    | tutor1@example.com   |
    And the following "courses" exist:
      | fullname | shortname | format  | enablecompletion |
      | Course 1 | C1        | pathway | 1                |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
      | tutor1   | C1     | teacher        |
    And the following "activities" exist:
      | activity | name     | intro | course | idnumber | completion |
      | page     | Page one | Intro | C1     | page1    | 1          |

  @javascript @accessibility
  Scenario: A teacher previews, imports and removes points
    Given the following "format_pathway > level up points" exist:
      | user     | course | points |
      | student1 | C1     | 240    |
    And I am on the "C1" "course" page logged in as "teacher1"
    And I click on "Teacher dashboard" "link" in the "region-main" "region"
    When I click on "Open import" "link"
    Then the following should exist in the "generaltable" table:
      | Name        | Level Up XP points | Will be imported | XP afterwards | Level afterwards |
      | Sam Learner | 240                | 240              | 240           | 2                |
    And the ".pathway-xpimport" "css_element" should meet "wcag2a, wcag2aa, wcag21a, wcag21aa, wcag22aa" accessibility standards
    When I set the field "Conversion rate (%)" to "50"
    And I press "Update preview"
    Then I should see "120" in the "Sam Learner" "table_row"
    When I press "Import points"
    Then I should see "Import finished. Learners who got XP: 1"
    And I should see "120" in the "Sam Learner" "table_row"
    And I should see "Not started" in the "Sam Learner" "table_row"
    When I am on the "C1" "course" page logged in as "student1"
    Then I should see "Level 2"
    And I should see "0 day streak"
    And I should see "0 of 30 XP today"
    When I am on the "C1" "course" page logged in as "teacher1"
    And I click on "Teacher dashboard" "link" in the "region-main" "region"
    And I click on "Open import" "link"
    And I click on "Remove imported XP" "link"
    And I press "Continue"
    Then I should see "Imported XP removed. Learners affected: 1"
    And I should not see "Learners with imported XP"

  Scenario: The import is offered only where it is of use
    When I am on the "C1" "course" page logged in as "teacher1"
    And I click on "Teacher dashboard" "link" in the "region-main" "region"
    Then I should not see "Import from Level Up XP"
    Given the following "format_pathway > level up points" exist:
      | user     | course | points |
      | student1 | C1     | 240    |
    When I reload the page
    Then I should see "Import from Level Up XP"
    When I am on the "C1" "course" page logged in as "tutor1"
    And I click on "Teacher dashboard" "link" in the "region-main" "region"
    Then I should not see "Import from Level Up XP"
