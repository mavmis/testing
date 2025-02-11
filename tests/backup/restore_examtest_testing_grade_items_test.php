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

use core_question_generator;
use examtest_testing_generator;
use restore_date_testcase;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . "/phpunit/classes/restore_date_testcase.php");

/**
 * Test of backup and restore of examtest_testing grade items.
 *
 * @package   examtest_testing
 * @copyright 2023 The Open University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \backup_examtest_testing_activity_structure_step
 * @covers    \restore_examtest_testing_activity_structure_step
 */
final class restore_examtest_testing_grade_items_test extends restore_date_testcase {

    public function test_restore_examtest_testing_grade_items(): void {
        global $DB;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        /** @var examtest_testing_generator $examtest_testinggen */
        $examtest_testinggen = $this->getDataGenerator()->get_plugin_generator('examtest_testing');
        /** @var core_question_generator $questiongenerator */
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');

        // Create a examtest_testing with two grade items.
        $course = $generator->create_course();
        $examtest_testing = $examtest_testinggen->create_instance(['course' => $course->id]);
        $listeninggrade = $examtest_testinggen->create_grade_item(['examtest_testingid' => $examtest_testing->id, 'name' => 'Listening']);
        $readinggrade = $examtest_testinggen->create_grade_item(['examtest_testingid' => $examtest_testing->id, 'name' => 'Reading']);

        // Add two questions to the examtest_testing.
        $cat = $questiongenerator->create_question_category();
        $saq1 = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);
        $saq2 = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);
        examtest_testing_add_examtest_testing_question($saq1->id, $examtest_testing, 0, 1);
        examtest_testing_add_examtest_testing_question($saq2->id, $examtest_testing, 0, 1);

        // Set one of the question to use a grade item.
        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id);
        $structure = $examtest_testingobj->get_structure();
        $structure->update_slot_grade_item($structure->get_slot_by_number(2), $readinggrade->id);
        $examtest_testingobj->get_grade_calculator()->recompute_examtest_testing_sumgrades();

        // Back up and restore the course.
        $newcourseid = $this->backup_and_restore($course);

        // Verify the grade items were copied over.
        $newexamtest_testing = $DB->get_record('examtest_testing', ['course' => $newcourseid]);
        $examtest_testingobj = examtest_testing_settings::create($newexamtest_testing->id);
        $structure = $examtest_testingobj->get_structure();
        $examtest_testinggradeitems = array_values($structure->get_grade_items());

        // Check the grade items are right in the restored examtest_testing.
        $this->assertEquals(
            [
                (object) ['id' => reset($examtest_testinggradeitems)->id, 'examtest_testingid' => $newexamtest_testing->id, 'sortorder' => 1, 'name' => 'Listening'],
                (object) ['id' => end($examtest_testinggradeitems)->id, 'examtest_testingid' => $newexamtest_testing->id, 'sortorder' => 2, 'name' => 'Reading'],
            ],
            array_values($examtest_testinggradeitems),
        );

        // Verify that each slot uses the right grade item.
        $this->assertNull($structure->get_slot_by_number(1)->examtest_testinggradeitemid);
        $this->assertEquals(end($examtest_testinggradeitems)->id, $structure->get_slot_by_number(2)->examtest_testinggradeitemid);
    }
}
