<?php
/**
 * exam module
 *
 * @package mod_exam
 * @copyright  2003 onwards Martin Dougiamas  {@link http://moodle.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once("../../../../config.php");
require_once($CFG->dirroot . '/mod/exam/practic/task/lib.php');

use exampractic_task\local\controller\exam_controller, exampractic_task\output\exam_view;

$id = optional_param('id', NULL, PARAM_INT); // Course module ID.
$l = optional_param('l', 0, PARAM_INT);     // exam ID
$action = optional_param('action', 'view', PARAM_ALPHANUMEXT);
if ($id) {
    $PAGE->set_url('/mod/exam/practic/task/view.php', array('id' => $id));
    $cm = get_coursemodule_from_id('exam', $id, 0, false, MUST_EXIST);
    $exam = $DB->get_record('exam', array('id' => $cm->instance), '*', MUST_EXIST);
} else {
    $PAGE->set_url('/mod/exam/practic/task/view.php', array('l' => $l));
    if (!$exam = $DB->get_record("exam", array("id" => $l))) {
        throw new \moodle_exception('invalidcoursemodule');
    }
    if (!$cm = get_coursemodule_from_instance("exam", $exam->id, $course->id, true)) {
        throw new \moodle_exception('invalidcoursemodule');
    }
}

$course = $DB->get_record('course', array('id' => $cm->course), '*', MUST_EXIST);
$context = context_module::instance($cm->id);
require_login($course, true, $cm);

$PAGE->set_title(format_string($exam->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$PAGE->set_secondary_active_tab('modulepage');
$PAGE->set_secondary_navigation(true);
$PAGE->set_pagelayout('incourse');

$PAGE->activityheader->set_attrs([
    'hidecompletion' => true,
    'hideoverflow' => true,
    'title' => format_string($exam->name),
    'description' => ''
]);

//$PAGE->navbar->add($exam->name, new moodle_url('/mod/exam/view.php', ['id' => $cm->id]));
//$questionsurl = new moodle_url('/mod/exam/edit.php', ['cmid' => $cm->id]);
//$gradeitemsetupurl = new moodle_url('/mod/exam/editgrading.php', ['cmid' => $cm->id]);
//$gradej = new moodle_url('/grade/report/grader/index.php', ['id' => $cm->course]);
//
//$menu = [
//    $questionsurl->out(true) => get_string('questions', 'exam'),
//    $gradeitemsetupurl->out(true) => get_string('gradeitemsetup', 'exam'),
//    $gradej->out(true) => "Журнал оценок"
//];
//
//$overridesnav = new url_select(
//    $menu
//);
//$PAGE->set_secondary_active_tab('examtask_ticket');
//echo $OUTPUT->header();
//echo $OUTPUT->render($overridesnav);
//echo $OUTPUT->footer();
//global $OUTPUT;
//$table = new html_table();
//$table->data = [
//    ["Количество пользователей", 1],
//    ["Количество пользователей", 2]
//];
//
//$output = $PAGE->get_renderer('exampractic_task');
//$view = new \exampractic_task\output\view('renderer!');
//echo $output->view_page($view);
//echo $OUTPUT->header();
//
//echo html_writer::table($table);
//
//echo $OUTPUT->single_button(new moodle_url('/mod/exam/practic/task/view.php'), 'Вернуться');
//
//echo $OUTPUT->single_button(new moodle_url('/mod/exam/practic/task/view.php'), 'Вернуться');
//
//echo $OUTPUT->confirm(
//    'Уверены что хотите удалить данный текст',
//    new moodle_url('/mod/exam/practic/task/view.php', array('id' => $cm->id)),
//    new moodle_url('/mod/exam/practic/task/view.php', array('id' => $cm->id)),
//    [
//        'confirmbutton' => 'Удалить',
//        'cancelbutton' => get_string('ticket', 'exampractic_task'),
//        'method' => 'get',
//        'hidden' => ['token' => sesskey(), 'action' => 'confirm']
//    ]
//);
//echo $OUTPUT->footer();
if (has_capability('exampractic/task:manage', $context)) {
    $view = new exam_view();
    $view->output(exam_controller::output($cm, 'manage_view'));
} elseif (has_capability('exampractic/task:view', $context)) {
    exam_controller::output($cm, $action);
} else {
    $url = new moodle_url('/course/view.php', array('id' => $course->id));
    redirect($url, get_string("course"), 2);
}
