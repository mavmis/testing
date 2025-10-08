<?php
/***
 * Обработка POST запроса с дальнейшим редиректом в главную
 */

require_once(__DIR__ . '/../../../../../config.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = optional_param('token', null, PARAM_TEXT);
    $userid = optional_param('userid', null, PARAM_INT);
    $grade = optional_param('grade', null, PARAM_INT);

    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    $received_token = base64_decode($token);
    list($payload, $signature) = explode('.', $received_token);


    $expected_signature = hash_hmac('sha256', $payload, 'mod_exam');
    if (!hash_equals($expected_signature, $signature)) {
        throw new moodle_exception('invalidtoken', 'exampractic_task',);
    }

    $data = json_decode($payload, true);

    global $DB;
    $cm = get_coursemodule_from_instance("exam", $data['cm']['instance'], $data['cm']['course'], true);
    $course = $DB->get_record('course', array('id' => $data['cm']['course']), '*', MUST_EXIST);
    $context = context_module::instance($cm->id);

    require_login($course, true, $cm);

    $grades = array(
        'userid' => $userid,
        'rawgrade' => $grade
    );

    grade_update(
        'mod/exam',
        $course->id,
        'mod',
        'exam',
        $cm->instance,
        0,
        $grades
    );


    redirect(new moodle_url('/mod/exam/practic/task/view.php?id=' . $cm->id), 'Оценка успешно поставлена', 1);

} else {
    redirect(new moodle_url('/'), 'Перенаправление...', 1);
}