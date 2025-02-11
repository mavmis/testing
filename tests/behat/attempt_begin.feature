@mod @examtest_testing
Feature: The various checks that may happen when an attept is started
  As a student
  In order to start a examtest_testing with confidence
  I need to be waned if there is a time limit, or various similar things

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email               |
      | student  | Student   | One      | student@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student  | C1     | student |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype       | name  | questiontext               |
      | Test questions   | truefalse   | TF1   | Text of the first question |

  @javascript
  Scenario: Start a examtest_testing with no time limit
    Given the following "activities" exist:
      | activity   | name   | intro              | course | idnumber |
      | examtest_testing       | examtest_testing 1 | examtest_testing 1 description | C1     | examtest_testing1    |
    And examtest_testing "examtest_testing 1" contains the following questions:
      | question | page |
      | TF1      | 1    |
    When I am on the "examtest_testing 1" "examtest_testing > View" page logged in as "student"
    And I press "Attempt examtest_testing"
    Then I should see "Text of the first question"
    And I should not see "v1" in the "Question 1" "question"

  @javascript
  Scenario: Start a examtest_testing with time limit and password
    Given the following "activities" exist:
      | activity   | name   | intro              | course | idnumber | timelimit | examtest_testingpassword |
      | examtest_testing       | examtest_testing 1 | examtest_testing 1 description | C1     | examtest_testing1    | 3600      | Frog         |
    And examtest_testing "examtest_testing 1" contains the following questions:
      | question | page |
      | TF1      | 1    |
    When I am on the "examtest_testing 1" "examtest_testing > View" page logged in as "student"
    And I press "Attempt examtest_testing"
    Then I should see "To attempt this examtest_testing you need to know the examtest_testing password" in the "Start attempt" "dialogue"
    And I should see "Your attempt will have a time limit of 1 hour. When you " in the "Start attempt" "dialogue"
    And I set the field "examtest_testing password" to "Frog"
    And I click on "Start attempt" "button" in the "Start attempt" "dialogue"
    And I should see "Text of the first question"

  @javascript
  Scenario: Cancel starting a examtest_testing with time limit and password
    Given the following "activities" exist:
      | activity   | name   | intro              | course | idnumber | timelimit | examtest_testingpassword |
      | examtest_testing       | examtest_testing 1 | examtest_testing 1 description | C1     | examtest_testing1    | 3600      | Frog         |
    And examtest_testing "examtest_testing 1" contains the following questions:
      | question | page |
      | TF1      | 1    |
    When I am on the "examtest_testing 1" "examtest_testing > View" page logged in as "student"
    And I press "Attempt examtest_testing"
    And I click on "Cancel" "button" in the "Start attempt" "dialogue"
    Then I should see "examtest_testing 1 description"
    And "Attempt examtest_testing" "button" should be visible

  @javascript
  Scenario: Start a examtest_testing with time limit and password, get the password wrong first time
    Given the following "activities" exist:
      | activity   | name   | intro              | course | idnumber | timelimit | examtest_testingpassword |
      | examtest_testing       | examtest_testing 1 | examtest_testing 1 description | C1     | examtest_testing1    | 3600      | Frog         |
    And examtest_testing "examtest_testing 1" contains the following questions:
      | question | page |
      | TF1      | 1    |
    When I am on the "examtest_testing 1" "examtest_testing > View" page logged in as "student"
    And I press "Attempt examtest_testing"
    And I set the field "examtest_testing password" to "Toad"
    And I click on "Start attempt" "button" in the "Start attempt" "dialogue"
    Then I should see "examtest_testing 1 description"
    And I should see "To attempt this examtest_testing you need to know the examtest_testing password"
    And I should see "Your attempt will have a time limit of 1 hour. When you "
    And I should see "The password entered was incorrect"
    And I set the field "examtest_testing password" to "Frog"
    And I press "Start attempt"
    And I should see "Text of the first question"

  @javascript
  Scenario: Start a examtest_testing with time limit and password, get the password wrong first time then cancel
    Given the following "activities" exist:
      | activity   | name   | intro              | course | idnumber | timelimit | examtest_testingpassword |
      | examtest_testing       | examtest_testing 1 | examtest_testing 1 description | C1     | examtest_testing1    | 3600      | Frog         |
    And examtest_testing "examtest_testing 1" contains the following questions:
      | question | page |
      | TF1      | 1    |
    When I am on the "examtest_testing 1" "examtest_testing > View" page logged in as "student"
    And I press "Attempt examtest_testing"
    And I set the field "examtest_testing password" to "Toad"
    And I click on "Start attempt" "button" in the "Start attempt" "dialogue"
    And I should see "examtest_testing 1 description"
    And I should see "To attempt this examtest_testing you need to know the examtest_testing password"
    And I should see "Your attempt will have a time limit of 1 hour. When you "
    And I should see "The password entered was incorrect"
    And I set the field "examtest_testing password" to "Frog"
    And I press "Cancel"
    Then I should see "examtest_testing 1 description"
    And "Attempt examtest_testing" "button" should be visible
