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

use moodle_url;
use question_bank;
use question_engine;
use examtest_testing\question\bank\qbank_helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');
require_once($CFG->dirroot . '/mod/exam/test/testing/tests/examtest_testing_question_helper_test_trait.php');

/**
 * examtest_testing attempt walk through.
 *
 * @package   examtest_testing
 * @category  test
 * @copyright 2013 The Open University
 * @author    Jamie Pratt <me@jamiep.org>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \examtest_testing\examtest_testing_attempt
 */
class attempt_walkthrough_test extends \advanced_testcase {

    use \examtest_testing_question_helper_test_trait;

    /**
     * Create a examtest_testing with questions and walk through a examtest_testing attempt.
     */
    public function test_examtest_testing_attempt_walkthrough(): void {
        global $SITE;

        $this->resetAfterTest(true);

        // Make a examtest_testing.
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');

        $examtest_testing = $examtest_testinggenerator->create_instance(['course' => $SITE->id, 'questionsperpage' => 0, 'grade' => 100.0,
                                                      'sumgrades' => 3]);

        // Create a couple of questions.
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');

        $cat = $questiongenerator->create_question_category();
        $saq = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);
        $numq = $questiongenerator->create_question('numerical', null, ['category' => $cat->id]);
        $matchq = $questiongenerator->create_question('match', null, ['category' => $cat->id]);
        $description = $questiongenerator->create_question('description', null, ['category' => $cat->id]);

        // Add them to the examtest_testing.
        examtest_testing_add_examtest_testing_question($saq->id, $examtest_testing);
        examtest_testing_add_examtest_testing_question($numq->id, $examtest_testing);
        examtest_testing_add_examtest_testing_question($matchq->id, $examtest_testing);
        examtest_testing_add_examtest_testing_question($description->id, $examtest_testing);

        // Make a user to do the examtest_testing.
        $user1 = $this->getDataGenerator()->create_user();

        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id, $user1->id);

        // Start the attempt.
        $quba = question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
        $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);

        $timenow = time();
        $attempt = examtest_testing_create_attempt($examtest_testingobj, 1, false, $timenow, false, $user1->id);

        examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, 1, $timenow);
        $this->assertEquals('1,2,3,4,0', $attempt->layout);

        examtest_testing_attempt_save_started($examtest_testingobj, $quba, $attempt);

        // Process some responses from the student.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $this->assertFalse($attemptobj->has_response_to_at_least_one_graded_question());
        // The student has not answered any questions.
        $this->assertEquals(3, $attemptobj->get_number_of_unanswered_questions());

        $tosubmit = [1 => ['answer' => 'frog'],
                          2 => ['answer' => '3.14']];

        $attemptobj->process_submitted_actions($timenow, false, $tosubmit);
        // The student has answered two questions, and only one remaining.
        $this->assertEquals(1, $attemptobj->get_number_of_unanswered_questions());

        $tosubmit = [
            3 => [
                'frog' => 'amphibian',
                'cat' => 'mammal',
                'newt' => ''
            ]
        ];

        $attemptobj->process_submitted_actions($timenow, false, $tosubmit);
        // The student has answered three questions but one is invalid, so there is still one remaining.
        $this->assertEquals(1, $attemptobj->get_number_of_unanswered_questions());

        $tosubmit = [
            3 => [
                'frog' => 'amphibian',
                'cat' => 'mammal',
                'newt' => 'amphibian'
            ]
        ];

        $attemptobj->process_submitted_actions($timenow, false, $tosubmit);
        // The student has answered three questions, so there are no remaining.
        $this->assertEquals(0, $attemptobj->get_number_of_unanswered_questions());

        // Finish the attempt.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $this->assertTrue($attemptobj->has_response_to_at_least_one_graded_question());
        $attemptobj->process_finish($timenow, false);

        // Re-load examtest_testing attempt data.
        $attemptobj = examtest_testing_attempt::create($attempt->id);

        // Check that results are stored as expected.
        $this->assertEquals(1, $attemptobj->get_attempt_number());
        $this->assertEquals(3, $attemptobj->get_sum_marks());
        $this->assertEquals(true, $attemptobj->is_finished());
        $this->assertEquals($timenow, $attemptobj->get_submitted_date());
        $this->assertEquals($user1->id, $attemptobj->get_userid());
        $this->assertTrue($attemptobj->has_response_to_at_least_one_graded_question());
        $this->assertEquals(0, $attemptobj->get_number_of_unanswered_questions());

        // Check examtest_testing grades.
        $grades = examtest_testing_get_user_grades($examtest_testing, $user1->id);
        $grade = array_shift($grades);
        $this->assertEquals(100.0, $grade->rawgrade);

        // Check grade book.
        $gradebookgrades = grade_get_grades($SITE->id, 'mod', 'examtest_testing', $examtest_testing->id, $user1->id);
        $gradebookitem = array_shift($gradebookgrades->items);
        $gradebookgrade = array_shift($gradebookitem->grades);
        $this->assertEquals(100, $gradebookgrade->grade);

        // Update question in examtest_testing.
        $newsa = $questiongenerator->update_question($saq, null,
            ['name' => 'This is the second version of shortanswer']);
        $newnumbq = $questiongenerator->update_question($numq, null,
            ['name' => 'This is the second version of numerical']);
        $newmatch = $questiongenerator->update_question($matchq, null,
            ['name' => 'This is the second version of match']);
        $newdescription = $questiongenerator->update_question($description, null,
            ['name' => 'This is the second version of description']);

        // Update the attempt to use this questions.
        // Would not normally be done for a non-preview, but this is just a unit test.
        $attemptobj->update_questions_to_new_version_if_changed();

        // Verify.
        $this->assertEquals($newsa->id, $attemptobj->get_question_attempt(1)->get_question_id());
        $this->assertEquals($newnumbq->id, $attemptobj->get_question_attempt(2)->get_question_id());
        $this->assertEquals($newmatch->id, $attemptobj->get_question_attempt(3)->get_question_id());
        $this->assertEquals($newdescription->id, $attemptobj->get_question_attempt(4)->get_question_id());

        // Repeat the checks from above.
        $this->assertEquals(1, $attemptobj->get_attempt_number());
        $this->assertEquals(3, $attemptobj->get_sum_marks());
        $this->assertEquals(true, $attemptobj->is_finished());
        $this->assertEquals($timenow, $attemptobj->get_submitted_date());
        $this->assertEquals($user1->id, $attemptobj->get_userid());
        $this->assertTrue($attemptobj->has_response_to_at_least_one_graded_question());
        $this->assertEquals(0, $attemptobj->get_number_of_unanswered_questions());

        // Re-load examtest_testing attempt data and repeat the verification.
        $attemptobj = examtest_testing_attempt::create($attempt->id);

        $this->assertEquals($newsa->id, $attemptobj->get_question_attempt(1)->get_question_id());
        $this->assertEquals($newnumbq->id, $attemptobj->get_question_attempt(2)->get_question_id());
        $this->assertEquals($newmatch->id, $attemptobj->get_question_attempt(3)->get_question_id());
        $this->assertEquals($newdescription->id, $attemptobj->get_question_attempt(4)->get_question_id());

        // Repeat the checks from above.
        $this->assertEquals(1, $attemptobj->get_attempt_number());
        $this->assertEquals(3, $attemptobj->get_sum_marks());
        $this->assertEquals(true, $attemptobj->is_finished());
        $this->assertEquals($timenow, $attemptobj->get_submitted_date());
        $this->assertEquals($user1->id, $attemptobj->get_userid());
        $this->assertTrue($attemptobj->has_response_to_at_least_one_graded_question());
        $this->assertEquals(0, $attemptobj->get_number_of_unanswered_questions());
    }

    /**
     * Create a examtest_testing containing one question and a close time.
     *
     * The question is the standard shortanswer test question.
     * The examtest_testing is set to close 1 hour from now.
     * The examtest_testing is set to use a grade period of 1 hour once time expires.
     *
     * @param string $overduehandling value for the overduehandling examtest_testing setting.
     * @return \stdClass the examtest_testing that was created.
     */
    protected function create_examtest_testing_with_one_question(string $overduehandling = 'graceperiod'): \stdClass {
        global $SITE;
        $this->resetAfterTest();

        // Make a examtest_testing.
        $timeclose = time() + HOURSECS;
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');

        $examtest_testing = $examtest_testinggenerator->create_instance(
                ['course' => $SITE->id, 'timeclose' => $timeclose,
                        'overduehandling' => $overduehandling, 'graceperiod' => HOURSECS]);

        // Create a question.
        /** @var \core_question_generator $questiongenerator */
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $questiongenerator->create_question_category();
        $saq = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);

        // Add them to the examtest_testing.
        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id);
        examtest_testing_add_examtest_testing_question($saq->id, $examtest_testing, 0, 1);
        $examtest_testingobj->get_grade_calculator()->recompute_examtest_testing_sumgrades();

        return $examtest_testing;
    }

    public function test_examtest_testing_attempt_walkthrough_submit_time_recorded_correctly_when_overdue(): void {

        $examtest_testing = $this->create_examtest_testing_with_one_question();

        // Make a user to do the examtest_testing.
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id, $user->id);

        // Start the attempt.
        $attempt = examtest_testing_prepare_and_start_new_attempt($examtest_testingobj, 1, null);

        // Process some responses from the student.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $this->assertEquals(1, $attemptobj->get_number_of_unanswered_questions());
        $attemptobj->process_submitted_actions($examtest_testing->timeclose - 30 * MINSECS, false, [1 => ['answer' => 'frog']]);

        // Attempt goes overdue (e.g. if cron ran).
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $attemptobj->process_going_overdue($examtest_testing->timeclose + 2 * get_config('examtest_testing', 'graceperiodmin'), false);

        // Verify the attempt state.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $this->assertEquals(1, $attemptobj->get_attempt_number());
        $this->assertEquals(false, $attemptobj->is_finished());
        $this->assertEquals(0, $attemptobj->get_submitted_date());
        $this->assertEquals($user->id, $attemptobj->get_userid());
        $this->assertTrue($attemptobj->has_response_to_at_least_one_graded_question());
        $this->assertEquals(0, $attemptobj->get_number_of_unanswered_questions());

        // Student submits the attempt during the grace period.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $attemptobj->process_attempt($examtest_testing->timeclose + 30 * MINSECS, true, false, 1);

        // Verify the attempt state.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $this->assertEquals(1, $attemptobj->get_attempt_number());
        $this->assertEquals(true, $attemptobj->is_finished());
        $this->assertEquals($examtest_testing->timeclose + 30 * MINSECS, $attemptobj->get_submitted_date());
        $this->assertEquals($user->id, $attemptobj->get_userid());
        $this->assertTrue($attemptobj->has_response_to_at_least_one_graded_question());
        $this->assertEquals(0, $attemptobj->get_number_of_unanswered_questions());
    }

    public function test_examtest_testing_attempt_walkthrough_close_time_extended_at_last_minute(): void {
        global $DB;

        $examtest_testing = $this->create_examtest_testing_with_one_question();
        $originaltimeclose = $examtest_testing->timeclose;

        // Make a user to do the examtest_testing.
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id, $user->id);

        // Start the attempt.
        $attempt = examtest_testing_prepare_and_start_new_attempt($examtest_testingobj, 1, null);

        // Process some responses from the student during the attempt.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $attemptobj->process_submitted_actions($originaltimeclose - 30 * MINSECS, false, [1 => ['answer' => 'frog']]);

        // Teacher edits the examtest_testing to extend the time-limit by one minute.
        $DB->set_field('examtest_testing', 'timeclose', $originaltimeclose + MINSECS, ['id' => $examtest_testing->id]);
        \course_modinfo::clear_instance_cache($examtest_testing->course);

        // Timer expires in the student browser and thinks it is time to submit the examtest_testing.
        // This sets $finishattempt to false - since the student did not click the button, and $timeup to true.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $attemptobj->process_attempt($originaltimeclose, false, true, 1);

        // Verify the attempt state - the $timeup was ignored becuase things have changed server-side.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $this->assertEquals(1, $attemptobj->get_attempt_number());
        $this->assertFalse($attemptobj->is_finished());
        $this->assertEquals(examtest_testing_attempt::IN_PROGRESS, $attemptobj->get_state());
        $this->assertEquals(0, $attemptobj->get_submitted_date());
        $this->assertEquals($user->id, $attemptobj->get_userid());
    }

    /**
     * Create a examtest_testing with a random as well as other questions and walk through examtest_testing attempts.
     */
    public function test_examtest_testing_with_random_question_attempt_walkthrough(): void {
        global $SITE;

        $this->resetAfterTest(true);
        question_bank::get_qtype('random')->clear_caches_before_testing();

        $this->setAdminUser();

        // Make a examtest_testing.
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');

        $examtest_testing = $examtest_testinggenerator->create_instance(['course' => $SITE->id, 'questionsperpage' => 2, 'grade' => 100.0,
                                                      'sumgrades' => 4]);

        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');

        // Add two questions to question category.
        $cat = $questiongenerator->create_question_category();
        $saq = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);
        $numq = $questiongenerator->create_question('numerical', null, ['category' => $cat->id]);

        // Add random question to the examtest_testing.
        $this->add_random_questions($examtest_testing->id, 0, $cat->id, 1);

        // Make another category.
        $cat2 = $questiongenerator->create_question_category();
        $match = $questiongenerator->create_question('match', null, ['category' => $cat->id]);

        examtest_testing_add_examtest_testing_question($match->id, $examtest_testing, 0);

        $multichoicemulti = $questiongenerator->create_question('multichoice', 'two_of_four', ['category' => $cat->id]);

        examtest_testing_add_examtest_testing_question($multichoicemulti->id, $examtest_testing, 0);

        $multichoicesingle = $questiongenerator->create_question('multichoice', 'one_of_four', ['category' => $cat->id]);

        examtest_testing_add_examtest_testing_question($multichoicesingle->id, $examtest_testing, 0);

        foreach ([$saq->id => 'frog', $numq->id => '3.14'] as $randomqidtoselect => $randqanswer) {
            // Make a new user to do the examtest_testing each loop.
            $user1 = $this->getDataGenerator()->create_user();
            $this->setUser($user1);

            $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id, $user1->id);

            // Start the attempt.
            $quba = question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
            $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);

            $timenow = time();
            $attempt = examtest_testing_create_attempt($examtest_testingobj, 1, false, $timenow);

            examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, 1, $timenow, [1 => $randomqidtoselect]);
            $this->assertEquals('1,2,0,3,4,0', $attempt->layout);

            examtest_testing_attempt_save_started($examtest_testingobj, $quba, $attempt);

            // Process some responses from the student.
            $attemptobj = examtest_testing_attempt::create($attempt->id);
            $this->assertFalse($attemptobj->has_response_to_at_least_one_graded_question());
            $this->assertEquals(4, $attemptobj->get_number_of_unanswered_questions());

            $tosubmit = [];
            $selectedquestionid = $quba->get_question_attempt(1)->get_question_id();
            $tosubmit[1] = ['answer' => $randqanswer];
            $tosubmit[2] = [
                'frog' => 'amphibian',
                'cat'  => 'mammal',
                'newt' => 'amphibian'];
            $tosubmit[3] = ['One' => '1', 'Two' => '0', 'Three' => '1', 'Four' => '0']; // First and third choice.
            $tosubmit[4] = ['answer' => 'One']; // The first choice.

            $attemptobj->process_submitted_actions($timenow, false, $tosubmit);

            // Finish the attempt.
            $attemptobj = examtest_testing_attempt::create($attempt->id);
            $this->assertTrue($attemptobj->has_response_to_at_least_one_graded_question());
            $this->assertEquals(0, $attemptobj->get_number_of_unanswered_questions());
            $attemptobj->process_finish($timenow, false);

            // Re-load examtest_testing attempt data.
            $attemptobj = examtest_testing_attempt::create($attempt->id);

            // Check that results are stored as expected.
            $this->assertEquals(1, $attemptobj->get_attempt_number());
            $this->assertEquals(4, $attemptobj->get_sum_marks());
            $this->assertEquals(true, $attemptobj->is_finished());
            $this->assertEquals($timenow, $attemptobj->get_submitted_date());
            $this->assertEquals($user1->id, $attemptobj->get_userid());
            $this->assertTrue($attemptobj->has_response_to_at_least_one_graded_question());
            $this->assertEquals(0, $attemptobj->get_number_of_unanswered_questions());

            // Check examtest_testing grades.
            $grades = examtest_testing_get_user_grades($examtest_testing, $user1->id);
            $grade = array_shift($grades);
            $this->assertEquals(100.0, $grade->rawgrade);

            // Check grade book.
            $gradebookgrades = grade_get_grades($SITE->id, 'mod', 'examtest_testing', $examtest_testing->id, $user1->id);
            $gradebookitem = array_shift($gradebookgrades->items);
            $gradebookgrade = array_shift($gradebookitem->grades);
            $this->assertEquals(100, $gradebookgrade->grade);
        }
    }


    public function get_correct_response_for_variants() {
        return [[1, 9.9], [2, 8.5], [5, 14.2], [10, 6.8, true]];
    }

    protected $examtest_testingwithvariants = null;

    /**
     * Create a examtest_testing with a single question with variants and walk through examtest_testing attempts.
     *
     * @dataProvider get_correct_response_for_variants
     */
    public function test_examtest_testing_with_question_with_variants_attempt_walkthrough($variantno, $correctresponse, $done = false): void {
        global $SITE;

        $this->resetAfterTest($done);

        $this->setAdminUser();

        if ($this->examtest_testingwithvariants === null) {
            // Make a examtest_testing.
            $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');

            $this->examtest_testingwithvariants = $examtest_testinggenerator->create_instance(['course' => $SITE->id,
                                                                            'questionsperpage' => 0,
                                                                            'grade' => 100.0,
                                                                            'sumgrades' => 1]);

            $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');

            $cat = $questiongenerator->create_question_category();
            $calc = $questiongenerator->create_question('calculatedsimple', 'sumwithvariants', ['category' => $cat->id]);
            examtest_testing_add_examtest_testing_question($calc->id, $this->examtest_testingwithvariants, 0);
        }


        // Make a new user to do the examtest_testing.
        $user1 = $this->getDataGenerator()->create_user();
        $this->setUser($user1);
        $examtest_testingobj = examtest_testing_settings::create($this->examtest_testingwithvariants->id, $user1->id);

        // Start the attempt.
        $quba = question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
        $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);

        $timenow = time();
        $attempt = examtest_testing_create_attempt($examtest_testingobj, 1, false, $timenow);

        // Select variant.
        examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, 1, $timenow, [], [1 => $variantno]);
        $this->assertEquals('1,0', $attempt->layout);
        examtest_testing_attempt_save_started($examtest_testingobj, $quba, $attempt);

        // Process some responses from the student.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $this->assertFalse($attemptobj->has_response_to_at_least_one_graded_question());
        $this->assertEquals(1, $attemptobj->get_number_of_unanswered_questions());

        $tosubmit = [1 => ['answer' => $correctresponse]];
        $attemptobj->process_submitted_actions($timenow, false, $tosubmit);

        // Finish the attempt.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $this->assertTrue($attemptobj->has_response_to_at_least_one_graded_question());
        $this->assertEquals(0, $attemptobj->get_number_of_unanswered_questions());

        $attemptobj->process_finish($timenow, false);

        // Re-load examtest_testing attempt data.
        $attemptobj = examtest_testing_attempt::create($attempt->id);

        // Check that results are stored as expected.
        $this->assertEquals(1, $attemptobj->get_attempt_number());
        $this->assertEquals(1, $attemptobj->get_sum_marks());
        $this->assertEquals(true, $attemptobj->is_finished());
        $this->assertEquals($timenow, $attemptobj->get_submitted_date());
        $this->assertEquals($user1->id, $attemptobj->get_userid());
        $this->assertTrue($attemptobj->has_response_to_at_least_one_graded_question());
        $this->assertEquals(0, $attemptobj->get_number_of_unanswered_questions());

        // Check examtest_testing grades.
        $grades = examtest_testing_get_user_grades($this->examtest_testingwithvariants, $user1->id);
        $grade = array_shift($grades);
        $this->assertEquals(100.0, $grade->rawgrade);

        // Check grade book.
        $gradebookgrades = grade_get_grades($SITE->id, 'mod', 'examtest_testing', $this->examtest_testingwithvariants->id, $user1->id);
        $gradebookitem = array_shift($gradebookgrades->items);
        $gradebookgrade = array_shift($gradebookitem->grades);
        $this->assertEquals(100, $gradebookgrade->grade);
    }

    public function test_examtest_testing_attempt_walkthrough_abandoned_attempt_reopened_with_timelimit_override(): void {
        global $DB;

        $examtest_testing = $this->create_examtest_testing_with_one_question('autoabandon');
        $originaltimeclose = $examtest_testing->timeclose;

        // Make a user to do the examtest_testing.
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id, $user->id);

        // Start the attempt.
        $attempt = examtest_testing_prepare_and_start_new_attempt($examtest_testingobj, 1, null);

        // Process some responses from the student during the attempt.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $attemptobj->process_submitted_actions($originaltimeclose - 30 * MINSECS, false, [1 => ['answer' => 'frog']]);

        // Student leaves, so cron closes the attempt when time expires.
        $attemptobj->process_abandon($originaltimeclose + 5 * MINSECS, false);

        // Verify the attempt state.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $this->assertEquals(examtest_testing_attempt::ABANDONED, $attemptobj->get_state());
        $this->assertEquals(0, $attemptobj->get_submitted_date());
        $this->assertEquals($user->id, $attemptobj->get_userid());

        // The teacher feels kind, so adds an override for the student, and re-opens the attempt.
        $sink = $this->redirectEvents();
        $overriddentimeclose = $originaltimeclose + HOURSECS;
        $DB->insert_record('examtest_testing_overrides', [
            'examtest_testing' => $examtest_testing->id,
            'userid' => $user->id,
            'timeclose' => $overriddentimeclose,
        ]);
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $reopentime = $originaltimeclose + 10 * MINSECS;
        $attemptobj->process_reopen_abandoned($reopentime);

        // Verify the attempt state.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $this->assertEquals(1, $attemptobj->get_attempt_number());
        $this->assertFalse($attemptobj->is_finished());
        $this->assertEquals(examtest_testing_attempt::IN_PROGRESS, $attemptobj->get_state());
        $this->assertEquals(0, $attemptobj->get_submitted_date());
        $this->assertEquals($user->id, $attemptobj->get_userid());
        $this->assertEquals($overriddentimeclose,
                $attemptobj->get_access_manager($reopentime)->get_end_time($attemptobj->get_attempt()));

        // Verify this was logged correctly.
        $events = $sink->get_events();
        $this->assertCount(1, $events);

        $reopenedevent = array_shift($events);
        $this->assertInstanceOf('\examtest_testing\event\attempt_reopened', $reopenedevent);
        $this->assertEquals($attemptobj->get_context(), $reopenedevent->get_context());
        $this->assertEquals(new moodle_url('/mod/exam/test/testing/review.php', ['attempt' => $attemptobj->get_attemptid()]),
                $reopenedevent->get_url());
    }

    public function test_examtest_testing_attempt_walkthrough_abandoned_attempt_reopened_after_close_time(): void {
        $examtest_testing = $this->create_examtest_testing_with_one_question('autoabandon');
        $originaltimeclose = $examtest_testing->timeclose;

        // Make a user to do the examtest_testing.
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id, $user->id);

        // Start the attempt.
        $attempt = examtest_testing_prepare_and_start_new_attempt($examtest_testingobj, 1, null);

        // Process some responses from the student during the attempt.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $attemptobj->process_submitted_actions($originaltimeclose - 30 * MINSECS, false, [1 => ['answer' => 'frog']]);

        // Student leaves, so cron closes the attempt when time expires.
        $attemptobj->process_abandon($originaltimeclose + 5 * MINSECS, false);

        // Verify the attempt state.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $this->assertEquals(examtest_testing_attempt::ABANDONED, $attemptobj->get_state());
        $this->assertEquals(0, $attemptobj->get_submitted_date());
        $this->assertEquals($user->id, $attemptobj->get_userid());

        // The teacher reopens the attempt without granting more time, so previously submitted responess are graded.
        $sink = $this->redirectEvents();
        $reopentime = $originaltimeclose + 10 * MINSECS;
        $attemptobj->process_reopen_abandoned($reopentime);

        // Verify the attempt state.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $this->assertEquals(1, $attemptobj->get_attempt_number());
        $this->assertTrue($attemptobj->is_finished());
        $this->assertEquals(examtest_testing_attempt::FINISHED, $attemptobj->get_state());
        $this->assertEquals($originaltimeclose, $attemptobj->get_submitted_date());
        $this->assertEquals($user->id, $attemptobj->get_userid());
        $this->assertEquals(1, $attemptobj->get_sum_marks());

        // Verify this was logged correctly - there are some gradebook events between the two we want to check.
        $events = $sink->get_events();
        $this->assertGreaterThanOrEqual(2, $events);

        $reopenedevent = array_shift($events);
        $this->assertInstanceOf('\examtest_testing\event\attempt_reopened', $reopenedevent);
        $this->assertEquals($attemptobj->get_context(), $reopenedevent->get_context());
        $this->assertEquals(new moodle_url('/mod/exam/test/testing/review.php', ['attempt' => $attemptobj->get_attemptid()]),
                $reopenedevent->get_url());

        $submittedevent = array_pop($events);
        $this->assertInstanceOf('\examtest_testing\event\attempt_submitted', $submittedevent);
        $this->assertEquals($attemptobj->get_context(), $submittedevent->get_context());
        $this->assertEquals(new moodle_url('/mod/exam/test/testing/review.php', ['attempt' => $attemptobj->get_attemptid()]),
                $submittedevent->get_url());
    }
}
