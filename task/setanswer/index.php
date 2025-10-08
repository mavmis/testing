<?php
// Присоединяем конфиг для определения moodle
require_once(__DIR__ . '/../../../../../config.php');
// Форма отображения для пользователя
require_once($CFG->dirroot . '/mod/exam/practic/task/answerform.php');

use exampractic_task\model\exam_model;

$context = \context_module::instance(required_param('cmid', PARAM_INT));
$tid = required_param('tid', PARAM_INT);
$cmid = required_param('cmid', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'exam');
if (!$cm) {
    throw new moodle_exception('invalidcoursemodule');
}

if (!exam_model::is_user_in_ticket($USER->id, $tid, $course->id)) {
    throw new moodle_exception('notauthorized_in_ticket', 'exam');
}
$PAGE->set_context($context);
$PAGE->set_cm($cm);
$PAGE->set_course($course);
$PAGE->set_url('/mod/exam/practic/task/setanswer/');

// Экземпляр формы.
$form = new exampractic_task\form\exam_edit_form();

if ($form->is_cancelled()) {
    redirect(
        new \moodle_url(
            '/mod/exam/practic/task/view.php',
            array('id' => optional_param('id', 0, PARAM_INT)))
        ,
        "Ответ не добавлен"
    );
} elseif ($data = $form->get_data()) {
    $data->examtaskid = $cm->instance;
    $data->ticketid = $tid;
    $data->course = $course;
    $data->cm = $cm;
    $data->userid = exam_model::get_userid();
    $data->answer = $data->textanswer['text'];
    $data->answerformat = $data->textanswer['format'];

    require_once($CFG->dirroot . '/mod/exam/practic/task/lib.php');

    global $DB;

    $existing = exam_model::get_answer($data->examtaskid, $USER->id);

    $id = null;
    if ($existing) {
        $data->id = $existing->id;
        $id = task_answer_update_instance($data);
    } else {
        $data->attempt = 1;
        $id = task_answer_add_instance($data);
    }
}
redirect(
    new moodle_url('/mod/exam/view.php',
        array(
            'id' => $cmid
        )
    ),
    "Ответ добавлен",
    2
);