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
use examtest_testing\examtest_testing_attempt;
use examtest_testing\examtest_testing_settings;

/**
 * Helper trait for examtest_testing question unit tests.
 *
 * This trait helps to execute different tests for examtest_testing, for example if it needs to create a examtest_testing, add question
 * to the question, add random quetion to the examtest_testing, do a backup or restore.
 *
 * @package    examtest_testing
 * @category   test
 * @copyright  2021 Catalyst IT Australia Pty Ltd
 * @author     Safat Shahin <safatshahin@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait examtest_testing_question_helper_test_trait {

    /** @var \stdClass $course Test course to contain examtest_testing. */
    protected $course;

    /** @var \stdClass $examtest_testing A test examtest_testing. */
    protected $examtest_testing;

    /** @var \stdClass $user A test logged-in user. */
    protected $user;

    /**
     * Create a test examtest_testing for the specified course.
     *
     * @param \stdClass $course
     * @return  \stdClass
     */
    protected function create_test_examtest_testing(\stdClass $course): \stdClass {

        /** @var examtest_testing_generator $examtest_testinggenerator */
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');

        return $examtest_testinggenerator->create_instance([
            'course' => $course->id,
            'questionsperpage' => 0,
            'grade' => 100.0,
            'sumgrades' => 2,
        ]);
    }

    /**
     * Helper method to add regular questions in examtest_testing.
     *
     * @param component_generator_base $questiongenerator
     * @param \stdClass $examtest_testing
     * @param array $override
     */
    protected function add_two_regular_questions($questiongenerator, \stdClass $examtest_testing, $override = null): void {
        // Create a couple of questions.
        $cat = $questiongenerator->create_question_category($override);

        $saq = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);
        // Create another version.
        $questiongenerator->update_question($saq);
        examtest_testing_add_examtest_testing_question($saq->id, $examtest_testing);
        $numq = $questiongenerator->create_question('numerical', null, ['category' => $cat->id]);
        // Create two version.
        $questiongenerator->update_question($numq);
        $questiongenerator->update_question($numq);
        examtest_testing_add_examtest_testing_question($numq->id, $examtest_testing);
    }

    /**
     * Helper method to add random question to examtest_testing.
     *
     * @param component_generator_base $questiongenerator
     * @param \stdClass $examtest_testing
     * @param array $override
     */
    protected function add_one_random_question($questiongenerator, \stdClass $examtest_testing, $override = []): void {
        // Create a random question.
        $cat = $questiongenerator->create_question_category($override);
        $questiongenerator->create_question('truefalse', null, ['category' => $cat->id]);
        $questiongenerator->create_question('essay', null, ['category' => $cat->id]);
        $this->add_random_questions($examtest_testing->id, 0, $cat->id, 1);
    }

    /**
     * Attempt questions for a examtest_testing and user.
     *
     * @param \stdClass $examtest_testing examtest_testing to attempt.
     * @param \stdClass $user A user to attempt the examtest_testing.
     * @param int $attemptnumber
     * @return array
     */
    protected function attempt_examtest_testing(\stdClass $examtest_testing, \stdClass $user, $attemptnumber = 1): array {
        $this->setUser($user);

        $starttime = time();
        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id, $user->id);

        $quba = question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
        $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);

        // Start the attempt.
        $attempt = examtest_testing_create_attempt($examtest_testingobj, $attemptnumber, null, $starttime, false, $user->id);
        examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, $attemptnumber, $starttime);
        examtest_testing_attempt_save_started($examtest_testingobj, $quba, $attempt);

        // Finish the attempt.
        $attemptobj = examtest_testing_attempt::create($attempt->id);
        $attemptobj->process_finish($starttime, false);

        $this->setUser();
        return [$examtest_testingobj, $quba, $attemptobj];
    }

    /**
     * A helper method to backup test examtest_testing.
     *
     * @param \stdClass $examtest_testing examtest_testing to attempt.
     * @param \stdClass $user A user to attempt the examtest_testing.
     * @return string A backup ID ready to be restored.
     */
    protected function backup_examtest_testing(\stdClass $examtest_testing, \stdClass $user): string {
        global $CFG;

        // Get the necessary files to perform backup and restore.
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

        $backupid = 'test-question-backup-restore';

        $bc = new backup_controller(backup::TYPE_1ACTIVITY, $examtest_testing->cmid, backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO, backup::MODE_GENERAL, $user->id);
        $bc->execute_plan();

        $results = $bc->get_results();
        $file = $results['backup_destination'];
        $fp = get_file_packer('application/vnd.moodle.backup');
        $filepath = $CFG->dataroot . '/temp/backup/' . $backupid;
        $file->extract_to_pathname($fp, $filepath);
        $bc->destroy();

        return $backupid;
    }

    /**
     * A helper method to restore provided backup.
     *
     * @param string $backupid Backup ID to restore.
     * @param stdClass $course
     * @param stdClass $user
     */
    protected function restore_examtest_testing(string $backupid, stdClass $course, stdClass $user): void {
        $rc = new restore_controller($backupid, $course->id,
            backup::INTERACTIVE_NO, backup::MODE_GENERAL, $user->id, backup::TARGET_CURRENT_ADDING);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
    }

    /**
     * A helper method to emulate duplication of the examtest_testing.
     *
     * @param stdClass $course
     * @param stdClass $examtest_testing
     * @return \cm_info|null
     */
    protected function duplicate_examtest_testing($course, $examtest_testing): ?\cm_info {
        return duplicate_module($course, get_fast_modinfo($course)->get_cm($examtest_testing->cmid));
    }

    /**
     * Add random questions to a examtest_testing, with a filter condition based on a category ID.
     *
     * @param int $examtest_testingid The examtest_testing to add the questions to.
     * @param int $page The page number to add the questions to.
     * @param int $categoryid The category ID to use for the filter condition.
     * @param int $number The number of questions to add.
     * @return void
     */
    protected function add_random_questions(int $examtest_testingid, int $page, int $categoryid, int $number): void {
        $examtest_testingobj = examtest_testing_settings::create($examtest_testingid);
        $structure = $examtest_testingobj->get_structure();
        $filtercondition = [
            'filter' => [
                'category' => [
                    'jointype' => \qbank_managecategories\category_condition::JOINTYPE_DEFAULT,
                    'values' => [$categoryid],
                    'filteroptions' => ['includesubcategories' => false],
                ],
            ],
        ];
        $structure->add_random_questions($page, $number, $filtercondition);
    }
}
