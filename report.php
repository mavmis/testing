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
 * This script controls the display of the examtest_testing reports.
 *
 * @package   examtest_testing
 * @copyright 1999 onwards Martin Dougiamas  {@link http://moodle.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use examtest_testing\examtest_testing_settings;

define('NO_OUTPUT_BUFFERING', true);

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');
require_once($CFG->dirroot . '/mod/exam/test/testing/report/reportlib.php');

$id = optional_param('id', 0, PARAM_INT);
$q = optional_param('q', 0, PARAM_INT);
$mode = optional_param('mode', '', PARAM_ALPHA);

if ($id) {
    $examtest_testingobj = examtest_testing_settings::create_for_cmid($id);
} else {
    $examtest_testingobj = examtest_testing_settings::create($q);
}
$examtest_testing = $examtest_testingobj->get_examtest_testing();
$cm = $examtest_testingobj->get_cm();
$course = $examtest_testingobj->get_course();

$url = new moodle_url('/mod/exam/test/testing/report.php', ['id' => $cm->id]);
if ($mode !== '') {
    $url->param('mode', $mode);
}
$PAGE->set_url($url);

require_login($course, false, $cm);
$PAGE->set_pagelayout('report');
$PAGE->activityheader->disable();
$reportlist = examtest_testing_report_list($examtest_testingobj->get_context());
if (empty($reportlist)) {
    throw new \moodle_exception('erroraccessingreport', 'examtest_testing');
}

// Validate the requested report name.
if ($mode == '') {
    // Default to first accessible report and redirect.
    $url->param('mode', reset($reportlist));
    redirect($url);
} else if (!in_array($mode, $reportlist)) {
    throw new \moodle_exception('erroraccessingreport', 'examtest_testing');
}
if (!is_readable("report/$mode/report.php")) {
    throw new \moodle_exception('reportnotfound', 'examtest_testing', '', $mode);
}

// Open the selected examtest_testing report and display it.
$file = $CFG->dirroot . '/mod/exam/test/testing/report/' . $mode . '/report.php';
if (is_readable($file)) {
    include_once($file);
}
$reportclassname = 'examtest_testing_' . $mode . '_report';
if (!class_exists($reportclassname)) {
    throw new \moodle_exception('preprocesserror', 'examtest_testing');
}

$report = new $reportclassname();
$report->display($examtest_testing, $cm, $course);

// Print footer.
echo $OUTPUT->footer();

// Log that this report was viewed.
$params = [
    'context' => $examtest_testingobj->get_context(),
    'other' => [
        'examtest_testingid' => $examtest_testing->id,
        'reportname' => $mode
    ]
];
$event = \examtest_testing\event\report_viewed::create($params);
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('examtest_testing', $examtest_testing);
$event->trigger();
