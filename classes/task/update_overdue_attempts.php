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
 * Update Overdue Attempts Task
 *
 * @package    examtest_testing
 * @copyright  2017 Michael Hughes
 * @author Michael Hughes
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace examtest_testing\task;

use examtest_testing\examtest_testing_attempt;
use moodle_exception;
use moodle_recordset;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

/**
 * Update Overdue Attempts Task
 *
 * @package    examtest_testing
 * @copyright  2017 Michael Hughes
 * @author Michael Hughes
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 */
class update_overdue_attempts extends \core\task\scheduled_task {

    public function get_name(): string {
        return get_string('updateoverdueattemptstask', 'examtest_testing');
    }

    /**
     * Close off any overdue attempts.
     */
    public function execute() {
        $timenow = time();
        $processto = $timenow - get_config('examtest_testing', 'graceperiodmin');

        mtrace('  Looking for examtest_testing overdue examtest_testing attempts...');

        list($count, $examtest_testingcount) = $this->update_all_overdue_attempts($timenow, $processto);

        mtrace('  Considered ' . $count . ' attempts in ' . $examtest_testingcount . ' examtest_testingzes.');
    }

    /**
     * Do the processing required.
     *
     * @param int $timenow the time to consider as 'now' during the processing.
     * @param int $processto only process attempt with timecheckstate longer ago than this.
     * @return array with two elements, the number of attempt considered, and how many different examtest_testingzes that was.
     */
    public function update_all_overdue_attempts(int $timenow, int $processto): array {
        global $DB;

        $attemptstoprocess = $this->get_list_of_overdue_attempts($processto);

        $course = null;
        $examtest_testing = null;
        $cm = null;

        $count = 0;
        $examtest_testingcount = 0;
        foreach ($attemptstoprocess as $attempt) {
            try {

                // If we have moved on to a different examtest_testing, fetch the new data.
                if (!$examtest_testing || $attempt->examtest_testing != $examtest_testing->id) {
                    $examtest_testing = $DB->get_record('examtest_testing', ['id' => $attempt->examtest_testing], '*', MUST_EXIST);
                    $cm = get_coursemodule_from_instance('examtest_testing', $attempt->examtest_testing);
                    $examtest_testingcount += 1;
                }

                // If we have moved on to a different course, fetch the new data.
                if (!$course || $course->id != $examtest_testing->course) {
                    $course = get_course($examtest_testing->course);
                }

                // Make a specialised version of the examtest_testing settings, with the relevant overrides.
                $examtest_testingforuser = clone($examtest_testing);
                $examtest_testingforuser->timeclose = $attempt->usertimeclose;
                $examtest_testingforuser->timelimit = $attempt->usertimelimit;

                // Trigger any transitions that are required.
                $attemptobj = new examtest_testing_attempt($attempt, $examtest_testingforuser, $cm, $course);
                $attemptobj->handle_if_time_expired($timenow, false);
                $count += 1;

            } catch (moodle_exception $e) {
                // If an error occurs while processing one attempt, don't let that kill cron.
                mtrace("Error while processing attempt $attempt->id at $attempt->examtest_testing examtest_testing:");
                mtrace($e->getMessage());
                mtrace($e->getTraceAsString());
                // Close down any currently open transactions, otherwise one error
                // will stop following DB changes from being committed.
                $DB->force_transaction_rollback();
            }
        }

        $attemptstoprocess->close();
        return [$count, $examtest_testingcount];
    }

    /**
     * Get a recordset of all the attempts that need to be processed now.
     *
     * (Only public to allow unit testing. Do not use!)
     *
     * @param int $processto timestamp to process up to.
     * @return moodle_recordset of examtest_testing_attempts that need to be processed because time has
     *     passed, sorted by courseid then examtest_testingid.
     */
    public function get_list_of_overdue_attempts(int $processto): moodle_recordset {
        global $DB;

        // SQL to compute timeclose and timelimit for each attempt.
        $examtest_testingausersql = examtest_testing_get_attempt_usertime_sql(
                "iexamtest_testinga.state IN ('inprogress', 'overdue') AND iexamtest_testinga.timecheckstate <= :iprocessto");

        // This query should have all the examtest_testing_attempts columns.
        return $DB->get_recordset_sql("
         SELECT examtest_testinga.*,
                examtest_testingauser.usertimeclose,
                examtest_testingauser.usertimelimit

           FROM {examtest_testing_attempts} examtest_testinga
           JOIN {examtest_testing} examtest_testing ON examtest_testing.id = examtest_testinga.examtest_testing
           JOIN ( $examtest_testingausersql ) examtest_testingauser ON examtest_testingauser.id = examtest_testinga.id

          WHERE examtest_testinga.state IN ('inprogress', 'overdue')
            AND examtest_testinga.timecheckstate <= :processto
       ORDER BY examtest_testing.course, examtest_testinga.examtest_testing",

                ['processto' => $processto, 'iprocessto' => $processto]);
    }
}
