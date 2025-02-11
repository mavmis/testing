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
 * Library of functions used by the examtest_testing module.
 *
 * This contains functions that are called from within the examtest_testing module only
 * Functions that are also called by core Moodle are in {@link lib.php}
 * This script also loads the code in {@link questionlib.php} which holds
 * the module-indpendent code for handling questions and which in turn
 * initialises all the questiontype classes.
 *
 * @package    examtest_testing
 * @copyright  1999 onwards Martin Dougiamas and others {@link http://moodle.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/exam/test/testing/lib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/filelib.php');
require_once($CFG->libdir . '/questionlib.php');

use core\di;
use core\hook;
use core_question\local\bank\condition;
use examtest_testing\access_manager;
use examtest_testing\event\attempt_submitted;
use examtest_testing\grade_calculator;
use examtest_testing\hook\attempt_state_changed;
use examtest_testing\local\override_manager;
use examtest_testing\question\bank\qbank_helper;
use examtest_testing\question\display_options;
use examtest_testing\examtest_testing_attempt;
use examtest_testing\examtest_testing_settings;
use examtest_testing\structure;
use qbank_previewquestion\question_preview_options;

/**
 * @var int We show the countdown timer if there is less than this amount of time left before the
 * the examtest_testing close date. (1 hour)
 */
define('EXAMTEST_TESTING_SHOW_TIME_BEFORE_DEADLINE', '3600');

/**
 * @var int If there are fewer than this many seconds left when the student submits
 * a page of the examtest_testing, then do not take them to the next page of the examtest_testing. Instead
 * close the examtest_testing immediately.
 */
define('EXAMTEST_TESTING_MIN_TIME_TO_CONTINUE', '2');

/**
 * @var int We show no image when user selects No image from dropdown menu in examtest_testing settings.
 */
define('EXAMTEST_TESTING_SHOWIMAGE_NONE', 0);

/**
 * @var int We show small image when user selects small image from dropdown menu in examtest_testing settings.
 */
define('EXAMTEST_TESTING_SHOWIMAGE_SMALL', 1);

/**
 * @var int We show Large image when user selects Large image from dropdown menu in examtest_testing settings.
 */
define('EXAMTEST_TESTING_SHOWIMAGE_LARGE', 2);


// Functions related to attempts ///////////////////////////////////////////////

/**
 * Creates an object to represent a new attempt at a examtest_testing
 *
 * Creates an attempt object to represent an attempt at the examtest_testing by the current
 * user starting at the current time. The ->id field is not set. The object is
 * NOT written to the database.
 *
 * @param examtest_testing_settings $examtest_testingobj the examtest_testing object to create an attempt for.
 * @param int $attemptnumber the sequence number for the attempt.
 * @param stdClass|false $lastattempt the previous attempt by this user, if any. Only needed
 *         if $attemptnumber > 1 and $examtest_testing->attemptonlast is true.
 * @param int $timenow the time the attempt was started at.
 * @param bool $ispreview whether this new attempt is a preview.
 * @param int|null $userid  the id of the user attempting this examtest_testing.
 *
 * @return stdClass the newly created attempt object.
 */
function examtest_testing_create_attempt(examtest_testing_settings $examtest_testingobj, $attemptnumber, $lastattempt, $timenow, $ispreview = false, $userid = null) {
    global $USER;

    if ($userid === null) {
        $userid = $USER->id;
    }

    $examtest_testing = $examtest_testingobj->get_examtest_testing();
    if ($examtest_testing->sumgrades < grade_calculator::ALMOST_ZERO && $examtest_testing->grade > grade_calculator::ALMOST_ZERO) {
        throw new moodle_exception('cannotstartgradesmismatch', 'examtest_testing',
                new moodle_url('/mod/exam/test/testing/view.php', ['q' => $examtest_testing->id]),
                    ['grade' => examtest_testing_format_grade($examtest_testing, $examtest_testing->grade)]);
    }

    if ($attemptnumber == 1 || !$examtest_testing->attemptonlast) {
        // We are not building on last attempt so create a new attempt.
        $attempt = new stdClass();
        $attempt->examtest_testing = $examtest_testing->id;
        $attempt->userid = $userid;
        $attempt->preview = 0;
        $attempt->layout = '';
    } else {
        // Build on last attempt.
        if (empty($lastattempt)) {
            throw new \moodle_exception('cannotfindprevattempt', 'examtest_testing');
        }
        $attempt = $lastattempt;
    }

    $attempt->attempt = $attemptnumber;
    $attempt->timestart = $timenow;
    $attempt->timefinish = 0;
    $attempt->timemodified = $timenow;
    $attempt->timemodifiedoffline = 0;
    $attempt->state = examtest_testing_attempt::IN_PROGRESS;
    $attempt->currentpage = 0;
    $attempt->sumgrades = null;
    $attempt->gradednotificationsenttime = null;

    // If this is a preview, mark it as such.
    if ($ispreview) {
        $attempt->preview = 1;
    }

    $timeclose = $examtest_testingobj->get_access_manager($timenow)->get_end_time($attempt);
    if ($timeclose === false || $ispreview) {
        $attempt->timecheckstate = null;
    } else {
        $attempt->timecheckstate = $timeclose;
    }

    di::get(hook\manager::class)->dispatch(new attempt_state_changed(null, $attempt));

    return $attempt;
}
/**
 * Start a normal, new, examtest_testing attempt.
 *
 * @param examtest_testing_settings $examtest_testingobj        the examtest_testing object to start an attempt for.
 * @param question_usage_by_activity $quba
 * @param stdClass    $attempt
 * @param integer   $attemptnumber      starting from 1
 * @param integer   $timenow            the attempt start time
 * @param array     $questionids        slot number => question id. Used for random questions, to force the choice
 *                                      of a particular actual question. Intended for testing purposes only.
 * @param array     $forcedvariantsbyslot slot number => variant. Used for questions with variants,
 *                                        to force the choice of a particular variant. Intended for testing
 *                                        purposes only.
 * @return stdClass   modified attempt object
 */
function examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, $attemptnumber, $timenow,
                                $questionids = [], $forcedvariantsbyslot = []) {

    // Usages for this user's previous examtest_testing attempts.
    $qubaids = new \examtest_testing\question\qubaids_for_users_attempts(
            $examtest_testingobj->get_examtest_testingid(), $attempt->userid);

    // Partially load all the questions in this examtest_testing.
    $examtest_testingobj->preload_questions();

    // First load all the non-random questions.
    $randomfound = false;
    $slot = 0;
    $questions = [];
    $maxmark = [];
    $page = [];
    foreach ($examtest_testingobj->get_questions(null, false) as $questiondata) {
        $slot += 1;
        $maxmark[$slot] = $questiondata->maxmark;
        $page[$slot] = $questiondata->page;
        if ($questiondata->status == \core_question\local\bank\question_version_status::QUESTION_STATUS_DRAFT) {
            throw new moodle_exception('questiondraftonly', 'examtest_testing', '', $questiondata->name);
        }
        if ($questiondata->qtype == 'random') {
            $randomfound = true;
            continue;
        }
        $questions[$slot] = question_bank::load_question($questiondata->questionid, $examtest_testingobj->get_examtest_testing()->shuffleanswers);
    }

    // Then find a question to go in place of each random question.
    if ($randomfound) {
        $slot = 0;
        $usedquestionids = [];
        foreach ($questions as $question) {
            if ($question->id && isset($usedquestions[$question->id])) {
                $usedquestionids[$question->id] += 1;
            } else {
                $usedquestionids[$question->id] = 1;
            }
        }
        $randomloader = new \core_question\local\bank\random_question_loader($qubaids, $usedquestionids);

        foreach ($examtest_testingobj->get_questions(null, false) as $questiondata) {
            $slot += 1;
            if ($questiondata->qtype != 'random') {
                continue;
            }

            $tagids = qbank_helper::get_tag_ids_for_slot($questiondata);

            // Deal with fixed random choices for testing.
            if (isset($questionids[$quba->next_slot_number()])) {
                $filtercondition = $questiondata->filtercondition;
                $filters = $filtercondition['filter'] ?? [];
                if ($randomloader->is_filtered_question_available($filters, $questionids[$quba->next_slot_number()])) {
                    $questions[$slot] = question_bank::load_question(
                            $questionids[$quba->next_slot_number()], $examtest_testingobj->get_examtest_testing()->shuffleanswers);
                    continue;
                } else {
                    throw new coding_exception('Forced question id not available.');
                }
            }

            // Normal case, pick one at random.
            $filtercondition = $questiondata->filtercondition;
            $filters = $filtercondition['filter'] ?? [];
            $questionid = $randomloader->get_next_filtered_question_id($filters);

            if ($questionid === null) {
                throw new moodle_exception('notenoughrandomquestions', 'examtest_testing',
                                           $examtest_testingobj->view_url(), $questiondata);
            }

            $questions[$slot] = question_bank::load_question($questionid,
                    $examtest_testingobj->get_examtest_testing()->shuffleanswers);
        }
    }

    // Finally add them all to the usage.
    ksort($questions);
    foreach ($questions as $slot => $question) {
        $newslot = $quba->add_question($question, $maxmark[$slot]);
        if ($newslot != $slot) {
            throw new coding_exception('Slot numbers have got confused.');
        }
    }

    // Start all the questions.
    $variantstrategy = new core_question\engine\variants\least_used_strategy($quba, $qubaids);

    if (!empty($forcedvariantsbyslot)) {
        $forcedvariantsbyseed = question_variant_forced_choices_selection_strategy::prepare_forced_choices_array(
            $forcedvariantsbyslot, $quba);
        $variantstrategy = new question_variant_forced_choices_selection_strategy(
            $forcedvariantsbyseed, $variantstrategy);
    }

    $quba->start_all_questions($variantstrategy, $timenow, $attempt->userid);

    // Work out the attempt layout.
    $sections = $examtest_testingobj->get_sections();
    foreach ($sections as $i => $section) {
        if (isset($sections[$i + 1])) {
            $sections[$i]->lastslot = $sections[$i + 1]->firstslot - 1;
        } else {
            $sections[$i]->lastslot = count($questions);
        }
    }

    $layout = [];
    foreach ($sections as $section) {
        if ($section->shufflequestions) {
            $questionsinthissection = [];
            for ($slot = $section->firstslot; $slot <= $section->lastslot; $slot += 1) {
                $questionsinthissection[] = $slot;
            }
            shuffle($questionsinthissection);
            $questionsonthispage = 0;
            foreach ($questionsinthissection as $slot) {
                if ($questionsonthispage && $questionsonthispage == $examtest_testingobj->get_examtest_testing()->questionsperpage) {
                    $layout[] = 0;
                    $questionsonthispage = 0;
                }
                $layout[] = $slot;
                $questionsonthispage += 1;
            }

        } else {
            $currentpage = $page[$section->firstslot];
            for ($slot = $section->firstslot; $slot <= $section->lastslot; $slot += 1) {
                if ($currentpage !== null && $page[$slot] != $currentpage) {
                    $layout[] = 0;
                }
                $layout[] = $slot;
                $currentpage = $page[$slot];
            }
        }

        // Each section ends with a page break.
        $layout[] = 0;
    }
    $attempt->layout = implode(',', $layout);

    return $attempt;
}

/**
 * Start a subsequent new attempt, in each attempt builds on last mode.
 *
 * @param question_usage_by_activity    $quba         this question usage
 * @param stdClass                        $attempt      this attempt
 * @param stdClass                        $lastattempt  last attempt
 * @return stdClass                       modified attempt object
 *
 */
function examtest_testing_start_attempt_built_on_last($quba, $attempt, $lastattempt) {
    $oldquba = question_engine::load_questions_usage_by_activity($lastattempt->uniqueid);

    $oldnumberstonew = [];
    foreach ($oldquba->get_attempt_iterator() as $oldslot => $oldqa) {
        $question = $oldqa->get_question(false);
        if ($question->status == \core_question\local\bank\question_version_status::QUESTION_STATUS_DRAFT) {
            throw new moodle_exception('questiondraftonly', 'examtest_testing', '', $question->name);
        }
        $newslot = $quba->add_question($question, $oldqa->get_max_mark());

        $quba->start_question_based_on($newslot, $oldqa);

        $oldnumberstonew[$oldslot] = $newslot;
    }

    // Update attempt layout.
    $newlayout = [];
    foreach (explode(',', $lastattempt->layout) as $oldslot) {
        if ($oldslot != 0) {
            $newlayout[] = $oldnumberstonew[$oldslot];
        } else {
            $newlayout[] = 0;
        }
    }
    $attempt->layout = implode(',', $newlayout);
    return $attempt;
}

/**
 * The save started question usage and examtest_testing attempt in db and log the started attempt.
 *
 * @param examtest_testing_settings $examtest_testingobj
 * @param question_usage_by_activity $quba
 * @param stdClass                     $attempt
 * @return stdClass                    attempt object with uniqueid and id set.
 */
function examtest_testing_attempt_save_started($examtest_testingobj, $quba, $attempt) {
    global $DB;
    // Save the attempt in the database.
    question_engine::save_questions_usage_by_activity($quba);
    $attempt->uniqueid = $quba->get_id();
    $attempt->id = $DB->insert_record('examtest_testing_attempts', $attempt);

    // Params used by the events below.
    $params = [
        'objectid' => $attempt->id,
        'relateduserid' => $attempt->userid,
        'courseid' => $examtest_testingobj->get_courseid(),
        'context' => $examtest_testingobj->get_context()
    ];
    // Decide which event we are using.
    if ($attempt->preview) {
        $params['other'] = [
            'examtest_testingid' => $examtest_testingobj->get_examtest_testingid()
        ];
        $event = \examtest_testing\event\attempt_preview_started::create($params);
    } else {
        $event = \examtest_testing\event\attempt_started::create($params);

    }

    // Trigger the event.
    $event->add_record_snapshot('examtest_testing', $examtest_testingobj->get_examtest_testing());
    $event->add_record_snapshot('examtest_testing_attempts', $attempt);
    $event->trigger();

    return $attempt;
}

/**
 * Returns an unfinished attempt (if there is one) for the given
 * user on the given examtest_testing. This function does not return preview attempts.
 *
 * @param int $examtest_testingid the id of the examtest_testing.
 * @param int $userid the id of the user.
 *
 * @return mixed the unfinished attempt if there is one, false if not.
 */
function examtest_testing_get_user_attempt_unfinished($examtest_testingid, $userid) {
    $attempts = examtest_testing_get_user_attempts($examtest_testingid, $userid, 'unfinished', true);
    if ($attempts) {
        return array_shift($attempts);
    } else {
        return false;
    }
}

/**
 * Delete a examtest_testing attempt.
 * @param mixed $attempt an integer attempt id or an attempt object
 *      (row of the examtest_testing_attempts table).
 * @param stdClass $examtest_testing the examtest_testing object.
 */
function examtest_testing_delete_attempt($attempt, $examtest_testing) {
    global $DB;
    if (is_numeric($attempt)) {
        if (!$attempt = $DB->get_record('examtest_testing_attempts', ['id' => $attempt])) {
            return;
        }
    }

    if ($attempt->examtest_testing != $examtest_testing->id) {
        debugging("Trying to delete attempt $attempt->id which belongs to examtest_testing $attempt->examtest_testing " .
                "but was passed examtest_testing $examtest_testing->id.");
        return;
    }

    if (!isset($examtest_testing->cmid)) {
        $cm = get_coursemodule_from_instance('examtest_testing', $examtest_testing->id, $examtest_testing->course);
        $examtest_testing->cmid = $cm->id;
    }

    question_engine::delete_questions_usage_by_activity($attempt->uniqueid);
    $DB->delete_records('examtest_testing_attempts', ['id' => $attempt->id]);

    // Log the deletion of the attempt if not a preview.
    if (!$attempt->preview) {
        $params = [
            'objectid' => $attempt->id,
            'relateduserid' => $attempt->userid,
            'context' => context_module::instance($examtest_testing->cmid),
            'other' => [
                'examtest_testingid' => $examtest_testing->id
            ]
        ];
        $event = \examtest_testing\event\attempt_deleted::create($params);
        $event->add_record_snapshot('examtest_testing_attempts', $attempt);
        $event->trigger();

        // This class callback is deprecated, and will be removed in Moodle 4.8 (MDL-80327).
        // Use the attempt_state_changed hook instead.
        $callbackclasses = \core_component::get_plugin_list_with_class('examtest_testing', 'examtest_testing_attempt_deleted');
        foreach ($callbackclasses as $callbackclass) {
            component_class_callback($callbackclass, 'callback', [$examtest_testing->id], null, true);
        }

        di::get(hook\manager::class)->dispatch(new attempt_state_changed($attempt, null));
    }

    // Search examtest_testing_attempts for other instances by this user.
    // If none, then delete record for this examtest_testing, this user from examtest_testing_grades
    // else recalculate best grade.
    $userid = $attempt->userid;
    $gradecalculator = examtest_testing_settings::create($examtest_testing->id)->get_grade_calculator();
    if (!$DB->record_exists('examtest_testing_attempts', ['userid' => $userid, 'examtest_testing' => $examtest_testing->id])) {
        $DB->delete_records('examtest_testing_grades', ['userid' => $userid, 'examtest_testing' => $examtest_testing->id]);
    } else {
        $gradecalculator->recompute_final_grade($userid);
    }

    examtest_testing_update_grades($examtest_testing, $userid);
}

/**
 * Delete all the preview attempts at a examtest_testing, or possibly all the attempts belonging
 * to one user.
 * @param stdClass $examtest_testing the examtest_testing object.
 * @param int $userid (optional) if given, only delete the previews belonging to this user.
 */
function examtest_testing_delete_previews($examtest_testing, $userid = null) {
    global $DB;
    $conditions = ['examtest_testing' => $examtest_testing->id, 'preview' => 1];
    if (!empty($userid)) {
        $conditions['userid'] = $userid;
    }
    $previewattempts = $DB->get_records('examtest_testing_attempts', $conditions);
    foreach ($previewattempts as $attempt) {
        examtest_testing_delete_attempt($attempt, $examtest_testing);
    }
}

/**
 * @param int $examtest_testingid The examtest_testing id.
 * @return bool whether this examtest_testing has any (non-preview) attempts.
 */
function examtest_testing_has_attempts($examtest_testingid) {
    global $DB;
    return $DB->record_exists('examtest_testing_attempts', ['examtest_testing' => $examtest_testingid, 'preview' => 0]);
}

// Functions to do with examtest_testing layout and pages //////////////////////////////////

/**
 * Repaginate the questions in a examtest_testing
 * @param int $examtest_testingid the id of the examtest_testing to repaginate.
 * @param int $slotsperpage number of items to put on each page. 0 means unlimited.
 */
function examtest_testing_repaginate_questions($examtest_testingid, $slotsperpage) {
    global $DB;
    $trans = $DB->start_delegated_transaction();

    $sections = $DB->get_records('examtest_testing_sections', ['examtest_testingid' => $examtest_testingid], 'firstslot ASC');
    $firstslots = [];
    foreach ($sections as $section) {
        if ((int)$section->firstslot === 1) {
            continue;
        }
        $firstslots[] = $section->firstslot;
    }

    $slots = $DB->get_records('examtest_testing_slots', ['examtest_testingid' => $examtest_testingid],
            'slot');
    $currentpage = 1;
    $slotsonthispage = 0;
    foreach ($slots as $slot) {
        if (($firstslots && in_array($slot->slot, $firstslots)) ||
            ($slotsonthispage && $slotsonthispage == $slotsperpage)) {
            $currentpage += 1;
            $slotsonthispage = 0;
        }
        if ($slot->page != $currentpage) {
            $DB->set_field('examtest_testing_slots', 'page', $currentpage, ['id' => $slot->id]);
        }
        $slotsonthispage += 1;
    }

    $trans->allow_commit();

    // Log examtest_testing re-paginated event.
    $cm = get_coursemodule_from_instance('examtest_testing', $examtest_testingid);
    $event = \examtest_testing\event\examtest_testing_repaginated::create([
        'context' => \context_module::instance($cm->id),
        'objectid' => $examtest_testingid,
        'other' => [
            'slotsperpage' => $slotsperpage
        ]
    ]);
    $event->trigger();

}

// Functions to do with examtest_testing grades ////////////////////////////////////////////
// Note a lot of logic related to this is now in the grade_calculator class.

/**
 * Convert the raw grade stored in $attempt into a grade out of the maximum
 * grade for this examtest_testing.
 *
 * @param float $rawgrade the unadjusted grade, fof example $attempt->sumgrades
 * @param stdClass $examtest_testing the examtest_testing object. Only the fields grade, sumgrades and decimalpoints are used.
 * @param bool|string $format whether to format the results for display
 *      or 'question' to format a question grade (different number of decimal places.
 * @return float|string the rescaled grade, or null/the lang string 'notyetgraded'
 *      if the $grade is null.
 */
function examtest_testing_rescale_grade($rawgrade, $examtest_testing, $format = true) {
    if (is_null($rawgrade)) {
        $grade = null;
    } else if ($examtest_testing->sumgrades >= grade_calculator::ALMOST_ZERO) {
        $grade = $rawgrade * $examtest_testing->grade / $examtest_testing->sumgrades;
    } else {
        $grade = 0;
    }
    if ($format === 'question') {
        $grade = examtest_testing_format_question_grade($examtest_testing, $grade);
    } else if ($format) {
        $grade = examtest_testing_format_grade($examtest_testing, $grade);
    }
    return $grade;
}

/**
 * Get the feedback object for this grade on this examtest_testing.
 *
 * @param float $grade a grade on this examtest_testing.
 * @param stdClass $examtest_testing the examtest_testing settings.
 * @return false|stdClass the record object or false if there is not feedback for the given grade
 * @since  Moodle 3.1
 */
function examtest_testing_feedback_record_for_grade($grade, $examtest_testing) {
    global $DB;

    // With CBM etc, it is possible to get -ve grades, which would then not match
    // any feedback. Therefore, we replace -ve grades with 0.
    $grade = max($grade, 0);

    $feedback = $DB->get_record_select('examtest_testing_feedback',
            'examtest_testingid = ? AND mingrade <= ? AND ? < maxgrade', [$examtest_testing->id, $grade, $grade]);

    return $feedback;
}

/**
 * Get the feedback text that should be show to a student who
 * got this grade on this examtest_testing. The feedback is processed ready for diplay.
 *
 * @param float $grade a grade on this examtest_testing.
 * @param stdClass $examtest_testing the examtest_testing settings.
 * @param context_module $context the examtest_testing context.
 * @return string the comment that corresponds to this grade (empty string if there is not one.
 */
function examtest_testing_feedback_for_grade($grade, $examtest_testing, $context) {

    if (is_null($grade)) {
        return '';
    }

    $feedback = examtest_testing_feedback_record_for_grade($grade, $examtest_testing);

    if (empty($feedback->feedbacktext)) {
        return '';
    }

    // Clean the text, ready for display.
    $formatoptions = new stdClass();
    $formatoptions->noclean = true;
    $feedbacktext = file_rewrite_pluginfile_urls($feedback->feedbacktext, 'pluginfile.php',
            $context->id, 'examtest_testing', 'feedback', $feedback->id);
    $feedbacktext = format_text($feedbacktext, $feedback->feedbacktextformat, $formatoptions);

    return $feedbacktext;
}

/**
 * @param stdClass $examtest_testing the examtest_testing database row.
 * @return bool Whether this examtest_testing has any non-blank feedback text.
 */
function examtest_testing_has_feedback($examtest_testing) {
    global $DB;
    static $cache = [];
    if (!array_key_exists($examtest_testing->id, $cache)) {
        $cache[$examtest_testing->id] = examtest_testing_has_grades($examtest_testing) &&
                $DB->record_exists_select('examtest_testing_feedback', "examtest_testingid = ? AND " .
                    $DB->sql_isnotempty('examtest_testing_feedback', 'feedbacktext', false, true),
                [$examtest_testing->id]);
    }
    return $cache[$examtest_testing->id];
}

/**
 * Return summary of the number of settings override that exist.
 *
 * To get a nice display of this, see the examtest_testing_override_summary_links()
 * examtest_testing renderer method.
 *
 * @param stdClass $examtest_testing the examtest_testing settings. Only $examtest_testing->id is used at the moment.
 * @param cm_info|stdClass $cm the cm object. Only $cm->course, $cm->groupmode and
 *      $cm->groupingid fields are used at the moment.
 * @param int $currentgroup if there is a concept of current group where this method is being called
 *      (e.g. a report) pass it in here. Default 0 which means no current group.
 * @return array like 'group' => 3, 'user' => 12] where 3 is the number of group overrides,
 *      and 12 is the number of user ones.
 */
function examtest_testing_override_summary(stdClass $examtest_testing, cm_info|stdClass $cm, int $currentgroup = 0): array {
    global $DB;

    if ($currentgroup) {
        // Currently only interested in one group.
        $groupcount = $DB->count_records('examtest_testing_overrides', ['examtest_testing' => $examtest_testing->id, 'groupid' => $currentgroup]);
        $usercount = $DB->count_records_sql("
                SELECT COUNT(1)
                  FROM {examtest_testing_overrides} o
                  JOIN {groups_members} gm ON o.userid = gm.userid
                 WHERE o.examtest_testing = ?
                   AND gm.groupid = ?
                    ", [$examtest_testing->id, $currentgroup]);
        return ['group' => $groupcount, 'user' => $usercount, 'mode' => 'onegroup'];
    }

    $examtest_testinggroupmode = groups_get_activity_groupmode($cm);
    $accessallgroups = ($examtest_testinggroupmode == NOGROUPS) ||
            has_capability('moodle/site:accessallgroups', context_module::instance($cm->id));

    if ($accessallgroups) {
        // User can see all groups.
        $groupcount = $DB->count_records_select('examtest_testing_overrides',
                'examtest_testing = ? AND groupid IS NOT NULL', [$examtest_testing->id]);
        $usercount = $DB->count_records_select('examtest_testing_overrides',
                'examtest_testing = ? AND userid IS NOT NULL', [$examtest_testing->id]);
        return ['group' => $groupcount, 'user' => $usercount, 'mode' => 'allgroups'];

    } else {
        // User can only see groups they are in.
        $groups = groups_get_activity_allowed_groups($cm);
        if (!$groups) {
            return ['group' => 0, 'user' => 0, 'mode' => 'somegroups'];
        }

        list($groupidtest, $params) = $DB->get_in_or_equal(array_keys($groups));
        $params[] = $examtest_testing->id;

        $groupcount = $DB->count_records_select('examtest_testing_overrides',
                "groupid $groupidtest AND examtest_testing = ?", $params);
        $usercount = $DB->count_records_sql("
                SELECT COUNT(1)
                  FROM {examtest_testing_overrides} o
                  JOIN {groups_members} gm ON o.userid = gm.userid
                 WHERE gm.groupid $groupidtest
                   AND o.examtest_testing = ?
               ", $params);

        return ['group' => $groupcount, 'user' => $usercount, 'mode' => 'somegroups'];
    }
}

/**
 * Efficiently update check state time on all open attempts
 *
 * @param array $conditions optional restrictions on which attempts to update
 *                    Allowed conditions:
 *                      courseid => (array|int) attempts in given course(s)
 *                      userid   => (array|int) attempts for given user(s)
 *                      examtest_testingid   => (array|int) attempts in given examtest_testing(s)
 *                      groupid  => (array|int) examtest_testingzes with some override for given group(s)
 *
 */
function examtest_testing_update_open_attempts(array $conditions) {
    global $DB;

    foreach ($conditions as &$value) {
        if (!is_array($value)) {
            $value = [$value];
        }
    }

    $params = [];
    $wheres = ["examtest_testinga.state IN ('inprogress', 'overdue')"];
    $iwheres = ["iexamtest_testinga.state IN ('inprogress', 'overdue')"];

    if (isset($conditions['courseid'])) {
        list ($incond, $inparams) = $DB->get_in_or_equal($conditions['courseid'], SQL_PARAMS_NAMED, 'cid');
        $params = array_merge($params, $inparams);
        $wheres[] = "examtest_testinga.examtest_testing IN (SELECT q.id FROM {examtest_testing} q WHERE q.course $incond)";
        list ($incond, $inparams) = $DB->get_in_or_equal($conditions['courseid'], SQL_PARAMS_NAMED, 'icid');
        $params = array_merge($params, $inparams);
        $iwheres[] = "iexamtest_testinga.examtest_testing IN (SELECT q.id FROM {examtest_testing} q WHERE q.course $incond)";
    }

    if (isset($conditions['userid'])) {
        list ($incond, $inparams) = $DB->get_in_or_equal($conditions['userid'], SQL_PARAMS_NAMED, 'uid');
        $params = array_merge($params, $inparams);
        $wheres[] = "examtest_testinga.userid $incond";
        list ($incond, $inparams) = $DB->get_in_or_equal($conditions['userid'], SQL_PARAMS_NAMED, 'iuid');
        $params = array_merge($params, $inparams);
        $iwheres[] = "iexamtest_testinga.userid $incond";
    }

    if (isset($conditions['examtest_testingid'])) {
        list ($incond, $inparams) = $DB->get_in_or_equal($conditions['examtest_testingid'], SQL_PARAMS_NAMED, 'qid');
        $params = array_merge($params, $inparams);
        $wheres[] = "examtest_testinga.examtest_testing $incond";
        list ($incond, $inparams) = $DB->get_in_or_equal($conditions['examtest_testingid'], SQL_PARAMS_NAMED, 'iqid');
        $params = array_merge($params, $inparams);
        $iwheres[] = "iexamtest_testinga.examtest_testing $incond";
    }

    if (isset($conditions['groupid'])) {
        list ($incond, $inparams) = $DB->get_in_or_equal($conditions['groupid'], SQL_PARAMS_NAMED, 'gid');
        $params = array_merge($params, $inparams);
        $wheres[] = "examtest_testinga.examtest_testing IN (SELECT qo.examtest_testing FROM {examtest_testing_overrides} qo WHERE qo.groupid $incond)";
        list ($incond, $inparams) = $DB->get_in_or_equal($conditions['groupid'], SQL_PARAMS_NAMED, 'igid');
        $params = array_merge($params, $inparams);
        $iwheres[] = "iexamtest_testinga.examtest_testing IN (SELECT qo.examtest_testing FROM {examtest_testing_overrides} qo WHERE qo.groupid $incond)";
    }

    // SQL to compute timeclose and timelimit for each attempt:
    $examtest_testingausersql = examtest_testing_get_attempt_usertime_sql(
            implode("\n                AND ", $iwheres));

    // SQL to compute the new timecheckstate
    $timecheckstatesql = "
          CASE WHEN examtest_testingauser.usertimelimit = 0 AND examtest_testingauser.usertimeclose = 0 THEN NULL
               WHEN examtest_testingauser.usertimelimit = 0 THEN examtest_testingauser.usertimeclose
               WHEN examtest_testingauser.usertimeclose = 0 THEN examtest_testinga.timestart + examtest_testingauser.usertimelimit
               WHEN examtest_testinga.timestart + examtest_testingauser.usertimelimit < examtest_testingauser.usertimeclose THEN examtest_testinga.timestart + examtest_testingauser.usertimelimit
               ELSE examtest_testingauser.usertimeclose END +
          CASE WHEN examtest_testinga.state = 'overdue' THEN examtest_testing.graceperiod ELSE 0 END";

    // SQL to select which attempts to process
    $attemptselect = implode("\n                         AND ", $wheres);

   /*
    * Each database handles updates with inner joins differently:
    *  - mysql does not allow a FROM clause
    *  - postgres and mssql allow FROM but handle table aliases differently
    *  - oracle requires a subquery
    *
    * Different code for each database.
    */

    $dbfamily = $DB->get_dbfamily();
    if ($dbfamily == 'mysql') {
        $updatesql = "UPDATE {examtest_testing_attempts} examtest_testinga
                        JOIN {examtest_testing} examtest_testing ON examtest_testing.id = examtest_testinga.examtest_testing
                        JOIN ( $examtest_testingausersql ) examtest_testingauser ON examtest_testingauser.id = examtest_testinga.id
                         SET examtest_testinga.timecheckstate = $timecheckstatesql
                       WHERE $attemptselect";
    } else if ($dbfamily == 'postgres') {
        $updatesql = "UPDATE {examtest_testing_attempts} examtest_testinga
                         SET timecheckstate = $timecheckstatesql
                        FROM {examtest_testing} examtest_testing, ( $examtest_testingausersql ) examtest_testingauser
                       WHERE examtest_testing.id = examtest_testinga.examtest_testing
                         AND examtest_testingauser.id = examtest_testinga.id
                         AND $attemptselect";
    } else if ($dbfamily == 'mssql') {
        $updatesql = "UPDATE examtest_testinga
                         SET timecheckstate = $timecheckstatesql
                        FROM {examtest_testing_attempts} examtest_testinga
                        JOIN {examtest_testing} examtest_testing ON examtest_testing.id = examtest_testinga.examtest_testing
                        JOIN ( $examtest_testingausersql ) examtest_testingauser ON examtest_testingauser.id = examtest_testinga.id
                       WHERE $attemptselect";
    } else {
        // oracle, sqlite and others
        $updatesql = "UPDATE {examtest_testing_attempts} examtest_testinga
                         SET timecheckstate = (
                           SELECT $timecheckstatesql
                             FROM {examtest_testing} examtest_testing, ( $examtest_testingausersql ) examtest_testingauser
                            WHERE examtest_testing.id = examtest_testinga.examtest_testing
                              AND examtest_testingauser.id = examtest_testinga.id
                         )
                         WHERE $attemptselect";
    }

    $DB->execute($updatesql, $params);
}

/**
 * Returns SQL to compute timeclose and timelimit for every attempt, taking into account user and group overrides.
 * The query used herein is very similar to the one in function examtest_testing_get_user_timeclose, so, in case you
 * would change either one of them, make sure to apply your changes to both.
 *
 * @param string $redundantwhereclauses extra where clauses to add to the subquery
 *      for performance. These can use the table alias iexamtest_testinga for the examtest_testing attempts table.
 * @return string SQL select with columns attempt.id, usertimeclose, usertimelimit.
 */
function examtest_testing_get_attempt_usertime_sql($redundantwhereclauses = '') {
    if ($redundantwhereclauses) {
        $redundantwhereclauses = 'WHERE ' . $redundantwhereclauses;
    }
    // The multiple qgo JOINS are necessary because we want timeclose/timelimit = 0 (unlimited) to supercede
    // any other group override
    $examtest_testingausersql = "
          SELECT iexamtest_testinga.id,
           COALESCE(MAX(quo.timeclose), MAX(qgo1.timeclose), MAX(qgo2.timeclose), iexamtest_testing.timeclose) AS usertimeclose,
           COALESCE(MAX(quo.timelimit), MAX(qgo3.timelimit), MAX(qgo4.timelimit), iexamtest_testing.timelimit) AS usertimelimit

           FROM {examtest_testing_attempts} iexamtest_testinga
           JOIN {examtest_testing} iexamtest_testing ON iexamtest_testing.id = iexamtest_testinga.examtest_testing
      LEFT JOIN {examtest_testing_overrides} quo ON quo.examtest_testing = iexamtest_testinga.examtest_testing AND quo.userid = iexamtest_testinga.userid
      LEFT JOIN {groups_members} gm ON gm.userid = iexamtest_testinga.userid
      LEFT JOIN {examtest_testing_overrides} qgo1 ON qgo1.examtest_testing = iexamtest_testinga.examtest_testing AND qgo1.groupid = gm.groupid AND qgo1.timeclose = 0
      LEFT JOIN {examtest_testing_overrides} qgo2 ON qgo2.examtest_testing = iexamtest_testinga.examtest_testing AND qgo2.groupid = gm.groupid AND qgo2.timeclose > 0
      LEFT JOIN {examtest_testing_overrides} qgo3 ON qgo3.examtest_testing = iexamtest_testinga.examtest_testing AND qgo3.groupid = gm.groupid AND qgo3.timelimit = 0
      LEFT JOIN {examtest_testing_overrides} qgo4 ON qgo4.examtest_testing = iexamtest_testinga.examtest_testing AND qgo4.groupid = gm.groupid AND qgo4.timelimit > 0
          $redundantwhereclauses
       GROUP BY iexamtest_testinga.id, iexamtest_testing.id, iexamtest_testing.timeclose, iexamtest_testing.timelimit";
    return $examtest_testingausersql;
}

/**
 * @return array int => lang string the options for calculating the examtest_testing grade
 *      from the individual attempt grades.
 */
function examtest_testing_get_grading_options() {
    return [
        EXAMTEST_TESTING_GRADEHIGHEST => get_string('gradehighest', 'examtest_testing'),
        EXAMTEST_TESTING_GRADEAVERAGE => get_string('gradeaverage', 'examtest_testing'),
        EXAMTEST_TESTING_ATTEMPTFIRST => get_string('attemptfirst', 'examtest_testing'),
        EXAMTEST_TESTING_ATTEMPTLAST  => get_string('attemptlast', 'examtest_testing')
    ];
}

/**
 * @param int $option one of the values EXAMTEST_TESTING_GRADEHIGHEST, EXAMTEST_TESTING_GRADEAVERAGE,
 *      EXAMTEST_TESTING_ATTEMPTFIRST or EXAMTEST_TESTING_ATTEMPTLAST.
 * @return the lang string for that option.
 */
function examtest_testing_get_grading_option_name($option) {
    $strings = examtest_testing_get_grading_options();
    return $strings[$option];
}

/**
 * @return array string => lang string the options for handling overdue examtest_testing
 *      attempts.
 */
function examtest_testing_get_overdue_handling_options() {
    return [
        'autosubmit'  => get_string('overduehandlingautosubmit', 'examtest_testing'),
        'graceperiod' => get_string('overduehandlinggraceperiod', 'examtest_testing'),
        'autoabandon' => get_string('overduehandlingautoabandon', 'examtest_testing'),
    ];
}

/**
 * Get the choices for what size user picture to show.
 * @return array string => lang string the options for whether to display the user's picture.
 */
function examtest_testing_get_user_image_options() {
    return [
        EXAMTEST_TESTING_SHOWIMAGE_NONE  => get_string('shownoimage', 'examtest_testing'),
        EXAMTEST_TESTING_SHOWIMAGE_SMALL => get_string('showsmallimage', 'examtest_testing'),
        EXAMTEST_TESTING_SHOWIMAGE_LARGE => get_string('showlargeimage', 'examtest_testing'),
    ];
}

/**
 * Return an user's timeclose for all examtest_testingzes in a course, hereby taking into account group and user overrides.
 *
 * @param int $courseid the course id.
 * @return stdClass An object with of all examtest_testingids and close unixdates in this course, taking into account the most lenient
 * overrides, if existing and 0 if no close date is set.
 */
function examtest_testing_get_user_timeclose($courseid) {
    global $DB, $USER;

    // For teacher and manager/admins return timeclose.
    if (has_capability('moodle/course:update', context_course::instance($courseid))) {
        $sql = "SELECT examtest_testing.id, examtest_testing.timeclose AS usertimeclose
                  FROM {examtest_testing} examtest_testing
                 WHERE examtest_testing.course = :courseid";

        $results = $DB->get_records_sql($sql, ['courseid' => $courseid]);
        return $results;
    }

    $sql = "SELECT q.id,
  COALESCE(v.userclose, v.groupclose, q.timeclose, 0) AS usertimeclose
  FROM (
      SELECT examtest_testing.id as examtest_testingid,
             MAX(quo.timeclose) AS userclose, MAX(qgo.timeclose) AS groupclose
       FROM {examtest_testing} examtest_testing
  LEFT JOIN {examtest_testing_overrides} quo on examtest_testing.id = quo.examtest_testing AND quo.userid = :userid
  LEFT JOIN {groups_members} gm ON gm.userid = :useringroupid
  LEFT JOIN {examtest_testing_overrides} qgo on examtest_testing.id = qgo.examtest_testing AND qgo.groupid = gm.groupid
      WHERE examtest_testing.course = :courseid
   GROUP BY examtest_testing.id) v
       JOIN {examtest_testing} q ON q.id = v.examtest_testingid";

    $results = $DB->get_records_sql($sql, ['userid' => $USER->id, 'useringroupid' => $USER->id, 'courseid' => $courseid]);
    return $results;

}

/**
 * Get the choices to offer for the 'Questions per page' option.
 * @return array int => string.
 */
function examtest_testing_questions_per_page_options() {
    $pageoptions = [];
    $pageoptions[0] = get_string('neverallononepage', 'examtest_testing');
    $pageoptions[1] = get_string('everyquestion', 'examtest_testing');
    for ($i = 2; $i <= EXAMTEST_TESTING_MAX_QPP_OPTION; ++$i) {
        $pageoptions[$i] = get_string('everynquestions', 'examtest_testing', $i);
    }
    return $pageoptions;
}

/**
 * Get the human-readable name for a examtest_testing attempt state.
 * @param string $state one of the state constants like {@see examtest_testing_attempt::IN_PROGRESS}.
 * @return string The lang string to describe that state.
 */
function examtest_testing_attempt_state_name($state) {
    switch ($state) {
        case examtest_testing_attempt::IN_PROGRESS:
            return get_string('stateinprogress', 'examtest_testing');
        case examtest_testing_attempt::OVERDUE:
            return get_string('stateoverdue', 'examtest_testing');
        case examtest_testing_attempt::FINISHED:
            return get_string('statefinished', 'examtest_testing');
        case examtest_testing_attempt::ABANDONED:
            return get_string('stateabandoned', 'examtest_testing');
        default:
            throw new coding_exception('Unknown examtest_testing attempt state.');
    }
}

// Other examtest_testing functions ////////////////////////////////////////////////////////

/**
 * @param stdClass $examtest_testing the examtest_testing.
 * @param int $cmid the course_module object for this examtest_testing.
 * @param stdClass $question the question.
 * @param string $returnurl url to return to after action is done.
 * @param int $variant which question variant to preview (optional).
 * @return string html for a number of icons linked to action pages for a
 * question - preview and edit / view icons depending on user capabilities.
 */
function examtest_testing_question_action_icons($examtest_testing, $cmid, $question, $returnurl, $variant = null) {
    $html = '';
    if ($question->qtype !== 'random') {
        $html = examtest_testing_question_preview_button($examtest_testing, $question, false, $variant);
    }
    $html .= examtest_testing_question_edit_button($cmid, $question, $returnurl);
    return $html;
}

/**
 * @param int $cmid the course_module.id for this examtest_testing.
 * @param stdClass $question the question.
 * @param string $returnurl url to return to after action is done.
 * @param string $contentbeforeicon some HTML content to be added inside the link, before the icon.
 * @return the HTML for an edit icon, view icon, or nothing for a question
 *      (depending on permissions).
 */
function examtest_testing_question_edit_button($cmid, $question, $returnurl, $contentaftericon = '') {
    global $CFG, $OUTPUT;

    // Minor efficiency saving. Only get strings once, even if there are a lot of icons on one page.
    static $stredit = null;
    static $strview = null;
    if ($stredit === null) {
        $stredit = get_string('edit');
        $strview = get_string('view');
    }

    // What sort of icon should we show?
    $action = '';
    if (!empty($question->id) &&
            (question_has_capability_on($question, 'edit') ||
                    question_has_capability_on($question, 'move'))) {
        $action = $stredit;
        $icon = 't/edit';
    } else if (!empty($question->id) &&
            question_has_capability_on($question, 'view')) {
        $action = $strview;
        $icon = 'i/info';
    }

    // Build the icon.
    if ($action) {
        if ($returnurl instanceof moodle_url) {
            $returnurl = $returnurl->out_as_local_url(false);
        }
        $questionparams = ['returnurl' => $returnurl, 'cmid' => $cmid, 'id' => $question->id];
        $questionurl = new moodle_url("$CFG->wwwroot/question/bank/editquestion/question.php", $questionparams);
        return '<a title="' . $action . '" href="' . $questionurl->out() . '" class="questioneditbutton">' .
                $OUTPUT->pix_icon($icon, $action) . $contentaftericon .
                '</a>';
    } else if ($contentaftericon) {
        return '<span class="questioneditbutton">' . $contentaftericon . '</span>';
    } else {
        return '';
    }
}

/**
 * @param stdClass $examtest_testing the examtest_testing settings
 * @param stdClass $question the question
 * @param int $variant which question variant to preview (optional).
 * @param int $restartversion version of the question to use when restarting the preview.
 * @return moodle_url to preview this question with the options from this examtest_testing.
 */
function examtest_testing_question_preview_url($examtest_testing, $question, $variant = null, $restartversion = null) {
    // Get the appropriate display options.
    $displayoptions = display_options::make_from_examtest_testing($examtest_testing,
            display_options::DURING);

    $maxmark = null;
    if (isset($question->maxmark)) {
        $maxmark = $question->maxmark;
    }

    // Work out the correcte preview URL.
    return \qbank_previewquestion\helper::question_preview_url($question->id, $examtest_testing->preferredbehaviour,
            $maxmark, $displayoptions, $variant, null, null, $restartversion);
}

/**
 * @param stdClass $examtest_testing the examtest_testing settings
 * @param stdClass $question the question
 * @param bool $label if true, show the preview question label after the icon
 * @param int $variant which question variant to preview (optional).
 * @param bool $random if question is random, true.
 * @return string the HTML for a preview question icon.
 */
function examtest_testing_question_preview_button($examtest_testing, $question, $label = false, $variant = null, $random = null) {
    global $PAGE;
    if (!question_has_capability_on($question, 'use')) {
        return '';
    }
    $structure = examtest_testing_settings::create($examtest_testing->id)->get_structure();
    if (!empty($question->slot)) {
        $requestedversion = $structure->get_slot_by_number($question->slot)->requestedversion
                ?? question_preview_options::ALWAYS_LATEST;
    } else {
        $requestedversion = question_preview_options::ALWAYS_LATEST;
    }
    return $PAGE->get_renderer('examtest_testing', 'edit')->question_preview_icon(
            $examtest_testing, $question, $label, $variant, $requestedversion);
}

/**
 * @param stdClass $attempt the attempt.
 * @param stdClass $context the examtest_testing context.
 * @return int whether flags should be shown/editable to the current user for this attempt.
 */
function examtest_testing_get_flag_option($attempt, $context) {
    global $USER;
    if (!has_capability('moodle/question:flag', $context)) {
        return question_display_options::HIDDEN;
    } else if ($attempt->userid == $USER->id) {
        return question_display_options::EDITABLE;
    } else {
        return question_display_options::VISIBLE;
    }
}

/**
 * Work out what state this examtest_testing attempt is in - in the sense used by
 * examtest_testing_get_review_options, not in the sense of $attempt->state.
 * @param stdClass $examtest_testing the examtest_testing settings
 * @param stdClass $attempt the examtest_testing_attempt database row.
 * @return int one of the display_options::DURING,
 *      IMMEDIATELY_AFTER, LATER_WHILE_OPEN or AFTER_CLOSE constants.
 */
function examtest_testing_attempt_state($examtest_testing, $attempt) {
    if ($attempt->state == examtest_testing_attempt::IN_PROGRESS) {
        return display_options::DURING;
    } else if ($examtest_testing->timeclose && time() >= $examtest_testing->timeclose) {
        return display_options::AFTER_CLOSE;
    } else if (time() < $attempt->timefinish + examtest_testing_attempt::IMMEDIATELY_AFTER_PERIOD) {
        return display_options::IMMEDIATELY_AFTER;
    } else {
        return display_options::LATER_WHILE_OPEN;
    }
}

/**
 * The appropriate display_options object for this attempt at this examtest_testing right now.
 *
 * @param stdClass $examtest_testing the examtest_testing instance.
 * @param stdClass $attempt the attempt in question.
 * @param context $context the examtest_testing context.
 *
 * @return display_options
 */
function examtest_testing_get_review_options($examtest_testing, $attempt, $context) {
    $options = display_options::make_from_examtest_testing($examtest_testing, examtest_testing_attempt_state($examtest_testing, $attempt));

    $options->readonly = true;
    $options->flags = examtest_testing_get_flag_option($attempt, $context);
    if (!empty($attempt->id)) {
        $options->questionreviewlink = new moodle_url('/mod/exam/test/testing/reviewquestion.php',
                ['attempt' => $attempt->id]);
    }

    // Show a link to the comment box only for closed attempts.
    if (!empty($attempt->id) && $attempt->state == examtest_testing_attempt::FINISHED && !$attempt->preview &&
            !is_null($context) && has_capability('examtest/testing:grade', $context)) {
        $options->manualcomment = question_display_options::VISIBLE;
        $options->manualcommentlink = new moodle_url('/mod/exam/test/testing/comment.php',
                ['attempt' => $attempt->id]);
    }

    if (!is_null($context) && !$attempt->preview &&
            has_capability('examtest/testing:viewreports', $context) &&
            has_capability('moodle/grade:viewhidden', $context)) {
        // People who can see reports and hidden grades should be shown everything,
        // except during preview when teachers want to see what students see.
        $options->attempt = question_display_options::VISIBLE;
        $options->correctness = question_display_options::VISIBLE;
        $options->marks = question_display_options::MARK_AND_MAX;
        $options->feedback = question_display_options::VISIBLE;
        $options->numpartscorrect = question_display_options::VISIBLE;
        $options->manualcomment = question_display_options::VISIBLE;
        $options->generalfeedback = question_display_options::VISIBLE;
        $options->rightanswer = question_display_options::VISIBLE;
        $options->overallfeedback = question_display_options::VISIBLE;
        $options->history = question_display_options::VISIBLE;
        $options->userinfoinhistory = $attempt->userid;

    }

    return $options;
}

/**
 * Combines the review options from a number of different examtest_testing attempts.
 * Returns an array of two ojects, so the suggested way of calling this
 * funciton is:
 * list($someoptions, $alloptions) = examtest_testing_get_combined_reviewoptions(...)
 *
 * @param stdClass $examtest_testing the examtest_testing instance.
 * @param array $attempts an array of attempt objects.
 *
 * @return array of two options objects, one showing which options are true for
 *          at least one of the attempts, the other showing which options are true
 *          for all attempts.
 */
function examtest_testing_get_combined_reviewoptions($examtest_testing, $attempts) {
    $fields = ['feedback', 'generalfeedback', 'rightanswer', 'overallfeedback'];
    $someoptions = new stdClass();
    $alloptions = new stdClass();
    foreach ($fields as $field) {
        $someoptions->$field = false;
        $alloptions->$field = true;
    }
    $someoptions->marks = question_display_options::HIDDEN;
    $alloptions->marks = question_display_options::MARK_AND_MAX;

    // This shouldn't happen, but we need to prevent reveal information.
    if (empty($attempts)) {
        return [$someoptions, $someoptions];
    }

    foreach ($attempts as $attempt) {
        $attemptoptions = display_options::make_from_examtest_testing($examtest_testing,
                examtest_testing_attempt_state($examtest_testing, $attempt));
        foreach ($fields as $field) {
            $someoptions->$field = $someoptions->$field || $attemptoptions->$field;
            $alloptions->$field = $alloptions->$field && $attemptoptions->$field;
        }
        $someoptions->marks = max($someoptions->marks, $attemptoptions->marks);
        $alloptions->marks = min($alloptions->marks, $attemptoptions->marks);
    }
    return [$someoptions, $alloptions];
}

// Functions for sending notification messages /////////////////////////////////

/**
 * Sends a confirmation message to the student confirming that the attempt was processed.
 *
 * @param stdClass $recipient user object for the recipient.
 * @param stdClass $a lots of useful information that can be used in the message
 *      subject and body.
 * @param bool $studentisonline is the student currently interacting with Moodle?
 *
 * @return int|false as for {@link message_send()}.
 */
function examtest_testing_send_confirmation($recipient, $a, $studentisonline) {

    // Add information about the recipient to $a.
    // Don't do idnumber. we want idnumber to be the submitter's idnumber.
    $a->username     = fullname($recipient);
    $a->userusername = $recipient->username;

    // Prepare the message.
    $eventdata = new \core\message\message();
    $eventdata->courseid          = $a->courseid;
    $eventdata->component         = 'examtest_testing';
    $eventdata->name              = 'confirmation';
    $eventdata->notification      = 1;

    $eventdata->userfrom          = core_user::get_noreply_user();
    $eventdata->userto            = $recipient;
    $eventdata->subject           = get_string('emailconfirmsubject', 'examtest_testing', $a);

    if ($studentisonline) {
        $eventdata->fullmessage = get_string('emailconfirmbody', 'examtest_testing', $a);
    } else {
        $eventdata->fullmessage = get_string('emailconfirmbodyautosubmit', 'examtest_testing', $a);
    }

    $eventdata->fullmessageformat = FORMAT_PLAIN;
    $eventdata->fullmessagehtml   = '';

    $eventdata->smallmessage      = get_string('emailconfirmsmall', 'examtest_testing', $a);
    $eventdata->contexturl        = $a->examtest_testingurl;
    $eventdata->contexturlname    = $a->examtest_testingname;
    $eventdata->customdata        = [
        'cmid' => $a->examtest_testingcmid,
        'instance' => $a->examtest_testingid,
        'attemptid' => $a->attemptid,
    ];

    // ... and send it.
    return message_send($eventdata);
}

/**
 * Sends notification messages to the interested parties that assign the role capability
 *
 * @param stdClass $recipient user object of the intended recipient
 * @param stdClass $submitter user object for the user who submitted the attempt.
 * @param stdClass $a associative array of replaceable fields for the templates
 *
 * @return int|false as for {@link message_send()}.
 */
function examtest_testing_send_notification($recipient, $submitter, $a) {
    global $PAGE;

    // Recipient info for template.
    $a->useridnumber = $recipient->idnumber;
    $a->username     = fullname($recipient);
    $a->userusername = $recipient->username;

    // Prepare the message.
    $eventdata = new \core\message\message();
    $eventdata->courseid          = $a->courseid;
    $eventdata->component         = 'examtest_testing';
    $eventdata->name              = 'submission';
    $eventdata->notification      = 1;

    $eventdata->userfrom          = $submitter;
    $eventdata->userto            = $recipient;
    $eventdata->subject           = get_string('emailnotifysubject', 'examtest_testing', $a);
    $eventdata->fullmessage       = get_string('emailnotifybody', 'examtest_testing', $a);
    $eventdata->fullmessageformat = FORMAT_PLAIN;
    $eventdata->fullmessagehtml   = '';

    $eventdata->smallmessage      = get_string('emailnotifysmall', 'examtest_testing', $a);
    $eventdata->contexturl        = $a->examtest_testingreviewurl;
    $eventdata->contexturlname    = $a->examtest_testingname;
    $userpicture = new user_picture($submitter);
    $userpicture->size = 1; // Use f1 size.
    $userpicture->includetoken = $recipient->id; // Generate an out-of-session token for the user receiving the message.
    $eventdata->customdata        = [
        'cmid' => $a->examtest_testingcmid,
        'instance' => $a->examtest_testingid,
        'attemptid' => $a->attemptid,
        'notificationiconurl' => $userpicture->get_url($PAGE)->out(false),
    ];

    // ... and send it.
    return message_send($eventdata);
}

/**
 * Send all the requried messages when a examtest_testing attempt is submitted.
 *
 * @param stdClass $course the course
 * @param stdClass $examtest_testing the examtest_testing
 * @param stdClass $attempt this attempt just finished
 * @param stdClass $context the examtest_testing context
 * @param stdClass $cm the coursemodule for this examtest_testing
 * @param bool $studentisonline is the student currently interacting with Moodle?
 *
 * @return bool true if all necessary messages were sent successfully, else false.
 */
function examtest_testing_send_notification_messages($course, $examtest_testing, $attempt, $context, $cm, $studentisonline) {
    global $CFG, $DB;

    // Do nothing if required objects not present.
    if (empty($course) or empty($examtest_testing) or empty($attempt) or empty($context)) {
        throw new coding_exception('$course, $examtest_testing, $attempt, $context and $cm must all be set.');
    }

    $submitter = $DB->get_record('user', ['id' => $attempt->userid], '*', MUST_EXIST);

    // Check for confirmation required.
    $sendconfirm = false;
    $notifyexcludeusers = '';
    if (has_capability('examtest/testing:emailconfirmsubmission', $context, $submitter, false)) {
        $notifyexcludeusers = $submitter->id;
        $sendconfirm = true;
    }

    // Check for notifications required.
    $notifyfields = 'u.id, u.username, u.idnumber, u.email, u.emailstop, u.lang,
            u.timezone, u.mailformat, u.maildisplay, u.auth, u.suspended, u.deleted, ';
    $userfieldsapi = \core_user\fields::for_name();
    $notifyfields .= $userfieldsapi->get_sql('u', false, '', '', false)->selects;
    $groups = groups_get_all_groups($course->id, $submitter->id, $cm->groupingid);
    if (is_array($groups) && count($groups) > 0) {
        $groups = array_keys($groups);
    } else if (groups_get_activity_groupmode($cm, $course) != NOGROUPS) {
        // If the user is not in a group, and the examtest_testing is set to group mode,
        // then set $groups to a non-existant id so that only users with
        // 'moodle/site:accessallgroups' get notified.
        $groups = -1;
    } else {
        $groups = '';
    }
    $userstonotify = get_users_by_capability($context, 'examtest/testing:emailnotifysubmission',
            $notifyfields, '', '', '', $groups, $notifyexcludeusers, false, false, true);

    if (empty($userstonotify) && !$sendconfirm) {
        return true; // Nothing to do.
    }

    $a = new stdClass();
    // Course info.
    $a->courseid        = $course->id;
    $a->coursename      = $course->fullname;
    $a->courseshortname = $course->shortname;
    // examtest_testing info.
    $a->examtest_testingname        = $examtest_testing->name;
    $a->examtest_testingreporturl   = $CFG->wwwroot . '/mod/exam/test/testing/report.php?id=' . $cm->id;
    $a->examtest_testingreportlink  = '<a href="' . $a->examtest_testingreporturl . '">' .
            format_string($examtest_testing->name) . ' report</a>';
    $a->examtest_testingurl         = $CFG->wwwroot . '/mod/exam/test/testing/view.php?id=' . $cm->id;
    $a->examtest_testinglink        = '<a href="' . $a->examtest_testingurl . '">' . format_string($examtest_testing->name) . '</a>';
    $a->examtest_testingid          = $examtest_testing->id;
    $a->examtest_testingcmid        = $cm->id;
    // Attempt info.
    $a->submissiontime  = userdate($attempt->timefinish);
    $a->timetaken       = format_time($attempt->timefinish - $attempt->timestart);
    $a->examtest_testingreviewurl   = $CFG->wwwroot . '/mod/exam/test/testing/review.php?attempt=' . $attempt->id;
    $a->examtest_testingreviewlink  = '<a href="' . $a->examtest_testingreviewurl . '">' .
            format_string($examtest_testing->name) . ' review</a>';
    $a->attemptid       = $attempt->id;
    // Student who sat the examtest_testing info.
    $a->studentidnumber = $submitter->idnumber;
    $a->studentname     = fullname($submitter);
    $a->studentusername = $submitter->username;

    $allok = true;

    // Send notifications if required.
    if (!empty($userstonotify)) {
        foreach ($userstonotify as $recipient) {
            $allok = $allok && examtest_testing_send_notification($recipient, $submitter, $a);
        }
    }

    // Send confirmation if required. We send the student confirmation last, so
    // that if message sending is being intermittently buggy, which means we send
    // some but not all messages, and then try again later, then teachers may get
    // duplicate messages, but the student will always get exactly one.
    if ($sendconfirm) {
        $allok = $allok && examtest_testing_send_confirmation($submitter, $a, $studentisonline);
    }

    return $allok;
}

/**
 * Send the notification message when a examtest_testing attempt becomes overdue.
 *
 * @param examtest_testing_attempt $attemptobj all the data about the examtest_testing attempt.
 */
function examtest_testing_send_overdue_message($attemptobj) {
    global $CFG, $DB;

    $submitter = $DB->get_record('user', ['id' => $attemptobj->get_userid()], '*', MUST_EXIST);

    if (!$attemptobj->has_capability('examtest/testing:emailwarnoverdue', $submitter->id, false)) {
        return; // Message not required.
    }

    if (!$attemptobj->has_response_to_at_least_one_graded_question()) {
        return; // Message not required.
    }

    // Prepare lots of useful information that admins might want to include in
    // the email message.
    $examtest_testingname = format_string($attemptobj->get_examtest_testing_name());

    $deadlines = [];
    if ($attemptobj->get_examtest_testing()->timelimit) {
        $deadlines[] = $attemptobj->get_attempt()->timestart + $attemptobj->get_examtest_testing()->timelimit;
    }
    if ($attemptobj->get_examtest_testing()->timeclose) {
        $deadlines[] = $attemptobj->get_examtest_testing()->timeclose;
    }
    $duedate = min($deadlines);
    $graceend = $duedate + $attemptobj->get_examtest_testing()->graceperiod;

    $a = new stdClass();
    // Course info.
    $a->courseid           = $attemptobj->get_course()->id;
    $a->coursename         = format_string($attemptobj->get_course()->fullname);
    $a->courseshortname    = format_string($attemptobj->get_course()->shortname);
    // examtest_testing info.
    $a->examtest_testingname           = $examtest_testingname;
    $a->examtest_testingurl            = $attemptobj->view_url()->out(false);
    $a->examtest_testinglink           = '<a href="' . $a->examtest_testingurl . '">' . $examtest_testingname . '</a>';
    // Attempt info.
    $a->attemptduedate     = userdate($duedate);
    $a->attemptgraceend    = userdate($graceend);
    $a->attemptsummaryurl  = $attemptobj->summary_url()->out(false);
    $a->attemptsummarylink = '<a href="' . $a->attemptsummaryurl . '">' . $examtest_testingname . ' review</a>';
    // Student's info.
    $a->studentidnumber    = $submitter->idnumber;
    $a->studentname        = fullname($submitter);
    $a->studentusername    = $submitter->username;

    // Prepare the message.
    $eventdata = new \core\message\message();
    $eventdata->courseid          = $a->courseid;
    $eventdata->component         = 'examtest_testing';
    $eventdata->name              = 'attempt_overdue';
    $eventdata->notification      = 1;

    $eventdata->userfrom          = core_user::get_noreply_user();
    $eventdata->userto            = $submitter;
    $eventdata->subject           = get_string('emailoverduesubject', 'examtest_testing', $a);
    $eventdata->fullmessage       = get_string('emailoverduebody', 'examtest_testing', $a);
    $eventdata->fullmessageformat = FORMAT_PLAIN;
    $eventdata->fullmessagehtml   = '';

    $eventdata->smallmessage      = get_string('emailoverduesmall', 'examtest_testing', $a);
    $eventdata->contexturl        = $a->examtest_testingurl;
    $eventdata->contexturlname    = $a->examtest_testingname;
    $eventdata->customdata        = [
        'cmid' => $attemptobj->get_cmid(),
        'instance' => $attemptobj->get_examtest_testingid(),
        'attemptid' => $attemptobj->get_attemptid(),
    ];

    // Send the message.
    return message_send($eventdata);
}

/**
 * Handle the examtest_testing_attempt_submitted event.
 *
 * This sends the confirmation and notification messages, if required.
 *
 * @param attempt_submitted $event the event object.
 */
function examtest_testing_attempt_submitted_handler($event) {
    $course = get_course($event->courseid);
    $attempt = $event->get_record_snapshot('examtest_testing_attempts', $event->objectid);
    $examtest_testing = $event->get_record_snapshot('examtest_testing', $attempt->examtest_testing);
    $cm = get_coursemodule_from_id('examtest_testing', $event->get_context()->instanceid, $event->courseid);
    $eventdata = $event->get_data();

    if (!($course && $examtest_testing && $cm && $attempt)) {
        // Something has been deleted since the event was raised. Therefore, the
        // event is no longer relevant.
        return true;
    }

    // Update completion state.
    $completion = new completion_info($course);
    if ($completion->is_enabled($cm) &&
        ($examtest_testing->completionattemptsexhausted || $examtest_testing->completionminattempts)) {
        $completion->update_state($cm, COMPLETION_COMPLETE, $event->userid);
    }
    return examtest_testing_send_notification_messages($course, $examtest_testing, $attempt,
            context_module::instance($cm->id), $cm, $eventdata['other']['studentisonline']);
}

/**
 * Send the notification message when a examtest_testing attempt has been manual graded.
 *
 * @param examtest_testing_attempt $attemptobj Some data about the examtest_testing attempt.
 * @param stdClass $userto
 * @return int|false As for message_send.
 */
function examtest_testing_send_notify_manual_graded_message(examtest_testing_attempt $attemptobj, object $userto): ?int {
    global $CFG;

    $examtest_testingname = format_string($attemptobj->get_examtest_testing_name());

    $a = new stdClass();
    // Course info.
    $a->courseid           = $attemptobj->get_courseid();
    $a->coursename         = format_string($attemptobj->get_course()->fullname);
    // examtest_testing info.
    $a->examtest_testingname           = $examtest_testingname;
    $a->examtest_testingurl            = $CFG->wwwroot . '/mod/exam/test/testing/view.php?id=' . $attemptobj->get_cmid();

    // Attempt info.
    $a->attempttimefinish  = userdate($attemptobj->get_attempt()->timefinish);
    // Student's info.
    $a->studentidnumber    = $userto->idnumber;
    $a->studentname        = fullname($userto);

    $eventdata = new \core\message\message();
    $eventdata->component = 'examtest_testing';
    $eventdata->name = 'attempt_grading_complete';
    $eventdata->userfrom = core_user::get_noreply_user();
    $eventdata->userto = $userto;

    $eventdata->subject = get_string('emailmanualgradedsubject', 'examtest_testing', $a);
    $eventdata->fullmessage = get_string('emailmanualgradedbody', 'examtest_testing', $a);
    $eventdata->fullmessageformat = FORMAT_PLAIN;
    $eventdata->fullmessagehtml = '';

    $eventdata->notification = 1;
    $eventdata->contexturl = $a->examtest_testingurl;
    $eventdata->contexturlname = $a->examtest_testingname;

    // Send the message.
    return message_send($eventdata);
}


/**
 * Logic to happen when a/some group(s) has/have been deleted in a course.
 *
 * @param int $courseid The course ID.
 * @return void
 */
function examtest_testing_process_group_deleted_in_course($courseid) {
    $affectedexamtest_testingzes = override_manager::delete_orphaned_group_overrides_in_course($courseid);

    if (!empty($affectedexamtest_testingzes)) {
        examtest_testing_update_open_attempts(['examtest_testingid' => $affectedexamtest_testingzes]);
    }
}

/**
 * Get the information about the standard examtest_testing JavaScript module.
 * @return array a standard jsmodule structure.
 */
function examtest_testing_get_js_module() {
    global $PAGE;

    return [
        'name' => 'examtest_testing',
        'fullpath' => '/mod/exam/test/testing/module.js',
        'requires' => ['base', 'dom', 'event-delegate', 'event-key',
                'core_question_engine'],
        'strings' => [
            ['cancel', 'moodle'],
            ['flagged', 'question'],
            ['functiondisabledbysecuremode', 'examtest_testing'],
            ['startattempt', 'examtest_testing'],
            ['timesup', 'examtest_testing'],
            ['show', 'moodle'],
            ['hide', 'moodle'],
        ],
    ];
}


/**
 * Creates a textual representation of a question for display.
 *
 * @param stdClass $question A question object from the database questions table
 * @param bool $showicon If true, show the question's icon with the question. False by default.
 * @param bool $showquestiontext If true (default), show question text after question name.
 *       If false, show only question name.
 * @param bool $showidnumber If true, show the question's idnumber, if any. False by default.
 * @param core_tag_tag[]|bool $showtags if array passed, show those tags. Else, if true, get and show tags,
 *       else, don't show tags (which is the default).
 * @return string HTML fragment.
 */
function examtest_testing_question_tostring($question, $showicon = false, $showquestiontext = true,
        $showidnumber = false, $showtags = false) {
    global $OUTPUT;
    $result = '';

    // Question name.
    $name = shorten_text(format_string($question->name), 200);
    if ($showicon) {
        $name .= print_question_icon($question) . ' ' . $name;
    }
    $result .= html_writer::span($name, 'questionname');

    // Question idnumber.
    if ($showidnumber && $question->idnumber !== null && $question->idnumber !== '') {
        $result .= ' ' . html_writer::span(
                html_writer::span(get_string('idnumber', 'question'), 'accesshide') .
                ' ' . s($question->idnumber), 'badge bg-primary text-white');
    }

    // Question tags.
    if (is_array($showtags)) {
        $tags = $showtags;
    } else if ($showtags) {
        $tags = core_tag_tag::get_item_tags('core_question', 'question', $question->id);
    } else {
        $tags = [];
    }
    if ($tags) {
        $result .= $OUTPUT->tag_list($tags, null, 'd-inline', 0, null, true);
    }

    // Question text.
    if ($showquestiontext) {
        $questiontext = question_utils::to_plain_text($question->questiontext,
                $question->questiontextformat, ['noclean' => true, 'para' => false, 'filter' => false]);
        $questiontext = shorten_text($questiontext, 50);
        if ($questiontext) {
            $result .= ' ' . html_writer::span(s($questiontext), 'questiontext');
        }
    }

    return $result;
}

/**
 * Verify that the question exists, and the user has permission to use it.
 * Does not return. Throws an exception if the question cannot be used.
 * @param int $questionid The id of the question.
 */
function examtest_testing_require_question_use($questionid) {
    global $DB;
    $question = $DB->get_record('question', ['id' => $questionid], '*', MUST_EXIST);
    question_require_capability_on($question, 'use');
}

/**
 * Add a question to a examtest_testing
 *
 * Adds a question to a examtest_testing by updating $examtest_testing as well as the
 * examtest_testing and examtest_testing_slots tables. It also adds a page break if required.
 * @param int $questionid The id of the question to be added
 * @param stdClass $examtest_testing The extended examtest_testing object as used by edit.php
 *      This is updated by this function
 * @param int $page Which page in examtest_testing to add the question on. If 0 (default),
 *      add at the end
 * @param float $maxmark The maximum mark to set for this question. (Optional,
 *      defaults to question.defaultmark.
 * @return bool false if the question was already in the examtest_testing
 */
function examtest_testing_add_examtest_testing_question($questionid, $examtest_testing, $page = 0, $maxmark = null) {
    global $DB;

    if (!isset($examtest_testing->cmid)) {
        $cm = get_coursemodule_from_instance('examtest_testing', $examtest_testing->id, $examtest_testing->course);
        $examtest_testing->cmid = $cm->id;
    }

    // Make sue the question is not of the "random" type.
    $questiontype = $DB->get_field('question', 'qtype', ['id' => $questionid]);
    if ($questiontype == 'random') {
        throw new coding_exception(
                'Adding "random" questions via examtest_testing_add_examtest_testing_question() is deprecated. Please use examtest_testing_add_random_questions().'
        );
    }

    $trans = $DB->start_delegated_transaction();

    $sql = "SELECT qbe.id
              FROM {examtest_testing_slots} slot
              JOIN {question_references} qr ON qr.itemid = slot.id
              JOIN {question_bank_entries} qbe ON qbe.id = qr.questionbankentryid
             WHERE slot.examtest_testingid = ?
               AND qr.component = ?
               AND qr.questionarea = ?
               AND qr.usingcontextid = ?";

    $questionslots = $DB->get_records_sql($sql, [$examtest_testing->id, 'examtest_testing', 'slot',
            context_module::instance($examtest_testing->cmid)->id]);

    $currententry = get_question_bank_entry($questionid);

    if (array_key_exists($currententry->id, $questionslots)) {
        $trans->allow_commit();
        return false;
    }

    $sql = "SELECT slot.slot, slot.page, slot.id
              FROM {examtest_testing_slots} slot
             WHERE slot.examtest_testingid = ?
          ORDER BY slot.slot";

    $slots = $DB->get_records_sql($sql, [$examtest_testing->id]);

    $maxpage = 1;
    $numonlastpage = 0;
    foreach ($slots as $slot) {
        if ($slot->page > $maxpage) {
            $maxpage = $slot->page;
            $numonlastpage = 1;
        } else {
            $numonlastpage += 1;
        }
    }

    // Add the new instance.
    $slot = new stdClass();
    $slot->examtest_testingid = $examtest_testing->id;

    if ($maxmark !== null) {
        $slot->maxmark = $maxmark;
    } else {
        $slot->maxmark = $DB->get_field('question', 'defaultmark', ['id' => $questionid]);
    }

    if (is_int($page) && $page >= 1) {
        // Adding on a given page.
        $lastslotbefore = 0;
        foreach (array_reverse($slots) as $otherslot) {
            if ($otherslot->page > $page) {
                $DB->set_field('examtest_testing_slots', 'slot', $otherslot->slot + 1, ['id' => $otherslot->id]);
            } else {
                $lastslotbefore = $otherslot->slot;
                break;
            }
        }
        $slot->slot = $lastslotbefore + 1;
        $slot->page = min($page, $maxpage + 1);

        examtest_testing_update_section_firstslots($examtest_testing->id, 1, max($lastslotbefore, 1));

    } else {
        $lastslot = end($slots);
        if ($lastslot) {
            $slot->slot = $lastslot->slot + 1;
        } else {
            $slot->slot = 1;
        }
        if ($examtest_testing->questionsperpage && $numonlastpage >= $examtest_testing->questionsperpage) {
            $slot->page = $maxpage + 1;
        } else {
            $slot->page = $maxpage;
        }
    }

    $slotid = $DB->insert_record('examtest_testing_slots', $slot);

    // Update or insert record in question_reference table.
    $sql = "SELECT DISTINCT qr.id, qr.itemid
              FROM {question} q
              JOIN {question_versions} qv ON q.id = qv.questionid
              JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
              JOIN {question_references} qr ON qbe.id = qr.questionbankentryid AND qr.version = qv.version
              JOIN {examtest_testing_slots} qs ON qs.id = qr.itemid
             WHERE q.id = ?
               AND qs.id = ?
               AND qr.component = ?
               AND qr.questionarea = ?";
    $qreferenceitem = $DB->get_record_sql($sql, [$questionid, $slotid, 'examtest_testing', 'slot']);

    if (!$qreferenceitem) {
        // Create a new reference record for questions created already.
        $questionreferences = new stdClass();
        $questionreferences->usingcontextid = context_module::instance($examtest_testing->cmid)->id;
        $questionreferences->component = 'examtest_testing';
        $questionreferences->questionarea = 'slot';
        $questionreferences->itemid = $slotid;
        $questionreferences->questionbankentryid = get_question_bank_entry($questionid)->id;
        $questionreferences->version = null; // Always latest.
        $DB->insert_record('question_references', $questionreferences);

    } else if ($qreferenceitem->itemid === 0 || $qreferenceitem->itemid === null) {
        $questionreferences = new stdClass();
        $questionreferences->id = $qreferenceitem->id;
        $questionreferences->itemid = $slotid;
        $DB->update_record('question_references', $questionreferences);
    } else {
        // If the reference record exits for another examtest_testing.
        $questionreferences = new stdClass();
        $questionreferences->usingcontextid = context_module::instance($examtest_testing->cmid)->id;
        $questionreferences->component = 'examtest_testing';
        $questionreferences->questionarea = 'slot';
        $questionreferences->itemid = $slotid;
        $questionreferences->questionbankentryid = get_question_bank_entry($questionid)->id;
        $questionreferences->version = null; // Always latest.
        $DB->insert_record('question_references', $questionreferences);
    }

    $trans->allow_commit();

    // Log slot created event.
    $cm = get_coursemodule_from_instance('examtest_testing', $examtest_testing->id);
    $event = \examtest_testing\event\slot_created::create([
        'context' => context_module::instance($cm->id),
        'objectid' => $slotid,
        'other' => [
            'examtest_testingid' => $examtest_testing->id,
            'slotnumber' => $slot->slot,
            'page' => $slot->page
        ]
    ]);
    $event->trigger();
}

/**
 * Move all the section headings in a certain slot range by a certain offset.
 *
 * @param int $examtest_testingid the id of a examtest_testing
 * @param int $direction amount to adjust section heading positions. Normally +1 or -1.
 * @param int $afterslot adjust headings that start after this slot.
 * @param int|null $beforeslot optionally, only adjust headings before this slot.
 */
function examtest_testing_update_section_firstslots($examtest_testingid, $direction, $afterslot, $beforeslot = null) {
    global $DB;
    $where = 'examtest_testingid = ? AND firstslot > ?';
    $params = [$direction, $examtest_testingid, $afterslot];
    if ($beforeslot) {
        $where .= ' AND firstslot < ?';
        $params[] = $beforeslot;
    }
    $firstslotschanges = $DB->get_records_select_menu('examtest_testing_sections',
            $where, $params, '', 'firstslot, firstslot + ?');
    update_field_with_unique_index('examtest_testing_sections', 'firstslot', $firstslotschanges, ['examtest_testingid' => $examtest_testingid]);
}

/**
 * Add a random question to the examtest_testing at a given point.
 * @param stdClass $examtest_testing the examtest_testing settings.
 * @param int $addonpage the page on which to add the question.
 * @param int $categoryid the question category to add the question from.
 * @param int $number the number of random questions to add.
 * @deprecated Since Moodle 4.3 MDL-72321
 * @todo Final deprecation in Moodle 4.7 MDL-78091
 */
function examtest_testing_add_random_questions(stdClass $examtest_testing, int $addonpage, int $categoryid, int $number): void {
    debugging(
        'examtest_testing_add_random_questions is deprecated. Please use examtest_testing\structure::add_random_questions() instead.',
        DEBUG_DEVELOPER
    );

    $settings = examtest_testing_settings::create($examtest_testing->id);
    $structure = structure::create_for_examtest_testing($settings);
    $structure->add_random_questions($addonpage, $number, [
        'filter' => [
            'category' => [
                'jointype' => condition::JOINTYPE_DEFAULT,
                'values' => [$categoryid],
                'filteroptions' => ['includesubcategories' => false],
            ],
        ],
    ]);
}

/**
 * Mark the activity completed (if required) and trigger the course_module_viewed event.
 *
 * @param  stdClass $examtest_testing       examtest_testing object
 * @param  stdClass $course     course object
 * @param  stdClass $cm         course module object
 * @param  stdClass $context    context object
 * @since Moodle 3.1
 */
function examtest_testing_view($examtest_testing, $course, $cm, $context) {

    $params = [
        'objectid' => $examtest_testing->id,
        'context' => $context
    ];

    $event = \examtest_testing\event\course_module_viewed::create($params);
    $event->add_record_snapshot('examtest_testing', $examtest_testing);
    $event->trigger();

    // Completion.
    $completion = new completion_info($course);
    $completion->set_module_viewed($cm);
}

/**
 * Validate permissions for creating a new attempt and start a new preview attempt if required.
 *
 * @param  examtest_testing_settings $examtest_testingobj examtest_testing object
 * @param  access_manager $accessmanager examtest_testing access manager
 * @param  bool $forcenew whether was required to start a new preview attempt
 * @param  int $page page to jump to in the attempt
 * @param  bool $redirect whether to redirect or throw exceptions (for web or ws usage)
 * @return array an array containing the attempt information, access error messages and the page to jump to in the attempt
 * @since Moodle 3.1
 */
function examtest_testing_validate_new_attempt(examtest_testing_settings $examtest_testingobj, access_manager $accessmanager, $forcenew, $page, $redirect) {
    global $DB, $USER;
    $timenow = time();

    if ($examtest_testingobj->is_preview_user() && $forcenew) {
        $accessmanager->current_attempt_finished();
    }

    // Check capabilities.
    if (!$examtest_testingobj->is_preview_user()) {
        $examtest_testingobj->require_capability('examtest/testing:attempt');
    }

    // Check to see if a new preview was requested.
    if ($examtest_testingobj->is_preview_user() && $forcenew) {
        // To force the creation of a new preview, we mark the current attempt (if any)
        // as abandoned. It will then automatically be deleted below.
        $DB->set_field('examtest_testing_attempts', 'state', examtest_testing_attempt::ABANDONED,
                ['examtest_testing' => $examtest_testingobj->get_examtest_testingid(), 'userid' => $USER->id]);
    }

    // Look for an existing attempt.
    $attempts = examtest_testing_get_user_attempts($examtest_testingobj->get_examtest_testingid(), $USER->id, 'all', true);
    $lastattempt = end($attempts);

    $attemptnumber = null;
    // If an in-progress attempt exists, check password then redirect to it.
    if ($lastattempt && ($lastattempt->state == examtest_testing_attempt::IN_PROGRESS ||
            $lastattempt->state == examtest_testing_attempt::OVERDUE)) {
        $currentattemptid = $lastattempt->id;
        $messages = $accessmanager->prevent_access();

        // If the attempt is now overdue, deal with that.
        $examtest_testingobj->create_attempt_object($lastattempt)->handle_if_time_expired($timenow, true);

        // And, if the attempt is now no longer in progress, redirect to the appropriate place.
        if ($lastattempt->state == examtest_testing_attempt::ABANDONED || $lastattempt->state == examtest_testing_attempt::FINISHED) {
            if ($redirect) {
                redirect($examtest_testingobj->review_url($lastattempt->id));
            } else {
                throw new moodle_exception('attemptalreadyclosed', 'examtest_testing', $examtest_testingobj->view_url());
            }
        }

        // If the page number was not explicitly in the URL, go to the current page.
        if ($page == -1) {
            $page = $lastattempt->currentpage;
        }

    } else {
        while ($lastattempt && $lastattempt->preview) {
            $lastattempt = array_pop($attempts);
        }

        // Get number for the next or unfinished attempt.
        if ($lastattempt) {
            $attemptnumber = $lastattempt->attempt + 1;
        } else {
            $lastattempt = false;
            $attemptnumber = 1;
        }
        $currentattemptid = null;

        $messages = $accessmanager->prevent_access() +
            $accessmanager->prevent_new_attempt(count($attempts), $lastattempt);

        if ($page == -1) {
            $page = 0;
        }
    }
    return [$currentattemptid, $attemptnumber, $lastattempt, $messages, $page];
}

/**
 * Prepare and start a new attempt deleting the previous preview attempts.
 *
 * @param examtest_testing_settings $examtest_testingobj examtest_testing object
 * @param int $attemptnumber the attempt number
 * @param stdClass $lastattempt last attempt object
 * @param bool $offlineattempt whether is an offline attempt or not
 * @param array $forcedrandomquestions slot number => question id. Used for random questions,
 *      to force the choice of a particular actual question. Intended for testing purposes only.
 * @param array $forcedvariants slot number => variant. Used for questions with variants,
 *      to force the choice of a particular variant. Intended for testing purposes only.
 * @param int $userid Specific user id to create an attempt for that user, null for current logged in user
 * @return stdClass the new attempt
 * @since  Moodle 3.1
 */
function examtest_testing_prepare_and_start_new_attempt(examtest_testing_settings $examtest_testingobj, $attemptnumber, $lastattempt,
        $offlineattempt = false, $forcedrandomquestions = [], $forcedvariants = [], $userid = null) {
    global $DB, $USER;

    if ($userid === null) {
        $userid = $USER->id;
        $ispreviewuser = $examtest_testingobj->is_preview_user();
    } else {
        $ispreviewuser = has_capability('examtest/testing:preview', $examtest_testingobj->get_context(), $userid);
    }
    // Delete any previous preview attempts belonging to this user.
    examtest_testing_delete_previews($examtest_testingobj->get_examtest_testing(), $userid);

    $quba = question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
    $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);

    // Create the new attempt and initialize the question sessions
    $timenow = time(); // Update time now, in case the server is running really slowly.
    $attempt = examtest_testing_create_attempt($examtest_testingobj, $attemptnumber, $lastattempt, $timenow, $ispreviewuser, $userid);

    if (!($examtest_testingobj->get_examtest_testing()->attemptonlast && $lastattempt)) {
        $attempt = examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, $attemptnumber, $timenow,
                $forcedrandomquestions, $forcedvariants);
    } else {
        $attempt = examtest_testing_start_attempt_built_on_last($quba, $attempt, $lastattempt);
    }

    $transaction = $DB->start_delegated_transaction();

    // Init the timemodifiedoffline for offline attempts.
    if ($offlineattempt) {
        $attempt->timemodifiedoffline = $attempt->timemodified;
    }
    $attempt = examtest_testing_attempt_save_started($examtest_testingobj, $quba, $attempt);

    $transaction->allow_commit();

    return $attempt;
}

/**
 * Check if the given calendar_event is either a user or group override
 * event for examtest_testing.
 *
 * @param calendar_event $event The calendar event to check
 * @return bool
 */
function examtest_testing_is_overriden_calendar_event(\calendar_event $event) {
    global $DB;

    if (!isset($event->modulename)) {
        return false;
    }

    if ($event->modulename != 'examtest_testing') {
        return false;
    }

    if (!isset($event->instance)) {
        return false;
    }

    if (!isset($event->userid) && !isset($event->groupid)) {
        return false;
    }

    $overrideparams = [
        'examtest_testing' => $event->instance
    ];

    if (isset($event->groupid)) {
        $overrideparams['groupid'] = $event->groupid;
    } else if (isset($event->userid)) {
        $overrideparams['userid'] = $event->userid;
    }

    return $DB->record_exists('examtest_testing_overrides', $overrideparams);
}

/**
 * Get examtest_testing attempt and handling error.
 *
 * @param int $attemptid the id of the current attempt.
 * @param int|null $cmid the course_module id for this examtest_testing.
 * @return examtest_testing_attempt all the data about the examtest_testing attempt.
 */
function examtest_testing_create_attempt_handling_errors($attemptid, $cmid = null) {
    try {
        $attempobj = examtest_testing_attempt::create($attemptid);
    } catch (moodle_exception $e) {
        if (!empty($cmid)) {
            list($course, $cm) = get_course_and_cm_from_cmid($cmid, 'examtest_testing');
            $continuelink = new moodle_url('/mod/exam/test/testing/view.php', ['id' => $cmid]);
            $context = context_module::instance($cm->id);
            if (has_capability('examtest/testing:preview', $context)) {
                throw new moodle_exception('attempterrorcontentchange', 'examtest_testing', $continuelink);
            } else {
                throw new moodle_exception('attempterrorcontentchangeforuser', 'examtest_testing', $continuelink);
            }
        } else {
            throw new moodle_exception('attempterrorinvalid', 'examtest_testing');
        }
    }
    if (!empty($cmid) && $attempobj->get_cmid() != $cmid) {
        throw new moodle_exception('invalidcoursemodule');
    } else {
        return $attempobj;
    }
}
