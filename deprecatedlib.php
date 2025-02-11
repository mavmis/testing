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
 * List of deprecated examtest_testing functions.
 *
 * @package   examtest_testing
 * @copyright 2021 Shamim Rezaie <shamim@moodle.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use examtest_testing\access_manager;
use examtest_testing\examtest_testing_settings;
use examtest_testing\task\update_overdue_attempts;

/**
 * @deprecated since Moodle 3.11
 */
function examtest_testing_get_completion_state() {
    $completionclass = \examtest_testing\completion\custom_completion::class;
    throw new coding_exception(__FUNCTION__ . "() has been removed, please use the '{$completionclass}' class instead");
}

/**
 * @deprecated since Moodle 4.0
 */
function examtest_testing_retrieve_tags_for_slot_ids() {
    throw new coding_exception(__FUNCTION__ . '() has been removed.');
}

/**
 * Verify that the question exists, and the user has permission to use it.
 *
 * @deprecated in 4.1 use examtest_testing\structure::has_use_capability(...) instead.
 *
 * @param stdClass $examtest_testing the examtest_testing settings.
 * @param int $slot which question in the examtest_testing to test.
 * @return bool whether the user can use this question.
 */
function examtest_testing_has_question_use($examtest_testing, $slot) {
    global $DB;

    debugging('Deprecated. Please use examtest_testing\structure::has_use_capability instead.');

    $sql = 'SELECT q.*
              FROM {examtest_testing_slots} slot
              JOIN {question_references} qre ON qre.itemid = slot.id
              JOIN {question_bank_entries} qbe ON qbe.id = qre.questionbankentryid
              JOIN {question_versions} qve ON qve.questionbankentryid = qbe.id
              JOIN {question} q ON q.id = qve.questionid
             WHERE slot.examtest_testingid = ?
               AND slot.slot = ?
               AND qre.component = ?
               AND qre.questionarea = ?';

    $question = $DB->get_record_sql($sql, [$examtest_testing->id, $slot, 'examtest_testing', 'slot']);

    if (!$question) {
        return false;
    }
    return question_has_capability_on($question, 'use');
}

/**
 * @copyright 2012 the Open University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @deprecated since Moodle 4.2. Code moved to examtest_testing\task\update_overdue_attempts.
 * @todo MDL-76612 Final deprecation in Moodle 4.6
 */
class examtest_testing_overdue_attempt_updater {

    /**
     * @deprecated since Moodle 4.2. Code moved to examtest_testing\task\update_overdue_attempts. that was.
     */
    public function update_overdue_attempts($timenow, $processto) {
        debugging('examtest_testing_overdue_attempt_updater has been deprecated. The code wsa moved to ' .
                'examtest_testing\task\update_overdue_attempts.');
        return (new update_overdue_attempts())->update_all_overdue_attempts((int) $timenow, (int) $processto);
    }

    /**
     * @deprecated since Moodle 4.2. Code moved to examtest_testing\task\update_overdue_attempts.
     */
    public function get_list_of_overdue_attempts($processto) {
        debugging('examtest_testing_overdue_attempt_updater has been deprecated. The code wsa moved to ' .
                'examtest_testing\task\update_overdue_attempts.');
        return (new update_overdue_attempts())->get_list_of_overdue_attempts((int) $processto);
    }
}

/**
 * Class for examtest_testing exceptions. Just saves a couple of arguments on the
 * constructor for a moodle_exception.
 *
 * @copyright 2008 Tim Hunt
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @since     Moodle 2.0
 * @deprecated since Moodle 4.2. Please just use moodle_exception.
 * @todo MDL-76612 Final deprecation in Moodle 4.6
 */
class moodle_examtest_testing_exception extends moodle_exception {
    /**
     * Constructor.
     *
     * @param examtest_testing_settings $examtest_testingobj the examtest_testing the error relates to.
     * @param string $errorcode The name of the string from error.php to print.
     * @param mixed $a Extra words and phrases that might be required in the error string.
     * @param string $link The url where the user will be prompted to continue.
     *      If no url is provided the user will be directed to the site index page.
     * @param string|null $debuginfo optional debugging information.
     * @deprecated since Moodle 4.2. Please just use moodle_exception.
     */
    public function __construct($examtest_testingobj, $errorcode, $a = null, $link = '', $debuginfo = null) {
        debugging('Class moodle_examtest_testing_exception is deprecated. ' .
                'Please use a standard moodle_exception instead.', DEBUG_DEVELOPER);
        if (!$link) {
            $link = $examtest_testingobj->view_url();
        }
        parent::__construct($errorcode, 'examtest_testing', $link, $a, $debuginfo);
    }
}

/**
 * Update the sumgrades field of the examtest_testing. This needs to be called whenever
 * the grading structure of the examtest_testing is changed. For example if a question is
 * added or removed, or a question weight is changed.
 *
 * You should call {@see examtest_testing_delete_previews()} before you call this function.
 *
 * @param stdClass $examtest_testing a examtest_testing.
 * @deprecated since Moodle 4.2. Please use grade_calculator::recompute_examtest_testing_sumgrades.
 * @todo MDL-76612 Final deprecation in Moodle 4.6
 */
function examtest_testing_update_sumgrades($examtest_testing) {
    debugging('examtest_testing_update_sumgrades is deprecated. ' .
        'Please use a standard grade_calculator::recompute_examtest_testing_sumgrades instead.', DEBUG_DEVELOPER);
    examtest_testing_settings::create($examtest_testing->id)->get_grade_calculator()->recompute_examtest_testing_sumgrades();
}

/**
 * Update the sumgrades field of the attempts at a examtest_testing.
 *
 * @param stdClass $examtest_testing a examtest_testing.
 * @deprecated since Moodle 4.2. Please use grade_calculator::recompute_all_attempt_sumgrades.
 * @todo MDL-76612 Final deprecation in Moodle 4.6
 */
function examtest_testing_update_all_attempt_sumgrades($examtest_testing) {
    debugging('examtest_testing_update_all_attempt_sumgrades is deprecated. ' .
        'Please use a standard grade_calculator::recompute_all_attempt_sumgrades instead.', DEBUG_DEVELOPER);
    examtest_testing_settings::create($examtest_testing->id)->get_grade_calculator()->recompute_all_attempt_sumgrades();
}

/**
 * Update the final grade at this examtest_testing for all students.
 *
 * This function is equivalent to calling examtest_testing_save_best_grade for all
 * users, but much more efficient.
 *
 * @param stdClass $examtest_testing the examtest_testing settings.
 * @deprecated since Moodle 4.2. Please use grade_calculator::recompute_all_final_grades.
 * @todo MDL-76612 Final deprecation in Moodle 4.6
 */
function examtest_testing_update_all_final_grades($examtest_testing) {
    debugging('examtest_testing_update_all_final_grades is deprecated. ' .
        'Please use a standard grade_calculator::recompute_all_final_grades instead.', DEBUG_DEVELOPER);
    examtest_testing_settings::create($examtest_testing->id)->get_grade_calculator()->recompute_all_final_grades();
}

/**
 * The examtest_testing grade is the maximum that student's results are marked out of. When it
 * changes, the corresponding data in examtest_testing_grades and examtest_testing_feedback needs to be
 * rescaled. After calling this function, you probably need to call
 * examtest_testing_update_all_attempt_sumgrades, grade_calculator::recompute_all_final_grades();
 * examtest_testing_update_grades. (At least, that is what this comment has said for years, but
 * it seems to call recompute_all_final_grades itself.)
 *
 * @param float $newgrade the new maximum grade for the examtest_testing.
 * @param stdClass $examtest_testing the examtest_testing we are updating. Passed by reference so its
 *      grade field can be updated too.
 * @return bool indicating success or failure.
 * @deprecated since Moodle 4.2. Please use grade_calculator::update_examtest_testing_maximum_grade.
 * @todo MDL-76612 Final deprecation in Moodle 4.6
 */
function examtest_testing_set_grade($newgrade, $examtest_testing) {
    debugging('examtest_testing_set_grade is deprecated. ' .
        'Please use a standard grade_calculator::update_examtest_testing_maximum_grade instead.', DEBUG_DEVELOPER);
    examtest_testing_settings::create($examtest_testing->id)->get_grade_calculator()->update_examtest_testing_maximum_grade($newgrade);
    return true;
}

/**
 * Save the overall grade for a user at a examtest_testing in the examtest_testing_grades table
 *
 * @param stdClass $examtest_testing The examtest_testing for which the best grade is to be calculated and then saved.
 * @param int $userid The userid to calculate the grade for. Defaults to the current user.
 * @param array $attempts The attempts of this user. Useful if you are
 * looping through many users. Attempts can be fetched in one master query to
 * avoid repeated querying.
 * @return bool Indicates success or failure.
 * @deprecated since Moodle 4.2. Please use grade_calculator::update_examtest_testing_maximum_grade.
 * @todo MDL-76612 Final deprecation in Moodle 4.6
 */
function examtest_testing_save_best_grade($examtest_testing, $userid = null, $attempts = []) {
    debugging('examtest_testing_save_best_grade is deprecated. ' .
        'Please use a standard grade_calculator::recompute_final_grade instead.', DEBUG_DEVELOPER);
    examtest_testing_settings::create($examtest_testing->id)->get_grade_calculator()->recompute_final_grade($userid, $attempts);
    return true;
}

/**
 * Calculate the overall grade for a examtest_testing given a number of attempts by a particular user.
 *
 * @param stdClass $examtest_testing    the examtest_testing settings object.
 * @param array $attempts an array of all the user's attempts at this examtest_testing in order.
 * @return float          the overall grade
 * @deprecated since Moodle 4.2. No direct replacement.
 * @todo MDL-76612 Final deprecation in Moodle 4.6
 */
function examtest_testing_calculate_best_grade($examtest_testing, $attempts) {
    debugging('examtest_testing_calculate_best_grade is deprecated with no direct replacement. It was only used ' .
        'in one place in the examtest_testing code so this logic is now private to grade_calculator.', DEBUG_DEVELOPER);

    switch ($examtest_testing->grademethod) {

        case EXAMTEST_TESTING_ATTEMPTFIRST:
            $firstattempt = reset($attempts);
            return $firstattempt->sumgrades;

        case EXAMTEST_TESTING_ATTEMPTLAST:
            $lastattempt = end($attempts);
            return $lastattempt->sumgrades;

        case EXAMTEST_TESTING_GRADEAVERAGE:
            $sum = 0;
            $count = 0;
            foreach ($attempts as $attempt) {
                if (!is_null($attempt->sumgrades)) {
                    $sum += $attempt->sumgrades;
                    $count++;
                }
            }
            if ($count == 0) {
                return null;
            }
            return $sum / $count;

        case EXAMTEST_TESTING_GRADEHIGHEST:
        default:
            $max = null;
            foreach ($attempts as $attempt) {
                if ($attempt->sumgrades > $max) {
                    $max = $attempt->sumgrades;
                }
            }
            return $max;
    }
}

/**
 * Return the attempt with the best grade for a examtest_testing
 *
 * Which attempt is the best depends on $examtest_testing->grademethod. If the grade
 * method is GRADEAVERAGE then this function simply returns the last attempt.
 * @return stdClass         The attempt with the best grade
 * @param stdClass $examtest_testing    The examtest_testing for which the best grade is to be calculated
 * @param array $attempts An array of all the attempts of the user at the examtest_testing
 * @deprecated since Moodle 4.2. No direct replacement.
 * @todo MDL-76612 Final deprecation in Moodle 4.6
 */
function examtest_testing_calculate_best_attempt($examtest_testing, $attempts) {
    debugging('examtest_testing_calculate_best_attempt is deprecated with no direct replacement. ' .
        'It was not used anywhere!', DEBUG_DEVELOPER);

    switch ($examtest_testing->grademethod) {

        case EXAMTEST_TESTING_ATTEMPTFIRST:
            foreach ($attempts as $attempt) {
                return $attempt;
            }
            break;

        case EXAMTEST_TESTING_GRADEAVERAGE: // We need to do something with it.
        case EXAMTEST_TESTING_ATTEMPTLAST:
            foreach ($attempts as $attempt) {
                $final = $attempt;
            }
            return $final;

        default:
        case EXAMTEST_TESTING_GRADEHIGHEST:
            $max = -1;
            foreach ($attempts as $attempt) {
                if ($attempt->sumgrades > $max) {
                    $max = $attempt->sumgrades;
                    $maxattempt = $attempt;
                }
            }
            return $maxattempt;
    }
}

/**
 * Deletes a examtest_testing override from the database and clears any corresponding calendar events
 *
 * @deprecated since Moodle 4.4
 * @todo MDL-80944 Final deprecation in Moodle 4.8
 * @param stdClass $examtest_testing The examtest_testing object.
 * @param int $overrideid The id of the override being deleted
 * @param bool $log Whether to trigger logs.
 * @return bool true on success
 */
#[\core\attribute\deprecated('override_manager::delete_override_by_id', since: '4.4')]
function examtest_testing_delete_override($examtest_testing, $overrideid, $log = true) {
    \core\deprecation::emit_deprecation_if_present(__FUNCTION__);
    $examtest_testingsettings = examtest_testing_settings::create($examtest_testing->id);
    $examtest_testingsettings->get_override_manager()->delete_overrides_by_id(
        ids: [$overrideid],
        shouldlog: $log,
    );

    return true;
}

/**
 * Deletes all examtest_testing overrides from the database and clears any corresponding calendar events
 *
 * @deprecated since Moodle 4.4
 * @todo MDL-80944 Final deprecation in Moodle 4.8
 * @param stdClass $examtest_testing The examtest_testing object.
 * @param bool $log Whether to trigger logs.
 */
#[\core\attribute\deprecated('override_manager::delete_all_overrides', since: '4.4')]
function examtest_testing_delete_all_overrides($examtest_testing, $log = true) {
    \core\deprecation::emit_deprecation_if_present(__FUNCTION__);
    $examtest_testingsettings = examtest_testing_settings::create($examtest_testing->id);
    $examtest_testingsettings->get_override_manager()->delete_all_overrides(shouldlog: $log);
}
