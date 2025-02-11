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
 * Rest endpoint for ajax editing for paging operations on the examtest_testing structure.
 *
 * @package   examtest_testing
 * @copyright 2014 The Open University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use examtest_testing\examtest_testing_settings;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

$examtest_testingid = required_param('examtest_testingid', PARAM_INT);
$slotnumber = required_param('slot', PARAM_INT);
$repagtype = required_param('repag', PARAM_INT);

require_sesskey();
$examtest_testingobj = examtest_testing_settings::create($examtest_testingid);
require_login($examtest_testingobj->get_course(), false, $examtest_testingobj->get_cm());
require_capability('examtest/testing:manage', $examtest_testingobj->get_context());
if (examtest_testing_has_attempts($examtest_testingid)) {
    $reportlink = examtest_testing_attempt_summary_link_to_reports($examtest_testingobj->get_examtest_testing(),
                    $examtest_testingobj->get_cm(), $examtest_testingobj->get_context());
    throw new \moodle_exception('cannoteditafterattempts', 'examtest_testing',
            new moodle_url('/mod/exam/test/testing/edit.php', ['cmid' => $examtest_testingobj->get_cmid()]), $reportlink);
}

$slotnumber++;
$repage = new \examtest_testing\repaginate($examtest_testingid);
$repage->repaginate_slots($slotnumber, $repagtype);

$structure = $examtest_testingobj->get_structure();
$slots = $structure->refresh_page_numbers_and_update_db();

redirect(new moodle_url('edit.php', ['cmid' => $examtest_testingobj->get_cmid()]));
