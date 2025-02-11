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

use core\progress\none;
use examtest_testing\grade_calculator;
use examtest_testing\examtest_testing_settings;

/**
 * Unit tests for examtest_testing_statistics\event\observer\slots_updated
 *
 * @package   examtest_testing_statistics
 * @copyright 2023 onwards Catalyst IT EU {@link https://catalyst-eu.net}
 * @author    Mark Johnson <mark.johnson@catalyst-eu.net>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \examtest_testing_statistics\examtest_testing_structure_modified
 */
class examtest_testing_structure_modified_test extends \advanced_testcase {
    use \examtest_testing_question_helper_test_trait;

    /**
     * Clear the statistics cache for a examtest_testing when it structure is modified.
     *
     * When recompute_examtest_testing_sumgrades() is called, it should trigger this plugin's examtest_testing_structure_modified callback
     * which clears the statistics cache for the examtest_testing.
     *
     * @return void
     */
    public function test_clear_cache_on_structure_modified(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create and attempt a examtest_testing.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $examtest_testing = $this->create_test_examtest_testing($course);
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category();
        $question = $questiongenerator->create_question('match', null, ['category' => $category->id]);
        $questiongenerator->update_question($question);
        examtest_testing_add_examtest_testing_question($question->id, $examtest_testing);
        [, , $attempt] = $this->attempt_examtest_testing($examtest_testing, $user);

        // Run the statistics calculation to prime the cache.
        $report = new \examtest_testing_statistics_report();
        $questions = $report->load_and_initialise_questions_for_calculations($examtest_testing);
        $report->get_all_stats_and_analysis(
            $examtest_testing,
            $examtest_testing->grademethod,
            \question_attempt::ALL_TRIES,
            new \core\dml\sql_join(),
            $questions,
            new none(),
        );

        $hashcode = examtest_testing_statistics_qubaids_condition($examtest_testing->id, new \core\dml\sql_join(), $examtest_testing->grademethod)->get_hash_code();

        $this->assertTrue($DB->record_exists('examtest_testing_statistics', ['hashcode' => $hashcode]));
        $this->assertTrue($DB->record_exists('question_statistics', ['hashcode' => $hashcode]));
        $this->assertTrue($DB->record_exists('question_response_analysis', ['hashcode' => $hashcode]));

        // Recompute sumgrades, which triggers the examtest_testing_structure_modified callback.
        grade_calculator::create($attempt->get_examtest_testingobj())->recompute_examtest_testing_sumgrades();

        $this->assertFalse($DB->record_exists('examtest_testing_statistics', ['hashcode' => $hashcode]));
        $this->assertFalse($DB->record_exists('question_statistics', ['hashcode' => $hashcode]));
        $this->assertFalse($DB->record_exists('question_response_analysis', ['hashcode' => $hashcode]));
    }
}
