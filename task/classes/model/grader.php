<?php

namespace exampractic_task\model;

use coding_exception;
use context_course;
use context_module;
use core\context;
use core_customfield\data;
use exampractic_task\local\controller\exam_controller;
use exampractic_task\model\exam_model;
use exampractic_task\output\exam_view;
use html_writer;
use mod_exam\plugininfo\exampractic;
use moodle_url;
use required_capability_exception;
use stdClass;
use exampractic_task\navigation\views\examtask_exist;

class grader
{
    public $context = null;
    private $cm = null;
    private $course;
    private $output;
    private $student = null;
    private $grader = null;
    private $ticket = null;
    private $answer = null;

    /**
     * @return null
     */
    public function get_cm()
    {
        return $this->cm;
    }

    /**
     * @param null $cm
     */
    public function set_cm($cm)
    {
        $this->cm = $cm;
    }

    /**
     * Set the submitted form data.
     *
     * @param stdClass $data The form data (instance)
     */
    public function set_instance(stdClass $data)
    {
        $this->instance = $data;
    }

    /**
     * Set the context.
     *
     * @param $context The new context
     */
    public function set_context($context)
    {
        $this->context = $context;
    }

    /**
     * Set the course data.
     *
     * @param stdClass $course The course data
     */
    public function set_course(stdClass $course)
    {
        $this->course = $course;
    }

    /***
     * @return void
     */
    public function set_grader()
    {
        global $USER;
        $this->grader = $USER;
    }

    /**
     * Get context module.
     *
     * @return context
     */
    public function get_context()
    {
        return $this->context;
    }

    /**
     * Get the context of the current course.
     *
     * @return mixed context|null The course context
     */
    public function get_course_context()
    {
        if (!$this->context && !$this->course) {
            throw new coding_exception('Improper use of the assignment class. ' .
                'Cannot load the course context.');
        }
        if ($this->context) {
            return $this->context->get_course_context();
        } else {
            return context_course::instance($this->course->id);
        }
    }

    /**
     * Get the current course.
     * @return mixed stdClass|null The course
     */
    public function get_course()
    {
        global $DB;
        if ($this->course && is_object($this->course)) {
            return $this->course;
        }
        if (!$this->context) {
            return null;
        }
        $params = array('id' => $this->get_course_context()->instanceid);
        $this->course = $DB->get_record('course', $params, '*', MUST_EXIST);

        return $this->course;
    }

    /**
     * @return \renderer_base
     */
    public function get_renderer()
    {
        global $PAGE;
        if ($this->output) {
            return $this->output;
        }
        $this->output = $PAGE->get_renderer('exampractic_task', null, RENDERER_TARGET_GENERAL);
        return $this->output;
    }

    /**
     * @return bool
     */
    public function can_view_grades()
    {
        // Permissions check.
        if (!has_any_capability(array('mod/assign:viewgrades', 'mod/assign:grade'), $this->context)) {
            return false;
        }
        return true;
    }

    /**
     * Throw an error if the permissions to view grades in this assignment are missing.
     *
     * @throws required_capability_exception
     */
    public function require_view_grades()
    {
        if (!$this->can_view_grades()) {
            throw new required_capability_exception($this->context, 'mod/assign:viewgrades', 'nopermission', '');
        }
    }

    /***
     * @param $uid
     * @return false|mixed|stdClass
     * @throws \dml_exception
     */
    public function get_user_by_id($uid)
    {
        global $DB;
        return $DB->get_record('user', ['id' => $uid], '*');
    }

    /***
     * Метод возвращает массив пользователей которых надо оценить.
     *
     * @param $instance
     * @return array
     * @throws \dml_exception
     */
    public function get_ungraded_users($instance)
    {
        global $DB;

        $sql = "
        SELECT a.userid
        FROM {examtask_answers} a
        LEFT JOIN {examtask_grades} g 
            ON a.userid = g.userid 
            AND a.examtaskid = g.exam
        WHERE a.examtaskid = :instance
          AND g.id IS NULL
        ";

        return $DB->get_records_sql($sql, ['instance' => $instance]);
    }


    /***
     * @return void
     * @throws \dml_exception
     * @throws \moodle_exception
     * @throws coding_exception
     */
    public function set_grade_from_form($form)
    {
        $exam_model = new exam_model();
        $data = $form->get_data();
        $action = $data->save ?? $data->save_return ?? null;
        $this->student = optional_param('suid', null, PARAM_INT);

        if (!$this->student) {
            print_error('nostudent', 'exampractic_task');
        }

        if (!empty($data->practic_grade)) {
            $this->save_or_update_grade($this->instance->id, $this->student, $data->practic_grade, 0);
        }

        if (!empty($data->theory_grade)) {
            $this->save_or_update_grade($this->instance->id, $this->student, $data->theory_grade, 1);
        }

        // Feedback
        if (examtask_exist::comment_exist($this->instance->id ?? null)) {
            $this->save_or_update_comment($this->instance->id, $this->student, $data);
        }

        $exam_model->recalculate_final_grade($this->cm->instance, $this->student);
        $exam_model->change_answer_status($this->instance->id, $this->student);

        if ($action == get_string('save', 'exampractic_task')) {
            redirect(new moodle_url('/mod/exam/practic/task/manage/', ['id' => $this->cm->id, 'action' => 'grader',
                'filter' => optional_param('filter', 'none', PARAM_ALPHANUMEXT), 'userid' => $this->student
            ]));
        } else if ($action == get_string('save_return', 'exampractic_task')) {
            $users = array_values($exam_model->get_users_in_course($this->cm->course));
            $next_student = $this->get_next_userid($this->get_user_by_id($this->student), $users);
            redirect(new moodle_url('/mod/exam/practic/task/manage/', [
                'action' => 'grader', 'id' => $this->cm->id, 'userid' => $next_student
            ]));
        }
    }

    /**
     * @param $instance
     * @param $st
     * @param $data
     * @return void
     * @throws \dml_exception
     */
    private function save_or_update_comment($instance, $st, $data)
    {
        global $DB, $USER;
        $record = $DB->get_record('examtask_comments', [
            'exam' => $instance,
            'userid' => $st,
        ]);
        if ($record) {
            $record->commenttext = $data->feedback_comment['text'];
            $record->commentformat = $data->feedback_comment['format'];
            $record->grader = $USER->id;
            comment_update_instance($record);
        } else {
            $record = new \stdClass();
            $record->exam = $instance;
            $record->userid = $st;
            $record->commenttext = $data->feedback_comment['text'];
            $record->commentformat = $data->feedback_comment['format'];
            $record->grader = $USER->id;
            comment_add_instance($record);
        }
    }

    /***
     * @param $examid
     * @param $userid
     * @param $grade
     * @param $tasktype
     * @return void
     * @throws \dml_exception
     */
    private function save_or_update_grade($examid, $userid, $grade, $tasktype)
    {
        global $DB, $USER;

        $record = $DB->get_record('examtask_grades', [
            'exam' => $examid,
            'userid' => $userid,
            'tasktype' => $tasktype
        ]);

        if ($record) {
            // Обновляем запись
            $record->grade = $grade;
            $record->timemodified = time();
            $record->grader = $USER->id;
            $record->attemptnumber++;
            $DB->update_record('examtask_grades', $record);
        } else {
            // Создаем новую запись
            $record = new \stdClass();
            $record->exam = $examid;
            $record->userid = $userid;
            $record->grade = $grade;
            $record->tasktype = $tasktype;
            $record->attemptnumber = 1;
            $record->timecreated = time();
            $record->timemodified = time();
            $record->grader = $USER->id;
            $DB->insert_record('examtask_grades', $record);
        }
    }

    /***
     * @param $student
     * @param $users
     * @return null
     */
    public function get_next_userid($student, $users)
    {
        $users = array_values($users);
        $total_users = count($users);
        if ($total_users == 0) {
            return null;
        }
        foreach ($users as $index => $user) {
            if ($user->id == $student->id) {
                if ($index + 1 < $total_users) {
                    return $users[$index + 1]->id;
                } else {
                    return $users[0]->id;
                }
            }
        }
        return $users[0]->id;
    }

    /***
     * @param $instance
     * @param $uid
     * @return false|mixed|stdClass
     * @throws \dml_exception
     */
    public function get_user_answers_for_instance($instance, $uid)
    {
        global $DB;
        // Получаем ответ пользователя на экзамен по instanceid и userid
        $answer = $DB->get_record('examtask_answers', [
            'examtaskid' => $instance->id,
            'userid' => $uid
        ]);
        return $answer;
    }

    /***
     * @return array
     * @throws \dml_exception
     */
    public function user_get_grades()
    {
        global $DB;
        return $DB->get_records('examtask_grades', ['exam' => $this->instance->id, 'userid' => $this->student->id]);
    }

    /***
     * @return mixed
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    private function view_body()
    {
        $exam_model = new exam_model();
        $option = array();
        $option['instance'] = $this->instance;
        $option['user'] = $this->student;
        $option['course'] = $this->get_course();
        $option['cm'] = $this->cm;
        if ($this->answer != null) {
            $option['ticket'] = $exam_model->get_ticket($this->answer->ticketid) ?? null;
            $option['answer'] = $this->answer;
        } else {
            $option['ticket'] = null;
            $option['answer'] = null;
        }
        // Upload the grades
        $grades = $this->user_get_grades();
        $formdata = new stdClass();
        foreach ($grades as $grade) {
            if ($grade->tasktype == 1) { // Теория
                $formdata->theory_grade = $grade->grade ?? 0;
            } elseif ($grade->tasktype == 0) { // Практика
                $formdata->practic_grade = $grade->grade ?? 0;
            }
        }
        if (examtask_exist::comment_exist($this->instance->id ?? null)) {
            $feedback = $exam_model->get_examtask_comments($this->instance->id, $this->student->id);
            $formdata->feedback_comment['text'] = $feedback->commenttext ?? "";
            $formdata->feedback_comment['format'] = $feedback->commentformat ?? 1;
        }
        $form = new \exampractic_task\form\exam_grader_form(new moodle_url('/mod/exam/practic/task/manage/',
            ['action' => 'grader', 'id' => $this->cm->id, 'suid' => $this->student->id]), $option);
        $form->set_data($formdata);

        if ($form->is_cancelled()) {
            redirect(new moodle_url('/mod/exam/view.php', ['id' => $this->cm->id]));
        } else if ($form->is_validated()) {
            $this->set_grade_from_form($form);
        }

        return $this->get_renderer()->render_grader_body($this->cm, $form, $this->get_renderer()->render_student_answer($this->answer));
    }

    /**
     * @return string
     * @throws \dml_exception
     * @throws \moodle_exception
     * @throws coding_exception
     */
    public function view_st_answer()
    {
        $exam_model = new exam_model();
        $option = array();
        if ($this->answer != null) {
            $option['ticket'] = $exam_model->get_ticket($this->answer->ticketid) ?? null;
            $option['answer'] = $this->answer;
        } else {
            $option['ticket'] = null;
            $option['answer'] = null;
        }
        $referer = get_local_referer(false);
        if (empty($referer)) {
            $referer = new \moodle_url('/mod/exam/view.php', ['id' => $this->cm->id]);
        }
        if (empty($option['answer'])) {
            return
                html_writer::tag('h3', get_string('ticket_snapshot', 'exampractic_task')) .
                $this->output->render_ticket_snapshot('', $this->get_course()) .
                html_writer::tag('h3', get_string('answer', 'exampractic_task')) .
                $this->output->render_answer('') .
                $this->output->single_button($referer, get_string('back'), 'get');
        } else {
            return
                html_writer::tag('h3', get_string('ticket_snapshot', 'exampractic_task')) .
                $this->output->render_ticket_snapshot($option['answer']->content, $this->get_course()) .
                html_writer::tag('h3', get_string('answer', 'exampractic_task')) .
                $this->output->render_answer($option['answer']) .
                $this->output->single_button($referer, get_string('back'), 'get');
        }
    }

    /***
     * @return false|mixed|stdClass
     * @throws \dml_exception
     */
    public function get_grade_itemid()
    {
        global $DB;
        return $DB->get_record('grade_items', ['courseid' => $this->cm->course, 'itemtype' => 'mod'
            , 'itemmodule' => 'exam', 'iteminstance' => $this->cm->instance]);
    }

    /***
     * @return string
     * @throws \dml_exception
     * @throws coding_exception
     * @throws required_capability_exception
     */
    private function grader_header()
    {
        $this->require_view_grades();
        $this->set_grader();
        $exam_model = new exam_model();
        $o = '';

        $uid = optional_param('userid', null, PARAM_INT);
        $options = array(
            'instance' => $this->instance,
            'course' => $this->get_course(),
            'context' => $this->get_context()
        );
        // Params
        if (!$uid) {
            $options['user'] = array_values($this->get_ungraded_users($this->cm->instance));
            if ($options['user'] == null) {
                $options['user'] = array_values($exam_model->get_users_in_course($this->cm->course))[0];
                $options['users'] = array_values($exam_model->get_users_in_course($this->cm->course));
            } else {
                $options['user'] = $this->get_user_by_id(array_values($this->get_ungraded_users($this->cm->instance))[0]->userid);
                $options['users'] = $this->get_ungraded_users($this->cm->instance);
            }
        } else {
            $options['user'] = $this->get_user_by_id($uid);
            $options['users'] = array_values($exam_model->get_users_in_course($this->cm->course));
        }
        $this->student = $options['user'];
        $this->answer = $this->get_user_answers_for_instance($options['instance'], $this->student->id);
        $o .= $this->get_renderer()->render_grading_navigation($options, $this->cm);
        return $o;
    }

    /***
     * @param $cm
     * @return string
     * @throws \dml_exception
     * @throws coding_exception
     * @throws required_capability_exception
     */
    public function view_grader($cm)
    {
        global $PAGE;
        $PAGE->set_pagelayout('embedded');
        $PAGE->activityheader->disable();
        $this->require_view_grades();
        $this->set_grader();
        $this->cm = $cm;

        $o = '';
        $exam_model = new exam_model();
        $courseshortname = $this->get_context()->get_course_context()->get_context_name(false, true);
        $title = $courseshortname . ': ' . $this->get_context()->get_context_name(false, true) . ' - '
            . get_string('grading', 'exampractic_task');
        $PAGE->set_title($title);

        $o .= $this->get_renderer()->header();

        // Params
        $uid = optional_param('userid', null, PARAM_INT);
        $options = array(
            'instance' => $this->instance,
            'course' => $this->get_course(),
            'context' => $this->get_context()
        );
        if (!$uid) {
            $ungradedusers = array_values($this->get_ungraded_users($cm->instance));

            if (empty($ungradedusers)) {
                $allusers = array_values($exam_model->get_users_in_course($cm->course));
                if (!empty($allusers)) {
                    $options['user'] = $allusers[0];
                    $options['users'] = $allusers;
                } else {
                    $options['user'] = null;
                    $options['users'] = [];
                }
            } else {
                $options['user'] = $this->get_user_by_id($ungradedusers[0]->userid);
                $options['users'] = $ungradedusers;
            }
        } else {
            $options['user'] = $this->get_user_by_id($uid);
            $options['users'] = array_values($exam_model->get_users_in_course($cm->course));
        }
        $this->student = $options['user'] ?? null;
        $this->answer = $this->get_user_answers_for_instance($this->instance, $this->student->id);

        $o .= $this->get_renderer()->render_grading_navigation($options, $cm);
        $o .= $this->view_body();
        $PAGE->requires->js_call_amd("exampractic_task/grader", "init");
        $o .= $this->get_renderer()->footer();
        return $o;
    }

    /**
     * @param $cm
     * @return string
     * @throws \dml_exception
     * @throws coding_exception
     * @throws required_capability_exception
     */
    public function view_answer($cm)
    {
        global $PAGE;
        $this->require_view_grades();
        $this->set_grader();
        $this->cm = $cm;

        $o = '';
        $exam_model = new exam_model();
        $title = $this->get_context()->get_context_name(false, true) . ' - '
            . get_string('grading', 'exampractic_task');
        $PAGE->set_title($title);

        // Params
        $uid = optional_param('uid', null, PARAM_INT);
        $options = [];
        if ($uid) {
            $options['user'] = $this->get_user_by_id($uid);
        }
        $this->student = $options['user'] ?? null;
        $this->answer = $this->get_user_answers_for_instance($this->instance, $this->student->id);

        $o .= $this->get_renderer()->header();
        $o .= $this->view_st_answer();
        $o .= $this->get_renderer()->footer();
        return $o;
    }
}