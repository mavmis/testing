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
namespace examtest_testing_statistics;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/exam/test/testing/tests/examtest_testing_question_helper_test_trait.php');

use core\task\manager;
use examtest_testing_statistics\task\recalculate;
use examtest_testing_statistics\tests\statistics_helper;
use examtest_testing_statistics\tests\statistics_test_trait;

/**
 * Unit tests for attempt_deleted observer
 *
 * @package   examtest_testing_statistics
 * @copyright 2023 onwards Catalyst IT EU {@link https://catalyst-eu.net}
 * @author    Mark Johnson <mark.johnson@catalyst-eu.net>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \examtest_testing_statistics\hook_callbacks::examtest_testing_attempt_submitted_or_deleted
 */
class examtest_testing_attempt_deleted_test extends \advanced_testcase {
    use \examtest_testing_question_helper_test_trait;
    use statistics_test_trait;

    /**
     * Deleting an attempt should queue the recalculation task for that examtest_testing in 1 hour's time.
     *
     * @return void
     */
    public function test_queue_task_on_deletion(): void {
        [$user, $examtest_testing] = $this->create_test_data();
        $this->attempt_examtest_testing($examtest_testing, $user);
        [, , $attempt] = $this->attempt_examtest_testing($examtest_testing, $user, 2);
        statistics_helper::run_pending_recalculation_tasks(true);

        $tasks = manager::get_adhoc_tasks(recalculate::class);
        $this->assertEmpty($tasks);

        examtest_testing_delete_attempt($attempt->get_attemptid(), $examtest_testing);

        $tasks = manager::get_adhoc_tasks(recalculate::class);
        $this->assertCount(1, $tasks);
        $task = reset($tasks);
        $this->assert_task_is_queued_for_examtest_testing($task, $examtest_testing);
    }

    /**
     * Deleting multiple attempts of the same examtest_testing should only queue one instance of the task.
     *
     * @return void
     */
    public function test_queue_single_task_for_multiple_deletions(): void {
        [$user1, $examtest_testing] = $this->create_test_data();
        $user2 = $this->getDataGenerator()->create_user();
        $this->attempt_examtest_testing($examtest_testing, $user1);
        [, , $attempt1] = $this->attempt_examtest_testing($examtest_testing, $user1, 2);
        $this->attempt_examtest_testing($examtest_testing, $user2);
        [, , $attempt2] = $this->attempt_examtest_testing($examtest_testing, $user2, 2);
        statistics_helper::run_pending_recalculation_tasks(true);

        $tasks = manager::get_adhoc_tasks(recalculate::class);
        $this->assertEmpty($tasks);

        examtest_testing_delete_attempt($attempt1->get_attemptid(), $examtest_testing);
        examtest_testing_delete_attempt($attempt2->get_attemptid(), $examtest_testing);

        $tasks = manager::get_adhoc_tasks(recalculate::class);
        $this->assertCount(1, $tasks);
        $task = reset($tasks);
        $this->assert_task_is_queued_for_examtest_testing($task, $examtest_testing);
    }

    /**
     * Deleting another attempt after processing the task should queue a new task.
     *
     * @return void
     */
    public function test_queue_new_task_after_processing(): void {
        [$user1, $examtest_testing, $course] = $this->create_test_data();
        $user2 = $this->getDataGenerator()->create_user();
        $this->attempt_examtest_testing($examtest_testing, $user1);
        [, , $attempt1] = $this->attempt_examtest_testing($examtest_testing, $user1, 2);
        $this->attempt_examtest_testing($examtest_testing, $user2);
        [, , $attempt2] = $this->attempt_examtest_testing($examtest_testing, $user2, 2);
        statistics_helper::run_pending_recalculation_tasks(true);

        $tasks = manager::get_adhoc_tasks(recalculate::class);
        $this->assertEmpty($tasks);

        examtest_testing_delete_attempt($attempt1->get_attemptid(), $examtest_testing);

        $tasks = manager::get_adhoc_tasks(recalculate::class);
        $this->assertCount(1, $tasks);

        $this->expectOutputRegex("~Re-calculating statistics for examtest_testing {$examtest_testing->name} \({$examtest_testing->id}\) " .
            "from course {$course->shortname} \({$course->id}\) with 3 attempts~");
        statistics_helper::run_pending_recalculation_tasks();

        $tasks = manager::get_adhoc_tasks(recalculate::class);
        $this->assertEmpty($tasks);

        examtest_testing_delete_attempt($attempt2->get_attemptid(), $examtest_testing);

        $tasks = manager::get_adhoc_tasks(recalculate::class);
        $this->assertCount(1, $tasks);

        $task = reset($tasks);
        $this->assert_task_is_queued_for_examtest_testing($task, $examtest_testing);
    }

    /**
     * Deleting attempts from different examtest_testingzes will queue a task for each.
     *
     * @return void
     */
    public function test_queue_separate_tasks_for_multiple_examtest_testingzes(): void {
        [$user1, $examtest_testing1] = $this->create_test_data();
        [$user2, $examtest_testing2] = $this->create_test_data();
        $this->attempt_examtest_testing($examtest_testing1, $user1);
        [, , $attempt1] = $this->attempt_examtest_testing($examtest_testing1, $user1, 2);
        $this->attempt_examtest_testing($examtest_testing2, $user2);
        [, , $attempt2] = $this->attempt_examtest_testing($examtest_testing2, $user2, 2);
        statistics_helper::run_pending_recalculation_tasks(true);

        $tasks = manager::get_adhoc_tasks(recalculate::class);
        $this->assertEmpty($tasks);

        examtest_testing_delete_attempt($attempt1->get_attemptid(), $examtest_testing1);
        examtest_testing_delete_attempt($attempt2->get_attemptid(), $examtest_testing2);

        $tasks = manager::get_adhoc_tasks(recalculate::class);
        $this->assertCount(2, $tasks);
        $task1 = array_shift($tasks);
        $this->assert_task_is_queued_for_examtest_testing($task1, $examtest_testing1);
        $task2 = array_shift($tasks);
        $this->assert_task_is_queued_for_examtest_testing($task2, $examtest_testing2);
    }
}
