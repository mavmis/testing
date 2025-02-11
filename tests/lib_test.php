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
 * Unit tests for (some of) mod/exam/test/testing/locallib.php.
 *
 * @package    examtest_testing
 * @category   test
 * @copyright  2008 The Open University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU Public License
 */
namespace examtest_testing;

use context_module;
use core_external\external_api;
use examtest_testing\examtest_testing_settings;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/exam/test/testing/lib.php');
require_once($CFG->dirroot . '/mod/exam/test/testing/tests/examtest_testing_question_helper_test_trait.php');

/**
 * @copyright  2008 The Open University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU Public License
 */
class lib_test extends \advanced_testcase {
    use \examtest_testing_question_helper_test_trait;

    public function test_examtest_testing_has_grades(): void {
        $examtest_testing = new \stdClass();
        $examtest_testing->grade = '100.0000';
        $examtest_testing->sumgrades = '100.0000';
        $this->assertTrue(examtest_testing_has_grades($examtest_testing));
        $examtest_testing->sumgrades = '0.0000';
        $this->assertFalse(examtest_testing_has_grades($examtest_testing));
        $examtest_testing->grade = '0.0000';
        $this->assertFalse(examtest_testing_has_grades($examtest_testing));
        $examtest_testing->sumgrades = '100.0000';
        $this->assertFalse(examtest_testing_has_grades($examtest_testing));
    }

    public function test_examtest_testing_format_grade(): void {
        $examtest_testing = new \stdClass();
        $examtest_testing->decimalpoints = 2;
        $this->assertEquals(examtest_testing_format_grade($examtest_testing, 0.12345678), format_float(0.12, 2));
        $this->assertEquals(examtest_testing_format_grade($examtest_testing, 0), format_float(0, 2));
        $this->assertEquals(examtest_testing_format_grade($examtest_testing, 1.000000000000), format_float(1, 2));
        $examtest_testing->decimalpoints = 0;
        $this->assertEquals(examtest_testing_format_grade($examtest_testing, 0.12345678), '0');
    }

    public function test_examtest_testing_get_grade_format(): void {
        $examtest_testing = new \stdClass();
        $examtest_testing->decimalpoints = 2;
        $this->assertEquals(examtest_testing_get_grade_format($examtest_testing), 2);
        $this->assertEquals($examtest_testing->questiondecimalpoints, -1);
        $examtest_testing->questiondecimalpoints = 2;
        $this->assertEquals(examtest_testing_get_grade_format($examtest_testing), 2);
        $examtest_testing->decimalpoints = 3;
        $examtest_testing->questiondecimalpoints = -1;
        $this->assertEquals(examtest_testing_get_grade_format($examtest_testing), 3);
        $examtest_testing->questiondecimalpoints = 4;
        $this->assertEquals(examtest_testing_get_grade_format($examtest_testing), 4);
    }

    public function test_examtest_testing_format_question_grade(): void {
        $examtest_testing = new \stdClass();
        $examtest_testing->decimalpoints = 2;
        $examtest_testing->questiondecimalpoints = 2;
        $this->assertEquals(examtest_testing_format_question_grade($examtest_testing, 0.12345678), format_float(0.12, 2));
        $this->assertEquals(examtest_testing_format_question_grade($examtest_testing, 0), format_float(0, 2));
        $this->assertEquals(examtest_testing_format_question_grade($examtest_testing, 1.000000000000), format_float(1, 2));
        $examtest_testing->decimalpoints = 3;
        $examtest_testing->questiondecimalpoints = -1;
        $this->assertEquals(examtest_testing_format_question_grade($examtest_testing, 0.12345678), format_float(0.123, 3));
        $this->assertEquals(examtest_testing_format_question_grade($examtest_testing, 0), format_float(0, 3));
        $this->assertEquals(examtest_testing_format_question_grade($examtest_testing, 1.000000000000), format_float(1, 3));
        $examtest_testing->questiondecimalpoints = 4;
        $this->assertEquals(examtest_testing_format_question_grade($examtest_testing, 0.12345678), format_float(0.1235, 4));
        $this->assertEquals(examtest_testing_format_question_grade($examtest_testing, 0), format_float(0, 4));
        $this->assertEquals(examtest_testing_format_question_grade($examtest_testing, 1.000000000000), format_float(1, 4));
    }

    /**
     * Test deleting a examtest_testing instance.
     */
    public function test_examtest_testing_delete_instance(): void {
        global $SITE, $DB;
        $this->resetAfterTest(true);
        $this->setAdminUser();

        // Setup a examtest_testing with 1 standard and 1 random question.
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');
        $examtest_testing = $examtest_testinggenerator->create_instance(['course' => $SITE->id, 'questionsperpage' => 3, 'grade' => 100.0]);
        $context = context_module::instance($examtest_testing->cmid);

        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $questiongenerator->create_question_category();
        $standardq = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);

        examtest_testing_add_examtest_testing_question($standardq->id, $examtest_testing);
        $this->add_random_questions($examtest_testing->id, 0, $cat->id, 1);

        // Get the random question.
        $randomq = $DB->get_record('question', ['qtype' => 'random']);

        examtest_testing_delete_instance($examtest_testing->id);

        // Check that the random question was deleted.
        if ($randomq) {
            $this->assertEquals(0, $DB->count_records('question', ['id' => $randomq->id]));
        }
        // Check that the standard question was not deleted.
        $this->assertEquals(1, $DB->count_records('question', ['id' => $standardq->id]));

        // Check that all the slots were removed.
        $this->assertEquals(0, $DB->count_records('examtest_testing_slots', ['examtest_testingid' => $examtest_testing->id]));

        // Check that the examtest_testing was removed.
        $this->assertEquals(0, $DB->count_records('examtest_testing', ['id' => $examtest_testing->id]));

        // Check that any question references linked to this examtest_testing are gone.
        $this->assertEquals(0, $DB->count_records('question_references', ['usingcontextid' => $context->id]));
        $this->assertEquals(0, $DB->count_records('question_set_references', ['usingcontextid' => $context->id]));
    }

    public function test_examtest_testing_get_user_attempts(): void {
        global $DB;
        $this->resetAfterTest();

        $dg = $this->getDataGenerator();
        $examtest_testinggen = $dg->get_plugin_generator('examtest_testing');
        $course = $dg->create_course();
        $u1 = $dg->create_user();
        $u2 = $dg->create_user();
        $u3 = $dg->create_user();
        $u4 = $dg->create_user();
        $role = $DB->get_record('role', ['shortname' => 'student']);

        $dg->enrol_user($u1->id, $course->id, $role->id);
        $dg->enrol_user($u2->id, $course->id, $role->id);
        $dg->enrol_user($u3->id, $course->id, $role->id);
        $dg->enrol_user($u4->id, $course->id, $role->id);

        $examtest_testing1 = $examtest_testinggen->create_instance(['course' => $course->id, 'sumgrades' => 2]);
        $examtest_testing2 = $examtest_testinggen->create_instance(['course' => $course->id, 'sumgrades' => 2]);

        // Questions.
        $questgen = $dg->get_plugin_generator('core_question');
        $examtest_testingcat = $questgen->create_question_category();
        $question = $questgen->create_question('numerical', null, ['category' => $examtest_testingcat->id]);
        examtest_testing_add_examtest_testing_question($question->id, $examtest_testing1);
        examtest_testing_add_examtest_testing_question($question->id, $examtest_testing2);

        $examtest_testingobj1a = examtest_testing_settings::create($examtest_testing1->id, $u1->id);
        $examtest_testingobj1b = examtest_testing_settings::create($examtest_testing1->id, $u2->id);
        $examtest_testingobj1c = examtest_testing_settings::create($examtest_testing1->id, $u3->id);
        $examtest_testingobj1d = examtest_testing_settings::create($examtest_testing1->id, $u4->id);
        $examtest_testingobj2a = examtest_testing_settings::create($examtest_testing2->id, $u1->id);

        // Set attempts.
        $quba1a = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj1a->get_context());
        $quba1a->set_preferred_behaviour($examtest_testingobj1a->get_examtest_testing()->preferredbehaviour);
        $quba1b = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj1b->get_context());
        $quba1b->set_preferred_behaviour($examtest_testingobj1b->get_examtest_testing()->preferredbehaviour);
        $quba1c = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj1c->get_context());
        $quba1c->set_preferred_behaviour($examtest_testingobj1c->get_examtest_testing()->preferredbehaviour);
        $quba1d = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj1d->get_context());
        $quba1d->set_preferred_behaviour($examtest_testingobj1d->get_examtest_testing()->preferredbehaviour);
        $quba2a = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj2a->get_context());
        $quba2a->set_preferred_behaviour($examtest_testingobj2a->get_examtest_testing()->preferredbehaviour);

        $timenow = time();

        // User 1 passes examtest_testing 1.
        $attempt = examtest_testing_create_attempt($examtest_testingobj1a, 1, false, $timenow, false, $u1->id);
        examtest_testing_start_new_attempt($examtest_testingobj1a, $quba1a, $attempt, 1, $timenow);
        examtest_testing_attempt_save_started($examtest_testingobj1a, $quba1a, $attempt);
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $attemptobj->process_submitted_actions($timenow, false, [1 => ['answer' => '3.14']]);
        $attemptobj->process_finish($timenow, false);

        // User 2 goes overdue in examtest_testing 1.
        $attempt = examtest_testing_create_attempt($examtest_testingobj1b, 1, false, $timenow, false, $u2->id);
        examtest_testing_start_new_attempt($examtest_testingobj1b, $quba1b, $attempt, 1, $timenow);
        examtest_testing_attempt_save_started($examtest_testingobj1b, $quba1b, $attempt);
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $attemptobj->process_going_overdue($timenow, true);

        // User 3 does not finish examtest_testing 1.
        $attempt = examtest_testing_create_attempt($examtest_testingobj1c, 1, false, $timenow, false, $u3->id);
        examtest_testing_start_new_attempt($examtest_testingobj1c, $quba1c, $attempt, 1, $timenow);
        examtest_testing_attempt_save_started($examtest_testingobj1c, $quba1c, $attempt);

        // User 4 abandons the examtest_testing 1.
        $attempt = examtest_testing_create_attempt($examtest_testingobj1d, 1, false, $timenow, false, $u4->id);
        examtest_testing_start_new_attempt($examtest_testingobj1d, $quba1d, $attempt, 1, $timenow);
        examtest_testing_attempt_save_started($examtest_testingobj1d, $quba1d, $attempt);
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $attemptobj->process_abandon($timenow, true);

        // User 1 attempts the examtest_testing three times (abandon, finish, in progress).
        $quba2a = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj2a->get_context());
        $quba2a->set_preferred_behaviour($examtest_testingobj2a->get_examtest_testing()->preferredbehaviour);

        $attempt = examtest_testing_create_attempt($examtest_testingobj2a, 1, false, $timenow, false, $u1->id);
        examtest_testing_start_new_attempt($examtest_testingobj2a, $quba2a, $attempt, 1, $timenow);
        examtest_testing_attempt_save_started($examtest_testingobj2a, $quba2a, $attempt);
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $attemptobj->process_abandon($timenow, true);

        $quba2a = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj2a->get_context());
        $quba2a->set_preferred_behaviour($examtest_testingobj2a->get_examtest_testing()->preferredbehaviour);

        $attempt = examtest_testing_create_attempt($examtest_testingobj2a, 2, false, $timenow, false, $u1->id);
        examtest_testing_start_new_attempt($examtest_testingobj2a, $quba2a, $attempt, 2, $timenow);
        examtest_testing_attempt_save_started($examtest_testingobj2a, $quba2a, $attempt);
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $attemptobj->process_finish($timenow, false);

        $quba2a = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj2a->get_context());
        $quba2a->set_preferred_behaviour($examtest_testingobj2a->get_examtest_testing()->preferredbehaviour);

        $attempt = examtest_testing_create_attempt($examtest_testingobj2a, 3, false, $timenow, false, $u1->id);
        examtest_testing_start_new_attempt($examtest_testingobj2a, $quba2a, $attempt, 3, $timenow);
        examtest_testing_attempt_save_started($examtest_testingobj2a, $quba2a, $attempt);

        // Check for user 1.
        $attempts = examtest_testing_get_user_attempts($examtest_testing1->id, $u1->id, 'all');
        $this->assertCount(1, $attempts);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::FINISHED, $attempt->state);
        $this->assertEquals($u1->id, $attempt->userid);
        $this->assertEquals($examtest_testing1->id, $attempt->examtest_testing);

        $attempts = examtest_testing_get_user_attempts($examtest_testing1->id, $u1->id, 'finished');
        $this->assertCount(1, $attempts);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::FINISHED, $attempt->state);
        $this->assertEquals($u1->id, $attempt->userid);
        $this->assertEquals($examtest_testing1->id, $attempt->examtest_testing);

        $attempts = examtest_testing_get_user_attempts($examtest_testing1->id, $u1->id, 'unfinished');
        $this->assertCount(0, $attempts);

        // Check for user 2.
        $attempts = examtest_testing_get_user_attempts($examtest_testing1->id, $u2->id, 'all');
        $this->assertCount(1, $attempts);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::OVERDUE, $attempt->state);
        $this->assertEquals($u2->id, $attempt->userid);
        $this->assertEquals($examtest_testing1->id, $attempt->examtest_testing);

        $attempts = examtest_testing_get_user_attempts($examtest_testing1->id, $u2->id, 'finished');
        $this->assertCount(0, $attempts);

        $attempts = examtest_testing_get_user_attempts($examtest_testing1->id, $u2->id, 'unfinished');
        $this->assertCount(1, $attempts);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::OVERDUE, $attempt->state);
        $this->assertEquals($u2->id, $attempt->userid);
        $this->assertEquals($examtest_testing1->id, $attempt->examtest_testing);

        // Check for user 3.
        $attempts = examtest_testing_get_user_attempts($examtest_testing1->id, $u3->id, 'all');
        $this->assertCount(1, $attempts);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::IN_PROGRESS, $attempt->state);
        $this->assertEquals($u3->id, $attempt->userid);
        $this->assertEquals($examtest_testing1->id, $attempt->examtest_testing);

        $attempts = examtest_testing_get_user_attempts($examtest_testing1->id, $u3->id, 'finished');
        $this->assertCount(0, $attempts);

        $attempts = examtest_testing_get_user_attempts($examtest_testing1->id, $u3->id, 'unfinished');
        $this->assertCount(1, $attempts);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::IN_PROGRESS, $attempt->state);
        $this->assertEquals($u3->id, $attempt->userid);
        $this->assertEquals($examtest_testing1->id, $attempt->examtest_testing);

        // Check for user 4.
        $attempts = examtest_testing_get_user_attempts($examtest_testing1->id, $u4->id, 'all');
        $this->assertCount(1, $attempts);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::ABANDONED, $attempt->state);
        $this->assertEquals($u4->id, $attempt->userid);
        $this->assertEquals($examtest_testing1->id, $attempt->examtest_testing);

        $attempts = examtest_testing_get_user_attempts($examtest_testing1->id, $u4->id, 'finished');
        $this->assertCount(1, $attempts);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::ABANDONED, $attempt->state);
        $this->assertEquals($u4->id, $attempt->userid);
        $this->assertEquals($examtest_testing1->id, $attempt->examtest_testing);

        $attempts = examtest_testing_get_user_attempts($examtest_testing1->id, $u4->id, 'unfinished');
        $this->assertCount(0, $attempts);

        // Multiple attempts for user 1 in examtest_testing 2.
        $attempts = examtest_testing_get_user_attempts($examtest_testing2->id, $u1->id, 'all');
        $this->assertCount(3, $attempts);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::ABANDONED, $attempt->state);
        $this->assertEquals($u1->id, $attempt->userid);
        $this->assertEquals($examtest_testing2->id, $attempt->examtest_testing);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::FINISHED, $attempt->state);
        $this->assertEquals($u1->id, $attempt->userid);
        $this->assertEquals($examtest_testing2->id, $attempt->examtest_testing);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::IN_PROGRESS, $attempt->state);
        $this->assertEquals($u1->id, $attempt->userid);
        $this->assertEquals($examtest_testing2->id, $attempt->examtest_testing);

        $attempts = examtest_testing_get_user_attempts($examtest_testing2->id, $u1->id, 'finished');
        $this->assertCount(2, $attempts);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::ABANDONED, $attempt->state);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::FINISHED, $attempt->state);

        $attempts = examtest_testing_get_user_attempts($examtest_testing2->id, $u1->id, 'unfinished');
        $this->assertCount(1, $attempts);
        $attempt = array_shift($attempts);

        // Multiple examtest_testing attempts fetched at once.
        $attempts = examtest_testing_get_user_attempts([$examtest_testing1->id, $examtest_testing2->id], $u1->id, 'all');
        $this->assertCount(4, $attempts);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::FINISHED, $attempt->state);
        $this->assertEquals($u1->id, $attempt->userid);
        $this->assertEquals($examtest_testing1->id, $attempt->examtest_testing);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::ABANDONED, $attempt->state);
        $this->assertEquals($u1->id, $attempt->userid);
        $this->assertEquals($examtest_testing2->id, $attempt->examtest_testing);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::FINISHED, $attempt->state);
        $this->assertEquals($u1->id, $attempt->userid);
        $this->assertEquals($examtest_testing2->id, $attempt->examtest_testing);
        $attempt = array_shift($attempts);
        $this->assertEquals(examtest_testing_attempt::IN_PROGRESS, $attempt->state);
        $this->assertEquals($u1->id, $attempt->userid);
        $this->assertEquals($examtest_testing2->id, $attempt->examtest_testing);
    }

    /**
     * Test for examtest_testing_get_group_override_priorities().
     */
    public function test_examtest_testing_get_group_override_priorities(): void {
        global $DB;
        $this->resetAfterTest();

        $dg = $this->getDataGenerator();
        $examtest_testinggen = $dg->get_plugin_generator('examtest_testing');
        $course = $dg->create_course();

        $examtest_testing = $examtest_testinggen->create_instance(['course' => $course->id, 'sumgrades' => 2]);

        $this->assertNull(examtest_testing_get_group_override_priorities($examtest_testing->id));

        $group1 = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $group2 = $this->getDataGenerator()->create_group(['courseid' => $course->id]);

        $now = 100;
        $override1 = (object)[
            'examtest_testing' => $examtest_testing->id,
            'groupid' => $group1->id,
            'timeopen' => $now,
            'timeclose' => $now + 20
        ];
        $DB->insert_record('examtest_testing_overrides', $override1);

        $override2 = (object)[
            'examtest_testing' => $examtest_testing->id,
            'groupid' => $group2->id,
            'timeopen' => $now - 10,
            'timeclose' => $now + 10
        ];
        $DB->insert_record('examtest_testing_overrides', $override2);

        $priorities = examtest_testing_get_group_override_priorities($examtest_testing->id);
        $this->assertNotEmpty($priorities);

        $openpriorities = $priorities['open'];
        // Override 2's time open has higher priority since it is sooner than override 1's.
        $this->assertEquals(2, $openpriorities[$override1->timeopen]);
        $this->assertEquals(1, $openpriorities[$override2->timeopen]);

        $closepriorities = $priorities['close'];
        // Override 1's time close has higher priority since it is later than override 2's.
        $this->assertEquals(1, $closepriorities[$override1->timeclose]);
        $this->assertEquals(2, $closepriorities[$override2->timeclose]);
    }

    public function test_examtest_testing_core_calendar_provide_event_action_open(): void {
        $this->resetAfterTest();

        $this->setAdminUser();

        // Create a course.
        $course = $this->getDataGenerator()->create_course();
        // Create a student and enrol into the course.
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        // Create a examtest_testing.
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id,
            'timeopen' => time() - DAYSECS, 'timeclose' => time() + DAYSECS]);

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $examtest_testing->id, EXAMTEST_TESTING_EVENT_TYPE_OPEN);
        // Now, log in as student.
        $this->setUser($student);
        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Decorate action event.
        $actionevent = examtest_testing_core_calendar_provide_event_action($event, $factory);

        // Confirm the event was decorated.
        $this->assertInstanceOf('\core_calendar\local\event\value_objects\action', $actionevent);
        $this->assertEquals(get_string('attemptexamtest_testingnow', 'examtest_testing'), $actionevent->get_name());
        $this->assertInstanceOf('moodle_url', $actionevent->get_url());
        $this->assertEquals(1, $actionevent->get_item_count());
        $this->assertTrue($actionevent->is_actionable());
    }

    public function test_examtest_testing_core_calendar_provide_event_action_open_for_user(): void {
        $this->resetAfterTest();

        $this->setAdminUser();

        // Create a course.
        $course = $this->getDataGenerator()->create_course();
        // Create a student and enrol into the course.
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        // Create a examtest_testing.
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id,
            'timeopen' => time() - DAYSECS, 'timeclose' => time() + DAYSECS]);

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $examtest_testing->id, EXAMTEST_TESTING_EVENT_TYPE_OPEN);

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Decorate action event for the student.
        $actionevent = examtest_testing_core_calendar_provide_event_action($event, $factory, $student->id);

        // Confirm the event was decorated.
        $this->assertInstanceOf('\core_calendar\local\event\value_objects\action', $actionevent);
        $this->assertEquals(get_string('attemptexamtest_testingnow', 'examtest_testing'), $actionevent->get_name());
        $this->assertInstanceOf('moodle_url', $actionevent->get_url());
        $this->assertEquals(1, $actionevent->get_item_count());
        $this->assertTrue($actionevent->is_actionable());
    }

    public function test_examtest_testing_core_calendar_provide_event_action_closed(): void {
        $this->resetAfterTest();

        $this->setAdminUser();

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create a examtest_testing.
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id,
            'timeclose' => time() - DAYSECS]);

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $examtest_testing->id, EXAMTEST_TESTING_EVENT_TYPE_CLOSE);

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Confirm the result was null.
        $this->assertNull(examtest_testing_core_calendar_provide_event_action($event, $factory));
    }

    public function test_examtest_testing_core_calendar_provide_event_action_closed_for_user(): void {
        $this->resetAfterTest();

        $this->setAdminUser();

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create a student.
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        // Create a examtest_testing.
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id,
            'timeclose' => time() - DAYSECS]);

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $examtest_testing->id, EXAMTEST_TESTING_EVENT_TYPE_CLOSE);

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Confirm the result was null.
        $this->assertNull(examtest_testing_core_calendar_provide_event_action($event, $factory, $student->id));
    }

    public function test_examtest_testing_core_calendar_provide_event_action_open_in_future(): void {
        $this->resetAfterTest();

        $this->setAdminUser();

        // Create a course.
        $course = $this->getDataGenerator()->create_course();
        // Create a student and enrol into the course.
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        // Create a examtest_testing.
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id,
            'timeopen' => time() + DAYSECS]);

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $examtest_testing->id, EXAMTEST_TESTING_EVENT_TYPE_CLOSE);
        // Now, log in as student.
        $this->setUser($student);
        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Decorate action event.
        $actionevent = examtest_testing_core_calendar_provide_event_action($event, $factory);

        // Confirm the event was decorated.
        $this->assertInstanceOf('\core_calendar\local\event\value_objects\action', $actionevent);
        $this->assertEquals(get_string('attemptexamtest_testingnow', 'examtest_testing'), $actionevent->get_name());
        $this->assertInstanceOf('moodle_url', $actionevent->get_url());
        $this->assertEquals(1, $actionevent->get_item_count());
        $this->assertFalse($actionevent->is_actionable());
    }

    public function test_examtest_testing_core_calendar_provide_event_action_open_in_future_for_user(): void {
        $this->resetAfterTest();

        $this->setAdminUser();

        // Create a course.
        $course = $this->getDataGenerator()->create_course();
        // Create a student and enrol into the course.
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        // Create a examtest_testing.
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id,
            'timeopen' => time() + DAYSECS]);

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $examtest_testing->id, EXAMTEST_TESTING_EVENT_TYPE_CLOSE);

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Decorate action event for the student.
        $actionevent = examtest_testing_core_calendar_provide_event_action($event, $factory, $student->id);

        // Confirm the event was decorated.
        $this->assertInstanceOf('\core_calendar\local\event\value_objects\action', $actionevent);
        $this->assertEquals(get_string('attemptexamtest_testingnow', 'examtest_testing'), $actionevent->get_name());
        $this->assertInstanceOf('moodle_url', $actionevent->get_url());
        $this->assertEquals(1, $actionevent->get_item_count());
        $this->assertFalse($actionevent->is_actionable());
    }

    public function test_examtest_testing_core_calendar_provide_event_action_no_capability(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create a student.
        $student = $this->getDataGenerator()->create_user();
        $studentrole = $DB->get_record('role', ['shortname' => 'student']);

        // Enrol student.
        $this->assertTrue($this->getDataGenerator()->enrol_user($student->id, $course->id, $studentrole->id));

        // Create a examtest_testing.
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);

        // Remove the permission to attempt or review the examtest_testing for the student role.
        $coursecontext = \context_course::instance($course->id);
        assign_capability('examtest/testing:reviewmyattempts', CAP_PROHIBIT, $studentrole->id, $coursecontext);
        assign_capability('examtest/testing:attempt', CAP_PROHIBIT, $studentrole->id, $coursecontext);

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $examtest_testing->id, EXAMTEST_TESTING_EVENT_TYPE_OPEN);

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Set current user to the student.
        $this->setUser($student);

        // Confirm null is returned.
        $this->assertNull(examtest_testing_core_calendar_provide_event_action($event, $factory));
    }

    public function test_examtest_testing_core_calendar_provide_event_action_no_capability_for_user(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create a student.
        $student = $this->getDataGenerator()->create_user();
        $studentrole = $DB->get_record('role', ['shortname' => 'student']);

        // Enrol student.
        $this->assertTrue($this->getDataGenerator()->enrol_user($student->id, $course->id, $studentrole->id));

        // Create a examtest_testing.
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);

        // Remove the permission to attempt or review the examtest_testing for the student role.
        $coursecontext = \context_course::instance($course->id);
        assign_capability('examtest/testing:reviewmyattempts', CAP_PROHIBIT, $studentrole->id, $coursecontext);
        assign_capability('examtest/testing:attempt', CAP_PROHIBIT, $studentrole->id, $coursecontext);

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $examtest_testing->id, EXAMTEST_TESTING_EVENT_TYPE_OPEN);

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Confirm null is returned.
        $this->assertNull(examtest_testing_core_calendar_provide_event_action($event, $factory, $student->id));
    }

    public function test_examtest_testing_core_calendar_provide_event_action_already_finished(): void {
        global $DB;

        $this->resetAfterTest();

        $this->setAdminUser();

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create a student.
        $student = $this->getDataGenerator()->create_user();
        $studentrole = $DB->get_record('role', ['shortname' => 'student']);

        // Enrol student.
        $this->assertTrue($this->getDataGenerator()->enrol_user($student->id, $course->id, $studentrole->id));

        // Create a examtest_testing.
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id,
            'sumgrades' => 1]);

        // Add a question to the examtest_testing.
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $questiongenerator->create_question_category();
        $question = $questiongenerator->create_question('numerical', null, ['category' => $cat->id]);
        examtest_testing_add_examtest_testing_question($question->id, $examtest_testing);

        // Get the examtest_testing object.
        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id, $student->id);

        // Create an attempt for the student in the examtest_testing.
        $timenow = time();
        $attempt = examtest_testing_create_attempt($examtest_testingobj, 1, false, $timenow, false, $student->id);
        $quba = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
        $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);
        examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, 1, $timenow);
        examtest_testing_attempt_save_started($examtest_testingobj, $quba, $attempt);

        // Finish the attempt.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $attemptobj->process_finish($timenow, false);

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $examtest_testing->id, EXAMTEST_TESTING_EVENT_TYPE_OPEN);

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Set current user to the student.
        $this->setUser($student);

        // Confirm null is returned.
        $this->assertNull(examtest_testing_core_calendar_provide_event_action($event, $factory));
    }

    public function test_examtest_testing_core_calendar_provide_event_action_already_finished_for_user(): void {
        global $DB;

        $this->resetAfterTest();

        $this->setAdminUser();

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create a student.
        $student = $this->getDataGenerator()->create_user();
        $studentrole = $DB->get_record('role', ['shortname' => 'student']);

        // Enrol student.
        $this->assertTrue($this->getDataGenerator()->enrol_user($student->id, $course->id, $studentrole->id));

        // Create a examtest_testing.
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id,
            'sumgrades' => 1]);

        // Add a question to the examtest_testing.
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $questiongenerator->create_question_category();
        $question = $questiongenerator->create_question('numerical', null, ['category' => $cat->id]);
        examtest_testing_add_examtest_testing_question($question->id, $examtest_testing);

        // Get the examtest_testing object.
        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id, $student->id);

        // Create an attempt for the student in the examtest_testing.
        $timenow = time();
        $attempt = examtest_testing_create_attempt($examtest_testingobj, 1, false, $timenow, false, $student->id);
        $quba = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
        $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);
        examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, 1, $timenow);
        examtest_testing_attempt_save_started($examtest_testingobj, $quba, $attempt);

        // Finish the attempt.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $attemptobj->process_finish($timenow, false);

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $examtest_testing->id, EXAMTEST_TESTING_EVENT_TYPE_OPEN);

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Confirm null is returned.
        $this->assertNull(examtest_testing_core_calendar_provide_event_action($event, $factory, $student->id));
    }

    public function test_examtest_testing_core_calendar_provide_event_action_already_completed(): void {
        $this->resetAfterTest();
        set_config('enablecompletion', 1);
        $this->setAdminUser();

        // Create the activity.
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id],
            ['completion' => 2, 'completionview' => 1, 'completionexpected' => time() + DAYSECS]);

        // Get some additional data.
        $cm = get_coursemodule_from_instance('examtest_testing', $examtest_testing->id);

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $examtest_testing->id,
            \core_completion\api::COMPLETION_EVENT_TYPE_DATE_COMPLETION_EXPECTED);

        // Mark the activity as completed.
        $completion = new \completion_info($course);
        $completion->set_module_viewed($cm);

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Decorate action event.
        $actionevent = examtest_testing_core_calendar_provide_event_action($event, $factory);

        // Ensure result was null.
        $this->assertNull($actionevent);
    }

    public function test_examtest_testing_core_calendar_provide_event_action_already_completed_for_user(): void {
        $this->resetAfterTest();
        set_config('enablecompletion', 1);
        $this->setAdminUser();

        // Create the activity.
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id],
            ['completion' => 2, 'completionview' => 1, 'completionexpected' => time() + DAYSECS]);

        // Enrol a student in the course.
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        // Get some additional data.
        $cm = get_coursemodule_from_instance('examtest_testing', $examtest_testing->id);

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $examtest_testing->id,
            \core_completion\api::COMPLETION_EVENT_TYPE_DATE_COMPLETION_EXPECTED);

        // Mark the activity as completed for the student.
        $completion = new \completion_info($course);
        $completion->set_module_viewed($cm, $student->id);

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Decorate action event for the student.
        $actionevent = examtest_testing_core_calendar_provide_event_action($event, $factory, $student->id);

        // Ensure result was null.
        $this->assertNull($actionevent);
    }

    /**
     * Creates an action event.
     *
     * @param int $courseid
     * @param int $instanceid The examtest_testing id.
     * @param string $eventtype The event type. eg. EXAMTEST_TESTING_EVENT_TYPE_OPEN.
     * @return bool|calendar_event
     */
    private function create_action_event($courseid, $instanceid, $eventtype) {
        $event = new \stdClass();
        $event->name = 'Calendar event';
        $event->modulename  = 'examtest_testing';
        $event->courseid = $courseid;
        $event->instance = $instanceid;
        $event->type = CALENDAR_EVENT_TYPE_ACTION;
        $event->eventtype = $eventtype;
        $event->timestart = time();

        return \calendar_event::create($event);
    }

    /**
     * Test the callback responsible for returning the completion rule descriptions.
     * This function should work given either an instance of the module (cm_info), such as when checking the active rules,
     * or if passed a stdClass of similar structure, such as when checking the the default completion settings for a mod type.
     */
    public function test_examtest_testing_completion_get_active_rule_descriptions(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        // Two activities, both with automatic completion. One has the 'completionsubmit' rule, one doesn't.
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 2]);
        $examtest_testing1 = $this->getDataGenerator()->create_module('examtest_testing', [
            'course' => $course->id,
            'completion' => 2,
            'completionusegrade' => 1,
            'completionpassgrade' => 1,
            'completionattemptsexhausted' => 1,
        ]);
        $examtest_testing2 = $this->getDataGenerator()->create_module('examtest_testing', [
            'course' => $course->id,
            'completion' => 2,
            'completionusegrade' => 0
        ]);
        $cm1 = \cm_info::create(get_coursemodule_from_instance('examtest_testing', $examtest_testing1->id));
        $cm2 = \cm_info::create(get_coursemodule_from_instance('examtest_testing', $examtest_testing2->id));

        // Data for the stdClass input type.
        // This type of input would occur when checking the default completion rules for an activity type, where we don't have
        // any access to cm_info, rather the input is a stdClass containing completion and customdata attributes, just like cm_info.
        $moddefaults = new \stdClass();
        $moddefaults->customdata = ['customcompletionrules' => [
            'completionattemptsexhausted' => 1,
        ]];
        $moddefaults->completion = 2;

        $activeruledescriptions = [
            get_string('completionpassorattemptsexhausteddesc', 'examtest_testing'),
        ];
        $this->assertEquals(examtest_testing_get_completion_active_rule_descriptions($cm1), $activeruledescriptions);
        $this->assertEquals(examtest_testing_get_completion_active_rule_descriptions($cm2), []);
        $this->assertEquals(examtest_testing_get_completion_active_rule_descriptions($moddefaults), $activeruledescriptions);
        $this->assertEquals(examtest_testing_get_completion_active_rule_descriptions(new \stdClass()), []);
    }

    /**
     * A user who does not have capabilities to add events to the calendar should be able to create a examtest_testing.
     */
    public function test_creation_with_no_calendar_capabilities(): void {
        $this->resetAfterTest();
        $course = self::getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $user = self::getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $roleid = self::getDataGenerator()->create_role();
        self::getDataGenerator()->role_assign($roleid, $user->id, $context->id);
        assign_capability('moodle/calendar:manageentries', CAP_PROHIBIT, $roleid, $context, true);
        $generator = self::getDataGenerator()->get_plugin_generator('examtest_testing');
        // Create an instance as a user without the calendar capabilities.
        $this->setUser($user);
        $time = time();
        $params = [
            'course' => $course->id,
            'timeopen' => $time + 200,
            'timeclose' => $time + 2000,
        ];
        $generator->create_instance($params);
    }

    /**
     * Data provider for summarise_response() test cases.
     *
     * @return array List of data sets (test cases)
     */
    public function examtest_testing_inplace_editable_provider(): array {
        return [
            'set to A1' => [1, 'A1'],
            'set with HTML characters' => [2, 'A & &amp; <-:'],
            'set to integer' => [3, '3'],
            'set to blank' => [4, ''],
            'set with Unicode characters' => [1, 'L\'Aina Lluís^'],
            'set with Unicode at the truncation point' => [1, '123456789012345碁'],
            'set with HTML Char at the truncation point' => [1, '123456789012345>'],
        ];
    }

    /**
     * Test customised and automated question numbering for a given slot number and customised value.
     *
     * @dataProvider examtest_testing_inplace_editable_provider
     * @param int $slotnumber
     * @param string $newvalue
     * @covers ::examtest_testing_inplace_editable
     */
    public function test_examtest_testing_inplace_editable(int $slotnumber, string $newvalue): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/external/externallib.php');
        $this->resetAfterTest();

        $this->setAdminUser();
        $course = self::getDataGenerator()->create_course();
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id, 'sumgrades' => 1]);
        $cm = get_coursemodule_from_id('examtest_testing', $examtest_testing->cmid);

        // Add few questions to the examtest_testing.
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $questiongenerator->create_question_category();

        $question = $questiongenerator->create_question('truefalse', null, ['category' => $cat->id]);
        examtest_testing_add_examtest_testing_question($question->id, $examtest_testing);

        $question = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);
        examtest_testing_add_examtest_testing_question($question->id, $examtest_testing);

        $question = $questiongenerator->create_question('multichoice', null, ['category' => $cat->id]);
        examtest_testing_add_examtest_testing_question($question->id, $examtest_testing);

        $question = $questiongenerator->create_question('numerical', null, ['category' => $cat->id]);
        examtest_testing_add_examtest_testing_question($question->id, $examtest_testing);

        // Create the examtest_testing object.
        $examtest_testingobj = new examtest_testing_settings($examtest_testing, $cm, $course);
        $structure = $examtest_testingobj->get_structure();

        $slots = $structure->get_slots();
        $this->assertEquals(4, count($slots));

        $slotid = $structure->get_slot_id_for_slot($slotnumber);
        $inplaceeditable = examtest_testing_inplace_editable('slotdisplaynumber', $slotid, $newvalue);
        $result = \core_external::update_inplace_editable('examtest_testing', 'slotdisplaynumber', $slotid, $newvalue);
        $result = external_api::clean_returnvalue(\core_external::update_inplace_editable_returns(), $result);

        $this->assertEquals(count((array) $inplaceeditable), count($result));
        $this->assertEquals($slotid, $result['itemid']);
        if ($newvalue === '' || is_null($newvalue)) {
            // Check against default.
            $this->assertEquals($slotnumber, $result['displayvalue']);
            $this->assertEquals($slotnumber, $result['value']);
        } else {
            // Check against the custom number.
            $this->assertEquals(s($newvalue), $result['displayvalue']);
            $this->assertEquals($newvalue, $result['value']);
        }
    }
}
