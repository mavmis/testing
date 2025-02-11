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
 * Privacy provider tests.
 *
 * @package    examtest_testing
 * @copyright  2018 Andrew Nicols <andrew@nicols.co.uk>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace examtest_testing\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\deletion_criteria;
use core_privacy\local\request\writer;
use examtest_testing\privacy\provider;
use examtest_testing\privacy\helper;
use examtest_testing\examtest_testing_attempt;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/tests/privacy_helper.php');

/**
 * Privacy provider tests class.
 *
 * @package    examtest_testing
 * @copyright  2018 Andrew Nicols <andrew@nicols.co.uk>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \examtest_testing\privacy\provider
 */
class provider_test extends \core_privacy\tests\provider_testcase {

    use \core_question_privacy_helper;

    /**
     * Test that a user who has no data gets no contexts
     */
    public function test_get_contexts_for_userid_no_data(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();

        $contextlist = provider::get_contexts_for_userid($USER->id);
        $this->assertEmpty($contextlist);
    }

    /**
     * Test for provider::get_contexts_for_userid() when there is no examtest_testing attempt at all.
     */
    public function test_get_contexts_for_userid_no_attempt_with_override(): void {
        global $DB;
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();

        // Make a examtest_testing with an override.
        $this->setUser();
        $examtest_testing = $this->create_test_examtest_testing($course);
        $DB->insert_record('examtest_testing_overrides', [
            'examtest_testing' => $examtest_testing->id,
            'userid' => $user->id,
            'timeclose' => 1300,
            'timelimit' => null,
        ]);

        $cm = get_coursemodule_from_instance('examtest_testing', $examtest_testing->id);
        $context = \context_module::instance($cm->id);

        // Fetch the contexts - only one context should be returned.
        $this->setUser();
        $contextlist = provider::get_contexts_for_userid($user->id);
        $this->assertCount(1, $contextlist);
        $this->assertEquals($context, $contextlist->current());
    }

    /**
     * The export function should handle an empty contextlist properly.
     */
    public function test_export_user_data_no_data(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();

        $approvedcontextlist = new \core_privacy\tests\request\approved_contextlist(
            \core_user::get_user($USER->id),
            'examtest_testing',
            []
        );

        provider::export_user_data($approvedcontextlist);
        $this->assertDebuggingNotCalled();

        // No data should have been exported.
        $writer = \core_privacy\local\request\writer::with_context(\context_system::instance());
        $this->assertFalse($writer->has_any_data_in_any_context());
    }

    /**
     * The delete function should handle an empty contextlist properly.
     */
    public function test_delete_data_for_user_no_data(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();

        $approvedcontextlist = new \core_privacy\tests\request\approved_contextlist(
            \core_user::get_user($USER->id),
            'examtest_testing',
            []
        );

        provider::delete_data_for_user($approvedcontextlist);
        $this->assertDebuggingNotCalled();
    }

    /**
     * Export + Delete examtest_testing data for a user who has made a single attempt.
     */
    public function test_user_with_data(): void {
        global $DB;
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $otheruser = $this->getDataGenerator()->create_user();

        // Make a examtest_testing with an override.
        $this->setUser();
        $examtest_testing = $this->create_test_examtest_testing($course);
        $DB->insert_record('examtest_testing_overrides', [
                'examtest_testing' => $examtest_testing->id,
                'userid' => $user->id,
                'timeclose' => 1300,
                'timelimit' => null,
            ]);

        // Run as the user and make an attempt on the examtest_testing.
        list($examtest_testingobj, $quba, $attemptobj) = $this->attempt_examtest_testing($examtest_testing, $user);
        $this->attempt_examtest_testing($examtest_testing, $otheruser);
        $context = $examtest_testingobj->get_context();

        // Fetch the contexts - only one context should be returned.
        $this->setUser();
        $contextlist = provider::get_contexts_for_userid($user->id);
        $this->assertCount(1, $contextlist);
        $this->assertEquals($context, $contextlist->current());

        // Perform the export and check the data.
        $this->setUser($user);
        $approvedcontextlist = new \core_privacy\tests\request\approved_contextlist(
            \core_user::get_user($user->id),
            'examtest_testing',
            $contextlist->get_contextids()
        );
        provider::export_user_data($approvedcontextlist);

        // Ensure that the examtest_testing data was exported correctly.
        /** @var \core_privacy\tests\request\content_writer $writer */
        $writer = writer::with_context($context);
        $this->assertTrue($writer->has_any_data());

        $examtest_testingdata = $writer->get_data([]);
        $this->assertEquals($examtest_testingobj->get_examtest_testing_name(), $examtest_testingdata->name);

        // Every module has an intro.
        $this->assertTrue(isset($examtest_testingdata->intro));

        // Fetch the attempt data.
        $attempt = $attemptobj->get_attempt();
        $attemptsubcontext = [
            get_string('attempts', 'examtest_testing'),
            $attempt->attempt,
        ];
        $attemptdata = writer::with_context($context)->get_data($attemptsubcontext);

        $attempt = $attemptobj->get_attempt();
        $this->assertTrue(isset($attemptdata->state));
        $this->assertEquals(examtest_testing_attempt::state_name($attemptobj->get_state()), $attemptdata->state);
        $this->assertTrue(isset($attemptdata->timestart));
        $this->assertTrue(isset($attemptdata->timefinish));
        $this->assertTrue(isset($attemptdata->timemodified));
        $this->assertFalse(isset($attemptdata->timemodifiedoffline));
        $this->assertFalse(isset($attemptdata->timecheckstate));

        $this->assertTrue(isset($attemptdata->grade));
        $this->assertEquals(100.00, $attemptdata->grade->grade);

        // Check that the exported question attempts are correct.
        $attemptsubcontext = helper::get_examtest_testing_attempt_subcontext($attemptobj->get_attempt(), $user);
        $this->assert_question_attempt_exported(
            $context,
            $attemptsubcontext,
            \question_engine::load_questions_usage_by_activity($attemptobj->get_uniqueid()),
            examtest_testing_get_review_options($examtest_testing, $attemptobj->get_attempt(), $context),
            $user
        );

        // Delete the data and check it is removed.
        $this->setUser();
        provider::delete_data_for_user($approvedcontextlist);
        $this->expectException(\dml_missing_record_exception::class);
        examtest_testing_attempt::create($attemptobj->get_examtest_testingid());
    }

    /**
     * Export + Delete examtest_testing data for a user who has made a single attempt.
     */
    public function test_user_with_preview(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Make a examtest_testing.
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');

        $examtest_testing = $examtest_testinggenerator->create_instance([
                'course' => $course->id,
                'questionsperpage' => 0,
                'grade' => 100.0,
                'sumgrades' => 2,
            ]);

        // Create a couple of questions.
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $questiongenerator->create_question_category();

        $saq = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);
        examtest_testing_add_examtest_testing_question($saq->id, $examtest_testing);
        $numq = $questiongenerator->create_question('numerical', null, ['category' => $cat->id]);
        examtest_testing_add_examtest_testing_question($numq->id, $examtest_testing);

        // Run as the user and make an attempt on the examtest_testing.
        $this->setUser($user);
        $starttime = time();
        $examtest_testingobj = \examtest_testing\examtest_testing_settings::create($examtest_testing->id, $user->id);
        $context = $examtest_testingobj->get_context();

        $quba = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
        $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);

        // Start the attempt.
        $attempt = examtest_testing_create_attempt($examtest_testingobj, 1, false, $starttime, true, $user->id);
        examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, 1, $starttime);
        examtest_testing_attempt_save_started($examtest_testingobj, $quba, $attempt);

        // Answer the questions.
        $attemptobj = examtest_testing_attempt::create($attempt->id);

        $tosubmit = [
            1 => ['answer' => 'frog'],
            2 => ['answer' => '3.14'],
        ];

        $attemptobj->process_submitted_actions($starttime, false, $tosubmit);

        // Finish the attempt.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $this->assertTrue($attemptobj->has_response_to_at_least_one_graded_question());
        $attemptobj->process_finish($starttime, false);

        // Fetch the contexts - no context should be returned.
        $this->setUser();
        $contextlist = provider::get_contexts_for_userid($user->id);
        $this->assertCount(0, $contextlist);
    }

    /**
     * Export + Delete examtest_testing data for a user who has made a single attempt.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $otheruser = $this->getDataGenerator()->create_user();

        // Make a examtest_testing with an override.
        $this->setUser();
        $examtest_testing = $this->create_test_examtest_testing($course);
        $DB->insert_record('examtest_testing_overrides', [
                'examtest_testing' => $examtest_testing->id,
                'userid' => $user->id,
                'timeclose' => 1300,
                'timelimit' => null,
            ]);

        // Run as the user and make an attempt on the examtest_testing.
        list($examtest_testingobj, $quba, $attemptobj) = $this->attempt_examtest_testing($examtest_testing, $user);
        list($examtest_testingobj, $quba, $attemptobj) = $this->attempt_examtest_testing($examtest_testing, $otheruser);

        // Create another examtest_testing and questions, and repeat the data insertion.
        $this->setUser();
        $otherexamtest_testing = $this->create_test_examtest_testing($course);
        $DB->insert_record('examtest_testing_overrides', [
                'examtest_testing' => $otherexamtest_testing->id,
                'userid' => $user->id,
                'timeclose' => 1300,
                'timelimit' => null,
            ]);

        // Run as the user and make an attempt on the examtest_testing.
        list($otherexamtest_testingobj, $otherquba, $otherattemptobj) = $this->attempt_examtest_testing($otherexamtest_testing, $user);
        list($otherexamtest_testingobj, $otherquba, $otherattemptobj) = $this->attempt_examtest_testing($otherexamtest_testing, $otheruser);

        // Delete all data for all users in the context under test.
        $this->setUser();
        $context = $examtest_testingobj->get_context();
        provider::delete_data_for_all_users_in_context($context);

        // The examtest_testing attempt should have been deleted from this examtest_testing.
        $this->assertCount(0, $DB->get_records('examtest_testing_attempts', ['examtest_testing' => $examtest_testingobj->get_examtest_testingid()]));
        $this->assertCount(0, $DB->get_records('examtest_testing_overrides', ['examtest_testing' => $examtest_testingobj->get_examtest_testingid()]));
        $this->assertCount(0, $DB->get_records('question_attempts', ['questionusageid' => $quba->get_id()]));

        // But not for the other examtest_testing.
        $this->assertNotCount(0, $DB->get_records('examtest_testing_attempts', ['examtest_testing' => $otherexamtest_testingobj->get_examtest_testingid()]));
        $this->assertNotCount(0, $DB->get_records('examtest_testing_overrides', ['examtest_testing' => $otherexamtest_testingobj->get_examtest_testingid()]));
        $this->assertNotCount(0, $DB->get_records('question_attempts', ['questionusageid' => $otherquba->get_id()]));
    }

    /**
     * Export + Delete examtest_testing data for a user who has made a single attempt.
     */
    public function test_wrong_context(): void {
        global $DB;
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();

        // Make a choice.
        $this->setUser();
        $plugingenerator = $this->getDataGenerator()->get_plugin_generator('mod_choice');
        $choice = $plugingenerator->create_instance(['course' => $course->id]);
        $cm = get_coursemodule_from_instance('choice', $choice->id);
        $context = \context_module::instance($cm->id);

        // Fetch the contexts - no context should be returned.
        $this->setUser();
        $contextlist = provider::get_contexts_for_userid($user->id);
        $this->assertCount(0, $contextlist);

        // Perform the export and check the data.
        $this->setUser($user);
        $approvedcontextlist = new \core_privacy\tests\request\approved_contextlist(
            \core_user::get_user($user->id),
            'examtest_testing',
            [$context->id]
        );
        provider::export_user_data($approvedcontextlist);

        // Ensure that nothing was exported.
        /** @var \core_privacy\tests\request\content_writer $writer */
        $writer = writer::with_context($context);
        $this->assertFalse($writer->has_any_data_in_any_context());

        $this->setUser();

        $dbwrites = $DB->perf_get_writes();

        // Perform a deletion with the approved contextlist containing an incorrect context.
        $approvedcontextlist = new \core_privacy\tests\request\approved_contextlist(
            \core_user::get_user($user->id),
            'examtest_testing',
            [$context->id]
        );
        provider::delete_data_for_user($approvedcontextlist);
        $this->assertEquals($dbwrites, $DB->perf_get_writes());
        $this->assertDebuggingNotCalled();

        // Perform a deletion of all data in the context.
        provider::delete_data_for_all_users_in_context($context);
        $this->assertEquals($dbwrites, $DB->perf_get_writes());
        $this->assertDebuggingNotCalled();
    }

    /**
     * Create a test examtest_testing for the specified course.
     *
     * @param   \stdClass $course
     * @return  \stdClass
     */
    protected function create_test_examtest_testing($course) {
        global $DB;

        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');

        $examtest_testing = $examtest_testinggenerator->create_instance([
                'course' => $course->id,
                'questionsperpage' => 0,
                'grade' => 100.0,
                'sumgrades' => 2,
            ]);

        // Create a couple of questions.
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $questiongenerator->create_question_category();

        $saq = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);
        examtest_testing_add_examtest_testing_question($saq->id, $examtest_testing);
        $numq = $questiongenerator->create_question('numerical', null, ['category' => $cat->id]);
        examtest_testing_add_examtest_testing_question($numq->id, $examtest_testing);

        return $examtest_testing;
    }

    /**
     * Answer questions for a examtest_testing + user.
     *
     * @param   \stdClass   $examtest_testing
     * @param   \stdClass   $user
     * @return  array
     */
    protected function attempt_examtest_testing($examtest_testing, $user) {
        $this->setUser($user);

        $starttime = time();
        $examtest_testingobj = \examtest_testing\examtest_testing_settings::create($examtest_testing->id, $user->id);
        $context = $examtest_testingobj->get_context();

        $quba = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
        $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);

        // Start the attempt.
        $attempt = examtest_testing_create_attempt($examtest_testingobj, 1, false, $starttime, false, $user->id);
        examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, 1, $starttime);
        examtest_testing_attempt_save_started($examtest_testingobj, $quba, $attempt);

        // Answer the questions.
        $attemptobj = examtest_testing_attempt::create($attempt->id);

        $tosubmit = [
            1 => ['answer' => 'frog'],
            2 => ['answer' => '3.14'],
        ];

        $attemptobj->process_submitted_actions($starttime, false, $tosubmit);

        // Finish the attempt.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $attemptobj->process_finish($starttime, false);

        $this->setUser();

        return [$examtest_testingobj, $quba, $attemptobj];
    }

    /**
     * Test for provider::get_users_in_context().
     */
    public function test_get_users_in_context(): void {
        global $DB;
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $anotheruser = $this->getDataGenerator()->create_user();
        $extrauser = $this->getDataGenerator()->create_user();

        // Make a examtest_testing.
        $this->setUser();
        $examtest_testing = $this->create_test_examtest_testing($course);

        // Create an override for user1.
        $DB->insert_record('examtest_testing_overrides', [
            'examtest_testing' => $examtest_testing->id,
            'userid' => $user->id,
            'timeclose' => 1300,
            'timelimit' => null,
        ]);

        // Make an attempt on the examtest_testing as user2.
        list($examtest_testingobj, $quba, $attemptobj) = $this->attempt_examtest_testing($examtest_testing, $anotheruser);
        $context = $examtest_testingobj->get_context();

        // Fetch users - user1 and user2 should be returned.
        $userlist = new \core_privacy\local\request\userlist($context, 'examtest_testing');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing(
                [$user->id, $anotheruser->id],
                $userlist->get_userids());
    }

    /**
     * Test for provider::delete_data_for_users().
     */
    public function test_delete_data_for_users(): void {
        global $DB;
        $this->resetAfterTest(true);

        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $user3 = $this->getDataGenerator()->create_user();

        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();

        // Make a examtest_testing in each course.
        $examtest_testing1 = $this->create_test_examtest_testing($course1);
        $examtest_testing2 = $this->create_test_examtest_testing($course2);

        // Attempt examtest_testing1 as user1 and user2.
        list($examtest_testing1obj) = $this->attempt_examtest_testing($examtest_testing1, $user1);
        $this->attempt_examtest_testing($examtest_testing1, $user2);

        // Create an override in examtest_testing1 for user3.
        $DB->insert_record('examtest_testing_overrides', [
            'examtest_testing' => $examtest_testing1->id,
            'userid' => $user3->id,
            'timeclose' => 1300,
            'timelimit' => null,
        ]);

        // Attempt examtest_testing2 as user1.
        $this->attempt_examtest_testing($examtest_testing2, $user1);

        // Delete the data for user1 and user3 in course1 and check it is removed.
        $examtest_testing1context = $examtest_testing1obj->get_context();
        $approveduserlist = new \core_privacy\local\request\approved_userlist($examtest_testing1context, 'examtest_testing',
            [$user1->id, $user3->id]);
        provider::delete_data_for_users($approveduserlist);

        // Only the attempt of user2 should be remained in examtest_testing1.
        $this->assertEquals(
                [$user2->id],
                $DB->get_fieldset_select('examtest_testing_attempts', 'userid', 'examtest_testing = ?', [$examtest_testing1->id])
        );

        // The attempt that user1 made in examtest_testing2 should be remained.
        $this->assertEquals(
                [$user1->id],
                $DB->get_fieldset_select('examtest_testing_attempts', 'userid', 'examtest_testing = ?', [$examtest_testing2->id])
        );

        // The examtest_testing override in examtest_testing1 that we had for user3 should be deleted.
        $this->assertEquals(
                [],
                $DB->get_fieldset_select('examtest_testing_overrides', 'userid', 'examtest_testing = ?', [$examtest_testing1->id])
        );
    }
}
