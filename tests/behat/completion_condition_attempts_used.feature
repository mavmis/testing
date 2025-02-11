@mod @examtest_testing @core_completion @javascript
Feature: Set a examtest_testing to be marked complete when the student uses all attempts allowed
  In order to ensure a student has learned the material before being marked complete
  As a teacher
  I need to set a examtest_testing to complete when the student receives a passing grade, or completed_fail if they use all attempts without passing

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
      | activity | name           | course | idnumber | attempts | gradepass | completion | completionusegrade | completionpassgrade | completionattemptsexhausted |
      | examtest_testing     | Test examtest_testing name | C1     | examtest_testing1    | 2        | 5.00      | 2          | 1                  | 1                   | 1                           |
    And examtest_testing "Test examtest_testing name" contains the following questions:
      | question       | page |
      | First question | 1    |
    And user "student1" has attempted "Test examtest_testing name" with responses:
      | slot | response |
      |   1  | False    |

  Scenario Outline: Student attempts the examtest_testing - pass and fails
    When I am on the "Course 1" course page logged in as student1
    And the "Receive a grade" completion condition of "Test examtest_testing name" is displayed as "done"
    And the "Receive a passing grade" completion condition of "Test examtest_testing name" is displayed as "failed"
    And the "Receive a pass grade or complete all available attempts" completion condition of "Test examtest_testing name" is displayed as "todo"
    And I follow "Test examtest_testing name"
    And I press "Re-attempt examtest_testing"
    And I set the field "<answer>" to "1"
    And I press "Finish attempt ..."
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    And I am on "Course 1" course homepage
    Then the "Receive a grade" completion condition of "Test examtest_testing name" is displayed as "done"
    And the "Receive a passing grade" completion condition of "Test examtest_testing name" is displayed as "<passcompletionexpected>"
    And the "Receive a pass grade or complete all available attempts" completion condition of "Test examtest_testing name" is displayed as "done"
    And I click on "Test examtest_testing name" "link" in the "region-main" "region"
    And the "Receive a grade" completion condition of "Test examtest_testing name" is displayed as "done"
    And the "Receive a passing grade" completion condition of "Test examtest_testing name" is displayed as "<passcompletionexpected>"
    And the "Receive a pass grade or complete all available attempts" completion condition of "Test examtest_testing name" is displayed as "done"
    And I log out
    And I am on the "Test examtest_testing name" "examtest_testing activity" page logged in as teacher1
    And "Test examtest_testing name" should have the "Receive a pass grade or complete all available attempts" completion condition
    And I am on "Course 1" course homepage
    And I navigate to "Reports" in current page administration
    And I click on "Activity completion" "link"
    And "<expectedactivitycompletion>" "icon" should exist in the "Student 1" "table_row"

    Examples:
      | answer | passcompletionexpected | expectedactivitycompletion                 |
      | False  | failed                 | Completed (did not achieve pass grade)     |
      | True   | done                   | Completed (achieved pass grade)            |
