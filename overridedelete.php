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
 * This page handles deleting examtest_testing overrides
 *
 * @package    examtest_testing
 * @copyright  2010 Matt Petro
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use examtest_testing\form\edit_override_form;
use examtest_testing\examtest_testing_settings;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot.'/mod/exam/test/testing/lib.php');
require_once($CFG->dirroot.'/mod/exam/test/testing/locallib.php');

$overrideid = required_param('id', PARAM_INT);
$confirm = optional_param('confirm', false, PARAM_BOOL);

$override = $DB->get_record('examtest_testing_overrides', ['id' => $overrideid], '*', MUST_EXIST);
$examtest_testingobj = examtest_testing_settings::create($override->examtest_testing);
$examtest_testing = $examtest_testingobj->get_examtest_testing();
$cm = $examtest_testingobj->get_cm();
$course = $examtest_testingobj->get_course();
$context = $examtest_testingobj->get_context();
$manager = $examtest_testingobj->get_override_manager();

require_login($course, false, $cm);

// Check the user has the required capabilities to modify an override.
$manager->require_manage_capability();
if (!$manager->can_view_override($override, $course, $cm)) {
    throw new \moodle_exception('invalidoverrideid', 'examtest_testing');
}

$url = new moodle_url('/mod/exam/test/testing/overridedelete.php', ['id' => $override->id]);
$confirmurl = new moodle_url($url, ['id' => $override->id, 'confirm' => 1]);
$cancelurl = new moodle_url('/mod/exam/test/testing/overrides.php', ['cmid' => $cm->id]);

if (!empty($override->userid)) {
    $cancelurl->param('mode', 'user');
}

// If confirm is set (PARAM_BOOL) then we have confirmation of intention to delete.
if ($confirm) {
    require_sesskey();
    $manager->delete_overrides(overrides: [$override]);
    redirect($cancelurl);
}

// Prepare the page to show the confirmation form.
$stroverride = get_string('override', 'examtest_testing');
$title = get_string('deletecheck', null, $stroverride);

$PAGE->set_url($url);
$PAGE->set_pagelayout('admin');
$PAGE->add_body_class('limitedwidth');
$PAGE->navbar->add($title);
$PAGE->set_title($title);
$PAGE->set_heading($course->fullname);
$PAGE->activityheader->set_attrs([
    "title" => format_string($examtest_testing->name, true, ['context' => $context]),
    "description" => "",
    "hidecompletion" => true
]);
echo $OUTPUT->header();

if ($override->groupid) {
    $group = $DB->get_record('groups', ['id' => $override->groupid], 'id, name');
    $confirmstr = get_string("overridedeletegroupsure", "examtest_testing", format_string($group->name, true, ['context' => $context]));
} else {
    $user = $DB->get_record('user', ['id' => $override->userid]);
    profile_load_custom_fields($user);

    $confirmstr = get_string('overridedeleteusersure', 'examtest_testing',
            edit_override_form::display_user_name($user,
                    \core_user\fields::get_identity_fields($context)));
}

echo $OUTPUT->confirm($confirmstr, $confirmurl, $cancelurl);

echo $OUTPUT->footer();
