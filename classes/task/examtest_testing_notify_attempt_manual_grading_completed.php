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

namespace examtest_testing\task;

defined('MOODLE_INTERNAL') || die();

use context_module;
use core_user;
use examtest_testing\examtest_testing_attempt;
use moodle_recordset;
use question_display_options;
use examtest_testing\question\display_options;

require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

/**
 * Cron examtest_testing Notify Attempts Graded Task.
 *
 * @package    examtest_testing
 * @copyright  2021 The Open University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 */
class examtest_testing_notify_attempt_manual_grading_completed extends \core\task\scheduled_task {
    /**
     * @var int|null For using in unit testing only. Override the time we consider as now.
     */
    protected $forcedtime = null;

    #[\Override]
    public function get_name(): string {
        return get_string('notifyattemptsgradedtask', 'examtest_testing');
    }

    /**
     * To let this class be unit tested, we wrap all accesses to the current time in this method.
     *
     * @return int The current time.
     */
    protected function get_time(): int {
        if (PHPUNIT_TEST && $this->forcedtime !== null) {
            return $this->forcedtime;
        }

        return time();
    }

    /**
     * For testing only, pretend the current time is different.
     *
     * @param int $time The time to set as the current time.
     */
    public function set_time_for_testing(int $time): void {
        if (!PHPUNIT_TEST) {
            throw new \coding_exception('set_time_for_testing should only be used in unit tests.');
        }
        $this->forcedtime = $time;
    }

    #[\Override]
    public function execute(): void {
        global $DB;

        mtrace('Looking for examtest_testing attempts which may need a graded notification sent...');

        $attempts = $this->get_list_of_attempts();
        $course = null;
        $examtest_testing = null;
        $cm = null;

        foreach ($attempts as $attempt) {
            mtrace('Checking attempt ' . $attempt->id . ' at examtest_testing ' . $attempt->examtest_testing . '.');

            if (!$examtest_testing || $attempt->examtest_testing != $examtest_testing->id) {
                $examtest_testing = $DB->get_record('examtest_testing', ['id' => $attempt->examtest_testing], '*', MUST_EXIST);
                $cm = get_coursemodule_from_instance('examtest_testing', $attempt->examtest_testing);
                $examtest_testingcontext = context_module::instance($cm->id);
            }

            if (!$course || $course->id != $examtest_testing->course) {
                $course = get_course($examtest_testing->course);
            }

            $examtest_testing = examtest_testing_update_effective_access($examtest_testing, $attempt->userid);
            $attemptobj = new examtest_testing_attempt($attempt, $examtest_testing, $cm, $course, false);
            $options = display_options::make_from_examtest_testing($examtest_testing, examtest_testing_attempt_state($examtest_testing, $attempt));

            if ($options->manualcomment == question_display_options::HIDDEN) {
                // User cannot currently see the feedback, so don't message them.
                // However, this may change in future, so leave them on the list.
                mtrace('Not sending an email because manualcomment review option is not set.');
                continue;
            }

            if (!has_capability('examtest/testing:emailnotifyattemptgraded', $examtest_testingcontext, $attempt->userid, false)) {
                // User not eligible to get a notification. Mark them done while doing nothing.
                mtrace('Not sending an email because user does not have examtest/testing:emailnotifyattemptgraded capability.');
                $DB->set_field('examtest_testing_attempts', 'gradednotificationsenttime', $attempt->timefinish, ['id' => $attempt->id]);
                continue;
            }

            // OK, send notification.
            mtrace('Sending email to user ' . $attempt->userid . '...');
            $ok = examtest_testing_send_notify_manual_graded_message($attemptobj, core_user::get_user($attempt->userid));
            if ($ok) {
                mtrace('Send email successfully!');
                $attempt->gradednotificationsenttime = $this->get_time();
                $DB->set_field('examtest_testing_attempts', 'gradednotificationsenttime', $attempt->gradednotificationsenttime,
                        ['id' => $attempt->id]);
                $attemptobj->fire_attempt_manual_grading_completed_event();
            }
        }

        $attempts->close();
    }

    /**
     * Get a number of records as an array of examtest_testing_attempts using a SQL statement.
     *
     * @return moodle_recordset Of examtest_testing_attempts that need to be processed.
     */
    public function get_list_of_attempts(): moodle_recordset {
        global $DB;

        $delaytime = $this->get_time() - get_config('examtest_testing', 'notifyattemptgradeddelay');

        $sql = "SELECT qa.*
                  FROM {examtest_testing_attempts} qa
                  JOIN {examtest_testing} examtest_testing ON examtest_testing.id = qa.examtest_testing
                 WHERE qa.state = 'finished'
                       AND qa.gradednotificationsenttime IS NULL
                       AND qa.sumgrades IS NOT NULL
                       AND qa.timemodified < :delaytime
              ORDER BY examtest_testing.course, qa.examtest_testing";

        return $DB->get_recordset_sql($sql, ['delaytime' => $delaytime]);
    }
}
