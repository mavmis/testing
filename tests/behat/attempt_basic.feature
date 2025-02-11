@mod @examtest_testing
Feature: Attempt a examtest_testing
  As a student
  In order to demonstrate what I know
  I need to be able to attempt examtest_testingzes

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
      | questioncategory | qtype       | name  | questiontext    |
      | Test questions   | truefalse   | TF1   | First question  |
      | Test questions   | truefalse   | TF2   | Second question |
      | Test questions   | truefalse   | TF3   | Third question  |
      | Test questions   | truefalse   | TF4   | Fourth question |
      | Test questions   | truefalse   | TF5   | Fifth question  |
      | Test questions   | truefalse   | TF6   | Sixth question  |
    And the following "activities" exist:
      | activity | name   | intro              | course | idnumber | grade | navmethod  |
      | examtest_testing     | examtest_testing 1 | examtest_testing 1 description | C1     | examtest_testing1    | 100   | free       |
      | examtest_testing     | examtest_testing 2 | examtest_testing 2 description | C1     | examtest_testing2    | 6     | free       |
      | examtest_testing     | examtest_testing 3 | examtest_testing 3 description | C1     | examtest_testing3    | 100   | free       |
      | examtest_testing     | examtest_testing 4 | examtest_testing 4 description | C1     | examtest_testing4    | 100   | sequential |
    And examtest_testing "examtest_testing 1" contains the following questions:
      | question | page | maxmark |
      | TF1      | 1    |         |
      | TF2      | 1    | 3.0     |
    And examtest_testing "examtest_testing 2" contains the following questions:
      | question | page |
      | TF1      | 1    |
      | TF2      | 1    |
      | TF3      | 2    |
      | TF4      | 3    |
      | TF5      | 4    |
      | TF6      | 4    |
    And examtest_testing "examtest_testing 2" contains the following sections:
      | heading   | firstslot | shuffle |
      | Section 1 | 1         | 0       |
      | Section 2 | 3         | 0       |
      |           | 4         | 1       |
      | Section 3 | 5         | 1       |
    And examtest_testing "examtest_testing 3" contains the following questions:
      | question | page |
      | TF1      | 1    |
      | TF2      | 2    |
    And examtest_testing "examtest_testing 4" contains the following questions:
      | question | page |
      | TF1      | 1    |
      | TF2      | 2    |

  @javascript
  Scenario: Attempt a examtest_testing with a single unnamed section, review and re-attempt
    Given user "student" has attempted "examtest_testing 1" with responses:
      | slot | response |
      |   1  | True     |
      |   2  | False    |
    When I am on the "examtest_testing 1" "examtest_testing > View" page logged in as "student"
    And I follow "Review"
    And I should see "Status"
    Then I should see "Started"
    And I should see "Completed"
    And I should see "Duration"
    And I should see "Marks"
    And I should see "Grade"
    And I should see "25.00 out of 100.00"
    And I follow "Finish review"
    And I press "Re-attempt examtest_testing"

  @javascript
  Scenario: Attempt a examtest_testing with multiple sections
    Given I am on the "examtest_testing 2" "examtest_testing > View" page logged in as "student"
    When I press "Attempt examtest_testing"

    Then I should see "Section 1" in the "examtest_testing navigation" "block"
    And I should see question "1" in section "Section 1" in the examtest_testing navigation
    And I should see question "2" in section "Section 1" in the examtest_testing navigation
    And I should see question "3" in section "Section 2" in the examtest_testing navigation
    And I should see question "4" in section "Untitled section" in the examtest_testing navigation
    And I should see question "5" in section "Section 3" in the examtest_testing navigation
    And I should see question "6" in section "Section 3" in the examtest_testing navigation
    And I click on "True" "radio" in the "First question" "question"

    And I follow "Finish attempt ..."
    And I should see question "1" in section "Section 1" in the examtest_testing navigation
    And I should see question "2" in section "Section 1" in the examtest_testing navigation
    And I should see question "3" in section "Section 2" in the examtest_testing navigation
    And I should see question "4" in section "Untitled section" in the examtest_testing navigation
    And I should see question "5" in section "Section 3" in the examtest_testing navigation
    And I should see question "6" in section "Section 3" in the examtest_testing navigation
    And I should see "Section 1" in the "examtest_testingsummaryofattempt" "table"
    And I should see "Section 2" in the "examtest_testingsummaryofattempt" "table"
    And I should see "Untitled section" in the "examtest_testingsummaryofattempt" "table"
    And I should see "Section 3" in the "examtest_testingsummaryofattempt" "table"

    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    And I should see "1.00 out of 6.00 (16.67%)" in the "Grade" "table_row"
    And I should see question "1" in section "Section 1" in the examtest_testing navigation
    And I should see question "2" in section "Section 1" in the examtest_testing navigation
    And I should see question "3" in section "Section 2" in the examtest_testing navigation
    And I should see question "4" in section "Untitled section" in the examtest_testing navigation
    And I should see question "5" in section "Section 3" in the examtest_testing navigation
    And I should see question "6" in section "Section 3" in the examtest_testing navigation

    And I follow "Show one page at a time"
    And I should see "First question"
    And I should not see "Third question"
    And I should see "Next page"

    And I follow "Show all questions on one page"
    And I should see "Fourth question"
    And I should see "Sixth question"
    And I should not see "Next page"

  @javascript
  Scenario: Next and previous navigation
    Given I am on the "examtest_testing 3" "examtest_testing > View" page logged in as "student"
    When I press "Attempt examtest_testing"
    Then I should see "First question"
    And I should not see "Second question"
    And I press "Next page"
    And I should see "Second question"
    And I should not see "First question"
    And I click on "Finish attempt ..." "button" in the "region-main" "region"
    And I should see "Summary of attempt"
    And I press "Return to attempt"
    And I should see "Second question"
    And I should not see "First question"
    And I press "Previous page"
    And I should see "First question"
    And I should not see "Second question"
    And I follow "Finish attempt ..."
    And I press "Submit all and finish"
    And I should see "Once you submit your answers, you won’t be able to change them." in the "Submit all your answers and finish?" "dialogue"
    And I should see "Questions without a response: 2" in the "Submit all your answers and finish?" "dialogue"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    And I should see "0.00 out of 100.00" in the "Grade" "table_row"
    And I should see "First question"
    And I should see "Second question"
    And I follow "Show one page at a time"
    And I should see "0.00 out of 100.00" in the "Grade" "table_row"
    And I should see "First question"
    And I should not see "Second question"
    And I follow "Next page"
    And "Grade" "table_row" should not exist
    And I should see "Second question"
    And I should not see "First question"
    And I follow "Previous page"
    And I should see "0.00 out of 100.00" in the "Grade" "table_row"
    And I should see "First question"
    And I should not see "Second question"

  @javascript
  Scenario: Next and previous with sequential navigation method
    Given I am on the "examtest_testing 4" "examtest_testing > View" page logged in as "student"
    When I press "Attempt examtest_testing"
    Then I should see "First question"
    And I should not see "Second question"
    And I press "Next page"
    And I should see "Second question"
    And I should not see "First question"
    And "Previous page" "button" should not exist
    And I click on "Finish attempt ..." "button" in the "region-main" "region"
    And I should see "Summary of attempt"
    And I press "Submit all and finish"
    And I should see "Once you submit your answers, you won’t be able to change them." in the "Submit all your answers and finish?" "dialogue"
    And I should not see "Questions without a response: 2" in the "Submit all your answers and finish?" "dialogue"
    And I click on "Submit" "button" in the "Submit all your answers and finish?" "dialogue"
    And I should see "First question"
    And I should see "Second question"
    And I follow "Show one page at a time"
    And I should see "First question"
    And I should not see "Second question"
    And I follow "Next page"
    And I should see "Second question"
    And I should not see "First question"
    And I follow "Previous page"
    And I should see "First question"
    And I should not see "Second question"

  @javascript
  Scenario: Take a examtest_testing with number of attempts set
    Given the following "activities" exist:
      | activity | name   | course | grade | navmethod  | attempts |
      | examtest_testing     | examtest_testing 5 | C1     | 100   | free       | 2        |
    And the following "questions" exist:
      | questioncategory | qtype       | name  | questiontext    |
      | Test questions   | truefalse   | TF7   | First question  |
    And examtest_testing "examtest_testing 5" contains the following questions:
      | question | page |
      | TF7      | 1    |
    And user "student" has attempted "examtest_testing 5" with responses:
      | slot | response |
      |   1  | True     |
    When I am on the "examtest_testing 5" "examtest_testing > View" page logged in as "student"
    Then I should see "Attempts allowed: 2"
    And I should not see "No more attempts are allowed"
    And I press "Re-attempt examtest_testing"
    And I should see "First question"
    And I click on "Finish attempt ..." "button" in the "region-main" "region"
    And I press "Submit all and finish"
    And I should see "Once you submit your answers, you won’t be able to change them." in the "Submit all your answers and finish?" "dialogue"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    And I follow "Finish review"
    And I should not see "Re-attempt examtest_testing"
    And I should see "No more attempts are allowed"

  @javascript
  Scenario: Student still sees the same version after the question is edited.
    Given I am on the "examtest_testing 1" "examtest_testing > View" page logged in as "student"
    And I press "Attempt examtest_testing"
    And I should see "First question"
    And I click on "False" "radio" in the "First question" "question"
    And I press "Finish attempt ..."
    And I log out
    And I am on the "examtest_testing 1" "examtest_testing > View" page logged in as "admin"
    And I press "Preview examtest_testing"
    And I click on "Edit question" "link" in the "First question" "question"
    And I set the field "Question text" to "First question version 2"
    And I press "id_submitbutton"
    And I should see "v2 (latest)" in the "First question" "question"
    And I log out
    When I am on the "examtest_testing 1" "examtest_testing > View" page logged in as "student"
    And I press "Continue your attempt"
    Then I should see "First question"
    And I should not see "First question version 2"
