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
 * This script lists all the instances of examtest_testing in a particular course
 *
 * @package    examtest_testing
 * @copyright  1999 onwards Martin Dougiamas  {@link http://moodle.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use examtest_testing\output\grades\grade_out_of;

require_once("../../../../config.php");
require_once("locallib.php");

$id = required_param('id', PARAM_INT);

$PAGE->set_url('/mod/exam/test/testing/index.php', ['id' => $id]);
$course = get_course($id);
$coursecontext = context_course::instance($id);
require_login($course);
$PAGE->set_pagelayout('incourse');

$params = [
    'context' => $coursecontext
];
$event = \examtest_testing\event\course_module_instance_list_viewed::create($params);
$event->trigger();

// Print the header.
$strexamtest_testingzes = get_string("modulenameplural", "examtest_testing");
$PAGE->navbar->add($strexamtest_testingzes);
$PAGE->set_title($strexamtest_testingzes);
$PAGE->set_heading($course->fullname);
echo $OUTPUT->header();
echo $OUTPUT->heading($strexamtest_testingzes, 2);

// Get all the appropriate data.
if (!$examtest_testingzes = get_all_instances_in_course("examtest_testing", $course)) {
    notice(get_string('thereareno', 'moodle', $strexamtest_testingzes), "../../course/view.php?id=$course->id");
    die;
}

// Check if we need the feedback header.
$showfeedback = false;
foreach ($examtest_testingzes as $examtest_testing) {
    if (examtest_testing_has_feedback($examtest_testing)) {
        $showfeedback=true;
    }
    if ($showfeedback) {
        break;
    }
}

// Configure table for displaying the list of instances.
$headings = [get_string('name')];
$align = ['left'];

array_push($headings, get_string('examtest_testingcloses', 'examtest_testing'));
array_push($align, 'left');

if (course_format_uses_sections($course->format)) {
    array_unshift($headings, get_string('sectionname', 'format_'.$course->format));
} else {
    array_unshift($headings, '');
}
array_unshift($align, 'center');

$showing = '';

if (has_capability('examtest/testing:viewreports', $coursecontext)) {
    array_push($headings, get_string('attempts', 'examtest_testing'));
    array_push($align, 'left');
    $showing = 'stats';

} else if (has_any_capability(['examtest/testing:reviewmyattempts', 'examtest/testing:attempt'],
        $coursecontext)) {
    array_push($headings, get_string('gradenoun'));
    array_push($align, 'left');
    if ($showfeedback) {
        array_push($headings, get_string('feedback', 'examtest_testing'));
        array_push($align, 'left');
    }
    $showing = 'grades';

    $grades = $DB->get_records_sql_menu('
            SELECT qg.examtest_testing, qg.grade
            FROM {examtest_testing_grades} qg
            JOIN {examtest_testing} q ON q.id = qg.examtest_testing
            WHERE q.course = ? AND qg.userid = ?',
            [$course->id, $USER->id]);
}

$table = new html_table();
$table->head = $headings;
$table->align = $align;

// Populate the table with the list of instances.
$currentsection = '';
// Get all closing dates.
$timeclosedates = examtest_testing_get_user_timeclose($course->id);
foreach ($examtest_testingzes as $examtest_testing) {
    $cm = get_coursemodule_from_instance('examtest_testing', $examtest_testing->id);
    $context = context_module::instance($cm->id);
    $data = [];

    // Section number if necessary.
    $strsection = '';
    if ($examtest_testing->section != $currentsection) {
        if ($examtest_testing->section) {
            $strsection = $examtest_testing->section;
            $strsection = get_section_name($course, $examtest_testing->section);
        }
        if ($currentsection !== "") {
            $table->data[] = 'hr';
        }
        $currentsection = $examtest_testing->section;
    }
    $data[] = $strsection;

    // Link to the instance.
    $class = '';
    if (!$examtest_testing->visible) {
        $class = ' class="dimmed"';
    }
    $data[] = "<a$class href=\"view.php?id=$examtest_testing->coursemodule\">" .
            format_string($examtest_testing->name, true) . '</a>';

    // Close date.
    if (($timeclosedates[$examtest_testing->id]->usertimeclose != 0)) {
        $data[] = userdate($timeclosedates[$examtest_testing->id]->usertimeclose);
    } else {
        $data[] = get_string('noclose', 'examtest_testing');
    }

    if ($showing == 'stats') {
        // The $examtest_testing objects returned by get_all_instances_in_course have the necessary $cm
        // fields set to make the following call work.
        $data[] = examtest_testing_attempt_summary_link_to_reports($examtest_testing, $cm, $context);

    } else if ($showing == 'grades') {
        // Grade and feedback.
        $attempts = examtest_testing_get_user_attempts($examtest_testing->id, $USER->id, 'all');
        list($someoptions, $alloptions) = examtest_testing_get_combined_reviewoptions(
                $examtest_testing, $attempts);

        $grade = '';
        $feedback = '';
        if ($examtest_testing->grade && array_key_exists($examtest_testing->id, $grades)) {
            if ($alloptions->marks >= question_display_options::MARK_AND_MAX) {
                $grade = $OUTPUT->render(new grade_out_of(
                        $grades[$examtest_testing->id], $examtest_testing->grade, $examtest_testing->sumgrades, style: grade_out_of::SHORT));
            }
            if ($alloptions->overallfeedback) {
                $feedback = examtest_testing_feedback_for_grade($grades[$examtest_testing->id], $examtest_testing, $context);
            }
        }
        $data[] = $grade;
        if ($showfeedback) {
            $data[] = $feedback;
        }
    }

    $table->data[] = $data;
} // End of loop over examtest_testing instances.

// Display the table.
echo html_writer::table($table);

// Finish the page.
echo $OUTPUT->footer();
