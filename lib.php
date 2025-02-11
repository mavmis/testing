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
 * Library of functions for the examtest_testing module.
 *
 * This contains functions that are called also from outside the examtest_testing module
 * Functions that are only called by the examtest_testing module itself are in {@link locallib.php}
 *
 * @package    examtest_testing
 * @copyright  1999 onwards Martin Dougiamas {@link http://moodle.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


use qbank_managecategories\helper;

defined('MOODLE_INTERNAL') || die();

use examtest_testing\access_manager;
use examtest_testing\grade_calculator;
use examtest_testing\question\bank\custom_view;
use examtest_testing\question\bank\qbank_helper;
use examtest_testing\question\display_options;
use examtest_testing\question\qubaids_for_examtest_testing;
use examtest_testing\question\qubaids_for_users_attempts;
use core_question\statistics\questions\all_calculated_for_qubaid_condition;
use examtest_testing\local\override_cache;
use examtest_testing\examtest_testing_attempt;
use examtest_testing\examtest_testing_settings;

global $CFG;
require_once($CFG->dirroot . '/calendar/lib.php');
require_once($CFG->dirroot . '/question/editlib.php');

/**#@+
 * Option controlling what options are offered on the examtest_testing settings form.
 */
define('EXAMTEST_TESTING_MAX_ATTEMPT_OPTION', 10);
define('EXAMTEST_TESTING_MAX_QPP_OPTION', 50);
define('EXAMTEST_TESTING_MAX_DECIMAL_OPTION', 5);
define('EXAMTEST_TESTING_MAX_Q_DECIMAL_OPTION', 7);
/**#@-*/

/**#@+
 * Options determining how the grades from individual attempts are combined to give
 * the overall grade for a user
 */
define('EXAMTEST_TESTING_GRADEHIGHEST', '1');
define('EXAMTEST_TESTING_GRADEAVERAGE', '2');
define('EXAMTEST_TESTING_ATTEMPTFIRST', '3');
define('EXAMTEST_TESTING_ATTEMPTLAST',  '4');
/**#@-*/

/**
 * @var int If start and end date for the examtest_testing are more than this many seconds apart
 * they will be represented by two separate events in the calendar
 */
define('EXAMTEST_TESTING_MAX_EVENT_LENGTH', 5*24*60*60); // 5 days.

/**#@+
 * Options for navigation method within examtest_testingzes.
 */
define('EXAMTEST_TESTING_NAVMETHOD_FREE', 'free');
define('EXAMTEST_TESTING_NAVMETHOD_SEQ',  'sequential');
/**#@-*/

/**
 * Event types.
 */
define('EXAMTEST_TESTING_EVENT_TYPE_OPEN', 'open');
define('EXAMTEST_TESTING_EVENT_TYPE_CLOSE', 'close');

require_once(__DIR__ . '/deprecatedlib.php');

/**
 * Given an object containing all the necessary data,
 * (defined by the form in mod_form.php) this function
 * will create a new instance and return the id number
 * of the new instance.
 *
 * @param stdClass $examtest_testing the data that came from the form.
 * @return mixed the id of the new instance on success,
 *          false or a string error message on failure.
 */
function examtest_testing_add_instance($examtest_testing) {
    global $DB;
    $cmid = $examtest_testing->coursemodule;

    // Process the options from the form.
    $examtest_testing->timecreated = time();

    $result = examtest_testing_process_options($examtest_testing);
    if ($result && is_string($result)) {
        return $result;
    }
    $examtest_testing->password = '';

    // Try to store it in the database.
    $examtest_testing->id = $DB->insert_record('examtest_testing', $examtest_testing);

    // Create the first section for this examtest_testing.
    $DB->insert_record('examtest_testing_sections', ['examtest_testingid' => $examtest_testing->id,
            'firstslot' => 1, 'heading' => '', 'shufflequestions' => 0]);

    // Do the processing required after an add or an update.
    examtest_testing_after_add_or_update($examtest_testing);

    return $examtest_testing->id;
}

/**
 * Given an object containing all the necessary data,
 * (defined by the form in mod_form.php) this function
 * will update an existing instance with new data.
 *
 * @param stdClass $examtest_testing the data that came from the form.
 * @param stdClass $mform no longer used.
 * @return mixed true on success, false or a string error message on failure.
 */
function examtest_testing_update_instance($examtest_testing, $mform) {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

    // Process the options from the form.
    $result = examtest_testing_process_options($examtest_testing);
    if ($result && is_string($result)) {
        return $result;
    }

    // Get the current value, so we can see what changed.
    $oldexamtest_testing = $DB->get_record('examtest_testing', ['id' => $examtest_testing->instance]);

    // We need two values from the existing DB record that are not in the form,
    // in some of the function calls below.
    $examtest_testing->sumgrades = $oldexamtest_testing->sumgrades;
    $examtest_testing->grade     = $oldexamtest_testing->grade;

    // Update the database.
    $examtest_testing->id = $examtest_testing->instance;
    $DB->update_record('examtest_testing', $examtest_testing);

    // Do the processing required after an add or an update.
    examtest_testing_after_add_or_update($examtest_testing);

    if ($oldexamtest_testing->grademethod != $examtest_testing->grademethod) {
        $gradecalculator = examtest_testing_settings::create($examtest_testing->id)->get_grade_calculator();
        $gradecalculator->recompute_all_final_grades();
        examtest_testing_update_grades($examtest_testing);
    }

    $examtest_testingdateschanged = $oldexamtest_testing->timelimit   != $examtest_testing->timelimit
                     || $oldexamtest_testing->timeclose   != $examtest_testing->timeclose
                     || $oldexamtest_testing->graceperiod != $examtest_testing->graceperiod;
    if ($examtest_testingdateschanged) {
        examtest_testing_update_open_attempts(['examtest_testingid' => $examtest_testing->id]);
    }

    // Delete any previous preview attempts.
    examtest_testing_delete_previews($examtest_testing);

    // Repaginate, if asked to.
    if (!empty($examtest_testing->repaginatenow) && !examtest_testing_has_attempts($examtest_testing->id)) {
        examtest_testing_repaginate_questions($examtest_testing->id, $examtest_testing->questionsperpage);
    }

    return true;
}

/**
 * Given an ID of an instance of this module,
 * this function will permanently delete the instance
 * and any data that depends on it.
 *
 * @param int $id the id of the examtest_testing to delete.
 * @return bool success or failure.
 */
function examtest_testing_delete_instance($id) {
    global $DB;

    $examtest_testing = $DB->get_record('examtest_testing', ['id' => $id], '*', MUST_EXIST);

    examtest_testing_delete_all_attempts($examtest_testing);

    // Delete all overrides, and for performance do not log or check permissions.
    $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id);
    $examtest_testingobj->get_override_manager()->delete_all_overrides(shouldlog: false);

    examtest_testing_delete_references($examtest_testing->id);

    // We need to do the following deletes before we try and delete randoms, otherwise they would still be 'in use'.
    $DB->delete_records('examtest_testing_slots', ['examtest_testingid' => $examtest_testing->id]);
    $DB->delete_records('examtest_testing_sections', ['examtest_testingid' => $examtest_testing->id]);

    $DB->delete_records('examtest_testing_feedback', ['examtest_testingid' => $examtest_testing->id]);

    access_manager::delete_settings($examtest_testing);

    $events = $DB->get_records('event', ['modulename' => 'examtest_testing', 'instance' => $examtest_testing->id]);
    foreach ($events as $event) {
        $event = calendar_event::load($event);
        $event->delete();
    }

    examtest_testing_grade_item_delete($examtest_testing);
    // We must delete the module record after we delete the grade item.
    $DB->delete_records('examtest_testing', ['id' => $examtest_testing->id]);

    return true;
}

/**
 * Updates a examtest_testing object with override information for a user.
 *
 * Algorithm:  For each examtest_testing setting, if there is a matching user-specific override,
 *   then use that otherwise, if there are group-specific overrides, return the most
 *   lenient combination of them.  If neither applies, leave the examtest_testing setting unchanged.
 *
 *   Special case: if there is more than one password that applies to the user, then
 *   examtest_testing->extrapasswords will contain an array of strings giving the remaining
 *   passwords.
 *
 * @param stdClass $examtest_testing The examtest_testing object.
 * @param int $userid The userid.
 * @return stdClass $examtest_testing The updated examtest_testing object.
 */
function examtest_testing_update_effective_access($examtest_testing, $userid) {
    global $DB;

    // Check for user override.
    $override = $DB->get_record('examtest_testing_overrides', ['examtest_testing' => $examtest_testing->id, 'userid' => $userid]);

    if (!$override) {
        $override = new stdClass();
        $override->timeopen = null;
        $override->timeclose = null;
        $override->timelimit = null;
        $override->attempts = null;
        $override->password = null;
    }

    // Check for group overrides.
    $groupings = groups_get_user_groups($examtest_testing->course, $userid);

    if (!empty($groupings[0])) {
        // Select all overrides that apply to the User's groups.
        list($extra, $params) = $DB->get_in_or_equal(array_values($groupings[0]));
        $sql = "SELECT * FROM {examtest_testing_overrides}
                WHERE groupid $extra AND examtest_testing = ?";
        $params[] = $examtest_testing->id;
        $records = $DB->get_records_sql($sql, $params);

        // Combine the overrides.
        $opens = [];
        $closes = [];
        $limits = [];
        $attempts = [];
        $passwords = [];

        foreach ($records as $gpoverride) {
            if (isset($gpoverride->timeopen)) {
                $opens[] = $gpoverride->timeopen;
            }
            if (isset($gpoverride->timeclose)) {
                $closes[] = $gpoverride->timeclose;
            }
            if (isset($gpoverride->timelimit)) {
                $limits[] = $gpoverride->timelimit;
            }
            if (isset($gpoverride->attempts)) {
                $attempts[] = $gpoverride->attempts;
            }
            if (isset($gpoverride->password)) {
                $passwords[] = $gpoverride->password;
            }
        }
        // If there is a user override for a setting, ignore the group override.
        if (is_null($override->timeopen) && count($opens)) {
            $override->timeopen = min($opens);
        }
        if (is_null($override->timeclose) && count($closes)) {
            if (in_array(0, $closes)) {
                $override->timeclose = 0;
            } else {
                $override->timeclose = max($closes);
            }
        }
        if (is_null($override->timelimit) && count($limits)) {
            if (in_array(0, $limits)) {
                $override->timelimit = 0;
            } else {
                $override->timelimit = max($limits);
            }
        }
        if (is_null($override->attempts) && count($attempts)) {
            if (in_array(0, $attempts)) {
                $override->attempts = 0;
            } else {
                $override->attempts = max($attempts);
            }
        }
        if (is_null($override->password) && count($passwords)) {
            $override->password = array_shift($passwords);
            if (count($passwords)) {
                $override->extrapasswords = $passwords;
            }
        }

    }

    // Merge with examtest_testing defaults.
    $keys = ['timeopen', 'timeclose', 'timelimit', 'attempts', 'password', 'extrapasswords'];
    foreach ($keys as $key) {
        if (isset($override->{$key})) {
            $examtest_testing->{$key} = $override->{$key};
        }
    }

    return $examtest_testing;
}

/**
 * Delete all the attempts belonging to a examtest_testing.
 *
 * @param stdClass $examtest_testing The examtest_testing object.
 */
function examtest_testing_delete_all_attempts($examtest_testing) {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');
    question_engine::delete_questions_usage_by_activities(new qubaids_for_examtest_testing($examtest_testing->id));
    $DB->delete_records('examtest_testing_attempts', ['examtest_testing' => $examtest_testing->id]);
    $DB->delete_records('examtest_testing_grades', ['examtest_testing' => $examtest_testing->id]);
}

/**
 * Delete all the attempts belonging to a user in a particular examtest_testing.
 *
 * @param \examtest_testing\examtest_testing_settings $examtest_testing The examtest_testing object.
 * @param stdClass $user The user object.
 */
function examtest_testing_delete_user_attempts($examtest_testing, $user) {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');
    question_engine::delete_questions_usage_by_activities(new qubaids_for_users_attempts(
            $examtest_testing->get_examtest_testingid(), $user->id, 'all'));
    $params = [
        'examtest_testing' => $examtest_testing->get_examtest_testingid(),
        'userid' => $user->id,
    ];
    $DB->delete_records('examtest_testing_attempts', $params);
    $DB->delete_records('examtest_testing_grades', $params);
}

/**
 * Get the best current grade for a particular user in a examtest_testing.
 *
 * @param stdClass $examtest_testing the examtest_testing settings.
 * @param int $userid the id of the user.
 * @return float the user's current grade for this examtest_testing, or null if this user does
 * not have a grade on this examtest_testing.
 */
function examtest_testing_get_best_grade($examtest_testing, $userid) {
    global $DB;
    $grade = $DB->get_field('examtest_testing_grades', 'grade',
            ['examtest_testing' => $examtest_testing->id, 'userid' => $userid]);

    // Need to detect errors/no result, without catching 0 grades.
    if ($grade === false) {
        return null;
    }

    return $grade + 0; // Convert to number.
}

/**
 * Is this a graded examtest_testing? If this method returns true, you can assume that
 * $examtest_testing->grade and $examtest_testing->sumgrades are non-zero (for example, if you want to
 * divide by them).
 *
 * @param stdClass $examtest_testing a row from the examtest_testing table.
 * @return bool whether this is a graded examtest_testing.
 */
function examtest_testing_has_grades($examtest_testing) {
    return $examtest_testing->grade >= grade_calculator::ALMOST_ZERO && $examtest_testing->sumgrades >= grade_calculator::ALMOST_ZERO;
}

/**
 * Does this examtest_testing allow multiple tries?
 *
 * @return bool
 */
function examtest_testing_allows_multiple_tries($examtest_testing) {
    $bt = question_engine::get_behaviour_type($examtest_testing->preferredbehaviour);
    return $bt->allows_multiple_submitted_responses();
}

/**
 * Return a small object with summary information about what a
 * user has done with a given particular instance of this module
 * Used for user activity reports.
 * $return->time = the time they did it
 * $return->info = a short text description
 *
 * @param stdClass $course
 * @param stdClass $user
 * @param stdClass $mod
 * @param stdClass $examtest_testing
 * @return stdClass|null
 */
function examtest_testing_user_outline($course, $user, $mod, $examtest_testing) {
    global $DB, $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    $grades = grade_get_grades($course->id, 'mod', 'examtest_testing', $examtest_testing->id, $user->id);

    if (empty($grades->items[0]->grades)) {
        return null;
    } else {
        $grade = reset($grades->items[0]->grades);
    }

    $result = new stdClass();
    // If the user can't see hidden grades, don't return that information.
    $gitem = grade_item::fetch(['id' => $grades->items[0]->id]);
    if (!$gitem->hidden || has_capability('moodle/grade:viewhidden', context_course::instance($course->id))) {
        $result->info = get_string('gradenoun') . ': ' . $grade->str_long_grade;
    } else {
        $result->info = get_string('gradenoun') . ': ' . get_string('hidden', 'grades');
    }

    $result->time = grade_get_date_for_user_grade($grade, $user);

    return $result;
}

/**
 * Print a detailed representation of what a  user has done with
 * a given particular instance of this module, for user activity reports.
 *
 * @param stdClass $course
 * @param stdClass $user
 * @param stdClass $mod
 * @param stdClass $examtest_testing
 * @return bool
 */
function examtest_testing_user_complete($course, $user, $mod, $examtest_testing) {
    global $DB, $CFG, $OUTPUT;
    require_once($CFG->libdir . '/gradelib.php');
    require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

    $grades = grade_get_grades($course->id, 'mod', 'examtest_testing', $examtest_testing->id, $user->id);
    if (!empty($grades->items[0]->grades)) {
        $grade = reset($grades->items[0]->grades);
        // If the user can't see hidden grades, don't return that information.
        $gitem = grade_item::fetch(['id' => $grades->items[0]->id]);
        if (!$gitem->hidden || has_capability('moodle/grade:viewhidden', context_course::instance($course->id))) {
            echo $OUTPUT->container(get_string('gradenoun').': '.$grade->str_long_grade);
            if ($grade->str_feedback) {
                echo $OUTPUT->container(get_string('feedback').': '.$grade->str_feedback);
            }
        } else {
            echo $OUTPUT->container(get_string('gradenoun') . ': ' . get_string('hidden', 'grades'));
            if ($grade->str_feedback) {
                echo $OUTPUT->container(get_string('feedback').': '.get_string('hidden', 'grades'));
            }
        }
    }

    if ($attempts = $DB->get_records('examtest_testing_attempts',
            ['userid' => $user->id, 'examtest_testing' => $examtest_testing->id], 'attempt')) {
        foreach ($attempts as $attempt) {
            echo get_string('attempt', 'examtest_testing', $attempt->attempt) . ': ';
            if ($attempt->state != examtest_testing_attempt::FINISHED) {
                echo examtest_testing_attempt_state_name($attempt->state);
            } else {
                if (!isset($gitem)) {
                    if (!empty($grades->items[0]->grades)) {
                        $gitem = grade_item::fetch(['id' => $grades->items[0]->id]);
                    } else {
                        $gitem = new stdClass();
                        $gitem->hidden = true;
                    }
                }
                if (!$gitem->hidden || has_capability('moodle/grade:viewhidden', context_course::instance($course->id))) {
                    echo examtest_testing_format_grade($examtest_testing, $attempt->sumgrades) . '/' . examtest_testing_format_grade($examtest_testing, $examtest_testing->sumgrades);
                } else {
                    echo get_string('hidden', 'grades');
                }
                echo ' - '.userdate($attempt->timefinish).'<br />';
            }
        }
    } else {
        print_string('noattempts', 'examtest_testing');
    }

    return true;
}


/**
 * @param int|array $examtest_testingids A examtest_testing ID, or an array of examtest_testing IDs.
 * @param int $userid the userid.
 * @param string $status 'all', 'finished' or 'unfinished' to control
 * @param bool $includepreviews
 * @return array of all the user's attempts at this examtest_testing. Returns an empty
 *      array if there are none.
 */
function examtest_testing_get_user_attempts($examtest_testingids, $userid, $status = 'finished', $includepreviews = false) {
    global $DB;

    $params = [];
    switch ($status) {
        case 'all':
            $statuscondition = '';
            break;

        case 'finished':
            $statuscondition = ' AND state IN (:state1, :state2)';
            $params['state1'] = examtest_testing_attempt::FINISHED;
            $params['state2'] = examtest_testing_attempt::ABANDONED;
            break;

        case 'unfinished':
            $statuscondition = ' AND state IN (:state1, :state2)';
            $params['state1'] = examtest_testing_attempt::IN_PROGRESS;
            $params['state2'] = examtest_testing_attempt::OVERDUE;
            break;
    }

    $examtest_testingids = (array) $examtest_testingids;
    list($insql, $inparams) = $DB->get_in_or_equal($examtest_testingids, SQL_PARAMS_NAMED);
    $params += $inparams;
    $params['userid'] = $userid;

    $previewclause = '';
    if (!$includepreviews) {
        $previewclause = ' AND preview = 0';
    }

    return $DB->get_records_select('examtest_testing_attempts',
            "examtest_testing $insql AND userid = :userid" . $previewclause . $statuscondition,
            $params, 'examtest_testing, attempt ASC');
}

/**
 * Return grade for given user or all users.
 *
 * @param int $examtest_testingid id of examtest_testing
 * @param int $userid optional user id, 0 means all users
 * @return array array of grades, false if none. These are raw grades. They should
 * be processed with examtest_testing_format_grade for display.
 */
function examtest_testing_get_user_grades($examtest_testing, $userid = 0) {
    global $CFG, $DB;

    $params = [$examtest_testing->id];
    $usertest = '';
    if ($userid) {
        $params[] = $userid;
        $usertest = 'AND u.id = ?';
    }
    return $DB->get_records_sql("
            SELECT
                u.id,
                u.id AS userid,
                qg.grade AS rawgrade,
                qg.timemodified AS dategraded,
                MAX(qa.timefinish) AS datesubmitted

            FROM {user} u
            JOIN {examtest_testing_grades} qg ON u.id = qg.userid
            JOIN {examtest_testing_attempts} qa ON qa.examtest_testing = qg.examtest_testing AND qa.userid = u.id

            WHERE qg.examtest_testing = ?
            $usertest
            GROUP BY u.id, qg.grade, qg.timemodified", $params);
}

/**
 * Round a grade to the correct number of decimal places, and format it for display.
 *
 * @param stdClass $examtest_testing The examtest_testing table row, only $examtest_testing->decimalpoints is used.
 * @param float|null $grade The grade to round and display (or null meaning no grade).
 * @return string
 */
function examtest_testing_format_grade($examtest_testing, $grade) {
    if (is_null($grade)) {
        return get_string('notyetgraded', 'examtest_testing');
    }
    return format_float($grade, $examtest_testing->decimalpoints);
}

/**
 * Determine the correct number of decimal places required to format a grade.
 *
 * @param stdClass $examtest_testing The examtest_testing table row, only $examtest_testing->decimalpoints and
 *      ->questiondecimalpoints are used.
 * @return integer
 */
function examtest_testing_get_grade_format($examtest_testing) {
    if (empty($examtest_testing->questiondecimalpoints)) {
        $examtest_testing->questiondecimalpoints = -1;
    }

    if ($examtest_testing->questiondecimalpoints == -1) {
        return $examtest_testing->decimalpoints;
    }

    return $examtest_testing->questiondecimalpoints;
}

/**
 * Round a grade to the correct number of decimal places, and format it for display.
 *
 * @param stdClass $examtest_testing The examtest_testing table row, only $examtest_testing->decimalpoints is used.
 * @param float $grade The grade to round.
 * @return string
 */
function examtest_testing_format_question_grade($examtest_testing, $grade) {
    return format_float($grade, examtest_testing_get_grade_format($examtest_testing));
}

/**
 * Update grades in central gradebook
 *
 * @category grade
 * @param stdClass $examtest_testing the examtest_testing settings.
 * @param int $userid specific user only, 0 means all users.
 * @param bool $nullifnone If a single user is specified and $nullifnone is true a grade item with a null rawgrade will be inserted
 */
function examtest_testing_update_grades($examtest_testing, $userid = 0, $nullifnone = true) {
    global $CFG, $DB;
    require_once($CFG->libdir . '/gradelib.php');

    if ($examtest_testing->grade == 0) {
        examtest_testing_grade_item_update($examtest_testing);

    } else if ($grades = examtest_testing_get_user_grades($examtest_testing, $userid)) {
        examtest_testing_grade_item_update($examtest_testing, $grades);

    } else if ($userid && $nullifnone) {
        $grade = new stdClass();
        $grade->userid = $userid;
        $grade->rawgrade = null;
        examtest_testing_grade_item_update($examtest_testing, $grade);

    } else {
        examtest_testing_grade_item_update($examtest_testing);
    }
}

/**
 * Create or update the grade item for given examtest_testing
 *
 * @category grade
 * @param stdClass $examtest_testing object with extra cmidnumber
 * @param mixed $grades optional array/object of grade(s); 'reset' means reset grades in gradebook
 * @return int 0 if ok, error code otherwise
 */
function examtest_testing_grade_item_update($examtest_testing, $grades = null) {
    global $CFG, $OUTPUT;
    require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');
    require_once($CFG->libdir . '/gradelib.php');

    if (property_exists($examtest_testing, 'cmidnumber')) { // May not be always present.
        $params = ['itemname' => $examtest_testing->name, 'idnumber' => $examtest_testing->cmidnumber];
    } else {
        $params = ['itemname' => $examtest_testing->name];
    }

    if ($examtest_testing->grade > 0) {
        $params['gradetype'] = GRADE_TYPE_VALUE;
        $params['grademax']  = $examtest_testing->grade;
        $params['grademin']  = 0;

    } else {
        $params['gradetype'] = GRADE_TYPE_NONE;
    }

    // What this is trying to do:
    // 1. If the examtest_testing is set to not show grades while the examtest_testing is still open,
    //    and is set to show grades after the examtest_testing is closed, then create the
    //    grade_item with a show-after date that is the examtest_testing close date.
    // 2. If the examtest_testing is set to not show grades at either of those times,
    //    create the grade_item as hidden.
    // 3. If the examtest_testing is set to show grades, create the grade_item visible.
    $openreviewoptions = display_options::make_from_examtest_testing($examtest_testing,
            display_options::LATER_WHILE_OPEN);
    $closedreviewoptions = display_options::make_from_examtest_testing($examtest_testing,
            display_options::AFTER_CLOSE);
    if ($openreviewoptions->marks < question_display_options::MARK_AND_MAX &&
            $closedreviewoptions->marks < question_display_options::MARK_AND_MAX) {
        $params['hidden'] = 1;

    } else if ($openreviewoptions->marks < question_display_options::MARK_AND_MAX &&
            $closedreviewoptions->marks >= question_display_options::MARK_AND_MAX) {
        if ($examtest_testing->timeclose) {
            $params['hidden'] = $examtest_testing->timeclose;
        } else {
            $params['hidden'] = 1;
        }

    } else {
        // Either
        // a) both open and closed enabled
        // b) open enabled, closed disabled - we can not "hide after",
        //    grades are kept visible even after closing.
        $params['hidden'] = 0;
    }

    if (!$params['hidden']) {
        // If the grade item is not hidden by the examtest_testing logic, then we need to
        // hide it if the examtest_testing is hidden from students.
        if (property_exists($examtest_testing, 'visible')) {
            // Saving the examtest_testing form, and cm not yet updated in the database.
            $params['hidden'] = !$examtest_testing->visible;
        } else {
            $cm = get_coursemodule_from_instance('examtest_testing', $examtest_testing->id);
            $params['hidden'] = !$cm->visible;
        }
    }

    if ($grades  === 'reset') {
        $params['reset'] = true;
        $grades = null;
    }

    $gradebook_grades = grade_get_grades($examtest_testing->course, 'mod', 'examtest_testing', $examtest_testing->id);
    if (!empty($gradebook_grades->items)) {
        $grade_item = $gradebook_grades->items[0];
        if ($grade_item->locked) {
            // NOTE: this is an extremely nasty hack! It is not a bug if this confirmation fails badly. --skodak.
            $confirm_regrade = optional_param('confirm_regrade', 0, PARAM_INT);
            if (!$confirm_regrade) {
                if (!AJAX_SCRIPT) {
                    $message = get_string('gradeitemislocked', 'grades');
                    $back_link = $CFG->wwwroot . '/mod/exam/test/testing/report.php?q=' . $examtest_testing->id .
                            '&amp;mode=overview';
                    $regrade_link = qualified_me() . '&amp;confirm_regrade=1';
                    echo $OUTPUT->box_start('generalbox', 'notice');
                    echo '<p>'. $message .'</p>';
                    echo $OUTPUT->container_start('buttons');
                    echo $OUTPUT->single_button($regrade_link, get_string('regradeanyway', 'grades'));
                    echo $OUTPUT->single_button($back_link,  get_string('cancel'));
                    echo $OUTPUT->container_end();
                    echo $OUTPUT->box_end();
                }
                return GRADE_UPDATE_ITEM_LOCKED;
            }
        }
    }

    return grade_update('examtest/testing', $examtest_testing->course, 'mod', 'examtest_testing', $examtest_testing->id, 0, $grades, $params);
}

/**
 * Delete grade item for given examtest_testing
 *
 * @category grade
 * @param stdClass $examtest_testing object
 * @return int
 */
function examtest_testing_grade_item_delete($examtest_testing) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    return grade_update('examtest/testing', $examtest_testing->course, 'mod', 'examtest_testing', $examtest_testing->id, 0,
            null, ['deleted' => 1]);
}

/**
 * This standard function will check all instances of this module
 * and make sure there are up-to-date events created for each of them.
 * If courseid = 0, then every examtest_testing event in the site is checked, else
 * only examtest_testing events belonging to the course specified are checked.
 * This function is used, in its new format, by restore_refresh_events()
 *
 * @param int $courseid
 * @param int|stdClass $instance examtest_testing module instance or ID.
 * @param int|stdClass $cm Course module object or ID (not used in this module).
 * @return bool
 */
function examtest_testing_refresh_events($courseid = 0, $instance = null, $cm = null) {
    global $DB;

    // If we have instance information then we can just update the one event instead of updating all events.
    if (isset($instance)) {
        if (!is_object($instance)) {
            $instance = $DB->get_record('examtest_testing', ['id' => $instance], '*', MUST_EXIST);
        }
        examtest_testing_update_events($instance);
        return true;
    }

    if ($courseid == 0) {
        if (!$examtest_testingzes = $DB->get_records('examtest_testing')) {
            return true;
        }
    } else {
        if (!$examtest_testingzes = $DB->get_records('examtest_testing', ['course' => $courseid])) {
            return true;
        }
    }

    foreach ($examtest_testingzes as $examtest_testing) {
        examtest_testing_update_events($examtest_testing);
    }

    return true;
}

/**
 * Returns all examtest_testing graded users since a given time for specified examtest_testing
 */
function examtest_testing_get_recent_mod_activity(&$activities, &$index, $timestart,
        $courseid, $cmid, $userid = 0, $groupid = 0) {
    global $CFG, $USER, $DB;
    require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

    $course = get_course($courseid);
    $modinfo = get_fast_modinfo($course);

    $cm = $modinfo->cms[$cmid];
    $examtest_testing = $DB->get_record('examtest_testing', ['id' => $cm->instance]);

    if ($userid) {
        $userselect = "AND u.id = :userid";
        $params['userid'] = $userid;
    } else {
        $userselect = '';
    }

    if ($groupid) {
        $groupselect = 'AND gm.groupid = :groupid';
        $groupjoin   = 'JOIN {groups_members} gm ON  gm.userid=u.id';
        $params['groupid'] = $groupid;
    } else {
        $groupselect = '';
        $groupjoin   = '';
    }

    $params['timestart'] = $timestart;
    $params['examtest_testingid'] = $examtest_testing->id;

    $userfieldsapi = \core_user\fields::for_userpic();
    $ufields = $userfieldsapi->get_sql('u', false, '', 'useridagain', false)->selects;
    if (!$attempts = $DB->get_records_sql("
              SELECT qa.*,
                     {$ufields}
                FROM {examtest_testing_attempts} qa
                     JOIN {user} u ON u.id = qa.userid
                     $groupjoin
               WHERE qa.timefinish > :timestart
                 AND qa.examtest_testing = :examtest_testingid
                 AND qa.preview = 0
                     $userselect
                     $groupselect
            ORDER BY qa.timefinish ASC", $params)) {
        return;
    }

    $context         = context_module::instance($cm->id);
    $accessallgroups = has_capability('moodle/site:accessallgroups', $context);
    $viewfullnames   = has_capability('moodle/site:viewfullnames', $context);
    $grader          = has_capability('examtest/testing:viewreports', $context);
    $groupmode       = groups_get_activity_groupmode($cm, $course);

    $usersgroups = null;
    $aname = format_string($cm->name, true);
    foreach ($attempts as $attempt) {
        if ($attempt->userid != $USER->id) {
            if (!$grader) {
                // Grade permission required.
                continue;
            }

            if ($groupmode == SEPARATEGROUPS and !$accessallgroups) {
                $usersgroups = groups_get_all_groups($course->id,
                        $attempt->userid, $cm->groupingid);
                $usersgroups = array_keys($usersgroups);
                if (!array_intersect($usersgroups, $modinfo->get_groups($cm->groupingid))) {
                    continue;
                }
            }
        }

        $options = examtest_testing_get_review_options($examtest_testing, $attempt, $context);

        $tmpactivity = new stdClass();

        $tmpactivity->type       = 'examtest_testing';
        $tmpactivity->cmid       = $cm->id;
        $tmpactivity->name       = $aname;
        $tmpactivity->sectionnum = $cm->sectionnum;
        $tmpactivity->timestamp  = $attempt->timefinish;

        $tmpactivity->content = new stdClass();
        $tmpactivity->content->attemptid = $attempt->id;
        $tmpactivity->content->attempt   = $attempt->attempt;
        if (examtest_testing_has_grades($examtest_testing) && $options->marks >= question_display_options::MARK_AND_MAX) {
            $tmpactivity->content->sumgrades = examtest_testing_format_grade($examtest_testing, $attempt->sumgrades);
            $tmpactivity->content->maxgrade  = examtest_testing_format_grade($examtest_testing, $examtest_testing->sumgrades);
        } else {
            $tmpactivity->content->sumgrades = null;
            $tmpactivity->content->maxgrade  = null;
        }

        $tmpactivity->user = user_picture::unalias($attempt, null, 'useridagain');
        $tmpactivity->user->fullname  = fullname($tmpactivity->user, $viewfullnames);

        $activities[$index++] = $tmpactivity;
    }
}

function examtest_testing_print_recent_mod_activity($activity, $courseid, $detail, $modnames) {
    global $CFG, $OUTPUT;

    echo '<table border="0" cellpadding="3" cellspacing="0" class="forum-recent">';

    echo '<tr><td class="userpicture" valign="top">';
    echo $OUTPUT->user_picture($activity->user, ['courseid' => $courseid]);
    echo '</td><td>';

    if ($detail) {
        $modname = $modnames[$activity->type];
        echo '<div class="title">';
        echo $OUTPUT->image_icon('monologo', $modname, $activity->type);
        echo '<a href="' . $CFG->wwwroot . '/mod/exam/test/testing/view.php?id=' .
                $activity->cmid . '">' . $activity->name . '</a>';
        echo '</div>';
    }

    echo '<div class="grade">';
    echo  get_string('attempt', 'examtest_testing', $activity->content->attempt);
    if (isset($activity->content->maxgrade)) {
        $grades = $activity->content->sumgrades . ' / ' . $activity->content->maxgrade;
        echo ': (<a href="' . $CFG->wwwroot . '/mod/exam/test/testing/review.php?attempt=' .
                $activity->content->attemptid . '">' . $grades . '</a>)';
    }
    echo '</div>';

    echo '<div class="user">';
    echo '<a href="' . $CFG->wwwroot . '/user/view.php?id=' . $activity->user->id .
            '&amp;course=' . $courseid . '">' . $activity->user->fullname .
            '</a> - ' . userdate($activity->timestamp);
    echo '</div>';

    echo '</td></tr></table>';

    return;
}

/**
 * Pre-process the examtest_testing options form data, making any necessary adjustments.
 * Called by add/update instance in this file.
 *
 * @param stdClass $examtest_testing The variables set on the form.
 */
function examtest_testing_process_options($examtest_testing) {
    global $CFG;
    require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');
    require_once($CFG->libdir . '/questionlib.php');

    $examtest_testing->timemodified = time();

    // examtest_testing name.
    if (!empty($examtest_testing->name)) {
        $examtest_testing->name = trim($examtest_testing->name);
    }

    // Password field - different in form to stop browsers that remember passwords
    // getting confused.
    $examtest_testing->password = $examtest_testing->examtest_testingpassword;
    unset($examtest_testing->examtest_testingpassword);

    // examtest_testing feedback.
    if (isset($examtest_testing->feedbacktext)) {
        // Clean up the boundary text.
        for ($i = 0; $i < count($examtest_testing->feedbacktext); $i += 1) {
            if (empty($examtest_testing->feedbacktext[$i]['text'])) {
                $examtest_testing->feedbacktext[$i]['text'] = '';
            } else {
                $examtest_testing->feedbacktext[$i]['text'] = trim($examtest_testing->feedbacktext[$i]['text']);
            }
        }

        // Check the boundary value is a number or a percentage, and in range.
        $i = 0;
        while (!empty($examtest_testing->feedbackboundaries[$i])) {
            $boundary = trim($examtest_testing->feedbackboundaries[$i]);
            if (!is_numeric($boundary)) {
                if (strlen($boundary) > 0 && $boundary[strlen($boundary) - 1] == '%') {
                    $boundary = trim(substr($boundary, 0, -1));
                    if (is_numeric($boundary)) {
                        $boundary = $boundary * $examtest_testing->grade / 100.0;
                    } else {
                        return get_string('feedbackerrorboundaryformat', 'examtest_testing', $i + 1);
                    }
                }
            }
            if ($boundary <= 0 || $boundary >= $examtest_testing->grade) {
                return get_string('feedbackerrorboundaryoutofrange', 'examtest_testing', $i + 1);
            }
            if ($i > 0 && $boundary >= $examtest_testing->feedbackboundaries[$i - 1]) {
                return get_string('feedbackerrororder', 'examtest_testing', $i + 1);
            }
            $examtest_testing->feedbackboundaries[$i] = $boundary;
            $i += 1;
        }
        $numboundaries = $i;

        // Check there is nothing in the remaining unused fields.
        if (!empty($examtest_testing->feedbackboundaries)) {
            for ($i = $numboundaries; $i < count($examtest_testing->feedbackboundaries); $i += 1) {
                if (!empty($examtest_testing->feedbackboundaries[$i]) &&
                        trim($examtest_testing->feedbackboundaries[$i]) != '') {
                    return get_string('feedbackerrorjunkinboundary', 'examtest_testing', $i + 1);
                }
            }
        }
        for ($i = $numboundaries + 1; $i < count($examtest_testing->feedbacktext); $i += 1) {
            if (!empty($examtest_testing->feedbacktext[$i]['text']) &&
                    trim($examtest_testing->feedbacktext[$i]['text']) != '') {
                return get_string('feedbackerrorjunkinfeedback', 'examtest_testing', $i + 1);
            }
        }
        // Needs to be bigger than $examtest_testing->grade because of '<' test in examtest_testing_feedback_for_grade().
        $examtest_testing->feedbackboundaries[-1] = $examtest_testing->grade + 1;
        $examtest_testing->feedbackboundaries[$numboundaries] = 0;
        $examtest_testing->feedbackboundarycount = $numboundaries;
    } else {
        $examtest_testing->feedbackboundarycount = -1;
    }

    // Combing the individual settings into the review columns.
    $examtest_testing->reviewattempt = examtest_testing_review_option_form_to_db($examtest_testing, 'attempt');
    $examtest_testing->reviewcorrectness = examtest_testing_review_option_form_to_db($examtest_testing, 'correctness');
    $examtest_testing->reviewmaxmarks = examtest_testing_review_option_form_to_db($examtest_testing, 'maxmarks');
    $examtest_testing->reviewmarks = examtest_testing_review_option_form_to_db($examtest_testing, 'marks');
    $examtest_testing->reviewspecificfeedback = examtest_testing_review_option_form_to_db($examtest_testing, 'specificfeedback');
    $examtest_testing->reviewgeneralfeedback = examtest_testing_review_option_form_to_db($examtest_testing, 'generalfeedback');
    $examtest_testing->reviewrightanswer = examtest_testing_review_option_form_to_db($examtest_testing, 'rightanswer');
    $examtest_testing->reviewoverallfeedback = examtest_testing_review_option_form_to_db($examtest_testing, 'overallfeedback');
    $examtest_testing->reviewattempt |= display_options::DURING;
    $examtest_testing->reviewoverallfeedback &= ~display_options::DURING;

    // Ensure that disabled checkboxes in completion settings are set to 0.
    // But only if the completion settinsg are unlocked.
    if (!empty($examtest_testing->completionunlocked)) {
        if (empty($examtest_testing->completionusegrade)) {
            $examtest_testing->completionpassgrade = 0;
        }
        if (empty($examtest_testing->completionpassgrade)) {
            $examtest_testing->completionattemptsexhausted = 0;
        }
        if (empty($examtest_testing->completionminattemptsenabled)) {
            $examtest_testing->completionminattempts = 0;
        }
    }
}

/**
 * Helper function for {@link examtest_testing_process_options()}.
 * @param stdClass $fromform the sumbitted form date.
 * @param string $field one of the review option field names.
 */
function examtest_testing_review_option_form_to_db($fromform, $field) {
    static $times = [
        'during' => display_options::DURING,
        'immediately' => display_options::IMMEDIATELY_AFTER,
        'open' => display_options::LATER_WHILE_OPEN,
        'closed' => display_options::AFTER_CLOSE,
    ];

    $review = 0;
    foreach ($times as $whenname => $when) {
        $fieldname = $field . $whenname;
        if (!empty($fromform->$fieldname)) {
            $review |= $when;
            unset($fromform->$fieldname);
        }
    }

    return $review;
}

/**
 * In place editable callback for slot displaynumber.
 *
 * @param string $itemtype slotdisplarnumber
 * @param int $itemid the id of the slot in the examtest_testing_slots table
 * @param string $newvalue the new value for displaynumber field for a given slot in the examtest_testing_slots table
 * @return \core\output\inplace_editable|void
 */
function examtest_testing_inplace_editable(string $itemtype, int $itemid, string $newvalue): \core\output\inplace_editable {
    global $DB;

    if ($itemtype === 'slotdisplaynumber') {
        // Work out which examtest_testing and slot this is.
        $slot = $DB->get_record('examtest_testing_slots', ['id' => $itemid], '*', MUST_EXIST);
        $examtest_testingobj = examtest_testing_settings::create($slot->examtest_testingid);

        // Validate the context, and check the required capability.
        $context = $examtest_testingobj->get_context();
        \core_external\external_api::validate_context($context);
        require_capability('examtest/testing:manage', $context);

        // Update the value - truncating the size of the DB column.
        $structure = $examtest_testingobj->get_structure();
        $structure->update_slot_display_number($itemid, core_text::substr($newvalue, 0, 16));

        // Prepare the element for the output.
        return $structure->make_slot_display_number_in_place_editable($itemid, $context);
    }
}

/**
 * This function is called at the end of examtest_testing_add_instance
 * and examtest_testing_update_instance, to do the common processing.
 *
 * @param stdClass $examtest_testing the examtest_testing object.
 */
function examtest_testing_after_add_or_update($examtest_testing) {
    global $DB;
    $cmid = $examtest_testing->coursemodule;

    // We need to use context now, so we need to make sure all needed info is already in db.
    $DB->set_field('course_modules', 'instance', $examtest_testing->id, ['id' => $cmid]);
    $context = context_module::instance($cmid);

    // Save the feedback.
    $DB->delete_records('examtest_testing_feedback', ['examtest_testingid' => $examtest_testing->id]);

    for ($i = 0; $i <= $examtest_testing->feedbackboundarycount; $i++) {
        $feedback = new stdClass();
        $feedback->examtest_testingid = $examtest_testing->id;
        $feedback->feedbacktext = $examtest_testing->feedbacktext[$i]['text'];
        $feedback->feedbacktextformat = $examtest_testing->feedbacktext[$i]['format'];
        $feedback->mingrade = $examtest_testing->feedbackboundaries[$i];
        $feedback->maxgrade = $examtest_testing->feedbackboundaries[$i - 1];
        $feedback->id = $DB->insert_record('examtest_testing_feedback', $feedback);
        $feedbacktext = file_save_draft_area_files((int)$examtest_testing->feedbacktext[$i]['itemid'],
                $context->id, 'examtest_testing', 'feedback', $feedback->id,
                ['subdirs' => false, 'maxfiles' => -1, 'maxbytes' => 0],
                $examtest_testing->feedbacktext[$i]['text']);
        $DB->set_field('examtest_testing_feedback', 'feedbacktext', $feedbacktext,
                ['id' => $feedback->id]);
    }

    // Store any settings belonging to the access rules.
    access_manager::save_settings($examtest_testing);

    // Update the events relating to this examtest_testing.
    examtest_testing_update_events($examtest_testing);
    $completionexpected = (!empty($examtest_testing->completionexpected)) ? $examtest_testing->completionexpected : null;
    \core_completion\api::update_completion_date_event($examtest_testing->coursemodule, 'examtest_testing', $examtest_testing->id, $completionexpected);

    // Update related grade item.
    examtest_testing_grade_item_update($examtest_testing);
}

/**
 * This function updates the events associated to the examtest_testing.
 * If $override is non-zero, then it updates only the events
 * associated with the specified override.
 *
 * @param stdClass $examtest_testing the examtest_testing object.
 * @param stdClass|null $override limit to a specific override
 */
function examtest_testing_update_events($examtest_testing, $override = null) {
    global $DB;

    // Load the old events relating to this examtest_testing.
    $conds = ['modulename' => 'examtest_testing',
                   'instance' => $examtest_testing->id];
    if (!empty($override)) {
        // Only load events for this override.
        if (isset($override->userid)) {
            $conds['userid'] = $override->userid;
        } else {
            $conds['groupid'] = $override->groupid;
        }
    }
    $oldevents = $DB->get_records('event', $conds, 'id ASC');

    // Now make a to-do list of all that needs to be updated.
    if (empty($override)) {
        // We are updating the primary settings for the examtest_testing, so we need to add all the overrides.
        $overrides = $DB->get_records('examtest_testing_overrides', ['examtest_testing' => $examtest_testing->id], 'id ASC');
        // It is necessary to add an empty stdClass to the beginning of the array as the $oldevents
        // list contains the original (non-override) event for the module. If this is not included
        // the logic below will end up updating the wrong row when we try to reconcile this $overrides
        // list against the $oldevents list.
        array_unshift($overrides, new stdClass());
    } else {
        // Just do the one override.
        $overrides = [$override];
    }

    // Get group override priorities.
    $grouppriorities = examtest_testing_get_group_override_priorities($examtest_testing->id);

    foreach ($overrides as $current) {
        $groupid   = isset($current->groupid)?  $current->groupid : 0;
        $userid    = isset($current->userid)? $current->userid : 0;
        $timeopen  = isset($current->timeopen)?  $current->timeopen : $examtest_testing->timeopen;
        $timeclose = isset($current->timeclose)? $current->timeclose : $examtest_testing->timeclose;

        // Only add open/close events for an override if they differ from the examtest_testing default.
        $addopen  = empty($current->id) || !empty($current->timeopen);
        $addclose = empty($current->id) || !empty($current->timeclose);

        if (!empty($examtest_testing->coursemodule)) {
            $cmid = $examtest_testing->coursemodule;
        } else {
            $cmid = get_coursemodule_from_instance('examtest_testing', $examtest_testing->id, $examtest_testing->course)->id;
        }

        $event = new stdClass();
        $event->type = !$timeclose ? CALENDAR_EVENT_TYPE_ACTION : CALENDAR_EVENT_TYPE_STANDARD;
        $event->description = format_module_intro('examtest_testing', $examtest_testing, $cmid, false);
        $event->format = FORMAT_HTML;
        // Events module won't show user events when the courseid is nonzero.
        $event->courseid    = ($userid) ? 0 : $examtest_testing->course;
        $event->groupid     = $groupid;
        $event->userid      = $userid;
        $event->modulename  = 'examtest_testing';
        $event->instance    = $examtest_testing->id;
        $event->timestart   = $timeopen;
        $event->timeduration = max($timeclose - $timeopen, 0);
        $event->timesort    = $timeopen;
        $event->visible     = instance_is_visible('examtest_testing', $examtest_testing);
        $event->eventtype   = EXAMTEST_TESTING_EVENT_TYPE_OPEN;
        $event->priority    = null;

        // Determine the event name and priority.
        if ($groupid) {
            // Group override event.
            $params = new stdClass();
            $params->examtest_testing = $examtest_testing->name;
            $params->group = groups_get_group_name($groupid);
            if ($params->group === false) {
                // Group doesn't exist, just skip it.
                continue;
            }
            $eventname = get_string('overridegroupeventname', 'examtest_testing', $params);
            // Set group override priority.
            if ($grouppriorities !== null) {
                $openpriorities = $grouppriorities['open'];
                if (isset($openpriorities[$timeopen])) {
                    $event->priority = $openpriorities[$timeopen];
                }
            }
        } else if ($userid) {
            // User override event.
            $params = new stdClass();
            $params->examtest_testing = $examtest_testing->name;
            $eventname = get_string('overrideusereventname', 'examtest_testing', $params);
            // Set user override priority.
            $event->priority = CALENDAR_EVENT_USER_OVERRIDE_PRIORITY;
        } else {
            // The parent event.
            $eventname = $examtest_testing->name;
        }

        if ($addopen or $addclose) {
            // Separate start and end events.
            $event->timeduration  = 0;
            if ($timeopen && $addopen) {
                if ($oldevent = array_shift($oldevents)) {
                    $event->id = $oldevent->id;
                } else {
                    unset($event->id);
                }
                $event->name = get_string('examtest_testingeventopens', 'examtest_testing', $eventname);
                // The method calendar_event::create will reuse a db record if the id field is set.
                calendar_event::create($event, false);
            }
            if ($timeclose && $addclose) {
                if ($oldevent = array_shift($oldevents)) {
                    $event->id = $oldevent->id;
                } else {
                    unset($event->id);
                }
                $event->type      = CALENDAR_EVENT_TYPE_ACTION;
                $event->name      = get_string('examtest_testingeventcloses', 'examtest_testing', $eventname);
                $event->timestart = $timeclose;
                $event->timesort  = $timeclose;
                $event->eventtype = EXAMTEST_TESTING_EVENT_TYPE_CLOSE;
                if ($groupid && $grouppriorities !== null) {
                    $closepriorities = $grouppriorities['close'];
                    if (isset($closepriorities[$timeclose])) {
                        $event->priority = $closepriorities[$timeclose];
                    }
                }
                calendar_event::create($event, false);
            }
        }
    }

    // Delete any leftover events.
    foreach ($oldevents as $badevent) {
        $badevent = calendar_event::load($badevent);
        $badevent->delete();
    }
}

/**
 * Calculates the priorities of timeopen and timeclose values for group overrides for a examtest_testing.
 *
 * @param int $examtest_testingid The examtest_testing ID.
 * @return array|null Array of group override priorities for open and close times. Null if there are no group overrides.
 */
function examtest_testing_get_group_override_priorities($examtest_testingid) {
    global $DB;

    // Fetch group overrides.
    $where = 'examtest_testing = :examtest_testing AND groupid IS NOT NULL';
    $params = ['examtest_testing' => $examtest_testingid];
    $overrides = $DB->get_records_select('examtest_testing_overrides', $where, $params, '', 'id, timeopen, timeclose');
    if (!$overrides) {
        return null;
    }

    $grouptimeopen = [];
    $grouptimeclose = [];
    foreach ($overrides as $override) {
        if ($override->timeopen !== null && !in_array($override->timeopen, $grouptimeopen)) {
            $grouptimeopen[] = $override->timeopen;
        }
        if ($override->timeclose !== null && !in_array($override->timeclose, $grouptimeclose)) {
            $grouptimeclose[] = $override->timeclose;
        }
    }

    // Sort open times in ascending manner. The earlier open time gets higher priority.
    sort($grouptimeopen);
    // Set priorities.
    $opengrouppriorities = [];
    $openpriority = 1;
    foreach ($grouptimeopen as $timeopen) {
        $opengrouppriorities[$timeopen] = $openpriority++;
    }

    // Sort close times in descending manner. The later close time gets higher priority.
    rsort($grouptimeclose);
    // Set priorities.
    $closegrouppriorities = [];
    $closepriority = 1;
    foreach ($grouptimeclose as $timeclose) {
        $closegrouppriorities[$timeclose] = $closepriority++;
    }

    return [
        'open' => $opengrouppriorities,
        'close' => $closegrouppriorities
    ];
}

/**
 * List the actions that correspond to a view of this module.
 * This is used by the participation report.
 *
 * Note: This is not used by new logging system. Event with
 *       crud = 'r' and edulevel = LEVEL_PARTICIPATING will
 *       be considered as view action.
 *
 * @return array
 */
function examtest_testing_get_view_actions() {
    return ['view', 'view all', 'report', 'review'];
}

/**
 * List the actions that correspond to a post of this module.
 * This is used by the participation report.
 *
 * Note: This is not used by new logging system. Event with
 *       crud = ('c' || 'u' || 'd') and edulevel = LEVEL_PARTICIPATING
 *       will be considered as post action.
 *
 * @return array
 */
function examtest_testing_get_post_actions() {
    return ['attempt', 'close attempt', 'preview', 'editquestions',
            'delete attempt', 'manualgrade'];
}

/**
 * Standard callback used by questions_in_use.
 *
 * @param array $questionids of question ids.
 * @return bool whether any of these questions are used by any instance of this module.
 */
function examtest_testing_questions_in_use($questionids) {
    return question_engine::questions_in_use($questionids,
            new qubaid_join('{examtest_testing_attempts} examtest_testinga', 'examtest_testinga.uniqueid',
                'examtest_testinga.preview = 0'));
}

/**
 * Implementation of the function for printing the form elements that control
 * whether the course reset functionality affects the examtest_testing.
 *
 * @param MoodleQuickForm $mform the course reset form that is being built.
 */
function examtest_testing_reset_course_form_definition($mform) {
    $mform->addElement('header', 'examtest_testingheader', get_string('modulenameplural', 'examtest_testing'));
    $mform->addElement('advcheckbox', 'reset_examtest_testing_attempts',
            get_string('removeallexamtest_testingattempts', 'examtest_testing'));
    $mform->addElement('advcheckbox', 'reset_examtest_testing_user_overrides',
            get_string('removealluseroverrides', 'examtest_testing'));
    $mform->addElement('advcheckbox', 'reset_examtest_testing_group_overrides',
            get_string('removeallgroupoverrides', 'examtest_testing'));
}

/**
 * Course reset form defaults.
 * @return array the defaults.
 */
function examtest_testing_reset_course_form_defaults($course) {
    return ['reset_examtest_testing_attempts' => 1,
                 'reset_examtest_testing_group_overrides' => 1,
                 'reset_examtest_testing_user_overrides' => 1];
}

/**
 * Removes all grades from gradebook
 *
 * @param int $courseid
 * @param string optional type
 */
function examtest_testing_reset_gradebook($courseid, $type='') {
    global $CFG, $DB;

    $examtest_testingzes = $DB->get_records_sql("
            SELECT q.*, cm.idnumber as cmidnumber, q.course as courseid
            FROM {modules} m
            JOIN {course_modules} cm ON m.id = cm.module
            JOIN {examtest_testing} q ON cm.instance = q.id
            WHERE m.name = 'examtest_testing' AND cm.course = ?", [$courseid]);

    foreach ($examtest_testingzes as $examtest_testing) {
        examtest_testing_grade_item_update($examtest_testing, 'reset');
    }
}

/**
 * Actual implementation of the reset course functionality, delete all the
 * examtest_testing attempts for course $data->courseid, if $data->reset_examtest_testing_attempts is
 * set and true.
 *
 * Also, move the examtest_testing open and close dates, if the course start date is changing.
 *
 * @param stdClass $data the data submitted from the reset course.
 * @return array status array
 */
function examtest_testing_reset_userdata($data) {
    global $CFG, $DB;
    require_once($CFG->libdir . '/questionlib.php');

    $componentstr = get_string('modulenameplural', 'examtest_testing');
    $status = [];

    // Delete attempts.
    if (!empty($data->reset_examtest_testing_attempts)) {
        question_engine::delete_questions_usage_by_activities(new qubaid_join(
                '{examtest_testing_attempts} examtest_testinga JOIN {examtest_testing} examtest_testing ON examtest_testinga.examtest_testing = examtest_testing.id',
                'examtest_testinga.uniqueid', 'examtest_testing.course = :examtest_testingcourseid',
                ['examtest_testingcourseid' => $data->courseid]));

        $DB->delete_records_select('examtest_testing_attempts',
                'examtest_testing IN (SELECT id FROM {examtest_testing} WHERE course = ?)', [$data->courseid]);
        $status[] = [
            'component' => $componentstr,
            'item' => get_string('attemptsdeleted', 'examtest_testing'),
            'error' => false];

        // Remove all grades from gradebook.
        $DB->delete_records_select('examtest_testing_grades',
                'examtest_testing IN (SELECT id FROM {examtest_testing} WHERE course = ?)', [$data->courseid]);
        if (empty($data->reset_gradebook_grades)) {
            examtest_testing_reset_gradebook($data->courseid);
        }
        $status[] = [
            'component' => $componentstr,
            'item' => get_string('gradesdeleted', 'examtest_testing'),
            'error' => false];
    }

    $purgeoverrides = false;

    // Remove user overrides.
    if (!empty($data->reset_examtest_testing_user_overrides)) {
        $DB->delete_records_select('examtest_testing_overrides',
                'examtest_testing IN (SELECT id FROM {examtest_testing} WHERE course = ?) AND userid IS NOT NULL', [$data->courseid]);
        $status[] = [
            'component' => $componentstr,
            'item' => get_string('useroverridesdeleted', 'examtest_testing'),
            'error' => false];
        $purgeoverrides = true;
    }
    // Remove group overrides.
    if (!empty($data->reset_examtest_testing_group_overrides)) {
        $DB->delete_records_select('examtest_testing_overrides',
                'examtest_testing IN (SELECT id FROM {examtest_testing} WHERE course = ?) AND groupid IS NOT NULL', [$data->courseid]);
        $status[] = [
            'component' => $componentstr,
            'item' => get_string('groupoverridesdeleted', 'examtest_testing'),
            'error' => false];
        $purgeoverrides = true;
    }

    // Updating dates - shift may be negative too.
    if ($data->timeshift) {
        $DB->execute("UPDATE {examtest_testing_overrides}
                         SET timeopen = timeopen + ?
                       WHERE examtest_testing IN (SELECT id FROM {examtest_testing} WHERE course = ?)
                         AND timeopen <> 0", [$data->timeshift, $data->courseid]);
        $DB->execute("UPDATE {examtest_testing_overrides}
                         SET timeclose = timeclose + ?
                       WHERE examtest_testing IN (SELECT id FROM {examtest_testing} WHERE course = ?)
                         AND timeclose <> 0", [$data->timeshift, $data->courseid]);

        $purgeoverrides = true;

        // Any changes to the list of dates that needs to be rolled should be same during course restore and course reset.
        // See MDL-9367.
        shift_course_mod_dates('examtest_testing', ['timeopen', 'timeclose'],
                $data->timeshift, $data->courseid);

        $status[] = [
            'component' => $componentstr,
            'item' => get_string('openclosedatesupdated', 'examtest_testing'),
            'error' => false];
    }

    if ($purgeoverrides) {
        \cache_helper::purge_by_event(\examtest_testing\local\override_cache::INVALIDATION_USERDATARESET);
    }

    return $status;
}

/**
 * Return a textual summary of the number of attempts that have been made at a particular examtest_testing,
 * returns '' if no attempts have been made yet, unless $returnzero is passed as true.
 *
 * @param stdClass $examtest_testing the examtest_testing object. Only $examtest_testing->id is used at the moment.
 * @param stdClass $cm the cm object. Only $cm->course, $cm->groupmode and
 *      $cm->groupingid fields are used at the moment.
 * @param bool $returnzero if false (default), when no attempts have been
 *      made '' is returned instead of 'Attempts: 0'.
 * @param int $currentgroup if there is a concept of current group where this method is being called
 *         (e.g. a report) pass it in here. Default 0 which means no current group.
 * @return string a string like "Attempts: 123", "Attemtps 123 (45 from your groups)" or
 *          "Attemtps 123 (45 from this group)".
 */
function examtest_testing_num_attempt_summary($examtest_testing, $cm, $returnzero = false, $currentgroup = 0) {
    global $DB, $USER;
    $numattempts = $DB->count_records('examtest_testing_attempts', ['examtest_testing' => $examtest_testing->id, 'preview' => 0]);
    if ($numattempts || $returnzero) {
        if (groups_get_activity_groupmode($cm)) {
            $a = new stdClass();
            $a->total = $numattempts;
            if ($currentgroup) {
                $a->group = $DB->count_records_sql('SELECT COUNT(DISTINCT qa.id) FROM ' .
                        '{examtest_testing_attempts} qa JOIN ' .
                        '{groups_members} gm ON qa.userid = gm.userid ' .
                        'WHERE examtest_testing = ? AND preview = 0 AND groupid = ?',
                        [$examtest_testing->id, $currentgroup]);
                return get_string('attemptsnumthisgroup', 'examtest_testing', $a);
            } else if ($groups = groups_get_all_groups($cm->course, $USER->id, $cm->groupingid)) {
                list($usql, $params) = $DB->get_in_or_equal(array_keys($groups));
                $a->group = $DB->count_records_sql('SELECT COUNT(DISTINCT qa.id) FROM ' .
                        '{examtest_testing_attempts} qa JOIN ' .
                        '{groups_members} gm ON qa.userid = gm.userid ' .
                        'WHERE examtest_testing = ? AND preview = 0 AND ' .
                        "groupid $usql", array_merge([$examtest_testing->id], $params));
                return get_string('attemptsnumyourgroups', 'examtest_testing', $a);
            }
        }
        return get_string('attemptsnum', 'examtest_testing', $numattempts);
    }
    return '';
}

/**
 * Returns the same as {@link examtest_testing_num_attempt_summary()} but wrapped in a link
 * to the examtest_testing reports.
 *
 * @param stdClass $examtest_testing the examtest_testing object. Only $examtest_testing->id is used at the moment.
 * @param stdClass $cm the cm object. Only $cm->course, $cm->groupmode and
 *      $cm->groupingid fields are used at the moment.
 * @param stdClass $context the examtest_testing context.
 * @param bool $returnzero if false (default), when no attempts have been made
 *      '' is returned instead of 'Attempts: 0'.
 * @param int $currentgroup if there is a concept of current group where this method is being called
 *         (e.g. a report) pass it in here. Default 0 which means no current group.
 * @return string HTML fragment for the link.
 */
function examtest_testing_attempt_summary_link_to_reports($examtest_testing, $cm, $context, $returnzero = false,
        $currentgroup = 0) {
    global $PAGE;

    return $PAGE->get_renderer('examtest_testing')->examtest_testing_attempt_summary_link_to_reports(
            $examtest_testing, $cm, $context, $returnzero, $currentgroup);
}

/**
 * @param string $feature FEATURE_xx constant for requested feature
 * @return mixed True if module supports feature, false if not, null if doesn't know or string for the module purpose.
 */
function examtest_testing_supports($feature) {
    switch($feature) {
        case FEATURE_GROUPS:                    return true;
        case FEATURE_GROUPINGS:                 return true;
        case FEATURE_MOD_INTRO:                 return true;
        case FEATURE_COMPLETION_TRACKS_VIEWS:   return true;
        case FEATURE_COMPLETION_HAS_RULES:      return true;
        case FEATURE_GRADE_HAS_GRADE:           return true;
        case FEATURE_GRADE_OUTCOMES:            return true;
        case FEATURE_BACKUP_MOODLE2:            return true;
        case FEATURE_SHOW_DESCRIPTION:          return true;
        case FEATURE_CONTROLS_GRADE_VISIBILITY: return true;
        case FEATURE_USES_QUESTIONS:            return true;
        case FEATURE_PLAGIARISM:                return true;
        case FEATURE_MOD_PURPOSE:               return MOD_PURPOSE_ASSESSMENT;

        default: return null;
    }
}

/**
 * @return array all other caps used in module
 */
function examtest_testing_get_extra_capabilities() {
    global $CFG;
    require_once($CFG->libdir . '/questionlib.php');
    return question_get_all_capabilities();
}

/**
 * This function extends the settings navigation block for the site.
 *
 * It is safe to rely on PAGE here as we will only ever be within the module
 * context when this is called
 *
 * @param settings_navigation $settings
 * @param navigation_node $examtest_testingnode
 * @return void
 */
function examtest_testing_extend_settings_navigation(settings_navigation $settings, navigation_node $examtest_testingnode) {
    global $CFG;

    // Require {@link questionlib.php}
    // Included here as we only ever want to include this file if we really need to.
    require_once($CFG->libdir . '/questionlib.php');

    // We want to add these new nodes after the Edit settings node, and before the
    // Locally assigned roles node. Of course, both of those are controlled by capabilities.
    $keys = $examtest_testingnode->get_children_key_list();
    $beforekey = null;
    $i = array_search('modedit', $keys);
    if ($i === false and array_key_exists(0, $keys)) {
        $beforekey = $keys[0];
    } else if (array_key_exists($i + 1, $keys)) {
        $beforekey = $keys[$i + 1];
    }

    if (has_any_capability(['examtest/testing:manageoverrides', 'examtest/testing:viewoverrides'], $settings->get_page()->cm->context)) {
        $url = new moodle_url('/mod/exam/test/testing/overrides.php', ['cmid' => $settings->get_page()->cm->id, 'mode' => 'user']);
        $node = navigation_node::create(get_string('overrides', 'examtest_testing'),
                    $url, navigation_node::TYPE_SETTING, null, 'examtest_testing_useroverrides');
        $settingsoverride = $examtest_testingnode->add_node($node, $beforekey);
    }

    if (has_capability('examtest/testing:manage', $settings->get_page()->cm->context)) {
        $node = navigation_node::create(get_string('questions', 'examtest_testing'),
            new moodle_url('/mod/exam/test/testing/edit.php', ['cmid' => $settings->get_page()->cm->id]),
            navigation_node::TYPE_SETTING, null, 'examtest_testing_edit', new pix_icon('t/edit', ''));
        $examtest_testingnode->add_node($node, $beforekey);
    }

    if (has_capability('examtest/testing:preview', $settings->get_page()->cm->context)) {
        $url = new moodle_url('/mod/exam/test/testing/startattempt.php',
                ['cmid' => $settings->get_page()->cm->id, 'sesskey' => sesskey()]);
        $node = navigation_node::create(get_string('preview', 'examtest_testing'), $url,
                navigation_node::TYPE_SETTING, null, 'examtest_testing_preview',
                new pix_icon('i/preview', ''));
        $previewnode = $examtest_testingnode->add_node($node, $beforekey);
        $previewnode->set_show_in_secondary_navigation(false);
    }

    question_extend_settings_navigation($examtest_testingnode, $settings->get_page()->cm->context)->trim_if_empty();

    if (has_any_capability(['examtest/testing:viewreports', 'examtest/testing:grade'], $settings->get_page()->cm->context)) {
        require_once($CFG->dirroot . '/mod/exam/test/testing/report/reportlib.php');
        $reportlist = examtest_testing_report_list($settings->get_page()->cm->context);

        $url = new moodle_url('/mod/exam/test/testing/report.php',
                ['id' => $settings->get_page()->cm->id, 'mode' => reset($reportlist)]);
        $reportnode = $examtest_testingnode->add_node(navigation_node::create(get_string('results', 'examtest_testing'), $url,
                navigation_node::TYPE_SETTING,
                null, 'examtest_testing_report', new pix_icon('i/report', '')));

        foreach ($reportlist as $report) {
            $url = new moodle_url('/mod/exam/test/testing/report.php', ['id' => $settings->get_page()->cm->id, 'mode' => $report]);
            $reportnode->add_node(navigation_node::create(get_string($report, 'examtest_testing_'.$report), $url,
                    navigation_node::TYPE_SETTING,
                    null, 'examtest_testing_report_' . $report, new pix_icon('i/item', '')));
        }
    }
}

/**
 * Serves the examtest_testing files.
 *
 * @package  examtest_testing
 * @category files
 * @param stdClass $course course object
 * @param stdClass $cm course module object
 * @param stdClass $context context object
 * @param string $filearea file area
 * @param array $args extra arguments
 * @param bool $forcedownload whether or not force download
 * @param array $options additional options affecting the file serving
 * @return bool false if file not found, does not return if found - justsend the file
 */
function examtest_testing_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options= []) {
    global $CFG, $DB;

    if ($context->contextlevel != CONTEXT_MODULE) {
        return false;
    }

    require_login($course, false, $cm);

    if (!$examtest_testing = $DB->get_record('examtest_testing', ['id' => $cm->instance])) {
        return false;
    }

    // The 'intro' area is served by pluginfile.php.
    $fileareas = ['feedback'];
    if (!in_array($filearea, $fileareas)) {
        return false;
    }

    $feedbackid = (int)array_shift($args);
    if (!$feedback = $DB->get_record('examtest_testing_feedback', ['id' => $feedbackid])) {
        return false;
    }

    $fs = get_file_storage();
    $relativepath = implode('/', $args);
    $fullpath = "/$context->id/examtest_testing/$filearea/$feedbackid/$relativepath";
    if (!$file = $fs->get_file_by_hash(sha1($fullpath)) or $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, true, $options);
}

/**
 * Called via pluginfile.php -> question_pluginfile to serve files belonging to
 * a question in a question_attempt when that attempt is a examtest_testing attempt.
 *
 * @package  examtest_testing
 * @category files
 * @param stdClass $course course settings object
 * @param stdClass $context context object
 * @param string $component the name of the component we are serving files for.
 * @param string $filearea the name of the file area.
 * @param int $qubaid the attempt usage id.
 * @param int $slot the id of a question in this examtest_testing attempt.
 * @param array $args the remaining bits of the file path.
 * @param bool $forcedownload whether the user must be forced to download the file.
 * @param array $options additional options affecting the file serving
 * @return bool false if file not found, does not return if found - justsend the file
 */
function examtest_testing_question_pluginfile($course, $context, $component,
        $filearea, $qubaid, $slot, $args, $forcedownload, array $options= []) {
    global $CFG;
    require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

    $attemptobj = examtest_testing_attempt::create_from_usage_id($qubaid);
    require_login($attemptobj->get_course(), false, $attemptobj->get_cm());

    if ($attemptobj->is_own_attempt() && !$attemptobj->is_finished()) {
        // In the middle of an attempt.
        if (!$attemptobj->is_preview_user()) {
            $attemptobj->require_capability('examtest/testing:attempt');
        }
        $isreviewing = false;

    } else {
        // Reviewing an attempt.
        $attemptobj->check_review_capability();
        $isreviewing = true;
    }

    if (!$attemptobj->check_file_access($slot, $isreviewing, $context->id,
            $component, $filearea, $args, $forcedownload)) {
        send_file_not_found();
    }

    $fs = get_file_storage();
    $relativepath = implode('/', $args);
    $fullpath = "/$context->id/$component/$filearea/$relativepath";
    if (!$file = $fs->get_file_by_hash(sha1($fullpath)) or $file->is_directory()) {
        send_file_not_found();
    }

    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Return a list of page types
 * @param string $pagetype current page type
 * @param stdClass $parentcontext Block's parent context
 * @param stdClass $currentcontext Current context of block
 */
function examtest_testing_page_type_list($pagetype, $parentcontext, $currentcontext) {
    $modulepagetype = [
        'mod-examtest_testing-*'       => get_string('page-mod-examtest_testing-x', 'examtest_testing'),
        'mod-examtest_testing-view'    => get_string('page-mod-examtest_testing-view', 'examtest_testing'),
        'mod-examtest_testing-attempt' => get_string('page-mod-examtest_testing-attempt', 'examtest_testing'),
        'mod-examtest_testing-summary' => get_string('page-mod-examtest_testing-summary', 'examtest_testing'),
        'mod-examtest_testing-review'  => get_string('page-mod-examtest_testing-review', 'examtest_testing'),
        'mod-examtest_testing-edit'    => get_string('page-mod-examtest_testing-edit', 'examtest_testing'),
        'mod-examtest_testing-report'  => get_string('page-mod-examtest_testing-report', 'examtest_testing'),
    ];
    return $modulepagetype;
}

/**
 * @return the options for examtest_testing navigation.
 */
function examtest_testing_get_navigation_options() {
    return [
        EXAMTEST_TESTING_NAVMETHOD_FREE => get_string('navmethod_free', 'examtest_testing'),
        EXAMTEST_TESTING_NAVMETHOD_SEQ  => get_string('navmethod_seq', 'examtest_testing')
    ];
}

/**
 * Check if the module has any update that affects the current user since a given time.
 *
 * @param  cm_info $cm course module data
 * @param  int $from the time to check updates from
 * @param  array $filter  if we need to check only specific updates
 * @return stdClass an object with the different type of areas indicating if they were updated or not
 * @since Moodle 3.2
 */
function examtest_testing_check_updates_since(cm_info $cm, $from, $filter = []) {
    global $DB, $USER, $CFG;
    require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

    $updates = course_check_module_updates_since($cm, $from, [], $filter);

    // Check if questions were updated.
    $updates->questions = (object) ['updated' => false];
    $examtest_testingobj = examtest_testing_settings::create($cm->instance, $USER->id);
    $examtest_testingobj->preload_questions();
    $questionids = array_keys($examtest_testingobj->get_questions(null, false));
    if (!empty($questionids)) {
        list($questionsql, $params) = $DB->get_in_or_equal($questionids, SQL_PARAMS_NAMED);
        $select = 'id ' . $questionsql . ' AND (timemodified > :time1 OR timecreated > :time2)';
        $params['time1'] = $from;
        $params['time2'] = $from;
        $questions = $DB->get_records_select('question', $select, $params, '', 'id');
        if (!empty($questions)) {
            $updates->questions->updated = true;
            $updates->questions->itemids = array_keys($questions);
        }
    }

    // Check for new attempts or grades.
    $updates->attempts = (object) ['updated' => false];
    $updates->grades = (object) ['updated' => false];
    $select = 'examtest_testing = ? AND userid = ? AND timemodified > ?';
    $params = [$cm->instance, $USER->id, $from];

    $attempts = $DB->get_records_select('examtest_testing_attempts', $select, $params, '', 'id');
    if (!empty($attempts)) {
        $updates->attempts->updated = true;
        $updates->attempts->itemids = array_keys($attempts);
    }
    $grades = $DB->get_records_select('examtest_testing_grades', $select, $params, '', 'id');
    if (!empty($grades)) {
        $updates->grades->updated = true;
        $updates->grades->itemids = array_keys($grades);
    }

    // Now, teachers should see other students updates.
    if (has_capability('examtest/testing:viewreports', $cm->context)) {
        $select = 'examtest_testing = ? AND timemodified > ?';
        $params = [$cm->instance, $from];

        if (groups_get_activity_groupmode($cm) == SEPARATEGROUPS) {
            $groupusers = array_keys(groups_get_activity_shared_group_members($cm));
            if (empty($groupusers)) {
                return $updates;
            }
            list($insql, $inparams) = $DB->get_in_or_equal($groupusers);
            $select .= ' AND userid ' . $insql;
            $params = array_merge($params, $inparams);
        }

        $updates->userattempts = (object) ['updated' => false];
        $attempts = $DB->get_records_select('examtest_testing_attempts', $select, $params, '', 'id');
        if (!empty($attempts)) {
            $updates->userattempts->updated = true;
            $updates->userattempts->itemids = array_keys($attempts);
        }

        $updates->usergrades = (object) ['updated' => false];
        $grades = $DB->get_records_select('examtest_testing_grades', $select, $params, '', 'id');
        if (!empty($grades)) {
            $updates->usergrades->updated = true;
            $updates->usergrades->itemids = array_keys($grades);
        }
    }
    return $updates;
}

/**
 * Get icon mapping for font-awesome.
 */
function examtest_testing_get_fontawesome_icon_map() {
    return [
        'examtest_testing:navflagged' => 'fa-flag',
    ];
}

/**
 * This function receives a calendar event and returns the action associated with it, or null if there is none.
 *
 * This is used by block_myoverview in order to display the event appropriately. If null is returned then the event
 * is not displayed on the block.
 *
 * @param calendar_event $event
 * @param \core_calendar\action_factory $factory
 * @param int $userid User id to use for all capability checks, etc. Set to 0 for current user (default).
 * @return \core_calendar\local\event\entities\action_interface|null
 */
function examtest_testing_core_calendar_provide_event_action(calendar_event $event,
                                                     \core_calendar\action_factory $factory,
                                                     int $userid = 0) {
    global $CFG, $USER;

    require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

    if (empty($userid)) {
        $userid = $USER->id;
    }

    $cm = get_fast_modinfo($event->courseid, $userid)->instances['examtest_testing'][$event->instance];
    $examtest_testingobj = examtest_testing_settings::create($cm->instance, $userid);
    $examtest_testing = $examtest_testingobj->get_examtest_testing();

    // Check they have capabilities allowing them to view the examtest_testing.
    if (!has_any_capability(['examtest/testing:reviewmyattempts', 'examtest/testing:attempt'], $examtest_testingobj->get_context(), $userid)) {
        return null;
    }

    $completion = new \completion_info($cm->get_course());

    $completiondata = $completion->get_data($cm, false, $userid);

    if ($completiondata->completionstate != COMPLETION_INCOMPLETE) {
        return null;
    }

    examtest_testing_update_effective_access($examtest_testing, $userid);

    // Check if examtest_testing is closed, if so don't display it.
    if (!empty($examtest_testing->timeclose) && $examtest_testing->timeclose <= time()) {
        return null;
    }

    if (!$examtest_testingobj->is_participant($userid)) {
        // If the user is not a participant then they have
        // no action to take. This will filter out the events for teachers.
        return null;
    }

    $attempts = examtest_testing_get_user_attempts($examtest_testingobj->get_examtest_testingid(), $userid);
    if (!empty($attempts)) {
        // The student's last attempt is finished.
        return null;
    }

    $name = get_string('attemptexamtest_testingnow', 'examtest_testing');
    $url = new \moodle_url('/mod/exam/test/testing/view.php', [
        'id' => $cm->id
    ]);
    $itemcount = 1;
    $actionable = true;

    // Check if the examtest_testing is not currently actionable.
    if (!empty($examtest_testing->timeopen) && $examtest_testing->timeopen > time()) {
        $actionable = false;
    }

    return $factory->create_instance(
        $name,
        $url,
        $itemcount,
        $actionable
    );
}

/**
 * Add a get_coursemodule_info function in case any examtest_testing type wants to add 'extra' information
 * for the course (see resource).
 *
 * Given a course_module object, this function returns any "extra" information that may be needed
 * when printing this activity in a course listing.  See get_array_of_activities() in course/lib.php.
 *
 * @param stdClass $coursemodule The coursemodule object (record).
 * @return cached_cm_info|false An object on information that the courses
 *                        will know about (most noticeably, an icon).
 */
function examtest_testing_get_coursemodule_info($coursemodule) {
    global $DB;

    $dbparams = ['id' => $coursemodule->instance];
    $fields = 'id, name, intro, introformat, completionattemptsexhausted, completionminattempts,
        timeopen, timeclose';
    if (!$examtest_testing = $DB->get_record('examtest_testing', $dbparams, $fields)) {
        return false;
    }

    $result = new cached_cm_info();
    $result->name = $examtest_testing->name;

    if ($coursemodule->showdescription) {
        // Convert intro to html. Do not filter cached version, filters run at display time.
        $result->content = format_module_intro('examtest_testing', $examtest_testing, $coursemodule->id, false);
    }

    // Populate the custom completion rules as key => value pairs, but only if the completion mode is 'automatic'.
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        if ($examtest_testing->completionattemptsexhausted) {
            $result->customdata['customcompletionrules']['completionpassorattemptsexhausted'] = [
                'completionpassgrade' => $coursemodule->completionpassgrade,
                'completionattemptsexhausted' => $examtest_testing->completionattemptsexhausted,
            ];
        } else {
            $result->customdata['customcompletionrules']['completionpassorattemptsexhausted'] = [];
        }

        $result->customdata['customcompletionrules']['completionminattempts'] = $examtest_testing->completionminattempts;
    }

    // Populate some other values that can be used in calendar or on dashboard.
    if ($examtest_testing->timeopen) {
        $result->customdata['timeopen'] = $examtest_testing->timeopen;
    }
    if ($examtest_testing->timeclose) {
        $result->customdata['timeclose'] = $examtest_testing->timeclose;
    }

    return $result;
}

/**
 * Sets dynamic information about a course module
 *
 * This function is called from cm_info when displaying the module
 *
 * @param cm_info $cm
 */
function examtest_testing_cm_info_dynamic(cm_info $cm) {
    global $USER;

    $cache = new override_cache($cm->instance);
    $override = $cache->get_cached_user_override($USER->id);

    if (!$override) {
        $override = (object) [
            'timeopen' => null,
            'timeclose' => null,
        ];
    }

    // No need to look for group overrides if there are user overrides for both timeopen and timeclose.
    if (is_null($override->timeopen) || is_null($override->timeclose)) {
        $opens = [];
        $closes = [];
        $groupings = groups_get_user_groups($cm->course, $USER->id);
        foreach ($groupings[0] as $groupid) {
            $groupoverride = $cache->get_cached_group_override($groupid);
            if (isset($groupoverride->timeopen)) {
                $opens[] = $groupoverride->timeopen;
            }
            if (isset($groupoverride->timeclose)) {
                $closes[] = $groupoverride->timeclose;
            }
        }
        // If there is a user override for a setting, ignore the group override.
        if (is_null($override->timeopen) && count($opens)) {
            $override->timeopen = min($opens);
        }
        if (is_null($override->timeclose) && count($closes)) {
            if (in_array(0, $closes)) {
                $override->timeclose = 0;
            } else {
                $override->timeclose = max($closes);
            }
        }
    }

    // Populate some other values that can be used in calendar or on dashboard.
    if (!is_null($override->timeopen)) {
        $cm->override_customdata('timeopen', $override->timeopen);
    }
    if (!is_null($override->timeclose)) {
        $cm->override_customdata('timeclose', $override->timeclose);
    }
}

/**
 * Callback which returns human-readable strings describing the active completion custom rules for the module instance.
 *
 * @param cm_info|stdClass $cm object with fields ->completion and ->customdata['customcompletionrules']
 * @return array $descriptions the array of descriptions for the custom rules.
 */
function examtest_testing_get_completion_active_rule_descriptions($cm) {
    // Values will be present in cm_info, and we assume these are up to date.
    if (empty($cm->customdata['customcompletionrules'])
        || $cm->completion != COMPLETION_TRACKING_AUTOMATIC) {
        return [];
    }

    $descriptions = [];
    $rules = $cm->customdata['customcompletionrules'];

    if (!empty($rules['completionpassorattemptsexhausted'])) {
        if (!empty($rules['completionpassorattemptsexhausted']['completionattemptsexhausted'])) {
            $descriptions[] = get_string('completionpassorattemptsexhausteddesc', 'examtest_testing');
        }
    } else {
        // Fallback.
        if (!empty($rules['completionattemptsexhausted'])) {
            $descriptions[] = get_string('completionpassorattemptsexhausteddesc', 'examtest_testing');
        }
    }

    if (!empty($rules['completionminattempts'])) {
        $descriptions[] = get_string('completionminattemptsdesc', 'examtest_testing', $rules['completionminattempts']);
    }

    return $descriptions;
}

/**
 * Returns the min and max values for the timestart property of a examtest_testing
 * activity event.
 *
 * The min and max values will be the timeopen and timeclose properties
 * of the examtest_testing, respectively, if they are set.
 *
 * If either value isn't set then null will be returned instead to
 * indicate that there is no cutoff for that value.
 *
 * If the vent has no valid timestart range then [false, false] will
 * be returned. This is the case for overriden events.
 *
 * A minimum and maximum cutoff return value will look like:
 * [
 *     [1505704373, 'The date must be after this date'],
 *     [1506741172, 'The date must be before this date']
 * ]
 *
 * @throws \moodle_exception
 * @param \calendar_event $event The calendar event to get the time range for
 * @param stdClass $examtest_testing The module instance to get the range from
 * @return array
 */
function examtest_testing_core_calendar_get_valid_event_timestart_range(\calendar_event $event, \stdClass $examtest_testing) {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

    // Overrides do not have a valid timestart range.
    if (examtest_testing_is_overriden_calendar_event($event)) {
        return [false, false];
    }

    $mindate = null;
    $maxdate = null;

    if ($event->eventtype == EXAMTEST_TESTING_EVENT_TYPE_OPEN) {
        if (!empty($examtest_testing->timeclose)) {
            $maxdate = [
                $examtest_testing->timeclose,
                get_string('openafterclose', 'examtest_testing')
            ];
        }
    } else if ($event->eventtype == EXAMTEST_TESTING_EVENT_TYPE_CLOSE) {
        if (!empty($examtest_testing->timeopen)) {
            $mindate = [
                $examtest_testing->timeopen,
                get_string('closebeforeopen', 'examtest_testing')
            ];
        }
    }

    return [$mindate, $maxdate];
}

/**
 * This function will update the examtest_testing module according to the
 * event that has been modified.
 *
 * It will set the timeopen or timeclose value of the examtest_testing instance
 * according to the type of event provided.
 *
 * @throws \moodle_exception
 * @param \calendar_event $event A examtest_testing activity calendar event
 * @param \stdClass $examtest_testing A examtest_testing activity instance
 */
function examtest_testing_core_calendar_event_timestart_updated(\calendar_event $event, \stdClass $examtest_testing) {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

    if (!in_array($event->eventtype, [EXAMTEST_TESTING_EVENT_TYPE_OPEN, EXAMTEST_TESTING_EVENT_TYPE_CLOSE])) {
        // This isn't an event that we care about so we can ignore it.
        return;
    }

    $courseid = $event->courseid;
    $modulename = $event->modulename;
    $instanceid = $event->instance;
    $modified = false;
    $closedatechanged = false;

    // Something weird going on. The event is for a different module so
    // we should ignore it.
    if ($modulename != 'examtest_testing') {
        return;
    }

    if ($examtest_testing->id != $instanceid) {
        // The provided examtest_testing instance doesn't match the event so
        // there is nothing to do here.
        return;
    }

    // We don't update the activity if it's an override event that has
    // been modified.
    if (examtest_testing_is_overriden_calendar_event($event)) {
        return;
    }

    $coursemodule = get_fast_modinfo($courseid)->instances[$modulename][$instanceid];
    $context = context_module::instance($coursemodule->id);

    // The user does not have the capability to modify this activity.
    if (!has_capability('moodle/course:manageactivities', $context)) {
        return;
    }

    if ($event->eventtype == EXAMTEST_TESTING_EVENT_TYPE_OPEN) {
        // If the event is for the examtest_testing activity opening then we should
        // set the start time of the examtest_testing activity to be the new start
        // time of the event.
        if ($examtest_testing->timeopen != $event->timestart) {
            $examtest_testing->timeopen = $event->timestart;
            $modified = true;
        }
    } else if ($event->eventtype == EXAMTEST_TESTING_EVENT_TYPE_CLOSE) {
        // If the event is for the examtest_testing activity closing then we should
        // set the end time of the examtest_testing activity to be the new start
        // time of the event.
        if ($examtest_testing->timeclose != $event->timestart) {
            $examtest_testing->timeclose = $event->timestart;
            $modified = true;
            $closedatechanged = true;
        }
    }

    if ($modified) {
        $examtest_testing->timemodified = time();
        $DB->update_record('examtest_testing', $examtest_testing);

        if ($closedatechanged) {
            examtest_testing_update_open_attempts(['examtest_testingid' => $examtest_testing->id]);
        }

        // Delete any previous preview attempts.
        examtest_testing_delete_previews($examtest_testing);
        examtest_testing_update_events($examtest_testing);
        $event = \core\event\course_module_updated::create_from_cm($coursemodule, $context);
        $event->trigger();
    }
}

/**
 * Generates the question bank in a fragment output. This allows
 * the question bank to be displayed in a modal.
 *
 * The only expected argument provided in the $args array is
 * 'querystring'. The value should be the list of parameters
 * URL encoded and used to build the question bank page.
 *
 * The individual list of parameters expected can be found in
 * question_build_edit_resources.
 *
 * @param array $args The fragment arguments.
 * @return string The rendered mform fragment.
 */
function examtest_testing_output_fragment_examtest_testing_question_bank($args): string {
    global $PAGE;

    // Retrieve params.
    $params = [];
    $extraparams = [];
    $querystring = parse_url($args['querystring'], PHP_URL_QUERY);
    parse_str($querystring, $params);

    $viewclass = \examtest_testing\question\bank\custom_view::class;
    $extraparams['view'] = $viewclass;

    // Build required parameters.
    [$contexts, $thispageurl, $cm, $pagevars, $extraparams] =
            build_examtest_required_parameters_for_custom_view($params, $extraparams);

    $course = get_course($cm->course);
    require_capability('examtest/testing:manage', $contexts->lowest());

    // Custom View.
    $questionbank = new $viewclass($contexts, $thispageurl, $course, $cm, $pagevars, $extraparams);

    // Output.
    $renderer = $PAGE->get_renderer('examtest_testing', 'edit');
    return $renderer->question_bank_contents($questionbank, $pagevars);
}

/**
 * Generates the add random question in a fragment output. This allows the
 * form to be rendered in javascript, for example inside a modal.
 *
 * The required arguments as keys in the $args array are:
 *      cat {string} The category and category context ids comma separated.
 *      addonpage {int} The page id to add this question to.
 *      returnurl {string} URL to return to after form submission.
 *      cmid {int} The course module id the questions are being added to.
 *
 * @param array $args The fragment arguments.
 * @return string The rendered mform fragment.
 */
function examtest_testing_output_fragment_add_random_question_form($args) {
    global $PAGE, $OUTPUT;

    $extraparams = [];

    // Build required parameters.
    [$contexts, $thispageurl, $cm, $pagevars, $extraparams] =
            build_examtest_required_parameters_for_custom_view($args, $extraparams);

    // Additional param to differentiate with other question bank view.
    $extraparams['view'] = examtest_testing\question\bank\random_question_view::class;

    $course = get_course($cm->course);
    require_capability('examtest/testing:manage', $contexts->lowest());

    // Custom View.
    $questionbank = new examtest_testing\question\bank\random_question_view($contexts, $thispageurl, $course, $cm, $pagevars, $extraparams);

    $renderer = $PAGE->get_renderer('examtest_testing', 'edit');
    $questionbankoutput = $renderer->question_bank_contents($questionbank, $pagevars);

    $maxrand = 100;
    for ($i = 1; $i <= min(100, $maxrand); $i++) {
        $randomcount[] = ['value' => $i, 'name' => $i];
    }

    // Parent category select.
    $usablecontexts = $contexts->having_cap('moodle/question:useall');
    $categoriesarray = helper::question_category_options($usablecontexts);
    $catoptions = [];
    foreach ($categoriesarray as $group => $opts) {
        // Options for each category group.
        $categories = [];
        foreach ($opts as $context => $name) {
            $categories[] = ['value' => $context, 'name' => $name];
        }
        $catoptions[] = ['label' => $group, 'options' => $categories];
    }

    // Template data.
    $data = [
        'questionbank' => $questionbankoutput,
        'randomoptions' => $randomcount,
        'questioncategoryoptions' => $catoptions,
    ];

    $helpicon = new \help_icon('parentcategory', 'question');
    $data['questioncategoryhelp'] = $helpicon->export_for_template($renderer);

    $result = $OUTPUT->render_from_template('examtest_testing/add_random_question_form', $data);

    return $result;
}

/**
 * Callback to fetch the activity event type lang string.
 *
 * @param string $eventtype The event type.
 * @return lang_string The event type lang string.
 */
function examtest_testing_core_calendar_get_event_action_string(string $eventtype): string {
    $modulename = get_string('modulename', 'examtest_testing');

    switch ($eventtype) {
        case EXAMTEST_TESTING_EVENT_TYPE_OPEN:
            $identifier = 'examtest_testingeventopens';
            break;
        case EXAMTEST_TESTING_EVENT_TYPE_CLOSE:
            $identifier = 'examtest_testingeventcloses';
            break;
        default:
            return get_string('requiresaction', 'calendar', $modulename);
    }

    return get_string($identifier, 'examtest_testing', $modulename);
}

/**
 * Delete all question references for a examtest_testing.
 *
 * @param int $examtest_testingid The id of examtest_testing.
 */
function examtest_testing_delete_references($examtest_testingid): void {
    global $DB;

    $cm = get_coursemodule_from_instance('examtest_testing', $examtest_testingid);
    $context = context_module::instance($cm->id);

    $conditions = [
        'usingcontextid' => $context->id,
        'component' => 'examtest_testing',
        'questionarea' => 'slot',
    ];

    $DB->delete_records('question_references', $conditions);
    $DB->delete_records('question_set_references', $conditions);
}

/**
 * Question data fragment to get the question html via ajax call.
 *
 * @param array $args
 * @return string
 */
function examtest_testing_output_fragment_question_data(array $args): string {
    // Return if there is no args.
    if (empty($args)) {
        return '';
    }

    // Retrieve params from query string.
    [$params, $extraparams] = \core_question\local\bank\filter_condition_manager::extract_parameters_from_fragment_args($args);

    // Build required parameters.
    $cmid = clean_param($args['cmid'], PARAM_INT);
    $thispageurl = new \moodle_url('/mod/exam/test/testing/edit.php', ['cmid' => $cmid]);
    $thiscontext = \context_module::instance($cmid);
    $contexts = new \core_question\local\bank\question_edit_contexts($thiscontext);
    $defaultcategory = question_make_default_categories($contexts->all());
    $params['cat'] = implode(',', [$defaultcategory->id, $defaultcategory->contextid]);

    $course = get_course($params['courseid']);
    [, $cm] = get_module_from_cmid($cmid);
    $params['tabname'] = 'questions';

    // Custom question bank View.
    $viewclass = clean_param($args['view'], PARAM_NOTAGS);
    $questionbank = new $viewclass($contexts, $thispageurl, $course, $cm, $params, $extraparams);

    // Question table.
    $questionbank->add_standard_search_conditions();
    ob_start();
    $questionbank->display_question_list();
    return ob_get_clean();
}

/**
 * Build required parameters for question bank custom view
 *
 * @param array $params the page parameters
 * @param array $extraparams additional parameters
 * @return array
 */
function build_examtest_required_parameters_for_custom_view(array $params, array $extraparams): array {
    // Retrieve questions per page.
    $viewclass = $extraparams['view'] ?? null;
    $defaultpagesize = $viewclass ? $viewclass::DEFAULT_PAGE_SIZE : DEFAULT_QUESTIONS_PER_PAGE;
    // Build the required params.
    [$thispageurl, $contexts, $cmid, $cm, , $pagevars] = question_build_edit_resources(
            'editq',
            '/mod/exam/test/testing/edit.php',
            array_merge($params, $extraparams),
            $defaultpagesize);

    // Add cmid so we can retrieve later in extra params.
    $extraparams['cmid'] = $cmid;

    return [$contexts, $thispageurl, $cm, $pagevars, $extraparams];
}

/**
 * Implement the calculate_question_stats callback.
 *
 * This enables examtest_testing statistics to be shown in statistics columns in the database.
 *
 * @param context $context return the statistics related to this context (which will be a examtest_testing context).
 * @return all_calculated_for_qubaid_condition|null The statistics for this examtest_testing, if available, else null.
 */
function examtest_testing_calculate_question_stats(context $context): ?all_calculated_for_qubaid_condition {
    global $CFG;
    require_once($CFG->dirroot . '/mod/exam/test/testing/report/statistics/report.php');
    $cm = get_coursemodule_from_id('examtest_testing', $context->instanceid);
    $report = new examtest_testing_statistics_report();
    return $report->calculate_questions_stats_for_question_bank($cm->instance, false, false);
}

/**
 * Return a list of all the user preferences used by examtest_testing.
 *
 * @uses core_user::is_current_user
 *
 * @return array[]
 */
function examtest_testing_user_preferences(): array {
    $preferences = [];
    $preferences['examtest_testing_timerhidden'] = [
        'type' => PARAM_INT,
        'null' => NULL_NOT_ALLOWED,
        'default' => '0',
        'permissioncallback' => [core_user::class, 'is_current_user'],
    ];
    return $preferences;
}
