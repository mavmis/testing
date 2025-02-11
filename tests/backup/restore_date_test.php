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

namespace examtest_testing\backup;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . "/phpunit/classes/restore_date_testcase.php");

/**
 * Restore date tests.
 *
 * @package    examtest_testing
 * @copyright  2017 onwards Ankit Agarwal <ankit.agrr@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_date_test extends \restore_date_testcase {

    /**
     * Test restore dates.
     */
    public function test_restore_dates(): void {
        global $DB, $USER;

        // Create examtest_testing data.
        $record = ['timeopen' => 100, 'timeclose' => 100, 'timemodified' => 100, 'tiemcreated' => 100, 'questionsperpage' => 0,
            'grade' => 100.0, 'sumgrades' => 2];
        list($course, $examtest_testing) = $this->create_course_and_module('examtest_testing', $record);

        // Create questions.
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $questiongenerator->create_question_category();
        $saq = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);
        // Add to the examtest_testing.
        examtest_testing_add_examtest_testing_question($saq->id, $examtest_testing);

        // Create an attempt.
        $timestamp = 100;
        $examtest_testingobj = \examtest_testing\examtest_testing_settings::create($examtest_testing->id);
        $attempt = examtest_testing_create_attempt($examtest_testingobj, 1, false, $timestamp, false);
        $quba = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
        $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);
        examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, 1, $timestamp);
        examtest_testing_attempt_save_started($examtest_testingobj, $quba, $attempt);

        // examtest_testing grade.
        $grade = new \stdClass();
        $grade->examtest_testing = $examtest_testing->id;
        $grade->userid = $USER->id;
        $grade->grade = 8.9;
        $grade->timemodified = $timestamp;
        $grade->id = $DB->insert_record('examtest_testing_grades', $grade);

        // User override.
        $override = (object)[
            'examtest_testing' => $examtest_testing->id,
            'groupid' => 0,
            'userid' => $USER->id,
            'sortorder' => 1,
            'timeopen' => 100,
            'timeclose' => 200
        ];
        $DB->insert_record('examtest_testing_overrides', $override);

        // Set time fields to a constant for easy validation.
        $DB->set_field('examtest_testing_attempts', 'timefinish', $timestamp);

        // Do backup and restore.
        $newcourseid = $this->backup_and_restore($course);
        $newexamtest_testing = $DB->get_record('examtest_testing', ['course' => $newcourseid]);

        $this->assertFieldsNotRolledForward($examtest_testing, $newexamtest_testing, ['timecreated', 'timemodified']);
        $props = ['timeclose', 'timeopen'];
        $this->assertFieldsRolledForward($examtest_testing, $newexamtest_testing, $props);

        $newattempt = $DB->get_record('examtest_testing_attempts', ['examtest_testing' => $newexamtest_testing->id]);
        $newoverride = $DB->get_record('examtest_testing_overrides', ['examtest_testing' => $newexamtest_testing->id]);
        $newgrade = $DB->get_record('examtest_testing_grades', ['examtest_testing' => $newexamtest_testing->id]);

        // Attempt time checks.
        $diff = $this->get_diff();
        $this->assertEquals($timestamp, $newattempt->timemodified);
        $this->assertEquals($timestamp, $newattempt->timefinish);
        $this->assertEquals($timestamp, $newattempt->timestart);
        $this->assertEquals($timestamp + $diff, $newattempt->timecheckstate); // Should this be rolled?

        // examtest_testing override time checks.
        $diff = $this->get_diff();
        $this->assertEquals($override->timeopen + $diff, $newoverride->timeopen);
        $this->assertEquals($override->timeclose + $diff, $newoverride->timeclose);

        // examtest_testing grade time checks.
        $this->assertEquals($grade->timemodified, $newgrade->timemodified);
    }
}
