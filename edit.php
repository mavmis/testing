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
 * Page to edit examtest_testingzes
 *
 * This page generally has two columns:
 * The right column lists all available questions in a chosen category and
 * allows them to be edited or more to be added. This column is only there if
 * the examtest_testing does not already have student attempts
 * The left column lists all questions that have been added to the current examtest_testing.
 * The lecturer can add questions from the right hand list to the examtest_testing or remove them
 *
 * The script also processes a number of actions:
 * Actions affecting a examtest_testing:
 * up and down  Changes the order of questions and page breaks
 * addquestion  Adds a single question to the examtest_testing
 * add          Adds several selected questions to the examtest_testing
 * addrandom    Adds a certain number of random questions to the examtest_testing
 * repaginate   Re-paginates the examtest_testing
 * delete       Removes a question from the examtest_testing
 * savechanges  Saves the order and grades for questions in the examtest_testing
 *
 * @package    examtest_testing
 * @copyright  1999 onwards Martin Dougiamas and others {@link http://moodle.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use examtest_testing\output\edit_nav_actions;
use examtest_testing\examtest_testing_settings;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');
require_once($CFG->dirroot . '/question/editlib.php');

$mdlscrollto = optional_param('mdlscrollto', '', PARAM_INT);

list($thispageurl, $contexts, $cmid, $cm, $examtest_testing, $pagevars) =
    question_edit_setup('editq', '/mod/exam/test/testing/edit.php', true);

$PAGE->set_url($thispageurl);
$PAGE->set_secondary_active_tab("examtest_testing_edit");

// You need examtest/testing:manage in addition to question capabilities to access this page.
require_capability('examtest/testing:manage', $contexts->lowest());

// Get the course object and related bits.
$course = get_course($examtest_testing->course);
$examtest_testingobj = new examtest_testing_settings($examtest_testing, $cm, $course);
$structure = $examtest_testingobj->get_structure();
$gradecalculator = $examtest_testingobj->get_grade_calculator();

$defaultcategoryobj = question_make_default_categories($contexts->all());
$defaultcategory = $defaultcategoryobj->id . ',' . $defaultcategoryobj->contextid;

$examtest_testinghasattempts = examtest_testing_has_attempts($examtest_testing->id);

// Process commands ============================================================.

// Get the list of question ids had their check-boxes ticked.
$selectedslots = [];
$params = (array) data_submitted();
foreach ($params as $key => $value) {
    if (preg_match('!^s([0-9]+)$!', $key, $matches)) {
        $selectedslots[] = $matches[1];
    }
}

$afteractionurl = new moodle_url($thispageurl);

if (optional_param('repaginate', false, PARAM_BOOL) && confirm_sesskey()) {
    // Re-paginate the examtest_testing.
    $structure->check_can_be_edited();
    $questionsperpage = optional_param('questionsperpage', $examtest_testing->questionsperpage, PARAM_INT);
    examtest_testing_repaginate_questions($examtest_testing->id, $questionsperpage );
    examtest_testing_delete_previews($examtest_testing);
    redirect($afteractionurl);
}

if ($mdlscrollto) {
    $afteractionurl->param('mdlscrollto', $mdlscrollto);
}

if (($addquestion = optional_param('addquestion', 0, PARAM_INT)) && confirm_sesskey()) {
    // Add a single question to the current examtest_testing.
    $structure->check_can_be_edited();
    examtest_testing_require_question_use($addquestion);
    $addonpage = optional_param('addonpage', 0, PARAM_INT);
    examtest_testing_add_examtest_testing_question($addquestion, $examtest_testing, $addonpage);
    examtest_testing_delete_previews($examtest_testing);
    $gradecalculator->recompute_examtest_testing_sumgrades();
    $thispageurl->param('lastchanged', $addquestion);
    redirect($afteractionurl);
}

if (optional_param('add', false, PARAM_BOOL) && confirm_sesskey()) {
    $structure->check_can_be_edited();
    $addonpage = optional_param('addonpage', 0, PARAM_INT);
    // Add selected questions to the current examtest_testing.
    $rawdata = (array) data_submitted();
    foreach ($rawdata as $key => $value) { // Parse input for question ids.
        if (preg_match('!^q([0-9]+)$!', $key, $matches)) {
            $key = $matches[1];
            examtest_testing_require_question_use($key);
            examtest_testing_add_examtest_testing_question($key, $examtest_testing, $addonpage);
        }
    }
    examtest_testing_delete_previews($examtest_testing);
    $gradecalculator->recompute_examtest_testing_sumgrades();
    redirect($afteractionurl);
}

if ($addsectionatpage = optional_param('addsectionatpage', false, PARAM_INT)) {
    // Add a section to the examtest_testing.
    $structure->check_can_be_edited();
    $structure->add_section_heading($addsectionatpage);
    examtest_testing_delete_previews($examtest_testing);
    redirect($afteractionurl);
}

if ((optional_param('addrandom', false, PARAM_BOOL)) && confirm_sesskey()) {
    // Add random questions to the examtest_testing.
    $structure->check_can_be_edited();
    $recurse = optional_param('recurse', 0, PARAM_BOOL);
    $addonpage = optional_param('addonpage', 0, PARAM_INT);
    $categoryid = required_param('categoryid', PARAM_INT);
    $randomcount = required_param('randomcount', PARAM_INT);
    examtest_testing_add_random_questions($examtest_testing, $addonpage, $categoryid, $randomcount, $recurse);

    examtest_testing_delete_previews($examtest_testing);
    $gradecalculator->recompute_examtest_testing_sumgrades();
    redirect($afteractionurl);
}

if (optional_param('savechanges', false, PARAM_BOOL) && confirm_sesskey()) {

    // If rescaling is required save the new maximum.
    $maxgrade = unformat_float(optional_param('maxgrade', '', PARAM_RAW_TRIMMED), true);
    if (is_float($maxgrade) && $maxgrade >= 0) {
        $gradecalculator->update_examtest_testing_maximum_grade($maxgrade);
    }

    redirect($afteractionurl);
}

// Log this visit.
$event = \examtest_testing\event\edit_page_viewed::create([
    'courseid' => $course->id,
    'context' => $contexts->lowest(),
    'other' => [
        'examtest_testingid' => $examtest_testing->id
    ]
]);
$event->trigger();

// End of process commands =====================================================.

$PAGE->set_pagelayout('incourse');
$PAGE->set_pagetype('mod-examtest_testing-edit');

$output = $PAGE->get_renderer('examtest_testing', 'edit');

$PAGE->set_title(get_string('editingexamtest_testingx', 'examtest_testing', format_string($examtest_testing->name)));
$PAGE->set_heading($course->fullname);
$PAGE->activityheader->disable();
$node = $PAGE->settingsnav->find('examtest_testing_edit', navigation_node::TYPE_SETTING);
if ($node) {
    $node->make_active();
}

// Add random question - result message.
if ($message = optional_param('message', '', PARAM_TEXT)) {
    core\notification::add($message, core\notification::SUCCESS);
}

$tertiarynav = new edit_nav_actions($cmid, edit_nav_actions::SUMMARY);

// Do output.
echo $output->header();
echo $output->render($tertiarynav);

// Initialise the JavaScript.
$examtest_testingeditconfig = new stdClass();
$examtest_testingeditconfig->url = $thispageurl->out(true, ['qbanktool' => '0']);
$examtest_testingeditconfig->dialoglisteners = [];
$numberoflisteners = $DB->get_field_sql("
    SELECT COALESCE(MAX(page), 1)
      FROM {examtest_testing_slots}
     WHERE examtest_testingid = ?", [$examtest_testing->id]);

for ($pageiter = 1; $pageiter <= $numberoflisteners; $pageiter++) {
    $examtest_testingeditconfig->dialoglisteners[] = 'addrandomdialoglaunch_' . $pageiter;
}

$PAGE->requires->data_for_js('examtest_testing_edit_config', $examtest_testingeditconfig);
$PAGE->requires->js_call_amd('core_question/question_engine');

// Questions wrapper start.
echo html_writer::start_tag('div', ['class' => 'mod-examtest_testing-edit-content']);

echo $output->edit_page($examtest_testingobj, $structure, $contexts, $thispageurl, $pagevars);

// Questions wrapper end.
echo html_writer::end_tag('div');

echo $output->footer();
