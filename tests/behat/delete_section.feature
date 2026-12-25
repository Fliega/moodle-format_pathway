@format @format_pathway
Feature: Teachers can delete a unit of a Pathway course
  In order to keep the path tidy
  As a teacher
  I need to delete a unit together with its activities

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Sam       | Learner  | student1@example.com |
      | teacher1 | Tina      | Teacher  | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | format  | enablecompletion | numsections |
      | Course 1 | C1        | pathway | 1                | 2           |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | name       | intro | course | idnumber | section | completion |
      | page     | First page | Intro | C1     | page1    | 1       | 1          |
      | page     | Next page  | Intro | C1     | page2    | 2       | 1          |

  @javascript
  Scenario: Deleting a unit removes its activities and their weak spots
    Given I am on the "C1" "course" page logged in as "student1"
    And I press "Mark for review"
    And I should see "Added to your weak spots"
    And I log out
    And I am on the "C1" "course" page logged in as "teacher1"
    And I turn editing mode on
    When I delete section "1"
    And I click on "Delete" "button" in the "Delete section?" "dialogue"
    Then I should not see "First page" in the "region-main" "region"
    And I reload the page
    And I should see "Next page" in the "Unit 1" "section"
    And I should not see "First page" in the "region-main" "region"
    And I should not see "Unit 2" in the "region-main" "region"
    And I log out
    And I am on the "C1" "course" page logged in as "student1"
    And I should see "Next page"
    And I should not see "First page"
    And I should not see "Weak spots"

  @javascript
  Scenario: The first section has no delete action
    Given I am on the "C1" "course" page logged in as "teacher1"
    And I turn editing mode on
    When I open section "1" edit menu
    Then "#section-1 [data-action='deleteSection']" "css_element" should be visible
    And I press the escape key
    And I open section "0" edit menu
    And "#section-0 [data-action='editSection'], #section-0 .section-actions a[href*='editsection.php']" "css_element" should exist
    And "#section-0 [data-action='deleteSection']" "css_element" should not exist
