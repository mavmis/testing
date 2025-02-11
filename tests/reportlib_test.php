<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace examtest_testing;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/exam/test/testing/report/reportlib.php');

/**
 * This class contains the test cases for the functions in reportlib.php.
 *
 * @package   examtest_testing
 * @category  test
 * @copyright 2008 Jamie Pratt me@jamiep.org
 * @license   http://www.gnu.org/copyleft/gpl.html GNU Public License
 */
class reportlib_test extends \advanced_testcase {
    public function test_examtest_testing_report_index_by_keys(): void {
        $datum = [];
        $object = new \stdClass();
        $object->qid = 3;
        $object->aid = 101;
        $object->response = '';
        $object->grade = 3;
        $datum[] = $object;

        $indexed = examtest_testing_report_index_by_keys($datum, ['aid', 'qid']);

        $this->assertEquals($indexed[101][3]->qid, 3);
        $this->assertEquals($indexed[101][3]->aid, 101);
        $this->assertEquals($indexed[101][3]->response, '');
        $this->assertEquals($indexed[101][3]->grade, 3);

        $indexed = examtest_testing_report_index_by_keys($datum, ['aid', 'qid'], false);

        $this->assertEquals($indexed[101][3][0]->qid, 3);
        $this->assertEquals($indexed[101][3][0]->aid, 101);
        $this->assertEquals($indexed[101][3][0]->response, '');
        $this->assertEquals($indexed[101][3][0]->grade, 3);
    }

    public function test_examtest_testing_report_scale_summarks_as_percentage(): void {
        $examtest_testing = new \stdClass();
        $examtest_testing->sumgrades = 10;
        $examtest_testing->decimalpoints = 2;

        $this->assertEquals('12.34567%',
            examtest_testing_report_scale_summarks_as_percentage(1.234567, $examtest_testing, false));
        $this->assertEquals('12.35%',
            examtest_testing_report_scale_summarks_as_percentage(1.234567, $examtest_testing, true));
        $this->assertEquals('-',
            examtest_testing_report_scale_summarks_as_percentage('-', $examtest_testing, true));
    }

    public function test_examtest_testing_report_qm_filter_select_only_one_attempt_allowed(): void {
        $examtest_testing = new \stdClass();
        $examtest_testing->attempts = 1;
        $this->assertSame('', examtest_testing_report_qm_filter_select($examtest_testing));
    }

    public function test_examtest_testing_report_qm_filter_select_average(): void {
        $examtest_testing = new \stdClass();
        $examtest_testing->attempts = 10;
        $examtest_testing->grademethod = EXAMTEST_TESTING_GRADEAVERAGE;
        $this->assertSame('', examtest_testing_report_qm_filter_select($examtest_testing));
    }

    public function test_examtest_testing_report_qm_filter_select_first_last_best(): void {
        global $DB;
        $this->resetAfterTest();

        $fakeattempt = new \stdClass();
        $fakeattempt->userid = 123;
        $fakeattempt->examtest_testing = 456;
        $fakeattempt->layout = '1,2,0,3,4,0,5';
        $fakeattempt->state = examtest_testing_attempt::FINISHED;

        // We intentionally insert these in a funny order, to test the SQL better.
        // The test data is:
        // id | examtest_testingid | user | attempt | sumgrades | state
        // ---------------------------------------------------
        // 4  | 456    | 123  | 1       | 30        | finished
        // 2  | 456    | 123  | 2       | 50        | finished
        // 1  | 456    | 123  | 3       | 50        | finished
        // 3  | 456    | 123  | 4       | null      | inprogress
        // 5  | 456    | 1    | 1       | 100       | finished
        // layout is only given because it has a not-null constraint.
        // uniqueid values are meaningless, but that column has a unique constraint.

        $fakeattempt->attempt = 3;
        $fakeattempt->sumgrades = 50;
        $fakeattempt->uniqueid = 13;
        $DB->insert_record('examtest_testing_attempts', $fakeattempt);

        $fakeattempt->attempt = 2;
        $fakeattempt->sumgrades = 50;
        $fakeattempt->uniqueid = 26;
        $DB->insert_record('examtest_testing_attempts', $fakeattempt);

        $fakeattempt->attempt = 4;
        $fakeattempt->sumgrades = null;
        $fakeattempt->uniqueid = 39;
        $fakeattempt->state = examtest_testing_attempt::IN_PROGRESS;
        $DB->insert_record('examtest_testing_attempts', $fakeattempt);

        $fakeattempt->attempt = 1;
        $fakeattempt->sumgrades = 30;
        $fakeattempt->uniqueid = 52;
        $fakeattempt->state = examtest_testing_attempt::FINISHED;
        $DB->insert_record('examtest_testing_attempts', $fakeattempt);

        $fakeattempt->attempt = 1;
        $fakeattempt->userid = 1;
        $fakeattempt->sumgrades = 100;
        $fakeattempt->uniqueid = 65;
        $DB->insert_record('examtest_testing_attempts', $fakeattempt);

        $examtest_testing = new \stdClass();
        $examtest_testing->attempts = 10;

        $examtest_testing->grademethod = EXAMTEST_TESTING_ATTEMPTFIRST;
        $firstattempt = $DB->get_records_sql("
                SELECT * FROM {examtest_testing_attempts} examtest_testinga WHERE userid = ? AND examtest_testing = ? AND "
                        . examtest_testing_report_qm_filter_select($examtest_testing), [123, 456]);
        $this->assertEquals(1, count($firstattempt));
        $firstattempt = reset($firstattempt);
        $this->assertEquals(1, $firstattempt->attempt);

        $examtest_testing->grademethod = EXAMTEST_TESTING_ATTEMPTLAST;
        $lastattempt = $DB->get_records_sql("
                SELECT * FROM {examtest_testing_attempts} examtest_testinga WHERE userid = ? AND examtest_testing = ? AND "
                . examtest_testing_report_qm_filter_select($examtest_testing), [123, 456]);
        $this->assertEquals(1, count($lastattempt));
        $lastattempt = reset($lastattempt);
        $this->assertEquals(3, $lastattempt->attempt);

        $examtest_testing->attempts = 0;
        $examtest_testing->grademethod = EXAMTEST_TESTING_GRADEHIGHEST;
        $bestattempt = $DB->get_records_sql("
                SELECT * FROM {examtest_testing_attempts} qa_alias WHERE userid = ? AND examtest_testing = ? AND "
                . examtest_testing_report_qm_filter_select($examtest_testing, 'qa_alias'), [123, 456]);
        $this->assertEquals(1, count($bestattempt));
        $bestattempt = reset($bestattempt);
        $this->assertEquals(2, $bestattempt->attempt);
    }

    public function test_examtest_testing_results_never_below_zero(): void {
        global $DB;
        $this->resetAfterTest();

        $examtest_testingid = 7;
        $fakegrade = new \stdClass();
        $fakegrade->examtest_testing = $examtest_testingid;

        // Have 5 test grades.
        $fakegrade->userid = 10;
        $fakegrade->grade = 6.66667;
        $DB->insert_record('examtest_testing_grades', $fakegrade);

        $fakegrade->userid = 11;
        $fakegrade->grade = -2.86;
        $DB->insert_record('examtest_testing_grades', $fakegrade);

        $fakegrade->userid = 12;
        $fakegrade->grade = 10.0;
        $DB->insert_record('examtest_testing_grades', $fakegrade);

        $fakegrade->userid = 13;
        $fakegrade->grade = -5.0;
        $DB->insert_record('examtest_testing_grades', $fakegrade);

        $fakegrade->userid = 14;
        $fakegrade->grade = 33.33333;
        $DB->insert_record('examtest_testing_grades', $fakegrade);

        $data = examtest_testing_report_grade_bands(5, 20, $examtest_testingid);
        $this->assertGreaterThanOrEqual(0, min(array_keys($data)));
    }
}
