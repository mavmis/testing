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
 * This page is the entry page into the examtest_testing UI. Displays information about the
 * examtest_testing to students and teachers, and lets students see their previous attempts.
 *
 * @package   examtest_testing
 * @copyright 1999 onwards Martin Dougiamas  {@link http://moodle.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use examtest_testing\access_manager;
use examtest_testing\output\list_of_attempts;
use examtest_testing\output\renderer;
use examtest_testing\output\view_page;
use examtest_testing\examtest_testing_attempt;
use examtest_testing\examtest_testing_settings;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir.'/gradelib.php');
require_once($CFG->dirroot.'/mod/exam/test/testing/locallib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/course/format/lib.php');

$q = optional_param('q',  0, PARAM_INT);
$examtest_testingobj = examtest_testing_settings::create($q, $USER->id);


echo '<pre> objeeeeeeeeeeeeeee'; 
print_r($examtest_testingobj);
echo "</pre>";
$examtest_testing = $examtest_testingobj->get_examtest_testing();
$cm = $examtest_testingobj->get_cm();
$course = $examtest_testingobj->get_course();

// Check login and get context.
require_login($course, false, $cm);
$context = $examtest_testingobj->get_context();
require_capability('examtest/testing:view', $context);

// Cache some other capabilities we use several times.
$canattempt = has_capability('examtest/testing:attempt', $context);
$canreviewmine = has_capability('examtest/testing:reviewmyattempts', $context);
$canpreview = has_capability('examtest/testing:preview', $context);

// Create an object to manage all the other (non-roles) access rules.
$timenow = time();
$accessmanager = new access_manager($examtest_testingobj, $timenow,
        has_capability('examtest/testing:ignoretimelimits', $context, null, false));

// Trigger course_module_viewed event and completion.
examtest_testing_view($examtest_testing, $course, $cm, $context);

// Initialize $PAGE, compute blocks.
$PAGE->set_url('/mod/exam/test/testing/view.php', ['id' => $cm->id]);

// Create view object which collects all the information the renderer will need.
$viewobj = new view_page();
$viewobj->accessmanager = $accessmanager;
$viewobj->canreviewmine = $canreviewmine || $canpreview;

// Get this user's attempts.
$attempts = examtest_testing_get_user_attempts($examtest_testing->id, $USER->id, 'finished', true);
$lastfinishedattempt = end($attempts);
$unfinished = false;
$unfinishedattemptid = null;
if ($unfinishedattempt = examtest_testing_get_user_attempt_unfinished($examtest_testing->id, $USER->id)) {
    $attempts[] = $unfinishedattempt;

    // If the attempt is now overdue, deal with that - and pass isonline = false.
    // We want the student notified in this case.
    $examtest_testingobj->create_attempt_object($unfinishedattempt)->handle_if_time_expired(time(), false);

    $unfinished = $unfinishedattempt->state == examtest_testing_attempt::IN_PROGRESS ||
            $unfinishedattempt->state == examtest_testing_attempt::OVERDUE;
    if (!$unfinished) {
        $lastfinishedattempt = $unfinishedattempt;
    }
    $unfinishedattemptid = $unfinishedattempt->id;
    $unfinishedattempt = null; // To make it clear we do not use this again.
}
$numattempts = count($attempts);

$gradeitemmarks = $examtest_testingobj->get_grade_calculator()->compute_grade_item_totals_for_attempts(
    array_column($attempts, 'uniqueid'));

$viewobj->attempts = $attempts;
$viewobj->attemptobjs = [];
foreach ($attempts as $attempt) {
    $attemptobj = new examtest_testing_attempt($attempt, $examtest_testing, $cm, $course, false);
    $attemptobj->set_grade_item_totals($gradeitemmarks[$attempt->uniqueid]);
    $viewobj->attemptobjs[] = $attemptobj;

}
$viewobj->attemptslist = new list_of_attempts($timenow);
foreach (array_reverse($viewobj->attemptobjs) as $attemptobj) {
    $viewobj->attemptslist->add_attempt($attemptobj);
}

// Work out the final grade, checking whether it was overridden in the gradebook.
if (!$canpreview) {
    $mygrade = examtest_testing_get_best_grade($examtest_testing, $USER->id);
} else if ($lastfinishedattempt) {
    // Users who can preview the examtest_testing don't get a proper grade, so work out a
    // plausible value to display instead, so the page looks right.
    $mygrade = examtest_testing_rescale_grade($lastfinishedattempt->sumgrades, $examtest_testing, false);
} else {
    $mygrade = null;
}

$mygradeoverridden = false;
$gradebookfeedback = '';

$gradeitem = grade_item::fetch([
    'itemtype' => 'mod',
    'itemmodule' => 'examtest_testing',
    'iteminstance' => $examtest_testing->id,
    'itemnumber' => 0,
    'courseid' => $course->id,
]);

if ($gradeitem) {
    if ($gradeitem->refresh_grades($USER->id)) {
        $grade = $gradeitem->get_grade($USER->id, false);
        if ($grade->overridden) {
            if ($gradeitem->needsupdate) {
                // It is Error, but let's be consistent with the old code.
                $mygrade = 0;
            } else {
                $mygrade = $grade->finalgrade;
            }
            $mygradeoverridden = true;
        }

        if (!empty($grade->feedback)) {
            $gradebookfeedback = $grade->feedback;
        }
    } else {
        // It is Error, but let's be consistent with the old code.
        $mygrade = 0;
    }
}

$title = $course->shortname . ': ' . format_string($examtest_testing->name);
$PAGE->set_title($title);
$PAGE->set_heading($course->fullname);
if (html_is_blank($examtest_testing->intro)) {
    $PAGE->activityheader->set_description('');
}
$PAGE->add_body_class('limitedwidth');
/** @var renderer $output */
$output = $PAGE->get_renderer('examtest_testing');

// Print table with existing attempts.
if ($attempts) {
    // Work out which columns we need, taking account what data is available in each attempt.
    list($someoptions, $alloptions) = examtest_testing_get_combined_reviewoptions($examtest_testing, $attempts);

    $viewobj->attemptcolumn  = $examtest_testing->attempts != 1;

    $viewobj->gradecolumn    = $someoptions->marks >= question_display_options::MARK_AND_MAX &&
            examtest_testing_has_grades($examtest_testing);
    $viewobj->markcolumn     = $viewobj->gradecolumn && ($examtest_testing->grade != $examtest_testing->sumgrades);
    $viewobj->overallstats   = $lastfinishedattempt && $alloptions->marks >= question_display_options::MARK_AND_MAX;

    $viewobj->feedbackcolumn = examtest_testing_has_feedback($examtest_testing) && $alloptions->overallfeedback;
}

$viewobj->timenow = $timenow;
$viewobj->numattempts = $numattempts;
$viewobj->mygrade = $mygrade;
$viewobj->moreattempts = $unfinished ||
        !$accessmanager->is_finished($numattempts, $lastfinishedattempt);
$viewobj->mygradeoverridden = $mygradeoverridden;
$viewobj->gradebookfeedback = $gradebookfeedback;
$viewobj->lastfinishedattempt = $lastfinishedattempt;
$viewobj->canedit = has_capability('examtest/testing:manage', $context);
$viewobj->editurl = new moodle_url('/mod/exam/test/testing/edit.php', ['cmid' => $cm->id]);
$viewobj->backtocourseurl = new moodle_url('/course/view.php', ['id' => $course->id]);
$viewobj->startattempturl = $examtest_testingobj->start_attempt_url();

if ($accessmanager->is_preflight_check_required($unfinishedattemptid)) {
    $viewobj->preflightcheckform = $accessmanager->get_preflight_check_form(
            $viewobj->startattempturl, $unfinishedattemptid);
}
$viewobj->popuprequired = $accessmanager->attempt_must_be_in_popup();
$viewobj->popupoptions = $accessmanager->get_popup_options();

// Display information about this examtest_testing.
$viewobj->infomessages = $viewobj->accessmanager->describe_rules();
if ($examtest_testing->attempts != 1) {
    $viewobj->infomessages[] = get_string('gradingmethod', 'examtest_testing',
            examtest_testing_get_grading_option_name($examtest_testing->grademethod));
}

// Inform user of the grade to pass if non-zero.
if ($gradeitem && grade_floats_different($gradeitem->gradepass, 0)) {
    $a = new stdClass();
    $a->grade = examtest_testing_format_grade($examtest_testing, $gradeitem->gradepass);
    $a->maxgrade = examtest_testing_format_grade($examtest_testing, $examtest_testing->grade);
    $viewobj->infomessages[] = get_string('gradetopassoutof', 'examtest_testing', $a);
}

// Determine whether a start attempt button should be displayed.
$viewobj->examtest_testinghasquestions = $examtest_testingobj->has_questions();
$viewobj->preventmessages = [];
if (!$viewobj->examtest_testinghasquestions) {
    $viewobj->buttontext = '';

} else {
    if ($unfinished) {
        if ($canpreview) {
            $viewobj->buttontext = get_string('continuepreview', 'examtest_testing');
        } else if ($canattempt) {
            $viewobj->buttontext = get_string('continueattemptexamtest_testing', 'examtest_testing');
        }
    } else {
        if ($canpreview) {
            $viewobj->buttontext = get_string('previewexamtest_testingstart', 'examtest_testing');
        } else if ($canattempt) {
            $viewobj->preventmessages = $viewobj->accessmanager->prevent_new_attempt(
                    $viewobj->numattempts, $viewobj->lastfinishedattempt);
            if ($viewobj->preventmessages) {
                $viewobj->buttontext = '';
            } else if ($viewobj->numattempts == 0) {
                $viewobj->buttontext = get_string('attemptexamtest_testing', 'examtest_testing');
            } else {
                $viewobj->buttontext = get_string('reattemptexamtest_testing', 'examtest_testing');
            }
        }
    }

    // Users who can preview the examtest_testing should be able to see all messages for not being able to access the examtest_testing.
    if ($canpreview) {
        $viewobj->preventmessages = $viewobj->accessmanager->prevent_access();
    } else if ($viewobj->buttontext) {
        // If, so far, we think a button should be printed, so check if they will be allowed to access it.
        if (!$viewobj->moreattempts) {
            $viewobj->buttontext = '';
        } else if ($canattempt) {
            $viewobj->preventmessages = $viewobj->accessmanager->prevent_access();
            if ($viewobj->preventmessages) {
                $viewobj->buttontext = '';
            }
        }
    }
}

$viewobj->showbacktocourse = ($viewobj->buttontext === '' &&
        course_get_format($course)->has_view_page());

echo $OUTPUT->header();

if (!empty($gradinginfo->errors)) {
    foreach ($gradinginfo->errors as $error) {
        $errortext = new \core\output\notification($error, \core\output\notification::NOTIFY_ERROR);
        echo $OUTPUT->render($errortext);
    }
}

if (isguestuser()) {
    // Guests can't do a examtest_testing, so offer them a choice of logging in or going back.
    echo $output->view_page_guest($course, $examtest_testing, $cm, $context, $viewobj->infomessages, $viewobj);
} else if (!isguestuser() && !($canattempt || $canpreview
          || $viewobj->canreviewmine)) {
    // If they are not enrolled in this course in a good enough role, tell them to enrol.
    echo $output->view_page_notenrolled($course, $examtest_testing, $cm, $context, $viewobj->infomessages, $viewobj);
} else {
    echo $output->view_page($course, $examtest_testing, $cm, $context, $viewobj);
}

echo $OUTPUT->footer();
