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
 * Contains the class containing unit tests for the examtest_testing notify attempt manual grading completed cron task.
 *
 * @package   examtest_testing
 * @copyright 2021 The Open University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace examtest_testing;

use advanced_testcase;
use context_module;
use core\context;
use examtest_testing\task\examtest_testing_notify_attempt_manual_grading_completed;
use question_engine;
use question_usage_by_activity;
use stdClass;


/**
 * Class containing unit tests for the examtest_testing notify attempt manual grading completed cron task.
 *
 * @package examtest_testing
 * @copyright 2021 The Open University
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class examtest_testing_notify_attempt_manual_grading_completed_test extends advanced_testcase {
    /** @var stdClass $course Test course to contain examtest_testing. */
    protected stdClass $course;

    /** @var stdClass $examtest_testing A test examtest_testing. */
    protected stdClass $examtest_testing;

    /** @var context The examtest_testing context. */
    protected context $context;

    /** @var stdClass The course_module. */
    protected stdClass $cm;

    /** @var stdClass The student test. */
    protected stdClass $student;

    /** @var stdClass The student role. */
    protected stdClass $studentrole;

    /** @var examtest_testing_settings Object containing the examtest_testing settings. */
    protected examtest_testing_settings $examtest_testingobj;

    /** @var question_usage_by_activity The question usage for this examtest_testing attempt. */
    protected question_usage_by_activity $quba;

    /**
     * Standard test setup.
     *
     * Create a course with a examtest_testing and a student.
     * The examtest_testing has a truefalse question and an essay question.
     *
     * Also create some bits of a examtest_testing attempt to be used later.
     */
    public function setUp(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        // Setup test data.
        $this->course = $this->getDataGenerator()->create_course();

        // Create a user enrolled as a student.
        $this->student = self::getDataGenerator()->create_user();
        $this->studentrole = $DB->get_record('role', ['shortname' => 'student']);
        $this->getDataGenerator()->enrol_user($this->student->id, $this->course->id, $this->studentrole->id);

        // Make a examtest_testing.
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');
        $this->examtest_testing = $examtest_testinggenerator->create_instance(['course' => $this->course->id, 'questionsperpage' => 0,
            'grade' => 100.0, 'sumgrades' => 2]);
        $this->context = context_module::instance($this->examtest_testing->cmid);
        $this->cm = get_coursemodule_from_instance('examtest_testing', $this->examtest_testing->id);

        // Create a truefalse question and an essay question.
        /** @var \core_question_generator $questiongenerator */
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $questiongenerator->create_question_category();
        $truefalse = $questiongenerator->create_question('truefalse', null, ['category' => $cat->id]);
        $essay = $questiongenerator->create_question('essay', null, ['category' => $cat->id]);

        // Add them to the examtest_testing.
        examtest_testing_add_examtest_testing_question($truefalse->id, $this->examtest_testing);
        examtest_testing_add_examtest_testing_question($essay->id, $this->examtest_testing);

        $this->examtest_testingobj = examtest_testing_settings::create($this->examtest_testing->id);
        $this->quba = question_engine::make_questions_usage_by_activity('examtest_testing', $this->examtest_testingobj->get_context());
        $this->quba->set_preferred_behaviour($this->examtest_testingobj->get_examtest_testing()->preferredbehaviour);
    }

    /**
     * Test SQL querry get list attempt in condition.
     */
    public function test_get_list_of_attempts_within_conditions(): void {
        global $DB;

        $timenow = time();

        // Create an attempt to be completely graded (one hour ago).
        $attempt1 = examtest_testing_create_attempt($this->examtest_testingobj, 1, false, $timenow - HOURSECS, false, $this->student->id);
        examtest_testing_start_new_attempt($this->examtest_testingobj, $this->quba, $attempt1, 1, $timenow - HOURSECS);
        examtest_testing_attempt_save_started($this->examtest_testingobj, $this->quba, $attempt1);

        // Process some responses from the student (30 mins ago) and submit (20 mins ago).
        $attemptobj1 = examtest_testing_attempt::create($attempt1->id);
        $tosubmit = [2 => ['answer' => 'Student 1 answer', 'answerformat' => FORMAT_HTML]];
        $attemptobj1->process_submitted_actions($timenow - 30 * MINSECS, false, $tosubmit);
        $attemptobj1->process_finish($timenow - 20 * MINSECS, false);

        // Finish the attempt of student (now).
        $attemptobj1->get_question_usage()->manual_grade(2, 'Good!', 1, FORMAT_HTML);
        question_engine::save_questions_usage_by_activity($attemptobj1->get_question_usage());

        $update = new stdClass();
        $update->id = $attemptobj1->get_attemptid();
        $update->timemodified = $timenow;
        $update->sumgrades = $attemptobj1->get_question_usage()->get_total_mark();
        $update->gradednotificationsenttime = null; // Processfinish detects the notification is not required, so sets this.
        // Unset to allow testing of our logic.
        $DB->update_record('examtest_testing_attempts', $update);
        $attemptobj1->get_examtest_testingobj()->get_grade_calculator()->recompute_final_grade();

        // Not quite time to send yet.
        $task = new examtest_testing_notify_attempt_manual_grading_completed();
        $task->set_time_for_testing($timenow + 5 * HOURSECS - 1);
        $attempts = $task->get_list_of_attempts();
        $this->assertEquals(0, iterator_count($attempts));

        // After time to send.
        $task->set_time_for_testing($timenow + 5 * HOURSECS + 1);
        $attempts = $task->get_list_of_attempts();
        $this->assertEquals(1, iterator_count($attempts));
    }

    /**
     * Test SQL query does not return attempts if the grading is not complete yet.
     */
    public function test_get_list_of_attempts_without_manual_graded(): void {

        $timenow = time();

        // Create an attempt which won't be graded (1 hour ago).
        $attempt2 = examtest_testing_create_attempt($this->examtest_testingobj, 2, false, $timenow - HOURSECS, false, $this->student->id);
        examtest_testing_start_new_attempt($this->examtest_testingobj, $this->quba, $attempt2, 2, $timenow - HOURSECS);
        examtest_testing_attempt_save_started($this->examtest_testingobj, $this->quba, $attempt2);

        // Process some responses from the student (30 mins ago) and submit (now).
        $attemptobj2 = examtest_testing_attempt::create($attempt2->id);
        $tosubmit = [2 => ['answer' => 'Answer of student 2.', 'answerformat' => FORMAT_HTML]];
        $attemptobj2->process_submitted_actions($timenow - 30 * MINSECS, false, $tosubmit);
        $attemptobj2->process_finish($timenow, false);

        // After time to notify, except attempt not graded, so it won't appear.
        $task = new examtest_testing_notify_attempt_manual_grading_completed();
        $task->set_time_for_testing($timenow + 5 * HOURSECS + 1);
        $attempts = $task->get_list_of_attempts();

        $this->assertEquals(0, iterator_count($attempts));
    }

    /**
     * Test notify manual grading completed task which the user attempt has not capability.
     */
    public function test_notify_manual_grading_completed_task_without_capability(): void {
        global $DB;

        // Create an attempt for a user without the capability.
        $timenow = time();
        $attempt = examtest_testing_create_attempt($this->examtest_testingobj, 3, false, $timenow, false, $this->student->id);
        examtest_testing_start_new_attempt($this->examtest_testingobj, $this->quba, $attempt, 3, $timenow - HOURSECS);
        examtest_testing_attempt_save_started($this->examtest_testingobj, $this->quba, $attempt);

        // Process some responses and submit.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $tosubmit = [2 => ['answer' => 'Essay answer.', 'answerformat' => FORMAT_HTML]];
        $attemptobj->process_submitted_actions($timenow - 30 * MINSECS, false, $tosubmit);
        $attemptobj->process_finish($timenow - 20 * MINSECS, false);

        // Grade the attempt.
        $attemptobj->get_question_usage()->manual_grade(2, 'Good!', 1, FORMAT_HTML);
        question_engine::save_questions_usage_by_activity($attemptobj->get_question_usage());

        $update = new stdClass();
        $update->id = $attemptobj->get_attemptid();
        $update->timemodified = $timenow;
        $update->sumgrades = $attemptobj->get_question_usage()->get_total_mark();
        $update->gradednotificationsenttime = null; // Processfinish detects the notification is not required, so sets this.
        // Unset to allow testing of our logic.
        $DB->update_record('examtest_testing_attempts', $update);
        $attemptobj->get_examtest_testingobj()->get_grade_calculator()->recompute_final_grade();

        // Run the examtest_testing notify attempt manual graded task.
        $this->expectOutputRegex("~Not sending an email because user does not have examtest/testing:emailnotifyattemptgraded capability.~");
        $task = new examtest_testing_notify_attempt_manual_grading_completed();
        $task->set_time_for_testing($timenow + 5 * HOURSECS + 1);
        $task->execute();

        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $this->assertEquals($attemptobj->get_attempt()->timefinish, $attemptobj->get_attempt()->gradednotificationsenttime);
    }

    /**
     * Test notify manual grading completed task which the user attempt has capability.
     */
    public function test_notify_manual_grading_completed_task_with_capability(): void {
        global $DB;

        // Allow student to receive messages.
        assign_capability('examtest/testing:emailnotifyattemptgraded', CAP_ALLOW, $this->studentrole->id, $this->context, true);

        // Create an attempt with capability.
        $timenow = time();
        $attempt = examtest_testing_create_attempt($this->examtest_testingobj, 4, false, $timenow, false, $this->student->id);
        examtest_testing_start_new_attempt($this->examtest_testingobj, $this->quba, $attempt, 4, $timenow - HOURSECS);
        examtest_testing_attempt_save_started($this->examtest_testingobj, $this->quba, $attempt);

        // Process some responses from the student.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $tosubmit = [2 => ['answer' => 'Answer of student.', 'answerformat' => FORMAT_HTML]];
        $attemptobj->process_submitted_actions($timenow - 30 * MINSECS, false, $tosubmit);
        $attemptobj->process_finish($timenow - 20 * MINSECS, false);

        // Finish the attempt of student.
        $attemptobj->get_question_usage()->manual_grade(2, 'Good!', 1, FORMAT_HTML);
        question_engine::save_questions_usage_by_activity($attemptobj->get_question_usage());

        $update = new stdClass();
        $update->id = $attemptobj->get_attemptid();
        $update->timemodified = $timenow;
        $update->sumgrades = $attemptobj->get_question_usage()->get_total_mark();
        $DB->update_record('examtest_testing_attempts', $update);
        $attemptobj->get_examtest_testingobj()->get_grade_calculator()->recompute_final_grade();

        // Run the examtest_testing notify attempt manual graded task.
        $this->expectOutputRegex("~Sending email to user {$this->student->id}~");
        $task = new examtest_testing_notify_attempt_manual_grading_completed();
        $task->set_time_for_testing($timenow + 5 * HOURSECS + 1);
        $task->execute();

        $attemptobj = examtest_testing_attempt::create($attempt->id);

        $this->assertNotEquals(null, $attemptobj->get_attempt()->gradednotificationsenttime);
        $this->assertNotEquals($attemptobj->get_attempt()->timefinish, $attemptobj->get_attempt()->gradednotificationsenttime);
    }
}
