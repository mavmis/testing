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
 * Helper functions for the examtest_testing reports.
 *
 * @package   examtest_testing
 * @copyright 2008 Jamie Pratt
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/exam/test/testing/lib.php');
require_once($CFG->libdir . '/filelib.php');

use examtest_testing\question\display_options;

/**
 * Takes an array of objects and constructs a multidimensional array keyed by
 * the keys it finds on the object.
 * @param array $datum an array of objects with properties on the object
 * including the keys passed as the next param.
 * @param array $keys Array of strings with the names of the properties on the
 * objects in datum that you want to index the multidimensional array by.
 * @param bool $keysunique If there is not only one object for each
 * combination of keys you are using you should set $keysunique to true.
 * Otherwise all the object will be added to a zero based array. So the array
 * returned will have count($keys) + 1 indexs.
 * @return array multidimensional array properly indexed.
 */
function examtest_testing_report_index_by_keys($datum, $keys, $keysunique = true) {
    if (!$datum) {
        return [];
    }
    $key = array_shift($keys);
    $datumkeyed = [];
    foreach ($datum as $data) {
        if ($keys || !$keysunique) {
            $datumkeyed[$data->{$key}][]= $data;
        } else {
            $datumkeyed[$data->{$key}]= $data;
        }
    }
    if ($keys) {
        foreach ($datumkeyed as $datakey => $datakeyed) {
            $datumkeyed[$datakey] = examtest_testing_report_index_by_keys($datakeyed, $keys, $keysunique);
        }
    }
    return $datumkeyed;
}

function examtest_testing_report_unindex($datum) {
    if (!$datum) {
        return $datum;
    }
    $datumunkeyed = [];
    foreach ($datum as $value) {
        if (is_array($value)) {
            $datumunkeyed = array_merge($datumunkeyed, examtest_testing_report_unindex($value));
        } else {
            $datumunkeyed[] = $value;
        }
    }
    return $datumunkeyed;
}

/**
 * Are there any questions in this examtest_testing?
 * @param int $examtest_testingid the examtest_testing id.
 */
function examtest_testing_has_questions($examtest_testingid) {
    global $DB;
    return $DB->record_exists('examtest_testing_slots', ['examtest_testingid' => $examtest_testingid]);
}

/**
 * Get the slots of real questions (not descriptions) in this examtest_testing, in order.
 * @param stdClass $examtest_testing the examtest_testing.
 * @return array of slot => objects with fields
 *      ->slot, ->id, ->qtype, ->length, ->number, ->maxmark, ->category (for random questions).
 */
function examtest_testing_report_get_significant_questions($examtest_testing) {
    $examtest_testingobj = examtest_testing\examtest_testing_settings::create($examtest_testing->id);
    $structure = \examtest_testing\structure::create_for_examtest_testing($examtest_testingobj);
    $slots = $structure->get_slots();

    $qsbyslot = [];
    $number = 1;
    foreach ($slots as $slot) {
        // Ignore 'questions' of zero length.
        if ($slot->length == 0) {
            continue;
        }

        $slotreport = new \stdClass();
        $slotreport->slot = $slot->slot;
        $slotreport->id = $slot->questionid;
        $slotreport->qtype = $slot->qtype;
        $slotreport->length = $slot->length;
        $slotreport->number = $number;
        $slotreport->displaynumber = $slot->displaynumber ?? $number;
        $number += $slot->length;
        $slotreport->maxmark = $slot->maxmark;
        $slotreport->category = $slot->category;

        $qsbyslot[$slotreport->slot] = $slotreport;
    }

    return $qsbyslot;
}

/**
 * @param stdClass $examtest_testing the examtest_testing settings.
 * @return bool whether, for this examtest_testing, it is possible to filter attempts to show
 *      only those that gave the final grade.
 */
function examtest_testing_report_can_filter_only_graded($examtest_testing) {
    return $examtest_testing->attempts != 1 && $examtest_testing->grademethod != EXAMTEST_TESTING_GRADEAVERAGE;
}

/**
 * This is a wrapper for {@link examtest_testing_report_grade_method_sql} that takes the whole examtest_testing object instead of just the grading method
 * as a param. See definition for {@link examtest_testing_report_grade_method_sql} below.
 *
 * @param stdClass $examtest_testing
 * @param string $examtest_testingattemptsalias sql alias for 'examtest_testing_attempts' table
 * @return string sql to test if this is an attempt that will contribute towards the grade of the user
 */
function examtest_testing_report_qm_filter_select($examtest_testing, $examtest_testingattemptsalias = 'examtest_testinga') {
    if ($examtest_testing->attempts == 1) {
        // This examtest_testing only allows one attempt.
        return '';
    }
    return examtest_testing_report_grade_method_sql($examtest_testing->grademethod, $examtest_testingattemptsalias);
}

/**
 * Given a examtest_testing grading method return sql to test if this is an
 * attempt that will be contribute towards the grade of the user. Or return an
 * empty string if the grading method is EXAMTEST_TESTING_GRADEAVERAGE and thus all attempts
 * contribute to final grade.
 *
 * @param string $grademethod examtest_testing grading method.
 * @param string $examtest_testingattemptsalias sql alias for 'examtest_testing_attempts' table
 * @return string sql to test if this is an attempt that will contribute towards the graded of the user
 */
function examtest_testing_report_grade_method_sql($grademethod, $examtest_testingattemptsalias = 'examtest_testinga') {
    switch ($grademethod) {
        case EXAMTEST_TESTING_GRADEHIGHEST :
            return "($examtest_testingattemptsalias.state = 'finished' AND NOT EXISTS (
                           SELECT 1 FROM {examtest_testing_attempts} qa2
                            WHERE qa2.examtest_testing = $examtest_testingattemptsalias.examtest_testing AND
                                qa2.userid = $examtest_testingattemptsalias.userid AND
                                 qa2.state = 'finished' AND (
                COALESCE(qa2.sumgrades, 0) > COALESCE($examtest_testingattemptsalias.sumgrades, 0) OR
               (COALESCE(qa2.sumgrades, 0) = COALESCE($examtest_testingattemptsalias.sumgrades, 0) AND qa2.attempt < $examtest_testingattemptsalias.attempt)
                                )))";

        case EXAMTEST_TESTING_GRADEAVERAGE :
            return '';

        case EXAMTEST_TESTING_ATTEMPTFIRST :
            return "($examtest_testingattemptsalias.state = 'finished' AND NOT EXISTS (
                           SELECT 1 FROM {examtest_testing_attempts} qa2
                            WHERE qa2.examtest_testing = $examtest_testingattemptsalias.examtest_testing AND
                                qa2.userid = $examtest_testingattemptsalias.userid AND
                                 qa2.state = 'finished' AND
                               qa2.attempt < $examtest_testingattemptsalias.attempt))";

        case EXAMTEST_TESTING_ATTEMPTLAST :
            return "($examtest_testingattemptsalias.state = 'finished' AND NOT EXISTS (
                           SELECT 1 FROM {examtest_testing_attempts} qa2
                            WHERE qa2.examtest_testing = $examtest_testingattemptsalias.examtest_testing AND
                                qa2.userid = $examtest_testingattemptsalias.userid AND
                                 qa2.state = 'finished' AND
                               qa2.attempt > $examtest_testingattemptsalias.attempt))";
    }
}

/**
 * Get the number of students whose score was in a particular band for this examtest_testing.
 * @param number $bandwidth the width of each band.
 * @param int $bands the number of bands
 * @param int $examtest_testingid the examtest_testing id.
 * @param \core\dml\sql_join $usersjoins (joins, wheres, params) to get enrolled users
 * @return array band number => number of users with scores in that band.
 */
function examtest_testing_report_grade_bands($bandwidth, $bands, $examtest_testingid, \core\dml\sql_join $usersjoins = null) {
    global $DB;
    if (!is_int($bands)) {
        debugging('$bands passed to examtest_testing_report_grade_bands must be an integer. (' .
                gettype($bands) . ' passed.)', DEBUG_DEVELOPER);
        $bands = (int) $bands;
    }

    if ($usersjoins && !empty($usersjoins->joins)) {
        $userjoin = "JOIN {user} u ON u.id = qg.userid
                {$usersjoins->joins}";
        $usertest = $usersjoins->wheres;
        $params = $usersjoins->params;
    } else {
        $userjoin = '';
        $usertest = '1=1';
        $params = [];
    }
    $sql = "
SELECT band, COUNT(1)

FROM (
    SELECT FLOOR(qg.grade / :bandwidth) AS band
      FROM {examtest_testing_grades} qg
    $userjoin
    WHERE $usertest AND qg.examtest_testing = :examtest_testingid
) subquery

GROUP BY
    band

ORDER BY
    band";

    $params['examtest_testingid'] = $examtest_testingid;
    $params['bandwidth'] = $bandwidth;

    $data = $DB->get_records_sql_menu($sql, $params);

    // We need to create array elements with values 0 at indexes where there is no element.
    $data = $data + array_fill(0, $bands + 1, 0);
    ksort($data);

    // Place the maximum (perfect grade) into the last band i.e. make last
    // band for example 9 <= g <=10 (where 10 is the perfect grade) rather than
    // just 9 <= g <10.
    $data[$bands - 1] += $data[$bands];
    unset($data[$bands]);

    // See MDL-60632. When a examtest_testing participant achieves an overall negative grade the chart fails to render.
    foreach ($data as $databand => $datanum) {
        if ($databand < 0) {
            $data["0"] += $datanum; // Add to band 0.
            unset($data[$databand]); // Remove entry below 0.
        }
    }

    return $data;
}

function examtest_testing_report_highlighting_grading_method($examtest_testing, $qmsubselect, $qmfilter) {
    if ($examtest_testing->attempts == 1) {
        return '<p>' . get_string('onlyoneattemptallowed', 'examreport_overview') . '</p>';

    } else if (!$qmsubselect) {
        return '<p>' . get_string('allattemptscontributetograde', 'examreport_overview') . '</p>';

    } else if ($qmfilter) {
        return '<p>' . get_string('showinggraded', 'examreport_overview') . '</p>';

    } else {
        return '<p>' . get_string('showinggradedandungraded', 'examreport_overview',
                '<span class="gradedattempt">' . examtest_testing_get_grading_option_name($examtest_testing->grademethod) .
                '</span>') . '</p>';
    }
}

/**
 * Get the feedback text for a grade on this examtest_testing. The feedback is
 * processed ready for display.
 *
 * @param float $grade a grade on this examtest_testing.
 * @param int $examtest_testingid the id of the examtest_testing object.
 * @return string the comment that corresponds to this grade (empty string if there is not one.
 */
function examtest_testing_report_feedback_for_grade($grade, $examtest_testingid, $context) {
    global $DB;

    static $feedbackcache = [];

    if (!isset($feedbackcache[$examtest_testingid])) {
        $feedbackcache[$examtest_testingid] = $DB->get_records('examtest_testing_feedback', ['examtest_testingid' => $examtest_testingid]);
    }

    // With CBM etc, it is possible to get -ve grades, which would then not match
    // any feedback. Therefore, we replace -ve grades with 0.
    $grade = max($grade, 0);

    $feedbacks = $feedbackcache[$examtest_testingid];
    $feedbackid = 0;
    $feedbacktext = '';
    $feedbacktextformat = FORMAT_MOODLE;
    foreach ($feedbacks as $feedback) {
        if ($feedback->mingrade <= $grade && $grade < $feedback->maxgrade) {
            $feedbackid = $feedback->id;
            $feedbacktext = $feedback->feedbacktext;
            $feedbacktextformat = $feedback->feedbacktextformat;
            break;
        }
    }

    // Clean the text, ready for display.
    $formatoptions = new stdClass();
    $formatoptions->noclean = true;
    $feedbacktext = file_rewrite_pluginfile_urls($feedbacktext, 'pluginfile.php',
            $context->id, 'examtest_testing', 'feedback', $feedbackid);
    $feedbacktext = format_text($feedbacktext, $feedbacktextformat, $formatoptions);

    return $feedbacktext;
}

/**
 * Format a number as a percentage out of $examtest_testing->sumgrades
 * @param number $rawgrade the mark to format.
 * @param stdClass $examtest_testing the examtest_testing settings
 * @param bool $round whether to round the results ot $examtest_testing->decimalpoints.
 */
function examtest_testing_report_scale_summarks_as_percentage($rawmark, $examtest_testing, $round = true) {
    if ($examtest_testing->sumgrades == 0) {
        return '';
    }
    if (!is_numeric($rawmark)) {
        return $rawmark;
    }

    $mark = $rawmark * 100 / $examtest_testing->sumgrades;
    if ($round) {
        $mark = examtest_testing_format_grade($examtest_testing, $mark);
    }

    return get_string('percents', 'moodle', $mark);
}

/**
 * Returns an array of reports to which the current user has access to.
 * @return array reports are ordered as they should be for display in tabs.
 */
function examtest_testing_report_list($context) {
    global $DB;
    static $reportlist = null;
    if (!is_null($reportlist)) {
        return $reportlist;
    }

    $reports = $DB->get_records('examtest_testing_reports', null, 'displayorder DESC', 'name, capability');
    $reportdirs = core_component::get_plugin_list('examtest_testing');

    // Order the reports tab in descending order of displayorder.
    $reportcaps = [];
    foreach ($reports as $key => $report) {
        if (array_key_exists($report->name, $reportdirs)) {
            $reportcaps[$report->name] = $report->capability;
        }
    }

    // Add any other reports, which are on disc but not in the DB, on the end.
    foreach ($reportdirs as $reportname => $notused) {
        if (!isset($reportcaps[$reportname])) {
            $reportcaps[$reportname] = null;
        }
    }
    $reportlist = [];
    foreach ($reportcaps as $name => $capability) {
        if (empty($capability)) {
            $capability = 'examtest/testing:viewreports';
        }
        if (has_capability($capability, $context)) {
            $reportlist[] = $name;
        }
    }
    return $reportlist;
}

/**
 * Create a filename for use when downloading data from a examtest_testing report. It is
 * expected that this will be passed to flexible_table::is_downloading, which
 * cleans the filename of bad characters and adds the file extension.
 * @param string $report the type of report.
 * @param string $courseshortname the course shortname.
 * @param string $examtest_testingname the examtest_testing name.
 * @return string the filename.
 */
function examtest_testing_report_download_filename($report, $courseshortname, $examtest_testingname) {
    return $courseshortname . '-' . format_string($examtest_testingname, true) . '-' . $report;
}

/**
 * Get the default report for the current user.
 * @param stdClass $context the examtest_testing context.
 */
function examtest_testing_report_default_report($context) {
    $reports = examtest_testing_report_list($context);
    return reset($reports);
}

/**
 * Generate a message saying that this examtest_testing has no questions, with a button to
 * go to the edit page, if the user has the right capability.
 * @param stdClass $examtest_testing the examtest_testing settings.
 * @param stdClass $cm the course_module object.
 * @param stdClass $context the examtest_testing context.
 * @return string HTML to output.
 */
function examtest_testing_no_questions_message($examtest_testing, $cm, $context) {
    global $OUTPUT;

    $output = '';
    $output .= $OUTPUT->notification(get_string('noquestions', 'examtest_testing'));
    if (has_capability('examtest/testing:manage', $context)) {
        $output .= $OUTPUT->single_button(new moodle_url('/mod/exam/test/testing/edit.php',
        ['cmid' => $cm->id]), get_string('editexamtest_testing', 'examtest_testing'), 'get');
    }

    return $output;
}

/**
 * Should the grades be displayed in this report. That depends on the examtest_testing
 * display options, and whether the examtest_testing is graded.
 * @param stdClass $examtest_testing the examtest_testing settings.
 * @param context $context the examtest_testing context.
 * @return bool
 */
function examtest_testing_report_should_show_grades($examtest_testing, context $context) {
    if ($examtest_testing->timeclose && time() > $examtest_testing->timeclose) {
        $when = display_options::AFTER_CLOSE;
    } else {
        $when = display_options::LATER_WHILE_OPEN;
    }
    $reviewoptions = display_options::make_from_examtest_testing($examtest_testing, $when);

    return examtest_testing_has_grades($examtest_testing) &&
            ($reviewoptions->marks >= question_display_options::MARK_AND_MAX ||
            has_capability('moodle/grade:viewhidden', $context));
}
