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

/**
 * Common functions for the examtest_testing statistics report.
 *
 * @package    examtest_testing_statistics
 * @copyright  2013 The Open University
 * @author     James Pratt me@jamiep.org
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use examtest_testing\examtest_testing_attempt;

defined('MOODLE_INTERNAL') || die;

/**
 * SQL to fetch relevant 'examtest_testing_attempts' records.
 *
 * @param int    $examtest_testingid        examtest_testing id to get attempts for
 * @param \core\dml\sql_join $groupstudentsjoins Contains joins, wheres, params, empty if not using groups
 * @param string $whichattempts which attempts to use, represented internally as one of the constants as used in
 *                                   $examtest_testing->grademethod ie.
 *                                   EXAMTEST_TESTING_GRADEAVERAGE, EXAMTEST_TESTING_GRADEHIGHEST, EXAMTEST_TESTING_ATTEMPTLAST or EXAMTEST_TESTING_ATTEMPTFIRST
 *                                   we calculate stats based on which attempts would affect the grade for each student.
 * @param bool   $includeungraded whether to fetch ungraded attempts too
 * @return array FROM and WHERE sql fragments and sql params
 */
function examtest_testing_statistics_attempts_sql($examtest_testingid, \core\dml\sql_join $groupstudentsjoins,
        $whichattempts = EXAMTEST_TESTING_GRADEAVERAGE, $includeungraded = false) {
    $fromqa = "{examtest_testing_attempts} examtest_testinga ";
    $whereqa = 'examtest_testinga.examtest_testing = :examtest_testingid AND examtest_testinga.preview = 0 AND examtest_testinga.state = :examtest_testingstatefinished';
    $qaparams = ['examtest_testingid' => (int)$examtest_testingid, 'examtest_testingstatefinished' => examtest_testing_attempt::FINISHED];

    if (!empty($groupstudentsjoins->joins)) {
        $fromqa .= "\nJOIN {user} u ON u.id = examtest_testinga.userid
            {$groupstudentsjoins->joins} ";
        $whereqa .= " AND {$groupstudentsjoins->wheres}";
        $qaparams += $groupstudentsjoins->params;
    }

    $whichattemptsql = examtest_testing_report_grade_method_sql($whichattempts);
    if ($whichattemptsql) {
        $whereqa .= ' AND ' . $whichattemptsql;
    }

    if (!$includeungraded) {
        $whereqa .= ' AND examtest_testinga.sumgrades IS NOT NULL';
    }

    return [$fromqa, $whereqa, $qaparams];
}

/**
 * Return a {@link qubaid_condition} from the values returned by {@link examtest_testing_statistics_attempts_sql}.
 *
 * @param int     $examtest_testingid
 * @param \core\dml\sql_join $groupstudentsjoins Contains joins, wheres, params
 * @param string $whichattempts which attempts to use, represented internally as one of the constants as used in
 *                                   $examtest_testing->grademethod ie.
 *                                   EXAMTEST_TESTING_GRADEAVERAGE, EXAMTEST_TESTING_GRADEHIGHEST, EXAMTEST_TESTING_ATTEMPTLAST or EXAMTEST_TESTING_ATTEMPTFIRST
 *                                   we calculate stats based on which attempts would affect the grade for each student.
 * @param bool    $includeungraded
 * @return        \qubaid_join
 */
function examtest_testing_statistics_qubaids_condition($examtest_testingid, \core\dml\sql_join $groupstudentsjoins,
        $whichattempts = EXAMTEST_TESTING_GRADEAVERAGE, $includeungraded = false) {
    list($fromqa, $whereqa, $qaparams) = examtest_testing_statistics_attempts_sql(
            $examtest_testingid, $groupstudentsjoins, $whichattempts, $includeungraded);
    return new qubaid_join($fromqa, 'examtest_testinga.uniqueid', $whereqa, $qaparams);
}
