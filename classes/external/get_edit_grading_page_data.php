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

namespace examtest_testing\external;

use core_external\external_api;
use core_external\external_description;
use core_external\external_function_parameters;
use core_external\external_value;
use Exception;
use html_writer;
use examtest_testing\output\edit_grading_page;
use examtest_testing\examtest_testing_attempt;
use examtest_testing\examtest_testing_settings;
use moodle_exception;

/**
 * Web service to get the data required o re-render the examtest_testing grading setup page.
 *
 * The use must have the 'examtest/testing:manage' capability.
 *
 * @package    examtest_testing
 * @copyright  2023 The Open University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_edit_grading_page_data extends external_api {

    /**
     * Declare the method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'examtest_testingid' => new external_value(PARAM_INT, 'The examtest_testing for which to return the data.'),
        ]);
    }

    /**
     * Check a examtest_testing attempt state, and return a confirmation message method implementation.
     *
     * @param int $examtest_testingid the examtest_testing for which to return the data.
     * @return string a suitable confirmation message (HTML), if the attempt is suitable to be reopened.
     * @throws Exception an appropriate exception if the attempt cannot be reopened now.
     */
    public static function execute(int $examtest_testingid): string {
        global $PAGE;

        [
            'examtest_testingid' => $examtest_testingid,
        ] = self::validate_parameters(self::execute_parameters(), [
            'examtest_testingid' => $examtest_testingid,
        ]);

        // Check the request is valid.
        $examtest_testingobj = examtest_testing_settings::create($examtest_testingid);
        require_capability('examtest/testing:manage', $examtest_testingobj->get_context());
        self::validate_context($examtest_testingobj->get_context());

        $structure = $examtest_testingobj->get_structure();
        $editpage = new edit_grading_page($structure);
        return json_encode($editpage->export_for_template($PAGE->get_renderer('core')));
    }

    /**
     * Define the webservice response.
     *
     * @return external_description
     */
    public static function execute_returns(): external_description {
        return new external_value(PARAM_RAW, 'JSON-encoded data required to render the examtest_testing/edit_grading_page template.');
    }
}
