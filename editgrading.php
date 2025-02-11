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
 * Page to edit complex grading setups for examtest_testingzes
 *
 * For examtest_testingzes with basic grading, everything can be done on edit.php.
 * However, more advanced options are possible, if you come to this
 * separate page.
 *
 * @package   examtest_testing
 * @copyright 2023 The Open University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use examtest_testing\output\edit_grading_page;
use examtest_testing\output\edit_nav_actions;
use examtest_testing\examtest_testing_settings;

// The require_login check is done in question_edit_setup, but the automated checker can't see this.
// phpcs:ignore moodle.Files.RequireLogin.Missing
require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');
require_once($CFG->dirroot . '/question/editlib.php');

list($thispageurl, $contexts, $cmid, $cm, $examtest_testing, $pagevars) =
        question_edit_setup('editq', '/mod/exam/test/testing/editgrading.php', true);

$PAGE->set_url($thispageurl);
$PAGE->set_secondary_active_tab('examtest_testing_edit');

// You need examtest/testing:manage in addition to question capabilities to access this page.
require_capability('examtest/testing:manage', $contexts->lowest());

// Get the course object and related bits.
$course = get_course($examtest_testing->course);
$examtest_testingobj = new examtest_testing_settings($examtest_testing, $cm, $course);
$structure = $examtest_testingobj->get_structure();
$editpage = new edit_grading_page($structure);

$examtest_testinghasattempts = examtest_testing_has_attempts($examtest_testing->id);

// Initialise output.
$PAGE->set_pagelayout('incourse');

$output = $PAGE->get_renderer('examtest_testing', 'edit');

$PAGE->set_title(get_string('editingexamtest_testingx', 'examtest_testing', format_string($examtest_testing->name)));
$PAGE->set_heading($course->fullname);
$PAGE->activityheader->disable();
$PAGE->set_secondary_active_tab('examtest_testing_edit');
$tertiarynav = new edit_nav_actions($cmid, edit_nav_actions::GRADING);

$PAGE->requires->js_call_amd('examtest_testing/edit_multiple_grades', 'init');

// Do output.
echo $output->header();
echo $output->render($tertiarynav);
echo $output->render($editpage);
echo $output->footer();
