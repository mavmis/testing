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

namespace examtest_testing\output;

use action_link;
use core\output\named_templatable;
use html_writer;
use examtest_testing\grade_calculator;
use examtest_testing\output\grades\grade_out_of;
use examtest_testing\examtest_testing_attempt;
use moodle_url;
use examtest_testing\question\display_options;
use question_display_options;
use renderable;
use renderer_base;
use stdClass;
use user_picture;

/**
 * A summary of a single examtest_testing attempt for rendering.
 *
 * This is used in places like
 * - at the top of the review attempt page (review.php)
 * - at the top of the review single question page (reviewquestion.php)
 * - on the examtest_testing entry page (view.php).
 *
 * @package examtest_testing
 * @copyright 2024 The Open University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class attempt_summary_information implements renderable, named_templatable {

    /** @var array[] The rows of summary data. {@see add_item()} should make the structure clear. */
    protected array $summarydata = [];

    /**
     * Add an item to the summary.
     *
     * @param string $shortname unique identifier of this item (not displayed).
     * @param string|renderable $title the title of this item.
     * @param string|renderable $content the content of this item.
     */
    public function add_item(string $shortname, string|renderable $title, string|renderable $content): void {
        $this->summarydata[$shortname] = [
            'title'   => $title,
            'content' => $content,
        ];
    }

    /**
     * Add an item to the summary just before the given item.
     *
     * If that item is not present, then add as the first item.
     *
     * @param string $shortname unique identifier of this item (not displayed).
     * @param string|renderable $title the title of this item.
     * @param string|renderable $content the content of this item.
     * @param string $addbefore identifier of the other item to add this before.
     */
    public function add_item_before(
        string $shortname,
        string|renderable $title,
        string|renderable $content,
        string $addbefore,
    ): void {
        $position = array_search($addbefore, array_keys($this->summarydata));
        if ($position !== false) {
            $this->insert_new_item_at_position($shortname, $title, $content, $position);
        } else {
            $this->insert_new_item_at_position($shortname, $title, $content, 0);
        }
    }

    /**
     * Add an item to the summary just after the given item.
     *
     * If that item is not present, then just add at the end.
     *
     * @param string $shortname unique identifier of this item (not displayed).
     * @param string|renderable $title the title of this item.
     * @param string|renderable $content the content of this item.
     * @param string $addafter identifier of the other item to add this before.
     */
    public function add_item_after(
        string $shortname,
        string|renderable $title,
        string|renderable $content,
        string $addafter,
    ): void {
        $position = array_search($addafter, array_keys($this->summarydata));
        if ($position !== false) {
            $this->insert_new_item_at_position($shortname, $title, $content, $position + 1);
        } else {
            $this->add_item($shortname, $title, $content);
        }
    }

    /**
     * Add an item to the summary just before the given position.
     *
     * @param string $shortname unique identifier of this item (not displayed).
     * @param string|renderable $title the title of this item.
     * @param string|renderable $content the content of this item.
     * @param int $position Numerical position to insert the item at. 0 means first.
     */
    protected function insert_new_item_at_position(
        string $shortname,
        string|renderable $title,
        string|renderable $content,
        int $position,
    ) {
        $this->summarydata = array_merge(
            array_slice($this->summarydata, 0, $position),
            [$shortname => ['title' => $title, 'content' => $content]],
            array_slice($this->summarydata, $position, count($this->summarydata)),
        );
    }

    /**
     * Remove an item, if present.
     *
     * @param string $shortname
     */
    public function remove_item(string $shortname): void {
        unset($this->summarydata[$shortname]);
    }

    /**
     * Filter the data held, to keep only the information with the given shortnames.
     *
     * @param array $shortnames items to keep.
     */
    public function filter_keeping_only(array $shortnames): void {
        foreach ($this->summarydata as $shortname => $rowdata) {
            if (!in_array($shortname, $shortnames)) {
                unset($this->summarydata[$shortname]);
            }
        }
    }

    /**
     * To aid conversion of old code. This converts the old array format into an instance of this class.
     *
     * @param array $items array of $shortname => [$title, $content].
     * @return static
     */
    public static function create_from_legacy_array(array $items): static {
        $summary = new static();
        foreach ($items as $shortname => $item) {
            $summary->add_item($shortname, $item['title'], $item['content']);
        }
        return $summary;
    }

    /**
     * Initialise an instance of this class for a particular examtest_testing attempt.
     *
     * @param examtest_testing_attempt $attemptobj the attempt to summarise.
     * @param display_options $options options for what can be seen.
     * @param int|null $pageforlinkingtootherattempts if null, no links to other attempsts will be created.
     *      If specified, the URL of this particular page of the attempt, otherwise
     *      the URL will go to the first page.  If -1, deduce $page from $slot.
     * @param bool|null $showall if true, the URL will be to review the entire attempt on one page,
     *      and $page will be ignored. If null, a sensible default will be chosen.
     * @return self summary information.
     */
    public static function create_for_attempt(
        examtest_testing_attempt $attemptobj,
        display_options $options,
        ?int $pageforlinkingtootherattempts = null,
        ?bool $showall = null,
    ): static {
        global $DB, $USER;
        $summary = new static();

        // Prepare summary information about the whole attempt.
        if (!$attemptobj->get_examtest_testing()->showuserpicture && $attemptobj->get_userid() != $USER->id) {
            // If showuserpicture is true, the picture is shown elsewhere, so don't repeat it.
            $student = $DB->get_record('user', ['id' => $attemptobj->get_userid()]);
            $userpicture = new user_picture($student);
            $userpicture->courseid = $attemptobj->get_courseid();
            $summary->add_item('user', $userpicture,
                new action_link(
                    new moodle_url('/user/view.php', ['id' => $student->id, 'course' => $attemptobj->get_courseid()]),
                    fullname($student, true),
                )
            );
        }

        if ($pageforlinkingtootherattempts !== null && $attemptobj->has_capability('examtest/testing:viewreports')) {
            $attemptlist = $attemptobj->links_to_other_attempts(
                $attemptobj->review_url(null, $pageforlinkingtootherattempts, $showall));
            if ($attemptlist) {
                $summary->add_item('attemptlist', get_string('attempts', 'examtest_testing'), $attemptlist);
            }
        }

        // Attempt state.
        $summary->add_item('state', get_string('attemptstate', 'examtest_testing'),
            examtest_testing_attempt::state_name($attemptobj->get_attempt()->state));

        // Timing information.
        $attempt = $attemptobj->get_attempt();
        $examtest_testing = $attemptobj->get_examtest_testing();
        $overtime = 0;

        if ($attempt->state == examtest_testing_attempt::FINISHED) {
            if ($timetaken = ($attempt->timefinish - $attempt->timestart)) {
                if ($examtest_testing->timelimit && $timetaken > ($examtest_testing->timelimit + 60)) {
                    $overtime = $timetaken - $examtest_testing->timelimit;
                    $overtime = format_time($overtime);
                }
                $timetaken = format_time($timetaken);
            } else {
                $timetaken = "-";
            }
        } else {
            $timetaken = get_string('unfinished', 'examtest_testing');
        }

        $summary->add_item('startedon', get_string('startedon', 'examtest_testing'), userdate($attempt->timestart));

        if ($attempt->state == examtest_testing_attempt::FINISHED) {
            $summary->add_item('completedon', get_string('completedon', 'examtest_testing'),
                userdate($attempt->timefinish));
            $summary->add_item('timetaken', get_string('attemptduration', 'examtest_testing'), $timetaken);
        }

        if (!empty($overtime)) {
            $summary->add_item('overdue', get_string('overdue', 'examtest_testing'), $overtime);
        }

        // Show marks (if the user is allowed to see marks at the moment).
        $grade = $summary->add_attempt_grades_if_appropriate($attemptobj, $options);

        // Any additional summary data from the behaviour.
        foreach ($attemptobj->get_additional_summary_data($options) as $shortname => $data) {
            $summary->add_item($shortname, $data['title'], $data['content']);
        }

        // Feedback if there is any, and the user is allowed to see it now.
        $feedback = $attemptobj->get_overall_feedback($grade);
        if ($options->overallfeedback && $feedback) {
            $summary->add_item('feedback', get_string('feedback', 'examtest_testing'), $feedback);
        }

        return $summary;
    }

    /**
     * Add the grade information to this summary information.
     *
     * This is a helper used by {@see create_for_attempt()}.
     *
     * @param examtest_testing_attempt $attemptobj the attempt to summarise.
     * @param display_options $options options for what can be seen.
     * @return float|null the overall attempt grade, if it exists, else null. Raw value, not formatted.
     */
    public function add_attempt_grades_if_appropriate(
        examtest_testing_attempt $attemptobj,
        display_options $options,
    ): ?float {
        $examtest_testing = $attemptobj->get_examtest_testing();
        $grade = examtest_testing_rescale_grade($attemptobj->get_sum_marks(), $examtest_testing, false);

        if ($options->marks < question_display_options::MARK_AND_MAX) {
            // User can't see grades.
            return $grade;
        }

        if (!examtest_testing_has_grades($examtest_testing) || $attemptobj->get_state() != examtest_testing_attempt::FINISHED) {
            // No grades to show.
            return $grade;
        }

        if (is_null($grade)) {
            // Attempt needs ot be graded.
            $this->add_item('grade', get_string('gradenoun'), examtest_testing_format_grade($examtest_testing, $grade));
            return $grade;
        }

        // Grades for extra grade items, if any.
        foreach ($attemptobj->get_grade_item_totals() as $gradeitemid => $gradeoutof) {
            $this->add_item('marks' . $gradeitemid, format_string($gradeoutof->name), $gradeoutof);
        }

        // Show raw marks only if they are different from the grade.
        if ($examtest_testing->grade != $examtest_testing->sumgrades) {
            $this->add_item('marks', get_string('marks', 'examtest_testing'),
                new grade_out_of($examtest_testing, $attemptobj->get_sum_marks(), $examtest_testing->sumgrades, style: grade_out_of::SHORT));
        }

        // Now the scaled grade.
        $this->add_item('grade', get_string('gradenoun'),
            new grade_out_of($examtest_testing, $grade, $examtest_testing->grade,
                style: abs($examtest_testing->grade - 100) < grade_calculator::ALMOST_ZERO ?
                    grade_out_of::NORMAL : grade_out_of::WITH_PERCENT));

        return $grade;
    }

    public function export_for_template(renderer_base $output): array {

        $templatecontext = [
            'hasitems' => !empty($this->summarydata),
            'items' => [],
        ];
        foreach ($this->summarydata as $item) {
            if ($item['title'] instanceof renderable) {
                $title = $output->render($item['title']);
            } else {
                $title = $item['title'];
            }

            if ($item['content'] instanceof renderable) {
                $content = $output->render($item['content']);
            } else {
                $content = $item['content'];
            }

            $templatecontext['items'][] = (object) ['title' => $title, 'content' => $content];
        }

        return $templatecontext;
    }

    public function get_template_name(renderer_base $renderer): string {
        // Only reason we are forced to implement this is that we want the examtest_testing renderer
        // passed to export_for_template, not a core_renderer.
        return 'examtest_testing/attempt_summary_information';
    }
}
