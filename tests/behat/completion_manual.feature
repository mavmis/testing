@mod @examtest_testing @core_completion
Feature: Manually complete a examtest_testing
  In order to meet manual examtest_testing completion requirements
  As a student
  I need to be able to view and modify my examtest_testing manual completion status

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | 1        | student1@example.com |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category | enablecompletion |
      | Course 1 | C1        | 0        | 1                |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype     | name           | questiontext              |
      | Test questions   | truefalse | First question | Answer the first question |
    And the following "activities" exist:
      | activity | name           | course | idnumber | completion |
      | examtest_testing     | Test examtest_testing name | C1     | examtest_testing1    | 1          |
    And examtest_testing "Test examtest_testing name" contains the following questions:
      | question       | page |
      | First question | 1    |

  @javascript
  Scenario: Use manual completion
    Given I am on the "Test examtest_testing name" "examtest_testing activity" page logged in as teacher1
    And the manual completion button for "Test examtest_testing name" should be disabled
    And I log out
    # Student view.
    When I am on the "Test examtest_testing name" "examtest_testing activity" page logged in as student1
    Then the manual completion button of "Test examtest_testing name" is displayed as "Mark as done"
    And I toggle the manual completion state of "Test examtest_testing name"
    And the manual completion button of "Test examtest_testing name" is displayed as "Done"
