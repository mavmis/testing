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
 * This file contains mappings for classes that have been renamed.
 *
 * @package examtest_testing
 * @copyright 2022 The Open University
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$renamedclasses = [
    // Since Moodle 4.1.
    'examtest_testing\local\views\secondary' => 'examtest_testing\navigation\views\secondary',
    // Since Moodle 4.2.
    'examtest_testing_display_options' => 'examtest_testing\question\display_options',
    'qubaids_for_examtest_testing' => 'examtest_testing\question\qubaids_for_examtest_testing',
    'qubaids_for_examtest_testing_user' => 'examtest_testing\question\qubaids_for_examtest_testing_user',
    'examtest_testing_admin_setting_browsersecurity' => 'examtest_testing\admin\browser_security_setting',
    'examtest_testing_admin_setting_grademethod' => 'examtest_testing\admin\grade_method_setting',
    'examtest_testing_admin_setting_overduehandling' => 'examtest_testing\admin\overdue_handling_setting',
    'examtest_testing_admin_review_setting' => 'examtest_testing\admin\review_setting',
    'examtest_testing_admin_setting_user_image' => 'examtest_testing\admin\user_image_setting',
    'examtest_testing\adminpresets\adminpresets_examtest_testing_admin_setting_browsersecurity' =>
            'examtest_testing\adminpresets\adminpresets_browser_security_setting',
    'examtest_testing\adminpresets\adminpresets_examtest_testing_admin_setting_grademethod' =>
            'examtest_testing\adminpresets\adminpresets_grade_method_setting',
    'examtest_testing\adminpresets\adminpresets_examtest_testing_admin_setting_overduehandling' =>
            'examtest_testing\adminpresets\adminpresets_overdue_handling_setting',
    'examtest_testing\adminpresets\adminpresets_examtest_testing_admin_review_setting' =>
            'examtest_testing\adminpresets\adminpresets_review_setting',
    'examtest_testing\adminpresets\adminpresets_examtest_testing_admin_setting_user_image' =>
            'examtest_testing\adminpresets\adminpresets_user_image_setting',
    'examtest_testing_default_report' => 'examtest_testing\local\reports\report_base',
    'examtest_testing_attempts_report' => 'examtest_testing\local\reports\attempts_report',
    'examtest_testing_attempts_report_form' => 'examtest_testing\local\reports\attempts_report_options_form',
    'examtest_testing_attempts_report_options' => 'examtest_testing\local\reports\attempts_report_options',
    'examtest_testing_attempts_report_table' => 'examtest_testing\local\reports\attempts_report_table',
    'examtest_testing_access_manager' => 'examtest_testing\access_manager',
    'examtest_testing_preflight_check_form' => 'examtest_testing\form\preflight_check_form',
    'examtest_testing_override_form' => 'examtest_testing\form\edit_override_form',
    'examtest_testing_access_rule_base' => 'examtest_testing\local\access_rule_base',
    'examtest_testing_add_random_form' => 'examtest_testing\form\add_random_form',
    'examtest_testing_links_to_other_attempts' => 'examtest_testing\output\links_to_other_attempts',
    'examtest_testing_view_object' => 'examtest_testing\output\view_page',
    'examtest_testing_renderer' => 'examtest_testing\output\renderer',
    'examtest_testing_nav_question_button' => 'examtest_testing\output\navigation_question_button',
    'examtest_testing_nav_section_heading' => 'examtest_testing\output\navigation_section_heading',
    'examtest_testing_nav_panel_base' => 'examtest_testing\output\navigation_panel_base',
    'examtest_testing_attempt_nav_panel' => 'examtest_testing\output\navigation_panel_attempt',
    'examtest_testing_review_nav_panel' => 'examtest_testing\output\navigation_panel_review',
    'examtest_testing_attempt' => 'examtest_testing\examtest_testing_attempt',
    'examtest_testing' => 'examtest_testing\examtest_testing_settings',
];
