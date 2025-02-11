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

use coding_exception;
use context_module;
use core\output\inplace_editable;
use examtest_testing\event\examtest_testing_grade_item_created;
use examtest_testing\event\examtest_testing_grade_item_deleted;
use examtest_testing\event\examtest_testing_grade_item_updated;
use examtest_testing\event\slot_grade_item_updated;
use examtest_testing\event\slot_mark_updated;
use examtest_testing\question\bank\qbank_helper;
use examtest_testing\question\qubaids_for_examtest_testing;
use stdClass;

/**
 * examtest_testing structure class.
 *
 * The structure of the examtest_testing. That is, which questions it is built up
 * from. This is used on the Edit examtest_testing page (edit.php) and also when
 * starting an attempt at the examtest_testing (startattempt.php). Once an attempt
 * has been started, then the attempt holds the specific set of questions
 * that that student should answer, and we no longer use this class.
 *
 * @package   examtest_testing
 * @copyright 2014 The Open University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class structure {
    /** @var examtest_testing_settings the examtest_testing this is the structure of. */
    protected $examtest_testingobj = null;

    /**
     * @var stdClass[] the questions in this examtest_testing. Contains the row from the questions
     * table, with the data from the examtest_testing_slots table added, and also question_categories.contextid.
     */
    protected $questions = [];

    /** @var stdClass[] examtest_testing_slots.slot => the examtest_testing_slots rows for this examtest_testing, augmented by sectionid. */
    protected $slotsinorder = [];

    /**
     * @var stdClass[] this examtest_testing's data from the examtest_testing_sections table. Each item has a ->lastslot field too.
     */
    protected $sections = [];

    /** @var stdClass[] examtest_testing_grade_items for this examtest_testing indexed by id. */
    protected array $gradeitems = [];

    /** @var bool caches the results of can_be_edited. */
    protected $canbeedited = null;

    /** @var bool caches the results of can_add_random_question. */
    protected $canaddrandom = null;

    /**
     * Create an instance of this class representing an empty examtest_testing.
     *
     * @return structure
     */
    public static function create() {
        return new self();
    }

    /**
     * Create an instance of this class representing the structure of a given examtest_testing.
     *
     * @param examtest_testing_settings $examtest_testingobj the examtest_testing.
     * @return structure
     */
    public static function create_for_examtest_testing($examtest_testingobj) {
        $structure = self::create();
        $structure->examtest_testingobj = $examtest_testingobj;
        $structure->populate_structure();
        return $structure;
    }

    /**
     * Whether there are any questions in the examtest_testing.
     *
     * @return bool true if there is at least one question in the examtest_testing.
     */
    public function has_questions() {
        return !empty($this->questions);
    }

    /**
     * Get the number of questions in the examtest_testing.
     *
     * @return int the number of questions in the examtest_testing.
     */
    public function get_question_count() {
        return count($this->questions);
    }

    /**
     * Get the information about the question with this id.
     *
     * @param int $questionid The question id.
     * @return stdClass the data from the questions table, augmented with
     * question_category.contextid, and the examtest_testing_slots data for the question in this examtest_testing.
     */
    public function get_question_by_id($questionid) {
        return $this->questions[$questionid];
    }

    /**
     * Get the information about the question in a given slot.
     *
     * @param int $slotnumber the index of the slot in question.
     * @return stdClass the data from the questions table, augmented with
     * question_category.contextid, and the examtest_testing_slots data for the question in this examtest_testing.
     */
    public function get_question_in_slot($slotnumber) {
        return $this->questions[$this->slotsinorder[$slotnumber]->questionid];
    }

    /**
     * Get the name of the question in a given slot.
     *
     * @param int $slotnumber the index of the slot in question.
     * @return stdClass the data from the questions table, augmented with
     */
    public function get_question_name_in_slot($slotnumber) {
        return $this->questions[$this->slotsinorder[$slotnumber]->name];
    }

    /**
     * Get the displayed question number (or 'i') for a given slot.
     *
     * @param int $slotnumber the index of the slot in question.
     * @return string the question number ot display for this slot.
     */
    public function get_displayed_number_for_slot($slotnumber) {
        $slot = $this->slotsinorder[$slotnumber];
        return $slot->displaynumber ?? $slot->defaultnumber;
    }

    /**
     * Check the question has a number that could be customised.
     *
     * @param int $slotnumber
     * @return bool
     */
    public function can_display_number_be_customised(int $slotnumber): bool {
        return $this->is_real_question($slotnumber) && !examtest_testing_has_attempts($this->examtest_testingobj->get_examtest_testingid());
    }

    /**
     * Check whether the question number is customised.
     *
     * @param int $slotid
     * @return bool
     * @todo MDL-76612 Final deprecation in Moodle 4.6
     * @deprecated since 4.2. $slot->displayednumber is no longer used. If you need this,
     *      use isset(...->displaynumber), but this method was not used.
     */
    public function is_display_number_customised(int $slotid): bool {
        $slotobj = $this->get_slot_by_id($slotid);
        return isset($slotobj->displaynumber);
    }

    /**
     * Make slot display number in place editable api call.

     * @param int $slotid
     * @param \context $context
     * @return \core\output\inplace_editable
     */
    public function make_slot_display_number_in_place_editable(int $slotid, \context $context): \core\output\inplace_editable {
        $slot = $this->get_slot_by_id($slotid);
        $editable = has_capability('examtest/testing:manage', $context);

        // Get the current value.
        $value = $slot->displaynumber ?? $slot->defaultnumber;
        $displayvalue = s($value);

        return new inplace_editable('examtest_testing', 'slotdisplaynumber', $slotid,
                $editable, $displayvalue, $value,
                get_string('edit_slotdisplaynumber_hint', 'examtest_testing'),
                get_string('edit_slotdisplaynumber_label', 'examtest_testing', $displayvalue));
    }

    /**
     * Get the page a given slot is on.
     *
     * @param int $slotnumber the index of the slot in question.
     * @return int the page number of the page that slot is on.
     */
    public function get_page_number_for_slot($slotnumber) {
        return $this->slotsinorder[$slotnumber]->page;
    }

    /**
     * Get the slot id of a given slot slot.
     *
     * @param int $slotnumber the index of the slot in question.
     * @return int the page number of the page that slot is on.
     */
    public function get_slot_id_for_slot($slotnumber) {
        return $this->slotsinorder[$slotnumber]->id;
    }

    /**
     * Get the question type in a given slot.
     *
     * @param int $slotnumber the index of the slot in question.
     * @return string the question type (e.g. multichoice).
     */
    public function get_question_type_for_slot($slotnumber) {
        return $this->questions[$this->slotsinorder[$slotnumber]->questionid]->qtype;
    }

    /**
     * Whether it would be possible, given the question types, etc. for the
     * question in the given slot to require that the previous question had been
     * answered before this one is displayed.
     *
     * @param int $slotnumber the index of the slot in question.
     * @return bool can this question require the previous one.
     */
    public function can_question_depend_on_previous_slot($slotnumber) {
        return $slotnumber > 1 && $this->can_finish_during_the_attempt($slotnumber - 1);
    }

    /**
     * Whether it is possible for another question to depend on this one finishing.
     * Note that the answer is not exact, because of random questions, and sometimes
     * questions cannot be depended upon because of examtest_testing options.
     *
     * @param int $slotnumber the index of the slot in question.
     * @return bool can this question finish naturally during the attempt?
     */
    public function can_finish_during_the_attempt($slotnumber) {
        if ($this->examtest_testingobj->get_navigation_method() == EXAMTEST_TESTING_NAVMETHOD_SEQ) {
            return false;
        }

        if ($this->slotsinorder[$slotnumber]->section->shufflequestions) {
            return false;
        }

        if (in_array($this->get_question_type_for_slot($slotnumber), ['random', 'missingtype'])) {
            return \question_engine::can_questions_finish_during_the_attempt(
                    $this->examtest_testingobj->get_examtest_testing()->preferredbehaviour);
        }

        if (isset($this->slotsinorder[$slotnumber]->canfinish)) {
            return $this->slotsinorder[$slotnumber]->canfinish;
        }

        try {
            $quba = \question_engine::make_questions_usage_by_activity('examtest_testing', $this->examtest_testingobj->get_context());
            $tempslot = $quba->add_question(\question_bank::load_question(
                    $this->slotsinorder[$slotnumber]->questionid));
            $quba->set_preferred_behaviour($this->examtest_testingobj->get_examtest_testing()->preferredbehaviour);
            $quba->start_all_questions();

            $this->slotsinorder[$slotnumber]->canfinish = $quba->can_question_finish_during_attempt($tempslot);
            return $this->slotsinorder[$slotnumber]->canfinish;
        } catch (\Exception $e) {
            // If the question fails to start, this should not block editing.
            return false;
        }
    }

    /**
     * Whether it would be possible, given the question types, etc. for the
     * question in the given slot to require that the previous question had been
     * answered before this one is displayed.
     *
     * @param int $slotnumber the index of the slot in question.
     * @return bool can this question require the previous one.
     */
    public function is_question_dependent_on_previous_slot($slotnumber) {
        return $this->slotsinorder[$slotnumber]->requireprevious;
    }

    /**
     * Is a particular question in this attempt a real question, or something like a description.
     *
     * @param int $slotnumber the index of the slot in question.
     * @return bool whether that question is a real question.
     */
    public function is_real_question($slotnumber) {
        return $this->get_question_in_slot($slotnumber)->length != 0;
    }

    /**
     * Does the current user have '...use' capability over the question(s) in a given slot?
     *
     *
     * @param int $slotnumber the index of the slot in question.
     * @return bool true if they have the required capability.
     */
    public function has_use_capability(int $slotnumber): bool {
        $slot = $this->slotsinorder[$slotnumber];
        if (is_numeric($slot->questionid)) {
            // Non-random question.
            return question_has_capability_on($this->get_question_by_id($slot->questionid), 'use');
        } else {
            // Random question.
            $context = \context::instance_by_id($slot->contextid);
            return has_capability('moodle/question:useall', $context);
        }
    }

    /**
     * Get the course id that the examtest_testing belongs to.
     *
     * @return int the course.id for the examtest_testing.
     */
    public function get_courseid() {
        return $this->examtest_testingobj->get_courseid();
    }

    /**
     * Get the course module id of the examtest_testing.
     *
     * @return int the course_modules.id for the examtest_testing.
     */
    public function get_cmid() {
        return $this->examtest_testingobj->get_cmid();
    }

    /**
     * Get the examtest_testing context.
     *
     * @return context_module the context of the examtest_testing that this is the structure of.
     */
    public function get_context(): context_module {
        return $this->examtest_testingobj->get_context();
    }

    /**
     * Get id of the examtest_testing.
     *
     * @return int the examtest_testing.id for the examtest_testing.
     */
    public function get_examtest_testingid() {
        return $this->examtest_testingobj->get_examtest_testingid();
    }

    /**
     * Get the examtest_testing object.
     *
     * @return stdClass the examtest_testing settings row from the database.
     */
    public function get_examtest_testing() {
        return $this->examtest_testingobj->get_examtest_testing();
    }

    /**
     * examtest_testingzes can only be repaginated if they have not been attempted, the
     * questions are not shuffled, and there are two or more questions.
     *
     * @return bool whether this examtest_testing can be repaginated.
     */
    public function can_be_repaginated() {
        return $this->can_be_edited() && $this->get_question_count() >= 2;
    }

    /**
     * examtest_testingzes can only be edited if they have not been attempted.
     *
     * @return bool whether the examtest_testing can be edited.
     */
    public function can_be_edited() {
        if ($this->canbeedited === null) {
            $this->canbeedited = !examtest_testing_has_attempts($this->examtest_testingobj->get_examtest_testingid());
        }
        return $this->canbeedited;
    }

    /**
     * This examtest_testing can only be edited if they have not been attempted.
     * Throw an exception if this is not the case.
     */
    public function check_can_be_edited() {
        if (!$this->can_be_edited()) {
            $reportlink = examtest_testing_attempt_summary_link_to_reports($this->get_examtest_testing(),
                    $this->examtest_testingobj->get_cm(), $this->examtest_testingobj->get_context());
            throw new \moodle_exception('cannoteditafterattempts', 'examtest_testing',
                    new \moodle_url('/mod/exam/test/testing/edit.php', ['cmid' => $this->get_cmid()]), $reportlink);
        }
    }

    /**
     * How many questions are allowed per page in the examtest_testing.
     * This setting controls how frequently extra page-breaks should be inserted
     * automatically when questions are added to the examtest_testing.
     *
     * @return int the number of questions that should be on each page of the
     * examtest_testing by default.
     */
    public function get_questions_per_page() {
        return $this->examtest_testingobj->get_examtest_testing()->questionsperpage;
    }

    /**
     * Get examtest_testing slots.
     *
     * @return stdClass[] the slots in this examtest_testing.
     */
    public function get_slots() {
        return array_column($this->slotsinorder, null, 'id');
    }

    /**
     * Is this slot the first one on its page?
     *
     * @param int $slotnumber the index of the slot in question.
     * @return bool whether this slot the first one on its page.
     */
    public function is_first_slot_on_page($slotnumber) {
        if ($slotnumber == 1) {
            return true;
        }
        return $this->slotsinorder[$slotnumber]->page != $this->slotsinorder[$slotnumber - 1]->page;
    }

    /**
     * Is this slot the last one on its page?
     *
     * @param int $slotnumber the index of the slot in question.
     * @return bool whether this slot the last one on its page.
     */
    public function is_last_slot_on_page($slotnumber) {
        if (!isset($this->slotsinorder[$slotnumber + 1])) {
            return true;
        }
        return $this->slotsinorder[$slotnumber]->page != $this->slotsinorder[$slotnumber + 1]->page;
    }

    /**
     * Is this slot the last one in its section?
     *
     * @param int $slotnumber the index of the slot in question.
     * @return bool whether this slot the last one on its section.
     */
    public function is_last_slot_in_section($slotnumber) {
        return $slotnumber == $this->slotsinorder[$slotnumber]->section->lastslot;
    }

    /**
     * Is this slot the only one in its section?
     *
     * @param int $slotnumber the index of the slot in question.
     * @return bool whether this slot the only one on its section.
     */
    public function is_only_slot_in_section($slotnumber) {
        return $this->slotsinorder[$slotnumber]->section->firstslot ==
                $this->slotsinorder[$slotnumber]->section->lastslot;
    }

    /**
     * Is this slot the last one in the examtest_testing?
     *
     * @param int $slotnumber the index of the slot in question.
     * @return bool whether this slot the last one in the examtest_testing.
     */
    public function is_last_slot_in_examtest_testing($slotnumber) {
        end($this->slotsinorder);
        return $slotnumber == key($this->slotsinorder);
    }

    /**
     * Is this the first section in the examtest_testing?
     *
     * @param stdClass $section the examtest_testing_sections row.
     * @return bool whether this is first section in the examtest_testing.
     */
    public function is_first_section($section) {
        return $section->firstslot == 1;
    }

    /**
     * Is this the last section in the examtest_testing?
     *
     * @param stdClass $section the examtest_testing_sections row.
     * @return bool whether this is first section in the examtest_testing.
     */
    public function is_last_section($section) {
        return $section->id == end($this->sections)->id;
    }

    /**
     * Does this section only contain one slot?
     *
     * @param stdClass $section the examtest_testing_sections row.
     * @return bool whether this section contains only one slot.
     */
    public function is_only_one_slot_in_section($section) {
        return $section->firstslot == $section->lastslot;
    }

    /**
     * Get the final slot in the examtest_testing.
     *
     * @return stdClass the examtest_testing_slots for the final slot in the examtest_testing.
     */
    public function get_last_slot() {
        return end($this->slotsinorder);
    }

    /**
     * Get a slot by its id. Throws an exception if it is missing.
     *
     * @param int $slotid the slot id.
     * @return stdClass the requested examtest_testing_slots row.
     */
    public function get_slot_by_id($slotid) {
        foreach ($this->slotsinorder as $slot) {
            if ($slot->id == $slotid) {
                return $slot;
            }
        }

        throw new coding_exception('The slot with id ' . $slotid .
                ' could not be found in the examtest_testing with id ' . $this->get_examtest_testingid() . '.');
    }

    /**
     * Get a slot by its slot number. Throws an exception if it is missing.
     *
     * @param int $slotnumber The slot number
     * @return stdClass
     * @throws coding_exception
     */
    public function get_slot_by_number($slotnumber) {
        if (!array_key_exists($slotnumber, $this->slotsinorder)) {
            throw new coding_exception('The \'slotnumber\' could not be found.');
        }
        return $this->slotsinorder[$slotnumber];
    }

    /**
     * Check whether adding a section heading is possible
     *
     * @param int $pagenumber the number of the page.
     * @return boolean
     */
    public function can_add_section_heading($pagenumber) {
        // There is a default section heading on this page,
        // do not show adding new section heading in the Add menu.
        if ($pagenumber == 1) {
            return false;
        }
        // Get an array of firstslots.
        $firstslots = [];
        foreach ($this->sections as $section) {
            $firstslots[] = $section->firstslot;
        }
        foreach ($this->slotsinorder as $slot) {
            if ($slot->page == $pagenumber) {
                if (in_array($slot->slot, $firstslots)) {
                    return false;
                }
            }
        }
        // Do not show the adding section heading on the last add menu.
        if ($pagenumber == 0) {
            return false;
        }
        return true;
    }

    /**
     * Get all the slots in a section of the examtest_testing.
     *
     * @param int $sectionid the section id.
     * @return int[] slot numbers.
     */
    public function get_slots_in_section($sectionid) {
        $slots = [];
        foreach ($this->slotsinorder as $slot) {
            if ($slot->section->id == $sectionid) {
                $slots[] = $slot->slot;
            }
        }
        return $slots;
    }

    /**
     * Get all the sections of the examtest_testing.
     *
     * @return stdClass[] the sections in this examtest_testing.
     */
    public function get_sections() {
        return $this->sections;
    }

    /**
     * Get a particular section by id.
     *
     * @return stdClass the section.
     */
    public function get_section_by_id($sectionid) {
        return $this->sections[$sectionid];
    }

    /**
     * Get the number of questions in the examtest_testing.
     *
     * @return int the number of questions in the examtest_testing.
     */
    public function get_section_count() {
        return count($this->sections);
    }

    /**
     * Get the overall examtest_testing grade formatted for display.
     *
     * @return string the maximum grade for this examtest_testing.
     */
    public function formatted_examtest_testing_grade() {
        return examtest_testing_format_grade($this->get_examtest_testing(), $this->get_examtest_testing()->grade);
    }

    /**
     * Get the maximum mark for a question, formatted for display.
     *
     * @param int $slotnumber the index of the slot in question.
     * @return string the maximum mark for the question in this slot.
     */
    public function formatted_question_grade($slotnumber) {
        return examtest_testing_format_question_grade($this->get_examtest_testing(), $this->slotsinorder[$slotnumber]->maxmark);
    }

    /**
     * Get the number of decimal places for displaying overall examtest_testing grades or marks.
     *
     * @return int the number of decimal places.
     */
    public function get_decimal_places_for_grades() {
        return $this->get_examtest_testing()->decimalpoints;
    }

    /**
     * Get the number of decimal places for displaying question marks.
     *
     * @return int the number of decimal places.
     */
    public function get_decimal_places_for_question_marks() {
        return examtest_testing_get_grade_format($this->get_examtest_testing());
    }

    /**
     * Get any warnings to show at the top of the edit page.
     * @return string[] array of strings.
     */
    public function get_edit_page_warnings() {
        $warnings = [];

        if (examtest_testing_has_attempts($this->examtest_testingobj->get_examtest_testingid())) {
            $reviewlink = examtest_testing_attempt_summary_link_to_reports($this->examtest_testingobj->get_examtest_testing(),
                    $this->examtest_testingobj->get_cm(), $this->examtest_testingobj->get_context());
            $warnings[] = get_string('cannoteditafterattempts', 'examtest_testing', $reviewlink);
        }

        return $warnings;
    }

    /**
     * Get the date information about the current state of the examtest_testing.
     * @return string[] array of two strings. First a short summary, then a longer
     * explanation of the current state, e.g. for a tool-tip.
     */
    public function get_dates_summary() {
        $timenow = time();
        $examtest_testing = $this->examtest_testingobj->get_examtest_testing();

        // Exact open and close dates for the tool-tip.
        $dates = [];
        if ($examtest_testing->timeopen > 0) {
            if ($timenow > $examtest_testing->timeopen) {
                $dates[] = get_string('examtest_testingopenedon', 'examtest_testing', userdate($examtest_testing->timeopen));
            } else {
                $dates[] = get_string('examtest_testingwillopen', 'examtest_testing', userdate($examtest_testing->timeopen));
            }
        }
        if ($examtest_testing->timeclose > 0) {
            if ($timenow > $examtest_testing->timeclose) {
                $dates[] = get_string('examtest_testingclosed', 'examtest_testing', userdate($examtest_testing->timeclose));
            } else {
                $dates[] = get_string('examtest_testingcloseson', 'examtest_testing', userdate($examtest_testing->timeclose));
            }
        }
        if (empty($dates)) {
            $dates[] = get_string('alwaysavailable', 'examtest_testing');
        }
        $explanation = implode(', ', $dates);

        // Brief summary on the page.
        if ($timenow < $examtest_testing->timeopen) {
            $currentstatus = get_string('examtest_testingisclosedwillopen', 'examtest_testing',
                    userdate($examtest_testing->timeopen, get_string('strftimedatetimeshort', 'langconfig')));
        } else if ($examtest_testing->timeclose && $timenow <= $examtest_testing->timeclose) {
            $currentstatus = get_string('examtest_testingisopenwillclose', 'examtest_testing',
                    userdate($examtest_testing->timeclose, get_string('strftimedatetimeshort', 'langconfig')));
        } else if ($examtest_testing->timeclose && $timenow > $examtest_testing->timeclose) {
            $currentstatus = get_string('examtest_testingisclosed', 'examtest_testing');
        } else {
            $currentstatus = get_string('examtest_testingisopen', 'examtest_testing');
        }

        return [$currentstatus, $explanation];
    }

    /**
     * Set up this class with the structure for a given examtest_testing.
     */
    protected function populate_structure() {
        global $DB;

        $this->populate_grade_items();
        $slots = qbank_helper::get_question_structure($this->examtest_testingobj->get_examtest_testingid(), $this->examtest_testingobj->get_context());
        $this->questions = [];
        $this->slotsinorder = [];
        foreach ($slots as $slotdata) {
            $this->questions[$slotdata->questionid] = $slotdata;

            $slot = clone($slotdata);
            $slot->examtest_testingid = $this->examtest_testingobj->get_examtest_testingid();
            $this->slotsinorder[$slot->slot] = $slot;
        }

        // Get examtest_testing sections in ascending order of the firstslot.
        $this->sections = $DB->get_records('examtest_testing_sections', ['examtest_testingid' => $this->examtest_testingobj->get_examtest_testingid()], 'firstslot');
        $this->populate_slots_with_sections();
        $this->populate_question_numbers();
    }

    /**
     * Load the information about the grade items for this examtest_testing.
     */
    protected function populate_grade_items(): void {
        global $DB;
        $this->gradeitems = $DB->get_records('examtest_testing_grade_items',
                ['examtest_testingid' => $this->get_examtest_testingid()], 'sortorder');
    }

    /**
     * Fill in the section ids for each slot.
     */
    public function populate_slots_with_sections() {
        $sections = array_values($this->sections);
        foreach ($sections as $i => $section) {
            if (isset($sections[$i + 1])) {
                $section->lastslot = $sections[$i + 1]->firstslot - 1;
            } else {
                $section->lastslot = count($this->slotsinorder);
            }
            for ($slot = $section->firstslot; $slot <= $section->lastslot; $slot += 1) {
                $this->slotsinorder[$slot]->section = $section;
            }
        }
    }

    /**
     * Number the questions.
     */
    protected function populate_question_numbers() {
        $number = 1;
        foreach ($this->slotsinorder as $slot) {
            $question = $this->questions[$slot->questionid];
            if ($question->length == 0) {
                $slot->displaynumber = null;
                $slot->defaultnumber = get_string('infoshort', 'examtest_testing');
            } else {
                $slot->defaultnumber = $number;
            }
            if ($slot->displaynumber === '') {
                $slot->displaynumber = null;
            }
            $number += $question->length;
        }
    }

    /**
     * Get the version options to show on the 'Questions' page for a particular question.
     *
     * @param int $slotnumber which slot to get the choices for.
     * @return stdClass[] other versions of this question. Each object has fields versionid,
     *       version and selected. Array is returned most recent version first.
     */
    public function get_version_choices_for_slot(int $slotnumber): array {
        $slot = $this->get_slot_by_number($slotnumber);

        // Get all the versions which exist.
        $versions = qbank_helper::get_version_options($slot->questionid);
        $latestversion = reset($versions);

        // Format the choices for display.
        $versionoptions = [];
        foreach ($versions as $version) {
            $version->selected = $version->version === $slot->requestedversion;

            if ($version->version === $latestversion->version) {
                $version->versionvalue = get_string('questionversionlatest', 'examtest_testing', $version->version);
            } else {
                $version->versionvalue = get_string('questionversion', 'examtest_testing', $version->version);
            }

            $versionoptions[] = $version;
        }

        // Make a choice for 'Always latest'.
        $alwaysuselatest = new stdClass();
        $alwaysuselatest->versionid = 0;
        $alwaysuselatest->version = 0;
        $alwaysuselatest->versionvalue = get_string('alwayslatest', 'examtest_testing');
        $alwaysuselatest->selected = $slot->requestedversion === null;
        array_unshift($versionoptions, $alwaysuselatest);

        return $versionoptions;
    }

    /**
     * Move a slot from its current location to a new location.
     *
     * After calling this method, this class will be in an invalid state, and
     * should be discarded if you want to manipulate the structure further.
     *
     * @param int $idmove id of slot to be moved
     * @param int $idmoveafter id of slot to come before slot being moved
     * @param int $page new page number of slot being moved
     */
    public function move_slot($idmove, $idmoveafter, $page) {
        global $DB;

        $this->check_can_be_edited();

        $movingslot = $this->get_slot_by_id($idmove);
        if (empty($movingslot)) {
            throw new \moodle_exception('Bad slot ID ' . $idmove);
        }
        $movingslotnumber = (int) $movingslot->slot;

        // Empty target slot means move slot to first.
        if (empty($idmoveafter)) {
            $moveafterslotnumber = 0;
        } else {
            $moveafterslotnumber = (int) $this->get_slot_by_id($idmoveafter)->slot;
        }

        // If the action came in as moving a slot to itself, normalise this to
        // moving the slot to after the previous slot.
        if ($moveafterslotnumber == $movingslotnumber) {
            $moveafterslotnumber = $moveafterslotnumber - 1;
        }

        $followingslotnumber = $moveafterslotnumber + 1;
        // Prevent checking against non-existence slot when already at the last slot.
        if ($followingslotnumber == $movingslotnumber && !$this->is_last_slot_in_examtest_testing($followingslotnumber)) {
            $followingslotnumber += 1;
        }

        // Check the target page number is OK.
        if ($page == 0 || $page === '') {
            $page = 1;
        }
        if (($moveafterslotnumber > 0 && $page < $this->get_page_number_for_slot($moveafterslotnumber)) ||
                $page < 1) {
            throw new coding_exception('The target page number is too small.');
        } else if (!$this->is_last_slot_in_examtest_testing($moveafterslotnumber) &&
                $page > $this->get_page_number_for_slot($followingslotnumber)) {
            throw new coding_exception('The target page number is too large.');
        }

        // Work out how things are being moved.
        $slotreorder = [];
        if ($moveafterslotnumber > $movingslotnumber) {
            // Moving down.
            $slotreorder[$movingslotnumber] = $moveafterslotnumber;
            for ($i = $movingslotnumber; $i < $moveafterslotnumber; $i++) {
                $slotreorder[$i + 1] = $i;
            }

            $headingmoveafter = $movingslotnumber;
            if ($this->is_last_slot_in_examtest_testing($moveafterslotnumber) ||
                    $page == $this->get_page_number_for_slot($moveafterslotnumber + 1)) {
                // We are moving to the start of a section, so that heading needs
                // to be included in the ones that move up.
                $headingmovebefore = $moveafterslotnumber + 1;
            } else {
                $headingmovebefore = $moveafterslotnumber;
            }
            $headingmovedirection = -1;

        } else if ($moveafterslotnumber < $movingslotnumber - 1) {
            // Moving up.
            $slotreorder[$movingslotnumber] = $moveafterslotnumber + 1;
            for ($i = $moveafterslotnumber + 1; $i < $movingslotnumber; $i++) {
                $slotreorder[$i] = $i + 1;
            }

            if ($page == $this->get_page_number_for_slot($moveafterslotnumber + 1)) {
                // Moving to the start of a section, don't move that section.
                $headingmoveafter = $moveafterslotnumber + 1;
            } else {
                // Moving tot the end of the previous section, so move the heading down too.
                $headingmoveafter = $moveafterslotnumber;
            }
            $headingmovebefore = $movingslotnumber + 1;
            $headingmovedirection = 1;
        } else {
            // Staying in the same place, but possibly changing page/section.
            if ($page > $movingslot->page) {
                $headingmoveafter = $movingslotnumber;
                $headingmovebefore = $movingslotnumber + 2;
                $headingmovedirection = -1;
            } else if ($page < $movingslot->page) {
                $headingmoveafter = $movingslotnumber - 1;
                $headingmovebefore = $movingslotnumber + 1;
                $headingmovedirection = 1;
            } else {
                return; // Nothing to do.
            }
        }

        if ($this->is_only_slot_in_section($movingslotnumber)) {
            throw new coding_exception('You cannot remove the last slot in a section.');
        }

        $trans = $DB->start_delegated_transaction();

        // Slot has moved record new order.
        if ($slotreorder) {
            update_field_with_unique_index('examtest_testing_slots', 'slot', $slotreorder,
                    ['examtest_testingid' => $this->get_examtest_testingid()]);
        }

        // Page has changed. Record it.
        if ($movingslot->page != $page) {
            $DB->set_field('examtest_testing_slots', 'page', $page,
                    ['id' => $movingslot->id]);
        }

        // Update section fist slots.
        examtest_testing_update_section_firstslots($this->get_examtest_testingid(), $headingmovedirection,
                $headingmoveafter, $headingmovebefore);

        // If any pages are now empty, remove them.
        $emptypages = $DB->get_fieldset_sql("
                SELECT DISTINCT page - 1
                  FROM {examtest_testing_slots} slot
                 WHERE examtest_testingid = ?
                   AND page > 1
                   AND NOT EXISTS (SELECT 1 FROM {examtest_testing_slots} WHERE examtest_testingid = ? AND page = slot.page - 1)
              ORDER BY page - 1 DESC
                ", [$this->get_examtest_testingid(), $this->get_examtest_testingid()]);

        foreach ($emptypages as $emptypage) {
            $DB->execute("
                    UPDATE {examtest_testing_slots}
                       SET page = page - 1
                     WHERE examtest_testingid = ?
                       AND page > ?
                    ", [$this->get_examtest_testingid(), $emptypage]);
        }

        $trans->allow_commit();

        // Log slot moved event.
        $event = \examtest_testing\event\slot_moved::create([
            'context' => $this->examtest_testingobj->get_context(),
            'objectid' => $idmove,
            'other' => [
                'examtest_testingid' => $this->examtest_testingobj->get_examtest_testingid(),
                'previousslotnumber' => $movingslotnumber,
                'afterslotnumber' => $moveafterslotnumber,
                'page' => $page
             ]
        ]);
        $event->trigger();
    }

    /**
     * Refresh page numbering of examtest_testing slots.
     * @param stdClass[] $slots (optional) array of slot objects.
     * @return stdClass[] array of slot objects.
     */
    public function refresh_page_numbers($slots = []) {
        global $DB;
        // Get slots ordered by page then slot.
        if (!count($slots)) {
            $slots = $DB->get_records('examtest_testing_slots', ['examtest_testingid' => $this->get_examtest_testingid()], 'slot, page');
        }

        // Loop slots. Start the page number at 1 and increment as required.
        $pagenumbers = ['new' => 0, 'old' => 0];

        foreach ($slots as $slot) {
            if ($slot->page !== $pagenumbers['old']) {
                $pagenumbers['old'] = $slot->page;
                ++$pagenumbers['new'];
            }

            if ($pagenumbers['new'] == $slot->page) {
                continue;
            }
            $slot->page = $pagenumbers['new'];
        }

        return $slots;
    }

    /**
     * Refresh page numbering of examtest_testing slots and save to the database.
     *
     * @return stdClass[] array of slot objects.
     */
    public function refresh_page_numbers_and_update_db() {
        global $DB;
        $this->check_can_be_edited();

        $slots = $this->refresh_page_numbers();

        // Record new page order.
        foreach ($slots as $slot) {
            $DB->set_field('examtest_testing_slots', 'page', $slot->page,
                    ['id' => $slot->id]);
        }

        return $slots;
    }

    /**
     * Remove a slot from a examtest_testing.
     *
     * @param int $slotnumber The number of the slot to be deleted.
     * @throws coding_exception
     */
    public function remove_slot($slotnumber) {
        global $DB;

        $this->check_can_be_edited();

        if ($this->is_only_slot_in_section($slotnumber) && $this->get_section_count() > 1) {
            throw new coding_exception('You cannot remove the last slot in a section.');
        }

        $slot = $DB->get_record('examtest_testing_slots', ['examtest_testingid' => $this->get_examtest_testingid(), 'slot' => $slotnumber]);
        if (!$slot) {
            return;
        }
        $maxslot = $DB->get_field_sql('SELECT MAX(slot) FROM {examtest_testing_slots} WHERE examtest_testingid = ?', [$this->get_examtest_testingid()]);

        $trans = $DB->start_delegated_transaction();
        // Delete the reference if it is a question.
        $questionreference = $DB->get_record('question_references',
                ['component' => 'examtest_testing', 'questionarea' => 'slot', 'itemid' => $slot->id]);
        if ($questionreference) {
            $DB->delete_records('question_references', ['id' => $questionreference->id]);
        }
        // Delete the set reference if it is a random question.
        $questionsetreference = $DB->get_record('question_set_references',
                ['component' => 'examtest_testing', 'questionarea' => 'slot', 'itemid' => $slot->id]);
        if ($questionsetreference) {
            $DB->delete_records('question_set_references',
                ['id' => $questionsetreference->id, 'component' => 'examtest_testing', 'questionarea' => 'slot']);
        }
        $DB->delete_records('examtest_testing_slots', ['id' => $slot->id]);
        for ($i = $slot->slot + 1; $i <= $maxslot; $i++) {
            $DB->set_field('examtest_testing_slots', 'slot', $i - 1,
                    ['examtest_testingid' => $this->get_examtest_testingid(), 'slot' => $i]);
            $this->slotsinorder[$i]->slot = $i - 1;
            $this->slotsinorder[$i - 1] = $this->slotsinorder[$i];
            unset($this->slotsinorder[$i]);
        }

        examtest_testing_update_section_firstslots($this->get_examtest_testingid(), -1, $slotnumber);
        foreach ($this->sections as $key => $section) {
            if ($section->firstslot > $slotnumber) {
                $this->sections[$key]->firstslot--;
            }
        }
        $this->populate_slots_with_sections();
        $this->populate_question_numbers();
        $this->unset_question($slot->id);

        $this->refresh_page_numbers_and_update_db();

        $trans->allow_commit();

        // Log slot deleted event.
        $event = \examtest_testing\event\slot_deleted::create([
            'context' => $this->examtest_testingobj->get_context(),
            'objectid' => $slot->id,
            'other' => [
                'examtest_testingid' => $this->get_examtest_testingid(),
                'slotnumber' => $slotnumber,
            ]
        ]);
        $event->trigger();
    }

    /**
     * Unset the question object after deletion.
     *
     * @param int $slotid
     */
    public function unset_question($slotid) {
        foreach ($this->questions as $key => $question) {
            if ($question->slotid === $slotid) {
                unset($this->questions[$key]);
            }
        }
    }

    /**
     * Change the max mark for a slot.
     *
     * Save changes to the question grades in the examtest_testing_slots table and any
     * corresponding question_attempts.
     *
     * It does not update 'sumgrades' in the examtest_testing table.
     *
     * @param stdClass $slot row from the examtest_testing_slots table.
     * @param float $maxmark the new maxmark.
     * @return bool true if the new grade is different from the old one.
     */
    public function update_slot_maxmark($slot, $maxmark) {
        global $DB;

        if (abs($maxmark - $slot->maxmark) < 1e-7) {
            // Grade has not changed. Nothing to do.
            return false;
        }

        $transaction = $DB->start_delegated_transaction();
        $DB->set_field('examtest_testing_slots', 'maxmark', $maxmark, ['id' => $slot->id]);
        \question_engine::set_max_mark_in_attempts(new qubaids_for_examtest_testing($slot->examtest_testingid),
                $slot->slot, $maxmark);

        // Log slot mark updated event.
        // We use $num + 0 as a trick to remove the useless 0 digits from decimals.
        $event = slot_mark_updated::create([
            'context' => $this->examtest_testingobj->get_context(),
            'objectid' => $slot->id,
            'other' => [
                'examtest_testingid' => $this->get_examtest_testingid(),
                'previousmaxmark' => $slot->maxmark + 0,
                'newmaxmark' => $maxmark + 0
            ]
        ]);
        $event->trigger();

        $this->slotsinorder[$slot->slot]->maxmark = $maxmark;

        $transaction->allow_commit();
        return true;
    }

    /**
     * Change which grade this slot contributes to, for examtest_testingzes with multiple grades.
     *
     * It does not update 'sumgrades' in the examtest_testing table. If this method returns true,
     * it will be necessary to recompute all the examtest_testing grades.
     *
     * @param stdClass $slot row from the examtest_testing_slots table.
     * @param int|null $gradeitemid id of the grade item this slot should contribute to. 0 or null means none.
     * @return bool true if the new $gradeitemid is different from the previous one.
     */
    public function update_slot_grade_item(stdClass $slot, ?int $gradeitemid): bool {
        global $DB;

        if ($gradeitemid === 0) {
            $gradeitemid = null;
        }

        if ($gradeitemid !== null && !$this->is_real_question($slot->slot)) {
            throw new coding_exception('Cannot set a grade item for a question that is ungraded.');
        }

        if ($slot->examtest_testinggradeitemid !== null) {
            // Object $slot likely comes from the database, which means int may be
            // represented as a string, which breaks the next test, so fix up.
            $slot->examtest_testinggradeitemid = (int) $slot->examtest_testinggradeitemid;
        }

        if ($gradeitemid === $slot->examtest_testinggradeitemid) {
            // Grade has not changed. Nothing to do.
            return false;
        }

        $transaction = $DB->start_delegated_transaction();
        $DB->set_field('examtest_testing_slots', 'examtest_testinggradeitemid', $gradeitemid, ['id' => $slot->id]);

        // Log slot mark updated event.
        slot_grade_item_updated::create([
            'context' => $this->examtest_testingobj->get_context(),
            'objectid' => $slot->id,
            'other' => [
                'examtest_testingid' => $this->get_examtest_testingid(),
                'previousgradeitem' => $slot->examtest_testinggradeitemid,
                'newgradeitem' => $gradeitemid,
            ],
        ])->trigger();

        $this->slotsinorder[$slot->slot]->examtest_testinggradeitemid = $gradeitemid;

        $transaction->allow_commit();
        return true;
    }

    /**
     * Set whether the question in a particular slot requires the previous one.
     * @param int $slotid id of slot.
     * @param bool $requireprevious if true, set this question to require the previous one.
     */
    public function update_question_dependency($slotid, $requireprevious) {
        global $DB;
        $DB->set_field('examtest_testing_slots', 'requireprevious', $requireprevious, ['id' => $slotid]);

        // Log slot require previous event.
        $event = \examtest_testing\event\slot_requireprevious_updated::create([
            'context' => $this->examtest_testingobj->get_context(),
            'objectid' => $slotid,
            'other' => [
                'examtest_testingid' => $this->get_examtest_testingid(),
                'requireprevious' => $requireprevious ? 1 : 0
            ]
        ]);
        $event->trigger();
    }

    /**
     * Update the question display number when is set as customised display number or empy string.
     * When the field displaynumber is set to empty string, the automated numbering is used.
     * Log the updated displatnumber field.
     *
     * @param int $slotid id of slot.
     * @param string $displaynumber set to customised string as question number or empty string fo autonumbering.
     */
    public function update_slot_display_number(int $slotid, string $displaynumber): void {
        global $DB;

        $DB->set_field('examtest_testing_slots', 'displaynumber', $displaynumber, ['id' => $slotid]);
        $this->populate_structure();

        // Log slot displaynumber event (customised question number).
        $event = \examtest_testing\event\slot_displaynumber_updated::create([
                'context' => $this->examtest_testingobj->get_context(),
                'objectid' => $slotid,
                'other' => [
                        'examtest_testingid' => $this->get_examtest_testingid(),
                        'displaynumber' => $displaynumber
                ]
        ]);
        $event->trigger();
    }

    /**
     * Add/Remove a pagebreak.
     *
     * Save changes to the slot page relationship in the examtest_testing_slots table and reorders the paging
     * for subsequent slots.
     *
     * @param int $slotid id of slot which we will add/remove the page break before.
     * @param int $type repaginate::LINK or repaginate::UNLINK.
     * @return stdClass[] array of slot objects.
     */
    public function update_page_break($slotid, $type) {
        global $DB;

        $this->check_can_be_edited();

        $examtest_testingslots = $DB->get_records('examtest_testing_slots', ['examtest_testingid' => $this->get_examtest_testingid()], 'slot');
        $repaginate = new repaginate($this->get_examtest_testingid(), $examtest_testingslots);
        $repaginate->repaginate_slots($examtest_testingslots[$slotid]->slot, $type);
        $slots = $this->refresh_page_numbers_and_update_db();

        if ($type == repaginate::LINK) {
            // Log page break created event.
            $event = \examtest_testing\event\page_break_deleted::create([
                'context' => $this->examtest_testingobj->get_context(),
                'objectid' => $slotid,
                'other' => [
                    'examtest_testingid' => $this->get_examtest_testingid(),
                    'slotnumber' => $examtest_testingslots[$slotid]->slot
                ]
            ]);
            $event->trigger();
        } else {
            // Log page deleted created event.
            $event = \examtest_testing\event\page_break_created::create([
                'context' => $this->examtest_testingobj->get_context(),
                'objectid' => $slotid,
                'other' => [
                    'examtest_testingid' => $this->get_examtest_testingid(),
                    'slotnumber' => $examtest_testingslots[$slotid]->slot
                ]
            ]);
            $event->trigger();
        }

        return $slots;
    }

    /**
     * Add a section heading on a given page and return the sectionid
     * @param int $pagenumber the number of the page where the section heading begins.
     * @param string|null $heading the heading to add. If not given, a default is used.
     */
    public function add_section_heading($pagenumber, $heading = null) {
        global $DB;
        $section = new stdClass();
        if ($heading !== null) {
            $section->heading = $heading;
        } else {
            $section->heading = get_string('newsectionheading', 'examtest_testing');
        }
        $section->examtest_testingid = $this->get_examtest_testingid();
        $slotsonpage = $DB->get_records('examtest_testing_slots', ['examtest_testingid' => $this->get_examtest_testingid(), 'page' => $pagenumber], 'slot DESC');
        $firstslot = end($slotsonpage);
        $section->firstslot = $firstslot->slot;
        $section->shufflequestions = 0;
        $sectionid = $DB->insert_record('examtest_testing_sections', $section);

        // Log section break created event.
        $event = \examtest_testing\event\section_break_created::create([
            'context' => $this->examtest_testingobj->get_context(),
            'objectid' => $sectionid,
            'other' => [
                'examtest_testingid' => $this->get_examtest_testingid(),
                'firstslotnumber' => $firstslot->slot,
                'firstslotid' => $firstslot->id,
                'title' => $section->heading,
            ]
        ]);
        $event->trigger();

        return $sectionid;
    }

    /**
     * Change the heading for a section.
     * @param int $id the id of the section to change.
     * @param string $newheading the new heading for this section.
     */
    public function set_section_heading($id, $newheading) {
        global $DB;
        $section = $DB->get_record('examtest_testing_sections', ['id' => $id], '*', MUST_EXIST);
        $section->heading = $newheading;
        $DB->update_record('examtest_testing_sections', $section);

        // Log section title updated event.
        $firstslot = $DB->get_record('examtest_testing_slots', ['examtest_testingid' => $this->get_examtest_testingid(), 'slot' => $section->firstslot]);
        $event = \examtest_testing\event\section_title_updated::create([
            'context' => $this->examtest_testingobj->get_context(),
            'objectid' => $id,
            'other' => [
                'examtest_testingid' => $this->get_examtest_testingid(),
                'firstslotid' => $firstslot ? $firstslot->id : null,
                'firstslotnumber' => $firstslot ? $firstslot->slot : null,
                'newtitle' => $newheading
            ]
        ]);
        $event->trigger();
    }

    /**
     * Change the shuffle setting for a section.
     * @param int $id the id of the section to change.
     * @param bool $shuffle whether this section should be shuffled.
     */
    public function set_section_shuffle($id, $shuffle) {
        global $DB;
        $section = $DB->get_record('examtest_testing_sections', ['id' => $id], '*', MUST_EXIST);
        $section->shufflequestions = $shuffle;
        $DB->update_record('examtest_testing_sections', $section);

        // Log section shuffle updated event.
        $event = \examtest_testing\event\section_shuffle_updated::create([
            'context' => $this->examtest_testingobj->get_context(),
            'objectid' => $id,
            'other' => [
                'examtest_testingid' => $this->get_examtest_testingid(),
                'firstslotnumber' => $section->firstslot,
                'shuffle' => $shuffle
            ]
        ]);
        $event->trigger();
    }

    /**
     * Remove the section heading with the given id
     * @param int $sectionid the section to remove.
     */
    public function remove_section_heading($sectionid) {
        global $DB;
        $section = $DB->get_record('examtest_testing_sections', ['id' => $sectionid], '*', MUST_EXIST);
        if ($section->firstslot == 1) {
            throw new coding_exception('Cannot remove the first section in a examtest_testing.');
        }
        $DB->delete_records('examtest_testing_sections', ['id' => $sectionid]);

        // Log page deleted created event.
        $firstslot = $DB->get_record('examtest_testing_slots', ['examtest_testingid' => $this->get_examtest_testingid(), 'slot' => $section->firstslot]);
        $event = \examtest_testing\event\section_break_deleted::create([
            'context' => $this->examtest_testingobj->get_context(),
            'objectid' => $sectionid,
            'other' => [
                'examtest_testingid' => $this->get_examtest_testingid(),
                'firstslotid' => $firstslot->id,
                'firstslotnumber' => $firstslot->slot
            ]
        ]);
        $event->trigger();
    }

    /**
     * Whether the current user can add random questions to the examtest_testing or not.
     * It is only possible to add a random question if the user has the moodle/question:useall capability
     * on at least one of the contexts related to the one where we are currently editing questions.
     *
     * @return bool
     */
    public function can_add_random_questions() {
        if ($this->canaddrandom === null) {
            $examtest_testingcontext = $this->examtest_testingobj->get_context();
            $relatedcontexts = new \core_question\local\bank\question_edit_contexts($examtest_testingcontext);
            $usablecontexts = $relatedcontexts->having_cap('moodle/question:useall');

            $this->canaddrandom = !empty($usablecontexts);
        }

        return $this->canaddrandom;
    }

    /**
     * Get the grade items defined for this examtest_testing.
     *
     * @return stdClass[] examtest_testing_grade_item rows, indexed by id.
     */
    public function get_grade_items(): array {
        return $this->gradeitems;
    }

    /**
     * Check the grade item with the given id belongs to this examtest_testing.
     *
     * @param int $gradeitemid id of a examtest_testing grade item.
     * @throws coding_exception if the grade item does not belong to this examtest_testing.
     */
    public function verify_grade_item_is_ours(int $gradeitemid): void {
        if (!array_key_exists($gradeitemid, $this->gradeitems)) {
            throw new coding_exception('Grade item ' . $gradeitemid .
                    ' does not belong to examtest_testing ' . $this->get_examtest_testingid());
        }
    }

    /**
     * Is a particular examtest_testing grade item used by any slots?
     *
     * @param int $gradeitemid id of a examtest_testing grade item belonging to this examtest_testing.
     * @return bool true if it is used.
     */
    public function is_grade_item_used(int $gradeitemid): bool {
        $this->verify_grade_item_is_ours($gradeitemid);

        foreach ($this->slotsinorder as $slot) {
            if ($slot->examtest_testinggradeitemid == $gradeitemid) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get the total of marks of all questions assigned to this grade item, formatted for display.
     *
     * @param int $gradeitemid id of a examtest_testing grade item belonging to this examtest_testing.
     * @return string total of marks of all questions assigned to this grade item.
     */
    public function formatted_grade_item_sum_marks(int $gradeitemid): string {
        $this->verify_grade_item_is_ours($gradeitemid);

        $summarks = 0;
        foreach ($this->slotsinorder as $slot) {
            if ($slot->examtest_testinggradeitemid == $gradeitemid) {
                $summarks += $slot->maxmark;
            }
        }

        return examtest_testing_format_grade($this->get_examtest_testing(), $summarks);
    }

    /**
     * Create a grade item.
     *
     * The new grade item is added at the end of the order.
     *
     * @param stdClass $gradeitemdata must have property name - updated with the inserted data (sortorder and id).
     */
    public function create_grade_item(stdClass $gradeitemdata): void {
        global $DB;

        // Add to the end of the sort order.
        $gradeitemdata->sortorder = $DB->get_field('examtest_testing_grade_items',
                'COALESCE(MAX(sortorder) + 1, 1)',
                ['examtest_testingid' => $this->get_examtest_testingid()]);

        // If name is blank, supply a default.
        if ((string) $gradeitemdata->name === '') {
            $count = 0;
            do {
                $count += 1;
                $gradeitemdata->name = get_string('gradeitemdefaultname', 'examtest_testing', $count);
            } while ($DB->record_exists('examtest_testing_grade_items',
                ['examtest_testingid' => $this->get_examtest_testingid(), 'name' => $gradeitemdata->name]));
        }

        $transaction = $DB->start_delegated_transaction();

        // Create the grade item.
        $gradeitemdata->id = $DB->insert_record('examtest_testing_grade_items', $gradeitemdata);
        $this->gradeitems[$gradeitemdata->id] = $DB->get_record(
                'examtest_testing_grade_items', ['id' => $gradeitemdata->id]);

        // Log.
        examtest_testing_grade_item_created::create([
            'context' => $this->examtest_testingobj->get_context(),
            'objectid' => $gradeitemdata->id,
            'other' => [
                'examtest_testingid' => $this->get_examtest_testingid(),
            ],
        ])->trigger();

        $transaction->allow_commit();
    }

    /**
     * Update a grade item.
     *
     * @param stdClass $gradeitemdata must have properties id and name.
     */
    public function update_grade_item(stdClass $gradeitemdata): void {
        global $DB;

        $this->verify_grade_item_is_ours($gradeitemdata->id);

        $transaction = $DB->start_delegated_transaction();

        // Update the grade item.
        $DB->update_record('examtest_testing_grade_items', $gradeitemdata);
        $this->gradeitems[$gradeitemdata->id] = $DB->get_record(
                'examtest_testing_grade_items', ['id' => $gradeitemdata->id]);

        // Log.
        examtest_testing_grade_item_updated::create([
            'context' => $this->examtest_testingobj->get_context(),
            'objectid' => $gradeitemdata->id,
            'other' => [
                'examtest_testingid' => $this->get_examtest_testingid(),
            ],
        ])->trigger();

        $transaction->allow_commit();
    }

    /**
     * Delete a grade item (only if it is not used).
     *
     * @param int $gradeitemid id of the grade item to delete. Must belong to this examtest_testing.
     */
    public function delete_grade_item(int $gradeitemid): void {
        global $DB;

        if ($this->is_grade_item_used($gradeitemid)) {
            throw new coding_exception('Cannot delete a examtest_testing grade item which is used.');
        }

        $transaction = $DB->start_delegated_transaction();

        $DB->delete_records('examtest_testing_grade_items', ['id' => $gradeitemid]);
        unset($this->gradeitems[$gradeitemid]);

        // Log.
        examtest_testing_grade_item_deleted::create([
            'context' => $this->examtest_testingobj->get_context(),
            'objectid' => $gradeitemid,
            'other' => [
                'examtest_testingid' => $this->get_examtest_testingid(),
            ],
        ])->trigger();

        $transaction->allow_commit();
    }

    /**
     * @deprecated since Moodle 4.0 MDL-71573
     */
    public function get_slot_tags_for_slot_id() {
        throw new \coding_exception(__FUNCTION__ . '() has been removed.');
    }

    /**
     * Add a random question to the examtest_testing at a given point.
     *
     * @param int $addonpage the page on which to add the question.
     * @param int $number the number of random questions to add.
     * @param array $filtercondition the filter condition. Must contain at least a category filter.
     */
    public function add_random_questions(int $addonpage, int $number, array $filtercondition): void {
        global $DB;

        if (!isset($filtercondition['filter']['category'])) {
            throw new \invalid_parameter_exception('$filtercondition must contain at least a category filter.');
        }
        $categoryid = $filtercondition['filter']['category']['values'][0];

        $category = $DB->get_record('question_categories', ['id' => $categoryid]);
        if (!$category) {
            new \moodle_exception('invalidcategoryid');
        }

        $catcontext = \context::instance_by_id($category->contextid);
        require_capability('moodle/question:useall', $catcontext);

        // Create the selected number of random questions.
        for ($i = 0; $i < $number; $i++) {
            // Slot data.
            $randomslotdata = new stdClass();
            $randomslotdata->examtest_testingid = $this->get_examtest_testingid();
            $randomslotdata->usingcontextid = context_module::instance($this->get_cmid())->id;
            $randomslotdata->questionscontextid = $category->contextid;
            $randomslotdata->maxmark = 1;

            $randomslot = new \examtest_testing\local\structure\slot_random($randomslotdata);
            $randomslot->set_examtest_testing($this->get_examtest_testing());
            $randomslot->set_filter_condition(json_encode($filtercondition));
            $randomslot->insert($addonpage);
        }
    }
}
