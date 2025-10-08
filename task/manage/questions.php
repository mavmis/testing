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
require_login($course, false, $cm);

$PAGE->set_context($context);
$PAGE->set_heading($course->fullname);
$PAGE->set_title(get_string('tickets_management', 'exampractic_task'));

$PAGE->activityheader->set_attrs([
    'hidecompletion' => true,
    'title' => get_string('create_question', 'exampractic_task'),
    'description' => ''
]);

require_once($CFG->dirroot . '/mod/exam/practic/task/manage/questionsform.php');

$mform = new exam_question_form(new \moodle_url('/mod/exam/practic/task/manage/', ['id' => $id, 'action' => 'add_question']));

// Отображение формы.
echo $OUTPUT->header();
$mform->display();
echo $OUTPUT->footer();
