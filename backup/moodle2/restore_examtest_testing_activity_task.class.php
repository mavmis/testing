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
 * @package    examtest_testing
 * @subpackage backup-moodle2
 * @copyright  2010 onwards Eloy Lafuente (stronk7) {@link http://stronk7.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/exam/test/testing/backup/moodle2/restore_examtest_testing_stepslib.php');


/**
 * examtest_testing restore task that provides all the settings and steps to perform one
 * complete restore of the activity
 *
 * @copyright  2010 onwards Eloy Lafuente (stronk7) {@link http://stronk7.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_examtest_testing_activity_task extends restore_activity_task {

    /**
     * Define (add) particular settings this activity can have
     */
    protected function define_my_settings() {
        // No particular settings for this activity.
    }

    /**
     * Define (add) particular steps this activity can have
     */
    protected function define_my_steps() {
        // examtest_testing only has one structure step.
        $this->add_step(new restore_examtest_testing_activity_structure_step('examtest_testing_structure', 'examtest_testing.xml'));
    }

    /**
     * Define the contents in the activity that must be
     * processed by the link decoder
     */
    public static function define_decode_contents() {
        $contents = [];

        $contents[] = new restore_decode_content('examtest_testing', ['intro'], 'examtest_testing');
        $contents[] = new restore_decode_content('examtest_testing_feedback',
                ['feedbacktext'], 'examtest_testing_feedback');

        return $contents;
    }

    /**
     * Define the decoding rules for links belonging
     * to the activity to be executed by the link decoder
     */
    public static function define_decode_rules() {
        $rules = [];

        $rules[] = new restore_decode_rule('EXAMTEST_TESTINGVIEWBYID',
                '/mod/exam/test/testing/view.php?id=$1', 'course_module');
        $rules[] = new restore_decode_rule('EXAMTEST_TESTINGVIEWBYQ',
                '/mod/exam/test/testing/view.php?q=$1', 'examtest_testing');
        $rules[] = new restore_decode_rule('EXAMTEST_TESTINGINDEX',
                '/mod/exam/test/testing/index.php?id=$1', 'course');

        return $rules;

    }

    /**
     * Define the restore log rules that will be applied
     * by the {@link restore_logs_processor} when restoring
     * examtest_testing logs. It must return one array
     * of {@link restore_log_rule} objects
     */
    public static function define_restore_log_rules() {
        $rules = [];

        $rules[] = new restore_log_rule('examtest_testing', 'add',
                'view.php?id={course_module}', '{examtest_testing}');
        $rules[] = new restore_log_rule('examtest_testing', 'update',
                'view.php?id={course_module}', '{examtest_testing}');
        $rules[] = new restore_log_rule('examtest_testing', 'view',
                'view.php?id={course_module}', '{examtest_testing}');
        $rules[] = new restore_log_rule('examtest_testing', 'preview',
                'view.php?id={course_module}', '{examtest_testing}');
        $rules[] = new restore_log_rule('examtest_testing', 'report',
                'report.php?id={course_module}', '{examtest_testing}');
        $rules[] = new restore_log_rule('examtest_testing', 'editquestions',
                'view.php?id={course_module}', '{examtest_testing}');
        $rules[] = new restore_log_rule('examtest_testing', 'delete attempt',
                'report.php?id={course_module}', '[oldattempt]');
        $rules[] = new restore_log_rule('examtest_testing', 'edit override',
                'overrideedit.php?id={examtest_testing_override}', '{examtest_testing}');
        $rules[] = new restore_log_rule('examtest_testing', 'delete override',
                'overrides.php.php?cmid={course_module}', '{examtest_testing}');
        $rules[] = new restore_log_rule('examtest_testing', 'addcategory',
                'view.php?id={course_module}', '{question_category}');
        $rules[] = new restore_log_rule('examtest_testing', 'view summary',
                'summary.php?attempt={examtest_testing_attempt}', '{examtest_testing}');
        $rules[] = new restore_log_rule('examtest_testing', 'manualgrade',
                'comment.php?attempt={examtest_testing_attempt}&question={question}', '{examtest_testing}');
        $rules[] = new restore_log_rule('examtest_testing', 'manualgrading',
                'report.php?mode=grading&q={examtest_testing}', '{examtest_testing}');
        // All the ones calling to review.php have two rules to handle both old and new urls
        // in any case they are always converted to new urls on restore.
        // TODO: In Moodle 2.x (x >= 5) kill the old rules.
        // Note we are using the 'examtest_testing_attempt' mapping because that is the
        // one containing the examtest_testing_attempt->ids old an new for examtest_testing-attempt.
        $rules[] = new restore_log_rule('examtest_testing', 'attempt',
                'review.php?id={course_module}&attempt={examtest_testing_attempt}', '{examtest_testing}',
                null, null, 'review.php?attempt={examtest_testing_attempt}');
        $rules[] = new restore_log_rule('examtest_testing', 'attempt',
                'review.php?attempt={examtest_testing_attempt}', '{examtest_testing}',
                null, null, 'review.php?attempt={examtest_testing_attempt}');
        // Old an new for examtest_testing-submit.
        $rules[] = new restore_log_rule('examtest_testing', 'submit',
                'review.php?id={course_module}&attempt={examtest_testing_attempt}', '{examtest_testing}',
                null, null, 'review.php?attempt={examtest_testing_attempt}');
        $rules[] = new restore_log_rule('examtest_testing', 'submit',
                'review.php?attempt={examtest_testing_attempt}', '{examtest_testing}');
        // Old an new for examtest_testing-review.
        $rules[] = new restore_log_rule('examtest_testing', 'review',
                'review.php?id={course_module}&attempt={examtest_testing_attempt}', '{examtest_testing}',
                null, null, 'review.php?attempt={examtest_testing_attempt}');
        $rules[] = new restore_log_rule('examtest_testing', 'review',
                'review.php?attempt={examtest_testing_attempt}', '{examtest_testing}');
        // Old an new for examtest_testing-start attemp.
        $rules[] = new restore_log_rule('examtest_testing', 'start attempt',
                'review.php?id={course_module}&attempt={examtest_testing_attempt}', '{examtest_testing}',
                null, null, 'review.php?attempt={examtest_testing_attempt}');
        $rules[] = new restore_log_rule('examtest_testing', 'start attempt',
                'review.php?attempt={examtest_testing_attempt}', '{examtest_testing}');
        // Old an new for examtest_testing-close attemp.
        $rules[] = new restore_log_rule('examtest_testing', 'close attempt',
                'review.php?id={course_module}&attempt={examtest_testing_attempt}', '{examtest_testing}',
                null, null, 'review.php?attempt={examtest_testing_attempt}');
        $rules[] = new restore_log_rule('examtest_testing', 'close attempt',
                'review.php?attempt={examtest_testing_attempt}', '{examtest_testing}');
        // Old an new for examtest_testing-continue attempt.
        $rules[] = new restore_log_rule('examtest_testing', 'continue attempt',
                'review.php?id={course_module}&attempt={examtest_testing_attempt}', '{examtest_testing}',
                null, null, 'review.php?attempt={examtest_testing_attempt}');
        $rules[] = new restore_log_rule('examtest_testing', 'continue attempt',
                'review.php?attempt={examtest_testing_attempt}', '{examtest_testing}');
        // Old an new for examtest_testing-continue attemp.
        $rules[] = new restore_log_rule('examtest_testing', 'continue attemp',
                'review.php?id={course_module}&attempt={examtest_testing_attempt}', '{examtest_testing}',
                null, 'continue attempt', 'review.php?attempt={examtest_testing_attempt}');
        $rules[] = new restore_log_rule('examtest_testing', 'continue attemp',
                'review.php?attempt={examtest_testing_attempt}', '{examtest_testing}',
                null, 'continue attempt');

        return $rules;
    }

    /**
     * Define the restore log rules that will be applied
     * by the {@link restore_logs_processor} when restoring
     * course logs. It must return one array
     * of {@link restore_log_rule} objects
     *
     * Note this rules are applied when restoring course logs
     * by the restore final task, but are defined here at
     * activity level. All them are rules not linked to any module instance (cmid = 0)
     */
    public static function define_restore_log_rules_for_course() {
        $rules = [];

        $rules[] = new restore_log_rule('examtest_testing', 'view all', 'index.php?id={course}', null);

        return $rules;
    }
}
