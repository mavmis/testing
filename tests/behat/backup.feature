@mod @examtest_testing
Feature: Backup and restore of examtest_testingzes
  In order to reuse my examtest_testingzes
  As a teacher
  I need to be able to back them up and restore them.

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following config values are set as admin:
      | enableasyncbackup | 0 |
    And I log in as "admin"

  @javascript
  Scenario: Duplicate a examtest_testing with two questions
    Given the following "activities" exist:
      | activity   | name   | intro              | course | idnumber |
      | examtest_testing       | examtest_testing 1 | For testing backup | C1     | examtest_testing1    |
    And the following "questions" exist:
      | questioncategory | qtype       | name | questiontext    |
      | Test questions   | truefalse   | TF1  | First question  |
      | Test questions   | truefalse   | TF2  | Second question |
    And examtest_testing "examtest_testing 1" contains the following questions:
      | question | page |
      | TF1      | 1    |
      | TF2      | 2    |
    When I am on "Course 1" course homepage with editing mode on
    And I duplicate "examtest_testing 1" activity editing the new copy with:
      | Name | examtest_testing 2 |
    And I am on the "examtest_testing 1" "examtest_testing > Edit" page
    Then I should see "TF1"
    And I should see "TF2"

  @javascript
  Scenario: Backup and restore a course containing a examtest_testing with user data.
    Given the following "activities" exist:
      | activity   | name   | intro              | course | idnumber |
      | examtest_testing       | examtest_testing 1 | For testing backup | C1     | examtest_testing1    |
    And the following "questions" exist:
      | questioncategory | qtype       | name | questiontext    |
      | Test questions   | truefalse   | TF1  | First question  |
      | Test questions   | truefalse   | TF2  | Second question |
    And examtest_testing "examtest_testing 1" contains the following questions:
      | question | page |
      | TF1      | 1    |
      | TF2      | 2    |
    And the following "users" exist:
      | username |
      | student  |
    And the following "course enrolments" exist:
      | user    | course | role    |
      | student | C1     | student |
    And user "student" has attempted "examtest_testing 1" with responses:
      | slot | response |
      | 1    | True     |
      | 2    | False    |
    When I backup "Course 1" course using this options:
      | Confirmation | Filename | test_backup.mbz |
    And I restore "test_backup.mbz" backup into a new course using this options:
      | Schema | Course name | Restored course |
    Then I should see "Restored course"
    And I click on "examtest_testing 1" "link" in the "region-main" "region"
    And I should see "Attempts: 1"

  @javascript @_file_upload
  Scenario: Restore a Moodle 2.8 examtest_testing backup
    When I am on the "Course 1" "restore" page
    And I press "Manage course backups"
    And I upload "mod/exam/test/testing/tests/fixtures/moodle_28_examtest_testing.mbz" file to "Files" filemanager
    And I press "Save changes"
    And I restore "moodle_28_examtest_testing.mbz" backup into "Course 1" course using this options:
    And I am on the "Restored Moodle 2.8 examtest_testing" "examtest_testing > Edit" page
    Then I should see "TF1"
    And I should see "TF2"
