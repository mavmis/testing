<?php
/**
 * exam external API
 *
 * @package    exampractic_task
 * @category   external
 * @copyright  2017 Juan Leyva <juan@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @since      Moodle 3.3
 */

use core_course\external\helper_for_get_mods_by_courses;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use core_external\external_warnings;
use core_external\util;

/**
 * exam external functions
 *
 * @package    exampractic_task
 * @category   external
 * @copyright  2017 Juan Leyva <juan@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @since      Moodle 3.3
 */
class exampractic_task_external extends external_api {

    /**
     * Describes the parameters for get_exams_by_courses.
     *
     * @return external_function_parameters
     * @since Moodle 3.3
     */
    public static function get_exams_by_courses_parameters() {
        return new external_function_parameters (
            array(
                'courseids' => new external_multiple_structure(
                    new external_value(PARAM_INT, 'Course id'), 'Array of course ids', VALUE_DEFAULT, array()
                ),
            )
        );
    }

    /**
     * Returns a list of exams in a provided list of courses.
     * If no list is provided all exams that the user can view will be returned.
     *
     * @param array $courseids course ids
     * @return array of warnings and exams
     * @since Moodle 3.3
     */
    public static function get_exams_by_courses($courseids = array()) {

        $warnings = array();
        $returnedexams = array();

        $params = array(
            'courseids' => $courseids,
        );
        $params = self::validate_parameters(self::get_exams_by_courses_parameters(), $params);

        $mycourses = array();
        if (empty($params['courseids'])) {
            $mycourses = enrol_get_my_courses();
            $params['courseids'] = array_keys($mycourses);
        }

        // Ensure there are courseids to loop through.
        if (!empty($params['courseids'])) {

            list($courses, $warnings) = util::validate_courses($params['courseids'], $mycourses);

            // Get the exams in this course, this function checks users visibility permissions.
            // We can avoid then additional validate_context calls.
            $exams = get_all_instances_in_courses("exam", $courses);
            foreach ($exams as $exam) {
                helper_for_get_mods_by_courses::format_name_and_intro($exam, 'mod_exam');
                $returnedexams[] = $exam;
            }
        }

        $result = array(
            'exams' => $returnedexams,
            'warnings' => $warnings
        );
        return $result;
    }

    /**
     * Describes the get_exams_by_courses return value.
     *
     * @return external_single_structure
     * @since Moodle 3.3
     */
    public static function get_exams_by_courses_returns() {
        return new external_single_structure(
            array(
                'exams' => new external_multiple_structure(
                    new external_single_structure(array_merge(
                        helper_for_get_mods_by_courses::standard_coursemodule_elements_returns(),
                        [
                            'timemodified' => new external_value(PARAM_INT, 'Last time the exam was modified'),
                        ]
                    ))
                ),
                'warnings' => new external_warnings(),
            )
        );
    }
}
