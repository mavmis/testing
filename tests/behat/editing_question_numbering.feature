@mod @examtest_testing @javascript
Feature: Editing question numbering of the existing questions already in a examtest_testing
  In order to have better assessment
  As a teacher
  I want to be able to customided question numbering on the examtest_testing editing page

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email          |
      | teacher1 | Teacher   | 1        | t1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity   | name   | intro              | course | idnumber |
      | examtest_testing       | examtest_testing 1 | examtest_testing 1 for testing | C1     | examtest_testing1    |
      | examtest_testing       | examtest_testing 2 | examtest_testing 2 for testing | C1     | examtest_testing2    |
    And the following "question categories" exist:
      | contextlevel | reference | name                |
      | Course       | C1        | Questions Category 1|
      | Course       | C1        | Questions Category 2|
    Given the following "questions" exist:
      | questioncategory     | qtype       | name        | questiontext           |
      | Questions Category 1 | description | Description | This is decription ... |
      | Questions Category 1 | truefalse   | Question A  | This is question 01    |
      | Questions Category 1 | truefalse   | Question B  | This is question 02    |
      | Questions Category 1 | truefalse   | Question C  | This is question 03    |
      | Questions Category 1 | truefalse   | Question D  | This is question 04    |
    And examtest_testing "examtest_testing 1" contains the following questions:
      | question    | page | displaynumber |
      | Description | 1    |               |
      | Question A  | 1    | 1.a           |
      | Question B  | 1    | 1.b           |
      | Question C  | 2    |               |
      | Question D  | 2    |               |
    And examtest_testing "examtest_testing 1" contains the following sections:
      | heading   | firstslot | shuffle |
      | Section 1 | 1         | 0       |
      | Section 2 | 4         | 0       |

  Scenario: Showing customised and default question numbers on examtest_testing editing page.
    Given I am on the "examtest_testing 1" "examtest_testing > Edit" page logged in as "teacher1"
    And I should see "Section 1"
    And I should see "i" on examtest_testing page "1"
    And I should see "1.a" on examtest_testing page "1"
    And I should see "1.b" on examtest_testing page "1"
    And I should see "Section 2"
    And I should see "3" on examtest_testing page "2"
    And I should see "4" on examtest_testing page "2"

  Scenario: Showing customised and default question numbers on examtest_testing view page and question navigation.
    Given I am on the "examtest_testing 1" "examtest_testing > View" page logged in as "teacher1"
    When I press "Preview examtest_testing"
    Then I should see "Section 1" in the "examtest_testing navigation" "block"
    And I should see question "1.a" in section "Section 1" in the examtest_testing navigation
    And I should see question "1.b" in section "Section 1" in the examtest_testing navigation
    And I should see "Section 2" in the "examtest_testing navigation" "block"
    And I should see question "3" in section "Section 2" in the examtest_testing navigation
    And I should see question "4" in section "Section 2" in the examtest_testing navigation

    And I should see "Question 1.a"
    And I should see "Question 1.b"
    And I press "Next page"
    And I should see "Question 3"
    And I should see "Question 4"

  Scenario: Customised numbers are not used in shuffled sections, even if they exist in the database
    Given I am on the "examtest_testing 1" "examtest_testing > Edit" page logged in as "teacher1"
    And I set the field "Shuffle" to "1"
    When I am on the "examtest_testing 1" "examtest_testing > View" page
    And I press "Preview examtest_testing"
    Then I should see "Section 1" in the "examtest_testing navigation" "block"
    And I should see question "1" in section "Section 1" in the examtest_testing navigation
    And I should see question "2" in section "Section 1" in the examtest_testing navigation
    And I should see "Section 2" in the "examtest_testing navigation" "block"
    And I should see question "3" in section "Section 2" in the examtest_testing navigation
    And I should see question "4" in section "Section 2" in the examtest_testing navigation

    And I should see "Question 1"
    And I should see "Question 2"
    And I press "Next page"
    And I should see "Question 3"
    And I should see "Question 4"

  Scenario: Showing long customised question numbers on examtest_testing editing page and parcially hidden on question info and navigation.
    Given examtest_testing "examtest_testing 2" contains the following questions:
      | question    | page | displaynumber    |
      | Question A  | 1    | ABCDEFGHIJKLMNOP |
      | Question B  | 2    | abcdefghijklmnop |
    And examtest_testing "examtest_testing 2" contains the following sections:
      | heading   | firstslot | shuffle |
      | Section 1 | 1         | 0       |
      | Section 2 | 2         | 0       |
    When I am on the "examtest_testing 2" "examtest_testing > Edit" page logged in as "teacher1"
    And I should see "ABCDEFGHIJKLMNOP" on examtest_testing page "1"
    And I should see "abcdefghijklmnop" on examtest_testing page "2"

    And I am on the "examtest_testing 2" "examtest_testing > View" page logged in as "teacher1"
    And I press "Preview examtest_testing"
    # Only "Question ABCDEFGH" is visible in the question info box.
    And I should see "Question ABCDEFGHIJKLMNOP"
    # Only 'ABC' is visible on the navigation button/link.
    And I should see question "ABCDEFGHIJKLMNOP" in section "Section 1" in the examtest_testing navigation
    And I press "Next page"
    # Only "Question abcdefghij" is visible in the question info box.
    And I should see "Question abcdefghijklmnop"
    # Only 'abc' is visible on the navigation button/link.
    And I should see question "abcdefghijklmnop" in section "Section 2" in the examtest_testing navigation

  Scenario: Shuffling questions within a section with customised question numbers.
    When I am on the "examtest_testing 1" "examtest_testing > Edit" page logged in as "teacher1"
    Then I should see "Section 1"
    And I should see "i" on examtest_testing page "1"
    And I should see "1.a" on examtest_testing page "1"
    And I should see "1.b" on examtest_testing page "1"
    And I should see "Section 2"
    And I should see "3" on examtest_testing page "2"
    And I should see "4" on examtest_testing page "2"

    And I set the field "Shuffle" to "1"
    And I should see "Section 1"
    And I should see "i" on examtest_testing page "1"
    And I should see "1" on examtest_testing page "1"
    And I should see "2" on examtest_testing page "1"
    And I should see "Section 2"
    And I should see "3" on examtest_testing page "2"
    And I should see "4" on examtest_testing page "2"
    And I reload the page

    And I set the field "Shuffle" to "0"
    And I should see "Section 1"
    And I should see "i" on examtest_testing page "1"
    And I should see "1.a" on examtest_testing page "1"
    And I should see "1.b" on examtest_testing page "1"
