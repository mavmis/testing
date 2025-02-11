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
 * examtest_testing external functions and service definitions.
 *
 * @package    examtest_testing
 * @category   external
 * @copyright  2016 Juan Leyva <juan@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @since      Moodle 3.1
 */

defined('MOODLE_INTERNAL') || die;

$functions = [

    'examtest_testing_get_examtest_testingzes_by_courses' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'get_examtest_testingzes_by_courses',
        'description'   => 'Returns a list of examtest_testingzes in a provided list of courses,
                            if no list is provided all examtest_testingzes that the user can view will be returned.',
        'type'          => 'read',
        'capabilities'  => 'examtest/testing:view',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_view_examtest_testing' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'view_examtest_testing',
        'description'   => 'Trigger the course module viewed event and update the module completion status.',
        'type'          => 'write',
        'capabilities'  => 'examtest/testing:view',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_get_user_attempts' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'get_user_attempts',
        'description'   => 'Return a list of attempts for the given examtest_testing and user.',
        'type'          => 'read',
        'capabilities'  => 'examtest/testing:view',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_get_user_best_grade' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'get_user_best_grade',
        'description'   => 'Get the best current grade for the given user on a examtest_testing.',
        'type'          => 'read',
        'capabilities'  => 'examtest/testing:view',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_get_combined_review_options' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'get_combined_review_options',
        'description'   => 'Combines the review options from a number of different examtest_testing attempts.',
        'type'          => 'read',
        'capabilities'  => 'examtest/testing:view',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_start_attempt' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'start_attempt',
        'description'   => 'Starts a new attempt at a examtest_testing.',
        'type'          => 'write',
        'capabilities'  => 'examtest/testing:attempt',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_get_attempt_data' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'get_attempt_data',
        'description'   => 'Returns information for the given attempt page for a examtest_testing attempt in progress.',
        'type'          => 'read',
        'capabilities'  => 'examtest/testing:attempt',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_get_attempt_summary' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'get_attempt_summary',
        'description'   => 'Returns a summary of a examtest_testing attempt before it is submitted.',
        'type'          => 'read',
        'capabilities'  => 'examtest/testing:attempt',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_save_attempt' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'save_attempt',
        'description'   => 'Processes save requests during the examtest_testing.
                            This function is intended for the examtest_testing auto-save feature.',
        'type'          => 'write',
        'capabilities'  => 'examtest/testing:attempt',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_process_attempt' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'process_attempt',
        'description'   => 'Process responses during an attempt at a examtest_testing and also deals with attempts finishing.',
        'type'          => 'write',
        'capabilities'  => 'examtest/testing:attempt',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_get_attempt_review' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'get_attempt_review',
        'description'   => 'Returns review information for the given finished attempt, can be used by users or teachers.',
        'type'          => 'read',
        'capabilities'  => 'examtest/testing:reviewmyattempts',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_view_attempt' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'view_attempt',
        'description'   => 'Trigger the attempt viewed event.',
        'type'          => 'write',
        'capabilities'  => 'examtest/testing:attempt',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_view_attempt_summary' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'view_attempt_summary',
        'description'   => 'Trigger the attempt summary viewed event.',
        'type'          => 'write',
        'capabilities'  => 'examtest/testing:attempt',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_view_attempt_review' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'view_attempt_review',
        'description'   => 'Trigger the attempt reviewed event.',
        'type'          => 'write',
        'capabilities'  => 'examtest/testing:reviewmyattempts',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_get_examtest_testing_feedback_for_grade' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'get_examtest_testing_feedback_for_grade',
        'description'   => 'Get the feedback text that should be show to a student who got the given grade in the given examtest_testing.',
        'type'          => 'read',
        'capabilities'  => 'examtest/testing:view',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_get_examtest_testing_access_information' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'get_examtest_testing_access_information',
        'description'   => 'Return access information for a given examtest_testing.',
        'type'          => 'read',
        'capabilities'  => 'examtest/testing:view',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_get_attempt_access_information' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'get_attempt_access_information',
        'description'   => 'Return access information for a given attempt in a examtest_testing.',
        'type'          => 'read',
        'capabilities'  => 'examtest/testing:view',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_get_examtest_testing_required_qtypes' => [
        'classname'     => 'examtest_testing_external',
        'methodname'    => 'get_examtest_testing_required_qtypes',
        'description'   => 'Return the potential question types that would be required for a given examtest_testing.',
        'type'          => 'read',
        'capabilities'  => 'examtest/testing:view',
        'services'      => [MOODLE_OFFICIAL_MOBILE_SERVICE]
    ],

    'examtest_testing_set_question_version' => [
        'classname'     => 'examtest_testing\external\submit_question_version',
        'description'   => 'Set the version of question that would be required for a given examtest_testing.',
        'type'          => 'write',
        'capabilities'  => 'examtest/testing:view',
        'ajax'          => true,
    ],

    'examtest_testing_reopen_attempt' => [
        'classname' => 'examtest_testing\external\reopen_attempt',
        'description' => 'Re-open an attempt that is currently in the never submitted state.',
        'type' => 'write',
        'capabilities' => 'examtest/testing:reopenattempts',
        'ajax' => true,
    ],

    'examtest_testing_get_reopen_attempt_confirmation' => [
        'classname' => 'examtest_testing\external\get_reopen_attempt_confirmation',
        'description' => 'Verify it is OK to re-open a given examtest_testing attempt, and if so, return a suitable confirmation message.',
        'type' => 'read',
        'capabilities' => 'examtest/testing:reopenattempts',
        'ajax' => true,
    ],

    'examtest_testing_add_random_questions' => [
        'classname'     => 'examtest_testing\external\add_random_questions',
        'description'   => 'Add a number of random questions to a examtest_testing.',
        'type'          => 'write',
        'capabilities'  => 'examtest/testing:manage',
        'ajax'          => true,
    ],

    'examtest_testing_update_filter_condition' => [
        'classname'     => 'examtest_testing\external\update_filter_condition',
        'description'   => 'Update filter condition for a random question slot.',
        'type'          => 'write',
        'capabilities'  => 'examtest/testing:manage',
        'ajax'          => true,
    ],

    'examtest_testing_save_overrides' => [
        'classname'     => 'examtest_testing\external\save_overrides',
        'description'   => 'Update or insert examtest_testing overrides',
        'type'          => 'write',
        'capabilities'  => 'examtest/testing:manageoverrides',
        'ajax'          => true,
    ],

    'examtest_testing_delete_overrides' => [
        'classname'     => 'examtest_testing\external\delete_overrides',
        'description'   => 'Delete examtest_testing overrides',
        'type'          => 'write',
        'capabilities'  => 'examtest/testing:manageoverrides',
        'ajax'          => true,
    ],

    'examtest_testing_get_overrides' => [
        'classname'     => 'examtest_testing\external\get_overrides',
        'description'   => 'Get examtest_testing overrides',
        'type'          => 'read',
        'capabilities'  => 'examtest/testing:manageoverrides',
        'ajax'          => true,
    ],

    'examtest_testing_create_grade_items' => [
        'classname' => 'examtest_testing\external\create_grade_items',
        'description' => 'Create examtest_testing grade items. All grade items must belong to the same examtest_testing.',
        'type' => 'write',
        'capabilities' => 'examtest/testing:manage',
        'ajax' => true,
    ],

    'examtest_testing_delete_grade_items' => [
        'classname' => 'examtest_testing\external\delete_grade_items',
        'description' => 'Delete examtest_testing grade items. All grade items must belong to the same examtest_testing.',
        'type' => 'write',
        'capabilities' => 'examtest/testing:manage',
        'ajax' => true,
    ],

    'examtest_testing_update_grade_items' => [
        'classname' => 'examtest_testing\external\update_grade_items',
        'description' => 'Update examtest_testing grade items. All grade items must belong to the same examtest_testing.',
        'type' => 'write',
        'capabilities' => 'examtest/testing:manage',
        'ajax' => true,
    ],

    'examtest_testing_update_slots' => [
        'classname' => 'examtest_testing\external\update_slots',
        'description' => 'Update the properties of slots in a examtest_testing. All slots must belong to the same examtest_testing.',
        'type' => 'write',
        'capabilities' => 'examtest/testing:manage',
        'ajax' => true,
    ],

    'examtest_testing_get_edit_grading_page_data' => [
        'classname' => 'examtest_testing\external\get_edit_grading_page_data',
        'description' => 'Get the data required to re-render the examtest_testing grading setup page',
        'type' => 'read',
        'capabilities' => 'examtest/testing:manage',
        'ajax' => true,
    ],

    'examtest_testing_create_grade_item_per_section' => [
        'classname' => 'examtest_testing\external\create_grade_item_per_section',
        'description' => 'For a examtest_testing with no grade items yet, create a grade item for each section, with the questions in that section assigned.',
        'type' => 'write',
        'capabilities' => 'examtest/testing:manage',
        'ajax' => true,
    ],
];
