@mod @examtest_testing
Feature: Attempt a examtest_testing with multiple grades
  As a student
  In order to demonstrate multiple skills at once
  I need to be able to attempt examtest_testingzes with multiple grades setup

  Background:
    Given the following "users" exist:
      | username |
      | student  |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user    | course | role    |
      | student | C1     | student |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "activities" exist:
      | activity   | name   | course |
      | examtest_testing       | examtest_testing 1 | C1     |

  @javascript
  Scenario: Navigation to, and display of, grading setup
    Given the following "questions" exist:
      | questioncategory | qtype     | name      | questiontext       |
      | Test questions   | truefalse | Reading   | Can you read this? |
      | Test questions   | truefalse | Listening | Can you hear this? |
    And the following "examtest_testing > grade items" exist:
      | examtest_testing   | name                |
      | examtest_testing 1 | Grade for reading   |
      | examtest_testing 1 | Grade for listening |
      | examtest_testing 1 | Unused grade item   |
    And examtest_testing "examtest_testing 1" contains the following questions:
      | question  | page | grade item           |
      | Reading   | 1    | Grade for reading    |
      | Listening | 1    | Grade for listening  |

    When I am on the "examtest_testing 1" "examtest_testing activity" page logged in as "student"
    And I click on "Attempt examtest_testing" "button"
    And I set the field "True" in the "Can you read this?" "question" to "1"
    And I set the field "False" in the "Can you hear this?" "question" to "1"
    And I press "Finish attempt ..."
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"

    Then I should see "1.00 out of 1.00" in the "Grade for reading" "table_row"
    And I should see "0.00 out of 1.00" in the "Grade for listening" "table_row"
    And I should not see "Unused grade item"
    And I should see "1.00/2.00" in the "Marks" "table_row"
    # Funny order because 'Grade' also appears in other rows.
    And I should see "Grade" in the "50.00 out of 100.00" "table_row"
    And I follow "Finish review"
    And I should not see "Unused grade item"
    And I should see "1.00/2.00" in the "Marks" "table_row"
    And I should see "Grade" in the "50.00 out of 100.00" "table_row"
