<?php
require_once __DIR__ . '/../../../../../config.php';

use exampractic_task\local\controller\exam_controller;

$id = required_param('id', PARAM_INT);
if ($id) {
    $PAGE->set_url('/mod/exam/practic/task/view.php', ['id' => $id]);
    if (!$cm = get_coursemodule_from_id('exam', $id, 0, false, MUST_EXIST)) {
        throw new \moodle_exception('invalidcoursemodule');
    }
}
$context = context_module::instance($cm->id);
$course = get_course($cm->course);

require_login($course);

$PAGE->set_cm($cm);
$PAGE->set_context($context);
$PAGE->set_heading($course->fullname);
$PAGE->set_title(get_string('tickets_management', 'exampractic_task'));

$PAGE->set_secondary_active_tab('modulepage');
$PAGE->set_secondary_navigation(true);
$PAGE->set_pagelayout('incourse');

$PAGE->activityheader->set_attrs([
    'hidecompletion' => true,
    'hideoverflow' => true,
    'title' => get_string('manage_tickets', 'exampractic_task'),
    'description' => ''
]);
if (has_capability('exampractic/task:manageexam', $context)) {
    exam_controller::output($cm, optional_param('action', '', PARAM_ALPHANUMEXT));
} else {
    exam_controller::output($cm, optional_param('action', 'st_ticket', PARAM_ALPHANUMEXT));
}