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

use core_question\question_reference_manager;
use examtest_testing\question\display_options;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/examtest_testing_question_helper_test_trait.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

/**
 * examtest_testing backup and restore tests.
 *
 * @package    examtest_testing
 * @category   test
 * @copyright  2021 Catalyst IT Australia Pty Ltd
 * @author     Safat Shahin <safatshahin@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class examtest_testing_question_restore_test extends \advanced_testcase {
    use \examtest_testing_question_helper_test_trait;

    /**
     * @var \stdClass test student user.
     */
    protected $student;

    /**
     * Called before every test.
     */
    public function setUp(): void {
        global $USER;
        parent::setUp();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->student = $this->getDataGenerator()->create_user();
        $this->user = $USER;
    }

    /**
     * Test a examtest_testing backup and restore in a different course without attempts for course question bank.
     *
     * @covers \examtest_testing\question\bank\qbank_helper::get_question_structure
     */
    public function test_examtest_testing_restore_in_a_different_course_using_course_question_bank(): void {
        $this->resetAfterTest();

        // Create the test examtest_testing.
        $examtest_testing = $this->create_test_examtest_testing($this->course);
        $oldexamtest_testingcontext = \context_module::instance($examtest_testing->cmid);
        // Test for questions from a different context.
        $coursecontext = \context_course::instance($this->course->id);
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $this->add_two_regular_questions($questiongenerator, $examtest_testing, ['contextid' => $coursecontext->id]);
        $this->add_one_random_question($questiongenerator, $examtest_testing, ['contextid' => $coursecontext->id]);

        // Make the backup.
        $backupid = $this->backup_examtest_testing($examtest_testing, $this->user);

        // Delete the current course to make sure there is no data.
        delete_course($this->course, false);

        // Check if the questions and associated data are deleted properly.
        $this->assertEquals(0, count(\examtest_testing\question\bank\qbank_helper::get_question_structure(
                $examtest_testing->id, $oldexamtest_testingcontext)));

        // Restore the course.
        $newcourse = $this->getDataGenerator()->create_course();
        $this->restore_examtest_testing($backupid, $newcourse, $this->user);

        // Verify.
        $modules = get_fast_modinfo($newcourse->id)->get_instances_of('examtest_testing');
        $module = reset($modules);
        $questions = \examtest_testing\question\bank\qbank_helper::get_question_structure(
                $module->instance, $module->context);
        $this->assertCount(3, $questions);
    }

    /**
     * Test a examtest_testing backup and restore in a different course without attempts for examtest_testing question bank.
     *
     * @covers \examtest_testing\question\bank\qbank_helper::get_question_structure
     */
    public function test_examtest_testing_restore_in_a_different_course_using_examtest_testing_question_bank(): void {
        $this->resetAfterTest();

        // Create the test examtest_testing.
        $examtest_testing = $this->create_test_examtest_testing($this->course);
        // Test for questions from a different context.
        $examtest_testingcontext = \context_module::instance($examtest_testing->cmid);
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $this->add_two_regular_questions($questiongenerator, $examtest_testing, ['contextid' => $examtest_testingcontext->id]);
        $this->add_one_random_question($questiongenerator, $examtest_testing, ['contextid' => $examtest_testingcontext->id]);

        // Make the backup.
        $backupid = $this->backup_examtest_testing($examtest_testing, $this->user);

        // Delete the current course to make sure there is no data.
        delete_course($this->course, false);

        // Check if the questions and associated datas are deleted properly.
        $this->assertEquals(0, count(\examtest_testing\question\bank\qbank_helper::get_question_structure(
                $examtest_testing->id, $examtest_testingcontext)));

        // Restore the course.
        $newcourse = $this->getDataGenerator()->create_course();
        $this->restore_examtest_testing($backupid, $newcourse, $this->user);

        // Verify.
        $modules = get_fast_modinfo($newcourse->id)->get_instances_of('examtest_testing');
        $module = reset($modules);
        $this->assertEquals(3, count(\examtest_testing\question\bank\qbank_helper::get_question_structure(
                $module->instance, $module->context)));
    }

    /**
     * Count the questions for the context.
     *
     * @param int $contextid
     * @param string $extracondition
     * @return int the number of questions.
     */
    protected function question_count(int $contextid, string $extracondition = ''): int {
        global $DB;
        return $DB->count_records_sql(
            "SELECT COUNT(q.id)
               FROM {question} q
               JOIN {question_versions} qv ON qv.questionid = q.id
               JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
               JOIN {question_categories} qc on qc.id = qbe.questioncategoryid
              WHERE qc.contextid = ?
              $extracondition", [$contextid]);
    }

    /**
     * Test if a duplicate does not duplicate questions in course question bank.
     *
     * @covers ::duplicate_module
     */
    public function test_examtest_testing_duplicate_does_not_duplicate_course_question_bank_questions(): void {
        $this->resetAfterTest();
        $examtest_testing = $this->create_test_examtest_testing($this->course);
        // Test for questions from a different context.
        $context = \context_course::instance($this->course->id);
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $this->add_two_regular_questions($questiongenerator, $examtest_testing, ['contextid' => $context->id]);
        $this->add_one_random_question($questiongenerator, $examtest_testing, ['contextid' => $context->id]);
        // Count the questions in course context.
        $this->assertEquals(7, $this->question_count($context->id));
        $newexamtest_testing = $this->duplicate_examtest_testing($this->course, $examtest_testing);
        $this->assertEquals(7, $this->question_count($context->id));
        $context = \context_module::instance($newexamtest_testing->id);
        // Count the questions in the examtest_testing context.
        $this->assertEquals(0, $this->question_count($context->id));
    }

    /**
     * Test examtest_testing duplicate for examtest_testing question bank.
     *
     * @covers ::duplicate_module
     */
    public function test_examtest_testing_duplicate_for_examtest_testing_question_bank_questions(): void {
        $this->resetAfterTest();
        $examtest_testing = $this->create_test_examtest_testing($this->course);
        // Test for questions from a different context.
        $context = \context_module::instance($examtest_testing->cmid);
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $this->add_two_regular_questions($questiongenerator, $examtest_testing, ['contextid' => $context->id]);
        $this->add_one_random_question($questiongenerator, $examtest_testing, ['contextid' => $context->id]);
        // Count the questions in course context.
        $this->assertEquals(7, $this->question_count($context->id));
        $newexamtest_testing = $this->duplicate_examtest_testing($this->course, $examtest_testing);
        $this->assertEquals(7, $this->question_count($context->id));
        $context = \context_module::instance($newexamtest_testing->id);
        // Count the questions in the examtest_testing context.
        $this->assertEquals(7, $this->question_count($context->id));
    }

    /**
     * Test examtest_testing restore with attempts.
     *
     * @covers \examtest_testing\question\bank\qbank_helper::get_question_structure
     */
    public function test_examtest_testing_restore_with_attempts(): void {
        $this->resetAfterTest();

        // Create a examtest_testing.
        $examtest_testing = $this->create_test_examtest_testing($this->course);
        $examtest_testingcontext = \context_module::instance($examtest_testing->cmid);
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $this->add_two_regular_questions($questiongenerator, $examtest_testing, ['contextid' => $examtest_testingcontext->id]);
        $this->add_one_random_question($questiongenerator, $examtest_testing, ['contextid' => $examtest_testingcontext->id]);

        // Attempt it as a student, and check.
        /** @var \question_usage_by_activity $quba */
        [, $quba] = $this->attempt_examtest_testing($examtest_testing, $this->student);
        $this->assertEquals(3, $quba->question_count());
        $this->assertCount(1, examtest_testing_get_user_attempts($examtest_testing->id, $this->student->id));

        // Make the backup.
        $backupid = $this->backup_examtest_testing($examtest_testing, $this->user);

        // Delete the current course to make sure there is no data.
        delete_course($this->course, false);

        // Restore the backup.
        $newcourse = $this->getDataGenerator()->create_course();
        $this->restore_examtest_testing($backupid, $newcourse, $this->user);

        // Verify.
        $modules = get_fast_modinfo($newcourse->id)->get_instances_of('examtest_testing');
        $module = reset($modules);
        $this->assertCount(1, examtest_testing_get_user_attempts($module->instance, $this->student->id));
        $this->assertCount(3, \examtest_testing\question\bank\qbank_helper::get_question_structure(
                $module->instance, $module->context));
    }

    /**
     * Test pre 4.0 examtest_testing restore for regular questions.
     *
     * Also, for efficiency, tests restore of the review options.
     *
     * @covers \restore_examtest_testing_activity_structure_step::process_examtest_testing_question_legacy_instance
     */
    public function test_pre_4_examtest_testing_restore_for_regular_questions(): void {
        global $USER, $DB;
        $this->resetAfterTest();
        $backupid = 'abc';
        $backuppath = make_backup_temp_directory($backupid);
        get_file_packer('application/vnd.moodle.backup')->extract_to_pathname(
            __DIR__ . "/fixtures/moodle_28_examtest_testing.mbz", $backuppath);

        // Do the restore to new course with default settings.
        $categoryid = $DB->get_field_sql("SELECT MIN(id) FROM {course_categories}");
        $newcourseid = \restore_dbops::create_new_course('Test fullname', 'Test shortname', $categoryid);
        $rc = new \restore_controller($backupid, $newcourseid, \backup::INTERACTIVE_NO, \backup::MODE_GENERAL, $USER->id,
            \backup::TARGET_NEW_COURSE);

        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        // Get the information about the resulting course and check that it is set up correctly.
        $modinfo = get_fast_modinfo($newcourseid);
        $examtest_testing = array_values($modinfo->get_instances_of('examtest_testing'))[0];
        $examtest_testingobj = \examtest_testing\examtest_testing_settings::create($examtest_testing->instance);
        $structure = structure::create_for_examtest_testing($examtest_testingobj);

        // Verify the restored review options setting.
        $this->assertEquals(display_options::DURING |
                    display_options::IMMEDIATELY_AFTER |
                    display_options::LATER_WHILE_OPEN |
                    display_options::AFTER_CLOSE, $examtest_testingobj->get_examtest_testing()->reviewmaxmarks);

        // Are the correct slots returned?
        $slots = $structure->get_slots();
        $this->assertCount(2, $slots);

        $examtest_testingobj->preload_questions();
        $examtest_testingobj->load_questions();
        $questions = $examtest_testingobj->get_questions();
        $this->assertCount(2, $questions);

        // Count the questions in examtest_testing qbank.
        $this->assertEquals(2, $this->question_count($examtest_testingobj->get_context()->id));
    }

    /**
     * Test pre 4.0 examtest_testing restore for random questions.
     *
     * @covers \restore_examtest_testing_activity_structure_step::process_examtest_testing_question_legacy_instance
     */
    public function test_pre_4_examtest_testing_restore_for_random_questions(): void {
        global $USER, $DB;
        $this->resetAfterTest();

        $backupid = 'abc';
        $backuppath = make_backup_temp_directory($backupid);
        get_file_packer('application/vnd.moodle.backup')->extract_to_pathname(
            __DIR__ . "/fixtures/random_by_tag_examtest_testing.mbz", $backuppath);

        // Do the restore to new course with default settings.
        $categoryid = $DB->get_field_sql("SELECT MIN(id) FROM {course_categories}");
        $newcourseid = \restore_dbops::create_new_course('Test fullname', 'Test shortname', $categoryid);
        $rc = new \restore_controller($backupid, $newcourseid, \backup::INTERACTIVE_NO, \backup::MODE_GENERAL, $USER->id,
            \backup::TARGET_NEW_COURSE);

        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        // Get the information about the resulting course and check that it is set up correctly.
        $modinfo = get_fast_modinfo($newcourseid);
        $examtest_testing = array_values($modinfo->get_instances_of('examtest_testing'))[0];
        $examtest_testingobj = \examtest_testing\examtest_testing_settings::create($examtest_testing->instance);
        $structure = structure::create_for_examtest_testing($examtest_testingobj);

        // Are the correct slots returned?
        $slots = $structure->get_slots();
        $this->assertCount(1, $slots);

        $examtest_testingobj->preload_questions();
        $examtest_testingobj->load_questions();
        $questions = $examtest_testingobj->get_questions();
        $this->assertCount(1, $questions);

        // Count the questions for course question bank.
        $this->assertEquals(6, $this->question_count(\context_course::instance($newcourseid)->id));
        $this->assertEquals(6, $this->question_count(\context_course::instance($newcourseid)->id,
            "AND q.qtype <> 'random'"));

        // Count the questions in examtest_testing qbank.
        $this->assertEquals(0, $this->question_count($examtest_testingobj->get_context()->id));
    }

    /**
     * Test pre 4.0 examtest_testing restore for random question tags.
     *
     * @covers \restore_examtest_testing_activity_structure_step::process_examtest_testing_question_legacy_instance
     */
    public function test_pre_4_examtest_testing_restore_for_random_question_tags(): void {
        global $USER, $DB;
        $this->resetAfterTest();
        $randomtags = [
            '1' => ['first question', 'one', 'number one'],
            '2' => ['first question', 'one', 'number one'],
            '3' => ['one', 'number one', 'second question'],
        ];
        $backupid = 'abc';
        $backuppath = make_backup_temp_directory($backupid);
        get_file_packer('application/vnd.moodle.backup')->extract_to_pathname(
            __DIR__ . "/fixtures/moodle_311_examtest_testing.mbz", $backuppath);

        // Do the restore to new course with default settings.
        $categoryid = $DB->get_field_sql("SELECT MIN(id) FROM {course_categories}");
        $newcourseid = \restore_dbops::create_new_course('Test fullname', 'Test shortname', $categoryid);
        $rc = new \restore_controller($backupid, $newcourseid, \backup::INTERACTIVE_NO, \backup::MODE_GENERAL, $USER->id,
            \backup::TARGET_NEW_COURSE);

        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        // Get the information about the resulting course and check that it is set up correctly.
        $modinfo = get_fast_modinfo($newcourseid);
        $examtest_testing = array_values($modinfo->get_instances_of('examtest_testing'))[0];
        $examtest_testingobj = \examtest_testing\examtest_testing_settings::create($examtest_testing->instance);
        $structure = \examtest_testing\structure::create_for_examtest_testing($examtest_testingobj);

        // Count the questions in examtest_testing qbank.
        $context = \context_module::instance(get_coursemodule_from_instance("examtest_testing", $examtest_testingobj->get_examtest_testingid(), $newcourseid)->id);
        $this->assertEquals(2, $this->question_count($context->id));

        // Are the correct slots returned?
        $slots = $structure->get_slots();
        $this->assertCount(3, $slots);

        // Check if the tags match with the actual restored data.
        foreach ($slots as $slot) {
            $setreference = $DB->get_record('question_set_references',
                ['itemid' => $slot->id, 'component' => 'examtest_testing', 'questionarea' => 'slot']);
            $filterconditions = json_decode($setreference->filtercondition);
            $tags = [];
            foreach ($filterconditions->tags as $tagstring) {
                $tag = explode(',', $tagstring);
                $tags[] = $tag[1];
            }
            $this->assertEquals([], array_diff($randomtags[$slot->slot], $tags));
        }

    }

    /**
     * Test pre 4.0 examtest_testing restore for random question used on multiple examtest_testingzes.
     *
     * @covers \restore_examtest_testing_activity_structure_step::process_examtest_testing_question_legacy_instance
     */
    public function test_pre_4_examtest_testing_restore_shared_random_question(): void {
        global $USER, $DB;
        $this->resetAfterTest();

        $backupid = 'abc';
        $backuppath = make_backup_temp_directory($backupid);
        get_file_packer('application/vnd.moodle.backup')->extract_to_pathname(
                __DIR__ . "/fixtures/pre-40-shared-random-question.mbz", $backuppath);

        // Do the restore to new course with default settings.
        $categoryid = $DB->get_field_sql("SELECT MIN(id) FROM {course_categories}");
        $newcourseid = \restore_dbops::create_new_course('Test fullname', 'Test shortname', $categoryid);
        $rc = new \restore_controller($backupid, $newcourseid, \backup::INTERACTIVE_NO, \backup::MODE_GENERAL, $USER->id,
                \backup::TARGET_NEW_COURSE);

        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        // Get the information about the resulting course and check that it is set up correctly.
        // Each examtest_testing should contain an instance of the random question.
        $modinfo = get_fast_modinfo($newcourseid);
        $examtest_testingzes = $modinfo->get_instances_of('examtest_testing');
        $this->assertCount(2, $examtest_testingzes);
        foreach ($examtest_testingzes as $examtest_testing) {
            $examtest_testingobj = \examtest_testing\examtest_testing_settings::create($examtest_testing->instance);
            $structure = structure::create_for_examtest_testing($examtest_testingobj);

            // Are the correct slots returned?
            $slots = $structure->get_slots();
            $this->assertCount(1, $slots);

            $examtest_testingobj->preload_questions();
            $examtest_testingobj->load_questions();
            $questions = $examtest_testingobj->get_questions();
            $this->assertCount(1, $questions);
        }

        // Count the questions for course question bank.
        // We should have a single question, the random question should have been deleted after the restore.
        $this->assertEquals(1, $this->question_count(\context_course::instance($newcourseid)->id));
        $this->assertEquals(1, $this->question_count(\context_course::instance($newcourseid)->id,
                "AND q.qtype <> 'random'"));

        // Count the questions in examtest_testing qbank.
        $this->assertEquals(0, $this->question_count($examtest_testingobj->get_context()->id));
    }

    /**
     * Ensure that question slots are correctly backed up and restored with all properties.
     *
     * @covers \backup_examtest_testing_activity_structure_step::define_structure()
     * @return void
     */
    public function test_backup_restore_question_slots(): void {
        $this->resetAfterTest(true);

        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();

        $user1 = $this->getDataGenerator()->create_and_enrol($course1, 'editingteacher');
        $this->getDataGenerator()->enrol_user($user1->id, $course2->id, 'editingteacher');

        // Make a examtest_testing.
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');

        $examtest_testing = $examtest_testinggenerator->create_instance(['course' => $course1->id, 'questionsperpage' => 0, 'grade' => 100.0,
                'sumgrades' => 3]);

        // Create some fixed and random questions.
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');

        $cat = $questiongenerator->create_question_category();
        $saq = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);
        $numq = $questiongenerator->create_question('numerical', null, ['category' => $cat->id]);
        $matchq = $questiongenerator->create_question('match', null, ['category' => $cat->id]);
        $randomcat = $questiongenerator->create_question_category();
        $questiongenerator->create_question('shortanswer', null, ['category' => $randomcat->id]);
        $questiongenerator->create_question('numerical', null, ['category' => $randomcat->id]);
        $questiongenerator->create_question('match', null, ['category' => $randomcat->id]);

        // Add them to the examtest_testing.
        examtest_testing_add_examtest_testing_question($saq->id, $examtest_testing, 1, 3);
        examtest_testing_add_examtest_testing_question($numq->id, $examtest_testing, 2, 2);
        examtest_testing_add_examtest_testing_question($matchq->id, $examtest_testing, 3, 1);
        $this->add_random_questions($examtest_testing->id, 3, $randomcat->id, 2);

        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id, $user1->id);
        $originalstructure = \examtest_testing\structure::create_for_examtest_testing($examtest_testingobj);

        // Set one slot to a non-default display number.
        $originalslots = $originalstructure->get_slots();
        $firstslot = reset($originalslots);
        $originalstructure->update_slot_display_number($firstslot->id, rand(5, 10));

        // Set one slot to requireprevious.
        $lastslot = end($originalslots);
        $originalstructure->update_question_dependency($lastslot->id, true);

        // Backup and restore the examtest_testing.
        $backupid = $this->backup_examtest_testing($examtest_testing, $user1);
        $this->restore_examtest_testing($backupid, $course2, $user1);

        // Ensure the restored slots match the original slots.
        $modinfo = get_fast_modinfo($course2);
        $examtest_testingzes = $modinfo->get_instances_of('examtest_testing');
        $restoredexamtest_testing = reset($examtest_testingzes);
        $restoredexamtest_testingobj = examtest_testing_settings::create($restoredexamtest_testing->instance, $user1->id);
        $restoredstructure = \examtest_testing\structure::create_for_examtest_testing($restoredexamtest_testingobj);
        $restoredslots = array_values($restoredstructure->get_slots());
        $originalstructure = \examtest_testing\structure::create_for_examtest_testing($examtest_testingobj);
        $originalslots = array_values($originalstructure->get_slots());
        foreach ($restoredslots as $key => $restoredslot) {
            $originalslot = $originalslots[$key];
            $this->assertEquals($originalslot->examtest_testingid, $examtest_testing->id);
            $this->assertEquals($restoredslot->examtest_testingid, $restoredexamtest_testing->instance);
            $this->assertEquals($originalslot->slot, $restoredslot->slot);
            $this->assertEquals($originalslot->page, $restoredslot->page);
            $this->assertEquals($originalslot->displaynumber, $restoredslot->displaynumber);
            $this->assertEquals($originalslot->requireprevious, $restoredslot->requireprevious);
            $this->assertEquals($originalslot->maxmark, $restoredslot->maxmark);
        }
    }

    /**
     * Test pre 4.3 examtest_testing restore for random question filter conditions.
     *
     * @covers \restore_question_set_reference_data_trait::process_question_set_reference
     */
    public function test_pre_43_examtest_testing_restore_for_random_question_filtercondition(): void {
        global $USER, $DB;
        $this->resetAfterTest();
        $backupid = 'abc';
        $backuppath = make_backup_temp_directory($backupid);
        get_file_packer('application/vnd.moodle.backup')->extract_to_pathname(
                __DIR__ . "/fixtures/moodle_42_random_question.mbz", $backuppath);

        // Do the restore to new course with default settings.
        $categoryid = $DB->get_field_sql("SELECT MIN(id) FROM {course_categories}");
        $newcourseid = \restore_dbops::create_new_course('Test fullname', 'Test shortname', $categoryid);
        $rc = new \restore_controller($backupid, $newcourseid, \backup::INTERACTIVE_NO, \backup::MODE_GENERAL, $USER->id,
                \backup::TARGET_NEW_COURSE);

        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        // Get the information about the resulting course and check that it is set up correctly.
        $modinfo = get_fast_modinfo($newcourseid);
        $examtest_testing = array_values($modinfo->get_instances_of('examtest_testing'))[0];
        $examtest_testingobj = \examtest_testing\examtest_testing_settings::create($examtest_testing->instance);
        $structure = \examtest_testing\structure::create_for_examtest_testing($examtest_testingobj);

        // Count the questions in examtest_testing qbank.
        $context = \context_module::instance(get_coursemodule_from_instance("examtest_testing", $examtest_testingobj->get_examtest_testingid(), $newcourseid)->id);
        $this->assertEquals(2, $this->question_count($context->id));

        // Are the correct slots returned?
        $slots = $structure->get_slots();
        $this->assertCount(1, $slots);

        // Check that the filtercondition now matches the 4.3 structure.
        foreach ($slots as $slot) {
            $setreference = $DB->get_record('question_set_references',
                    ['itemid' => $slot->id, 'component' => 'examtest_testing', 'questionarea' => 'slot']);
            $filterconditions = json_decode($setreference->filtercondition, true);
            $this->assertArrayHasKey('cat', $filterconditions);
            $this->assertArrayHasKey('jointype', $filterconditions);
            $this->assertArrayHasKey('qpage', $filterconditions);
            $this->assertArrayHasKey('qperpage', $filterconditions);
            $this->assertArrayHasKey('filter', $filterconditions);
            $this->assertArrayHasKey('category', $filterconditions['filter']);
            $this->assertArrayHasKey('qtagids', $filterconditions['filter']);
            $this->assertArrayHasKey('filteroptions', $filterconditions['filter']['category']);
            $this->assertArrayHasKey('includesubcategories', $filterconditions['filter']['category']['filteroptions']);

            // MDL-79708: Bad filter conversion check.
            $this->assertArrayNotHasKey('includesubcategories', $filterconditions['filter']['category']);

            $this->assertArrayNotHasKey('questioncategoryid', $filterconditions);
            $this->assertArrayNotHasKey('tags', $filterconditions);
            $expectedtags = \core_tag_tag::get_by_name_bulk(1, ['foo', 'bar']);
            $expectedtagids = array_values(array_map(fn($expectedtag) => $expectedtag->id, $expectedtags));
            $this->assertEquals($expectedtagids, $filterconditions['filter']['qtagids']['values']);
            $expectedcategory = $DB->get_record('question_categories', ['idnumber' => 'RAND']);
            $this->assertEquals($expectedcategory->id, $filterconditions['filter']['category']['values'][0]);
            $expectedcat = implode(',', [$expectedcategory->id, $expectedcategory->contextid]);
            $this->assertEquals($expectedcat, $filterconditions['cat']);

            // MDL-79708: Try to convert already converted filter.
            $filterconditionsold = $filterconditions;
            $filterconditions = question_reference_manager::convert_legacy_set_reference_filter_condition($filterconditions);
            // Check that the filtercondition didn't change.
            $this->assertEquals($filterconditionsold, $filterconditions);

            // MDL-79708: Try to convert a filter with previously bad conversion.
            $filterconditions['filter']['category']['includesubcategories'] = 0;
            unset($filterconditions['filter']['category']['filteroptions']);
            $filterconditions = question_reference_manager::convert_legacy_set_reference_filter_condition($filterconditions);
            $this->assertEquals($filterconditionsold, $filterconditions);
        }
    }
}
