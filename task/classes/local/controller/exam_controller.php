<?php

namespace exampractic_task\local\controller;

use context_course;
use context_module;
use core\content, exampractic_task\model\exam_model, exampractic_task\output\exam_view, exampractic_task\form;
use core_user;
use exampractic_task\model\grader;
use core_comment\reportbuilder\local\entities\comment;
use html_writer;
use mod_exam\plugininfo\exam;
use moodle_url;
use exampractic_task\navigation\views\examtask_exist;

class exam_controller
{

    /***
     * Устанавливает кнопки для взаимодействия с элементом ответа на задание
     *
     * @param exam_model $model
     * @param exam_view $view
     * @param object $cm
     *
     * @return string
     */
    public static function answer_buttons($model, $view, $cm)
    {
        $html = '';
        global $USER;
        if ($model->have_answer($USER->id, $cm)) {
            $html .= $view->set_stcertified($cm);
        } else {
            $html .= $view->set_firstanswer($cm);
        }
        return $html;
    }

    /***
     * @param $cm
     * @return string
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public static function control_archive_tickets($cm)
    {
        global $PAGE;
        $page = optional_param('page', 0, PARAM_INT);
        $sort = optional_param('sort', 'important', PARAM_ALPHA);
        $order = optional_param('order', 'asc', PARAM_ALPHA);
        if (!in_array($order, ['asc', 'desc'])) {
            $order = 'asc';
        }
        $renderer = $PAGE->get_renderer('exampractic_task');
        $model = new exam_model();
        $view = new exam_view();

        $options = $view->get_view_tickets_link($cm);
        $select = self::build_action_selector($options);

        $perpage = 20;
        $start = $page * $perpage;
        $total = $model->get_tickets_count($cm->course, $cm->instance, 0);
        $tickets = $model->get_tickets_paginated($cm->course, $cm->instance, 0, $start, $perpage, $sort, $order);
        if (!$tickets) {
            return $renderer->render($select) . $view->no_tickets();
        }
        foreach ($tickets as $ticket) {
            $content = json_decode($ticket->content, true);
            $tickets[$ticket->id] = (object)[
                'id' => $ticket->id,
                'number' => $content['ticket_number'] ?? '-',
                'questions' => $model->get_question_by_arr($content['ticket']) ?? [],
                'users' => $model->get_users_by_arr($content['userid'] ?? []) ?? [],
                'important' => $ticket->important,
            ];
        }

        return $renderer->render($select) . $renderer->render_table_form($tickets, $cm, [
                'total' => $total,
                'page' => $page,
                'perpage' => $perpage,
                'sort' => $sort,
                'order' => $order
            ], 'tickets');
    }

    /***
     * @param object $cm
     * @param exam_view $view
     *
     * @return void
     * @throws \moodle_exception
     */
    public static function manage_ticket($cm)
    {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/mod/exam/practic/task/manage/gen_ticketform.php');
        $renderer = $PAGE->get_renderer('exampractic_task');
        $view = new exam_view();
        $url = new \moodle_url('/mod/exam/practic/task/manage/', array('id' => $cm->id, 'action' => 'create_discipline_ticket'));
        $options = $view->get_view_tickets_link($cm);
        $select = self::build_action_selector($options);
        $form = new \exam_gentickets_form($url);
        $view->display_form($form, $renderer->render($select));
    }

    /***
     * @param $cm
     * @param $data
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public static function delete_ticket($cm, $data)
    {
        $model = new exam_model();
        $model->delete_ticket($cm, $data);
    }

    /***
     * @param $cm
     * @param $data
     * @param exam_model $model
     *
     * @return string
     */
    public static function control_ticket($data, $cm)
    {
        $to_return = '';
        $jsonQuestion = json_decode($data->content, true);
        foreach ($jsonQuestion['ticket'] as $val) {
            $to_return .= self::view_question($cm, [
                'id' => $val,
                'cmid' => $cm->id
            ]);
        }
        return $to_return;
    }

    /***
     * @param $data
     * @param $cm
     *
     * @return string
     */
    public static function control_stticket($data, $cm)
    {
        $to_return = '';
        $jsonQuestion = json_decode($data->content, true);
        foreach ($jsonQuestion['ticket'] as $val) {
            $to_return .= self::view_stquestion($cm, [
                'id' => $val,
                'cmid' => $cm->id
            ]);
        }
        return $to_return;
    }

    /***
     * @param $cm
     * @return bool|null
     * @throws \moodle_exception
     */
    public static function add_question($cm)
    {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/mod/exam/practic/task/manage/questionsform.php');

        $mform = new \exam_question_form(new \moodle_url('/mod/exam/practic/task/manage/', ['id' => $cm->id, 'action' => 'create_question']));

        if ($mform->is_cancelled()) {
            redirect(new \moodle_url('/mod/exam/practic/task/view.php', ['id' => $cm->id]));
        } else if ($data = $mform->get_data()) {
            require_once($CFG->dirroot . '/mod/exam/practic/task/lib.php');
            $id = task_question_add_instance($data, $cm);
            return $id ?? null;
        }

        $view = new exam_view();
        $renderer = $PAGE->get_renderer('exampractic_task');
        $options = $view->get_view_question_link($cm);
        $select = self::build_action_selector($options);;
        $view->display_form($mform, $renderer->render($select));
        return null;
    }

    /***
     * @param $cm
     * @return mixed
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public static function view_questions($cm)
    {
        global $PAGE;
        $page = optional_param('page', 0, PARAM_INT);
        $sort = optional_param('sort', 'name', PARAM_ALPHA);
        $order = optional_param('order', 'asc', PARAM_ALPHA);

        if (!in_array($order, ['asc', 'desc'])) {
            $order = 'asc';
        }

        $PAGE->set_secondary_active_tab('exampractic_task');
        $PAGE->set_secondary_navigation(true);
        $PAGE->set_pagelayout('incourse');
        $PAGE->set_block_actions_done(true);

        $PAGE->activityheader->set_attrs([
            'hidecompletion' => true,
            'hideoverflow' => true,
            'title' => get_string('questions', 'mod_exam'),
        ]);
        $renderer = $PAGE->get_renderer('exampractic_task');
        $model = new exam_model();

        $perpage = 20;
        $start = $page * $perpage;
        $total = $model->get_questions_count($cm->course);
        $records = $model->get_questions_paginated($cm->course, $start, $perpage, $sort, $order);

        if (!$records) {
            $url = new \moodle_url('/mod/exam/view.php', ['id' => $cm->id]);
            redirect($url, null, 2);
        }

        foreach ($records as $record) {
            $record->description = $model->rewrite_pluginfile_question($cm, $record);
            $record->cmid = $cm->id;
        }
        $view = new exam_view();
        $options = $view->get_view_question_link($cm);
        $select = self::build_action_selector($options);

        return $renderer->render($select) .
            $renderer->render_table_form($records, $cm, [
                'total' => $total,
                'page' => $page,
                'perpage' => $perpage,
                'sort' => $sort,
                'order' => $order
            ], 'questions');
    }

    /***
     * @param $cm
     * @param $data
     * @return bool|string
     * @throws \coding_exception
     */
    public static function view_question($cm, $data = null)
    {
        $model = new exam_model();
        if ($data == null) {
            $data = [
                'cmid' => optional_param('id', 0, PARAM_INT),
                'id' => optional_param('qid', 0, PARAM_INT)
            ];
        }
        $records = $model->get_question($data['id'] ?? null, $data['cmid'] ?? $cm->id);
        $view = new exam_view();
        if ($records == null) {
            return $view->no_questions();
        }
        foreach ($records as $record) {
            $record->description = $model->rewrite_pluginfile_question($cm, $record);
            $record->cmid = $cm->id;
        }

        return $view->view_questions($records) . $view->back_btn($cm);
    }

    /***
     * @param $cm
     * @param $data
     * @return string|null
     * @throws \coding_exception
     */
    public static function view_stquestion($cm, $data = null)
    {
        $model = new exam_model();
        $view = new exam_view();
        if ($data == null) {
            $data = [
                'cmid' => optional_param('id', 0, PARAM_INT),
                'id' => optional_param('qid', 0, PARAM_INT)
            ];
        }
        $records = $model->get_question($data['id'] ?? null);
        if ($records == null) {
            return null;
        }
        foreach ($records as $record) {
            $record->description = $model->rewrite_pluginfile_question($cm, $record);
            $record->cmid = $cm->id;
        }

        return $view->view_stquestions($records);
    }

    /***
     * @param $cm
     * @param $data
     * @return bool
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public static function delete_question($cm, $data = null): bool
    {
        $model = new exam_model();
        if ($data === null) {
            $data = [
                'id' => optional_param('qid', 0, PARAM_INT)
            ];
        }
        $id = $data['id'] ?? 0;
        if (empty($id) || !is_numeric($id) || $id < 1) {
            debugging('Invalid question ID for deletion.', DEBUG_DEVELOPER);
            return false;
        }
        return $model->delete_question((int)$id, $cm->course);
    }


    /***
     * @param $cm
     * @param $qid
     * @return bool|null
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public static function edit_question($cm, $qid = null)
    {
        global $CFG;
        require_once($CFG->dirroot . '/mod/exam/practic/task/manage/questionsform.php');
        require_once($CFG->dirroot . '/mod/exam/practic/task/lib.php');

        $model = new exam_model();
        if ($qid) {
            $record = $model->get_question($qid)[$qid];
            if (!$record) {
                print_error('invalidquestionid', 'exam');
            }
        }

        $mform = new \exam_question_form(
            new \moodle_url('/mod/exam/practic/task/manage/', ['id' => $cm->id, 'qid' => $qid, 'action' => 'setting_question'])
        );

        if (isset($record)) {
            $context = context_course::instance($cm->course);
            $draftitemid = file_get_submitted_draft_itemid('questiontext');
            $record->questiontext = array(
                'text' => file_prepare_draft_area(
                    $draftitemid,
                    $context->id,
                    'exampractic_task',
                    EXAM_QUESTION,
                    $qid,
                    array('subdirs' => true),
                    $record->description
                ),
                'format' => $record->format,
                'itemid' => $draftitemid
            );
            $record->question_type = $record->type;
            $mform->set_data($record);
        }


        if ($mform->is_cancelled()) {
            redirect(new \moodle_url('/mod/exam/practic/task/manage/', ['id' => $cm->id, 'action' => 'view_questions']));
        } else if ($data = $mform->get_data()) {
            $data->qid = optional_param('qid', null, PARAM_INT);
            $id = task_question_update_instance($data, $cm);
            redirect(new \moodle_url('/mod/exam/practic/task/manage/', ['id' => $cm->id, 'action' => 'view_questions']));
        }

        // Отображаем форму редактирования
        $view = new exam_view();
        $view->display_form($mform);
        return $id ?? null;
    }

    /***
     * Контроллер блока где происходит первоначальная проверка или просмотр ответов студентов.
     *
     * @param $cm
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public static function control_manage($cm)
    {
        global $PAGE;
        $model = new exam_model();
        $instance = $model->get_exam_instance_from_cm($cm);
        $description = format_text(format_module_intro('exam', $instance, $cm->id), $instance->introformat);
        if (!empty($instance->timeopen)) {
            $description .= '<strong>' . get_string('availablefrom', 'exampractic_task'). ': ' . '</strong>' .
                userdate($instance->timeopen) . '<br>';
        }
        if (!empty($instance->timeclose)) {
            $description .= '<strong>' . get_string('availableuntil', 'exampractic_task') . ': ' . '</strong>' .
                userdate($instance->timeclose) . '<br>';
        }
        $PAGE->activityheader->set_attrs([
            'description' => $description
        ]);
        $renderer = $PAGE->get_renderer('exampractic_task');
        $cols = array(
            get_string('count_users', 'exampractic_task') => count($model->get_users_in_course($cm->course)),
            get_string('count_answers', 'exampractic_task') => $model->get_answers_count_for_examid($cm->instance),
            get_string('count_need_grade', 'exampractic_task') => $model->get_answers_count_need_grade($cm->instance)
        );
        $navigates[] = [
            'class' => "btn btn-secondary mr-1",
            'href' => new \moodle_url('/mod/exam/practic/task/manage/', array('id' => $cm->id, 'action' => 'st_stats')),
            'label' => get_string('viewanswers', 'exampractic_task')
        ];
        $navigates[] = [
            'class' => "btn btn-secondary mr-1",
            'href' => new \moodle_url('/mod/exam/practic/task/manage/', array('id' => $cm->id, 'action' => 'grader')),
            'label' => get_string('task_grader', 'exampractic_task')
        ];
        return (
            $renderer->render_navitems($navigates) .
            $renderer->view_generaltable($cols, get_string('summary_grade', 'exampractic_task'))
        );
    }

    /***
     * Инициализация области комментариев. Область комментариев уникальная для каждого пользователя, преподаватель может
     * видеть общие части студента, если таковой предполагается переданными параметрами.
     * @param $cm
     * @param $student_uid
     * @return string|null
     * @throws \coding_exception
     * @throws \comment_exception
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public static function comment_area($cm, $student_uid = null)
    {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/comment/lib.php');
        $context = context_module::instance($cm->id);

        \comment::init();
        $options = new \stdClass();
        $options->area = 'exam_comments';
        $options->course = get_course($cm->course);
        $options->context = $context;
        if (has_capability('exampractic/task:manage', $context)) {
            $options->itemid = $student_uid ?? $USER->id;
        } else if (has_capability('exampractic/task:view', $context)) {
            $options->itemid = $USER->id;
        }
        $options->cm = $cm;
        $options->userid = $USER->id;
        $options->component = 'exampractic_task';
        $options->showcount = true;
        $options->displaycancel = true;
        $comment = new \comment($options);

        return $comment->output(true);
    }

    /***
     * Контроллер страницы просмотра экземпляра модуля в связке или по одиночку для выбранных опций: теоретическая часть
     * и практическая /mod/exam/practic/task/view.php
     *
     * @param $cm
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public static function control_student_view($cm)
    {
        global $PAGE, $USER;
        $model = new exam_model();
        // Получение рендер объекта
        $output = $PAGE->get_renderer('exampractic_task');
        // Объект курса
        $course = get_course($cm->course);
        // Экземпляр элемента
        $instance = $model->get_exam_instance_from_cm($cm);
        // Настройки для модуля
        $options = array();
        $generaltable = array();
        $answer_status = $model->get_answer_status($USER->id, $cm->instance, $cm);
        $answer = $model->get_answer($cm->instance, $USER->id);

        if (!$answer_status['has_answer']) {
            $generaltable[get_string('answer_status', 'exampractic_task')] =
                get_string('answer_status_no_answer', 'exampractic_task');
        } else {
            if ($answer_status['timeclose'] > 0 && $answer->timemodified > $instance->timeclose) {
                // попытка просрочена и ответ с опозданием
                $generaltable[get_string('answer_status', 'exampractic_task')] = [
                    'value' => get_string('answer_status_late', 'exampractic_task',
                        format_time($answer->timemodified - $instance->timeclose)),
                    'class' => 'latesubmission'
                ];
            } else if ($answer_status['timeopen'] > 0 && $answer->timemodified < $instance->timeclose) {
                // Отправлено вовремя
                $generaltable[get_string('answer_status', 'exampractic_task')] = [
                    'value' => get_string('answer_status_on_time', 'exampractic_task',
                        format_time($instance->timeclose - $answer->timemodified)),
                    'class' => 'ontimesubmission'
                ];
            } else {
                $generaltable[get_string('answer_status', 'exampractic_task')] =
                    get_string('sent_to_grade', 'exampractic_task');
            }
        }
        if (isset($model->get_grade_status($USER->id, $cm->instance)->finalgrade) != null) {
            $generaltable[get_string('grade_status', 'exampractic_task')] = [
                'value' => get_string('graded', 'exampractic_task'),
                'class' => 'ontimesubmission'
            ];
        } else {
            $generaltable[get_string('grade_status', 'exampractic_task')] =
                get_string('not_graded', 'exampractic_task');
        }
        if ($model->get_last_answer_time($USER->id, $cm->instance)) {
            $generaltable[get_string('timemodified', 'exampractic_task')] =
                $model->get_last_answer_time($USER->id, $cm->instance);
        } else {
            $generaltable[get_string('timemodified', 'exampractic_task')] = '-';
        }
        $examtask = $model->get_examtask($cm->instance, 'maxattempts');
        if ($examtask->maxattempts > 0) {
            $generaltable[get_string('total_attempts', 'exampractic_task')] = $examtask->maxattempts;
            if ($answer_status['has_answer']) {
                if ($answer->attempt > 0) {
                    $generaltable[get_string('used_attempts', 'exampractic_task')] = $answer->attempt;
                } else {
                    $generaltable[get_string('used_attempts', 'exampractic_task')] = 0;
                }
            }
        }
        if ($model->have_answer($USER->id, $cm)) {
            $generaltable[get_string('ticket', 'exampractic_task')] = $output->render_ticket_snapshot($answer->content, $course);
        }
        $generaltable[get_string('answer')] = [
            'value' => $model->get_answer_content($USER->id, $cm->instance, $cm),
            'class' => ' '
        ];
        $generaltable[get_string('comment', 'exampractic_task')] = self::comment_area($cm);
        if (($model->get_stticket($cm) == null) && !$model->cm_have_imp_tickets($cm)) {
            $options['have_tickets'] = false;
        } else {
            $options['have_tickets'] = true;
            $options['action_buttons'] = [];
            if ($model->student_is_can_edit_answer($USER->id, $cm->instance) && $answer_status['has_answer'] && $answer->status == 0) {
                // edit answer student btn
                $options['action_buttons']['edit_btn'] = array(
                    'id' => $cm->id,
                    'action' => 'answer',
                    'label' => get_string('edit_answer_exam', 'exampractic_task')
                );
            } else if (!$model->have_answer($USER->id, $cm) && $instance->timeopen <= time()) {
                $options['action_buttons']['start_btn'] = [
                    'id' => $cm->id,
                    'action' => 'start_exam',
                    'label' => get_string('start_exam', 'exampractic_task')
                ];
            }
            if ($model->student_is_can_delete_answer($cm->instance) && $model->have_answer($USER->id, $cm) != null) {
                // delete answer btn
                $options['action_buttons']['delete_btn'] = array(
                    'id' => $cm->id,
                    'action' => 'delete_exam_answer',
                    'label' => get_string('delete_answer_exam', 'exampractic_task')
                );
            }
        }
        $options['generaltable'] = $generaltable;
        $description = format_text(format_module_intro('exam', $instance, $cm->id), $instance->introformat);
        if (!empty($instance->timeopen)) {
            $description .= '<strong>' . get_string('availablefrom', 'exampractic_task') . ': ' . '</strong>' .
                userdate($instance->timeopen) . '<br>';
        }
        if (!empty($instance->timeclose)) {
            $description .= '<strong>' . get_string('availableuntil', 'exampractic_task') . ': ' . '</strong>' .
                userdate($instance->timeclose) . '<br>';
        }
        $PAGE->activityheader->set_attrs([
            'title' => format_string($instance->name),
            'description' => $description
        ]);
        $grades = array_values($model->get_user_grades($cm->instance, $USER->id));
        foreach ($grades as $grade) {
            $grade->grader = \core_user::get_user($grade->grader);
        }
        $html = html_writer::div(html_writer::tag('h2', get_string('theorypractic_part', 'exampractic_task')),
                'container-fluid row justify-content-center') .
            $output->view_student_page($course, $instance, $cm, $options) .
            $output->view_grade_grader($grades, $instance->grade);
        if (examtask_exist::comment_student_exist($instance->id, $USER->id)) {
            $feedback = $model->get_examtask_comments($instance->id, $USER->id);
            $feedback->grader = \core_user::get_user($feedback->grader);
            $html .= $output->view_feedback_comment($feedback);
        }
        return $html;
    }

    /***
     * Контроллер страницы с подтверждением начала старта процесса экзамена
     *
     * @param $cm
     * @return void
     */
    public static function confirm_control_student_view($cm)
    {
        global $PAGE;
        // Получение рендер объекта
        $output = $PAGE->get_renderer('exampractic_task');
        // Подтверждение начала старта экзамена
        exam_view::view_page($output->view_confirm_start_exam_button($cm->id));
    }

    /***
     * Контроллер страницы с подтверждением удаления ответа для билета
     *
     * @param $cm
     * @return void
     */
    public static function confirm_control_student_delete_answer($cm)
    {
        global $PAGE, $USER;
        $model = new exam_model();
        // Получение рендер объекта
        $output = $PAGE->get_renderer('exampractic_task');
        // Подтверждение начала старта экзамена
        exam_view::view_page(
            $output->view_confirm_delete_exam_answer(
                $cm->id,
                array(
                    'instance' => $cm->instance,
                    'tid' => $model->get_stticket($cm),
                    'userid' => $model->get_userid()
                )
            )
        );
    }

    /***
     * Контроллер по удалению ответа студента для билета, конкретного модуля
     *
     * @param $userid
     * @param $tid
     * @param $cmid
     * @return void
     * @throws \coding_exception
     */
    public static function delete_student_answer($userid, $tid, $cmid)
    {
        $context = \context_module::instance($cmid);
        $model = new exam_model();
        $cm = get_coursemodule_from_id('exam', $cmid);
        if (has_capability('exampractic/task:generate_tickets', $context)) {
            $model->student_delete_answer($cm, $tid, $userid);
            return;
        }
        if ($model->student_is_can_delete_answer($cm->instance)) {
            if ($model->verify_Session_User($userid)) {
                $model->student_delete_answer($cm, $tid, $userid);
            }
            return null;
        }
    }

    /***
     * Контроллер по удалению ответа студента для билета, конкретного модуля
     *
     * @param $userid
     * @param $tid
     * @param $cmid
     * @return void
     * @throws \coding_exception
     */
    public static function delete_stanswer($userid, $cmid)
    {
        $context = \context_module::instance($cmid);
        $model = new exam_model();
        $cm = get_coursemodule_from_id('exam', $cmid);
        if (has_capability('exampractic/task:generate_tickets', $context)) {
            $model->delete_stanswer($cm, $userid);
            return;
        }
    }

    /***
     * Контроллер страницы с добавлением ответа на билет который выдан студенту
     *
     * @param $cm
     * @return void
     */
    public static function control_student_answer($cm)
    {
        global $PAGE, $USER;
        $model = new exam_model();
        $output = $PAGE->get_renderer('exampractic_task');

        // Получение данных
        $model->set_ticket_for_st($cm);
        $st_ticket_id = $model->get_stticket($cm);
        $ticket = $model->get_ticket($st_ticket_id);
        $content = json_decode($ticket->content, true, 512, JSON_THROW_ON_ERROR);
        $context = \context_module::instance($cm->id);
        $questions = $model->get_question_by_arr($content['ticket']);

        $form_answer_edit_url = new \moodle_url('/mod/exam/practic/task/setanswer/', [
            'id' => $cm->id,
            'cmid' => $cm->id,
            'tid' => $st_ticket_id
        ]);

        $exam_edit_form = new \exampractic_task\form\exam_edit_form($form_answer_edit_url);
        $answer = $model->get_answer($cm->instance, $USER->id);
        $cm->modname = 'examtask';
        $instance = $model->get_instance_from_cm($cm);

        if (!empty($instance->timelimit_task) && $instance->timelimit_task != 0) {
            $time = $model->st_attempt_start();
            $endtime = $time->timestart + $instance->timelimit_task;

            $PAGE->requires->js_call_amd('mod_exam/timer', 'init', [[
                'endtime' => $endtime,
                'cmid' => $cm->id,
                'redirecturl' => (new \moodle_url('/mod/exam/view.php', ['id' => $cm->id]))->out(false),
                'formid' => 'exam-answer-form'
            ]]);
        }

        if ($answer != null) {
            self::prepare_form_data($exam_edit_form, $answer, $context);
        }

        $html = $output->view_page_answer_student_submission(
            $instance,
            $content['ticket_number'],
            $questions,
            $exam_edit_form,
            new \moodle_url('/mod/exam/view.php', ['id' => $cm->id])
        );

        echo $html;
    }

    /***
     * Вставляет данные в форму
     *
     * @param $form
     * @param $answer
     * @param $context
     * @return void
     */
    public static function prepare_form_data($form, $answer, $context)
    {
        $draftitemid = file_get_submitted_draft_itemid('textanswer');
        $form_data = new \StdClass();
        $form_data->textanswer = array(
            'text' => file_prepare_draft_area(
                $draftitemid,
                $context->id,
                'exampractic_task',
                EXAM_ANSWAREA,
                $answer->id,
                array('subdirs' => false),
                $answer->answer
            ),
            'format' => $answer->answerformat,
            'itemid' => file_get_submitted_draft_itemid('textanswer')
        );

        $form->set_data($form_data);
    }

    /***
     * Контроллера страницы оценщика. Оценивание ответа студента преподователем
     *
     * @param $cm
     * @return void
     */
    public static function control_grader($cm)
    {
        $grader = new grader();
        $model = new exam_model();
        $users = $model->get_users_in_course($cm->course);
        if (empty($users)) {
            redirect(
                new \moodle_url('/mod/exam/view.php', ['id' => $cm->id]),
                get_string('nouserstograde', 'exampractic_task'),
                null,
                \core\output\notification::NOTIFY_WARNING
            );
        }
        $grader->set_context(context_module::instance($cm->id));
        $grader->set_instance($model->get_instance_from_cm($cm));
        $grader->set_cm($cm);
        echo $grader->view_grader($cm);
    }

    /**
     * @param $cm
     * @return void
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws \moodle_exception
     * @throws \required_capability_exception
     */
    public static function control_stanswer($cm)
    {
        $grader = new grader();
        $model = new exam_model();

        $uid = required_param('uid', PARAM_INT);
        $user = core_user::get_user($uid);

        if (empty($user)) {
            $referer = get_local_referer(false);
            if (empty($referer)) {
                $referer = new \moodle_url('/mod/exam/view.php', ['id' => $cm->id]);
            }
            redirect(
                $referer,
                get_string('nouserstograde', 'exampractic_task'),
                null,
                \core\output\notification::NOTIFY_WARNING
            );
        }

        $grader->set_context(context_module::instance($cm->id));
        $grader->set_instance($model->get_instance_from_cm($cm));
        echo $grader->view_answer($cm);
    }

    /**
     * @param $id
     * @param $uid
     * @return bool|void
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public static function add_stattempt($id, $uid)
    {
        $context = \context_module::instance($id);
        $model = new exam_model();
        $cm = get_coursemodule_from_id('exam', $id);
        if (has_capability('exampractic/task:generate_tickets', $context)) {
            return $model->add_stattempt($cm, $uid);
        }
        return false;

    }

    /***
     * @param $cm
     * @return string
     * @throws \JsonException
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public static function control_view_ticket($cm)
    {
        global $PAGE;
        $model = new exam_model();
        $view = new exam_view();
        $output = $PAGE->get_renderer('exampractic_task');
        $tid = required_param('ticketid', PARAM_INT);

        // Получение данных
        $ticket = $model->get_ticket($tid);
        $content = json_decode($ticket->content, true, 512, JSON_THROW_ON_ERROR);
        $questions = $model->get_question_by_arr($content['ticket']);


        $backurl = $_SERVER['HTTP_REFERER'] ?? new moodle_url('/mod/exam/practic/task/manage/', [
            'id' => $cm->id,
            'action' => 'view_tickets'
        ]);

        $options = $view->get_view_tickets_link($cm);
        $select = self::build_action_selector($options);

        $backbutton = html_writer::link(
            $backurl,
            html_writer::tag('i', '', ['class' => 'fa fa-arrow-left']) . ' ' . get_string('back'),
            ['class' => 'btn btn-secondary mb-3']
        );

        return $output->render($select) . $output->view_ticket(
                $content['ticket_number'],
                $questions
            ) . $backbutton;
    }

    /**
     * @param array $options Массив URL => Название
     * @param string $paramname Имя параметра действия (по умолчанию 'action')
     * @param string $selectname Атрибут name для селекта
     * @return \url_select
     */
    public static function build_action_selector(array  $options, string $paramname = 'action',
                                                 string $selectname = 'action_selector'): \url_select
    {
        $currentaction = optional_param($paramname, '', PARAM_ALPHANUMEXT);
        $selected = '';
        foreach ($options as $url => $label) {
            $parsed = parse_url($url);
            if (!empty($parsed['query'])) {
                parse_str($parsed['query'], $params);
                if (isset($params[$paramname]) && $params[$paramname] === $currentaction) {
                    $selected = $url;
                    break;
                }
            }
        }
        return new \url_select(['' => get_string('choosedots')] + $options, $selected, null, $selectname);
    }

    /***
     * @param $cm
     * @return string
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public static function control_tickets($cm)
    {
        global $PAGE;
        $page = optional_param('page', 0, PARAM_INT);
        $sort = optional_param('sort', 'important', PARAM_ALPHA);
        $order = optional_param('order', 'asc', PARAM_ALPHA);
        if (!in_array($order, ['asc', 'desc'])) {
            $order = 'asc';
        }
        $renderer = $PAGE->get_renderer('exampractic_task');
        $model = new exam_model();
        $view = new exam_view();

        $options = $view->get_view_tickets_link($cm);
        $select = self::build_action_selector($options);

        $perpage = 20;
        $start = $page * $perpage;
        $total = $model->get_tickets_count($cm->course, $cm->instance, 1);
        $tickets = $model->get_tickets_paginated($cm->course, $cm->instance, 1, $start, $perpage, $sort, $order);
        if (!$tickets) {
            return $renderer->render($select) . $view->no_tickets();
        }
        foreach ($tickets as $ticket) {
            $content = json_decode($ticket->content, true);
            $tickets[$ticket->id] = (object)[
                'id' => $ticket->id,
                'number' => $content['ticket_number'] ?? '-',
                'questions' => $model->get_question_by_arr($content['ticket']) ?? [],
                'users' => $model->get_users_by_arr($content['userid'] ?? []) ?? [],
                'important' => $ticket->important,
            ];
        }

        return $renderer->render($select) . $renderer->render_table_form($tickets, $cm, [
                'total' => $total,
                'page' => $page,
                'perpage' => $perpage,
                'sort' => $sort,
                'order' => $order
            ], 'tickets');
    }

    /**
     * @param $cm
     * @return void
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public static function control_ststats($cm)
    {
        global $PAGE, $OUTPUT;

        $currentfirst = optional_param('tifirst', '', PARAM_RAW_TRIMMED);
        $currentlast = optional_param('tilast', '', PARAM_RAW_TRIMMED);
        $perpage = optional_param('perpage', 20, PARAM_INT);

        $urlparams = ['id' => $cm->id, 'action' => 'st_stats'];
        if ($currentfirst !== '') {
            $urlparams['tifirst'] = $currentfirst;
        }
        if ($currentlast !== '') {
            $urlparams['tilast'] = $currentlast;
        }
        if ($perpage !== 0) {
            $urlparams['perpage'] = $perpage;
        }

        $url = new \moodle_url('/mod/exam/practic/task/manage/', $urlparams);
        $model = new exam_model();
        $exam = $model->get_instance_from_cm($cm);
        $cm->modname = 'examtask';
        $examtask = $model->get_instance_from_cm($cm);
        $PAGE->set_url($url);

        $renderer = $PAGE->get_renderer('exampractic_task');
        $mform = new \exampractic_task\form\exam_sttats_form($url);
        if ($mform->is_cancelled()) {
            redirect($url);
        } else if ($data = $mform->get_data()) {
            $redirparams = ['id' => $cm->id, 'action' => 'st_stats', 'perpage' => intval($data->perpage)];
            if (!empty($tifirst)) {
                $redirparams['tifirst'] = $tifirst;
            }
            if (!empty($tilast)) {
                $redirparams['tilast'] = $tilast;
            }
            if (!empty($data->filter) && $data->filter != 'nofilter') {
                $redirparams['filter'] = $data->filter;
            }
            if (!empty($data->showmorestats)) {
                $redirparams['showmorestats'] = $data->showmorestats;
            }
            redirect(new \moodle_url('/mod/exam/practic/task/manage/', $redirparams));
        }
        $defaultdata = (object)[
            'id' => $cm->id,
            'action' => 'st_stats',
            'tifirst' => $currentfirst,
            'tilast' => $currentlast,
            'perpage' => $perpage,
            'showmorestats' => optional_param('showmorestats', 0, PARAM_INT),
            'filter' => optional_param('filter', 'nofilter', PARAM_TEXT)
        ];
        $mform->set_data($defaultdata);
        $context = context_module::instance($cm->id);
        echo $OUTPUT->header();
        echo $renderer->render_st_stats_table($context, $perpage, $examtask, $exam);
        $mform->display();
        echo html_writer::script('
            $(function () { 
                $(\'[data-toggle="tooltip"]\').tooltip({
                    delay: { "show": 500, "hide": 100 }
                });
            });
        ');
        echo $OUTPUT->footer();
    }

    /***
     * @param $cm
     * @param $action
     * @return string|void
     * @throws \JsonException
     * @throws \Random\RandomException
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public static function output($cm, $action)
    {
        $context = \context_module::instance($cm->id);
        if (has_capability('exampractic/task:manage', $context)) {
            switch ($action) {
                case "manage":
                    self::manage_ticket($cm);
                    break;
                case 'manage_view':
                    return self::control_manage($cm);
                case "create_discipline_ticket":
                    $model = new exam_model();
                    $model->set_tickets($cm);
                    redirect(
                        new \moodle_url('/mod/exam/practic/task/manage/', array('id' => $cm->id, 'action' => 'view_tickets'), 2)
                    );
                    break;
                case 'delete_ticket':
                    self::delete_ticket($cm, array($_POST));
                    $model = new exam_model();
                    if (exam_model::cm_have_tickets($cm)) {
                        $model->update_no_imp_numbering($cm);
                        $model->update_imp_numbering($cm);
//                        $model->update_ticket($cm);             // если надо перенести все билеты в архив
                    }
                    redirect(
                        new \moodle_url('/mod/exam/practic/task/manage/',
                            ['id' => $cm->id, 'action' => 'view_tickets']
                        )
                    );
                    break;
                case 'setting_ticket':
                    $view = new exam_view();
                    $model = new exam_model();
                    $data = $model->get_tickets($cm,
                        [
                            'ticketid' => optional_param('ticketid', 0, PARAM_INT)
                        ]
                    );
                    $json_arr = json_decode($data->content, false);
                    $question_in_tickets = $model->get_question_by_arr($json_arr->ticket);
                    $question_in_course = $model->get_question_id_list($data->courseid);
                    if ($question_in_tickets == null && $question_in_course == null) {
                        $diff = null;
                    } else {
                        $diff = array_diff(array_keys($question_in_course), array_keys($question_in_tickets));
                    }
                    $question_in_course = $model->get_question_by_arr($diff);
                    $st_users_in_ticket = $model->get_users_by_arr(
                        $model->get_users_in_ticket(optional_param('ticketid', 0, PARAM_INT))
                    );
                    $st_users_in_course = $model->get_users_in_course($cm->course);


                    $view->output($view->ticket_form(
                            [
                                'question_in_ticket' => $question_in_tickets,
                                'question_in_course' => $question_in_course
                            ],
                            [
                                'sesskey' => $model->get_auth($_SESSION),
                                'data' => $_POST
                            ]
                        )
                        . '<h1 class="user-panel"> Панель пользователей </h1>'
                        . $view->ticket_form_users(
                            [
                                'user_in_ticket' => $st_users_in_ticket,
                                'user_in_course' => $st_users_in_course
                            ],
                            [
                                'sesskey' => $model->get_auth($_SESSION),
                                'data' => $_POST
                            ]
                        )
                        . $view->back_url('/mod/exam/practic/task/manage/', ['id' => $cm->id, 'action' => 'view_tickets'])
                    );


                    break;
                case 'st_ticket':
                    $view = new exam_view();
                    $model = new exam_model();
                    $model->set_ticket_for_st($cm);
                    $data = $model->get_tickets($cm,
                        [
                            'ticketid' => $model->get_stticket($cm),
                            'id' => optional_param('id', 0, PARAM_INT)
                        ]);
                    $ticket = self::control_ticket($data, $cm);
                    $view->set_title("Билет #" . $model->get_ticketnumber($model->get_stticket($cm)));
                    $view->output($ticket . self::answer_buttons($model, $view, $cm)
                        . $view->back_url('/mod/exam/practic/task/view.php', ['id' => $cm->id]));
                    break;
                case 'create_question':
                    global $PAGE;
                    $PAGE->activityheader->set_attrs([
                        'title' => get_string('create_questions', 'exampractic_task'),
                    ]);
                    $id = self::add_question($cm);
                    $url = new \moodle_url('/mod/exam/practic/task/manage/', array('id' => $cm->id, 'action' => 'view_questions'));
                    if (isset($id)) {
                        redirect($url, 'Вопрос добавлен', 2);
                    }
                    break;
                case "view_tickets":
                    exam_view::view_page(self::control_tickets($cm));
                    break;
                case 'view_ticket':
                    exam_view::view_page(self::control_view_ticket($cm));
                    break;
                case "view_questions":
                    $view = new exam_view();
                    $view->output(self::view_questions($cm));
                    break;
                case "view_question":
                    $view = new exam_view();
                    $view->output(self::view_question($cm));
                    break;
                case 'delete_question':
                    self::delete_question($cm);
                    $url = new \moodle_url('/mod/exam/practic/task/manage/', array('id' => $cm->id, 'action' => 'view_questions'));
                    if (self::delete_question($cm) == true) {
                        redirect($url, 'Удалено', 2);
                    } else {
                        redirect($url, 'Вопрос не найден', 2);
                    }
                    break;
                case 'setting_question':
                    self::edit_question($cm, optional_param('qid', 0, PARAM_INT) ?? null);
                    break;
                case 'move_out_module':
                    $model = new exam_model();
                    $model->update_ticket_important($cm, $_POST['ticketid'], 0);
                    $model->update_no_imp_numbering($cm);
                    $model->update_imp_numbering($cm);
                    $url = new \moodle_url('/mod/exam/practic/task/manage/', array('id' => $cm->id, 'action' => 'view_tickets'));
                    redirect($url, 'Признак значимости изменен', 2);
                    break;
                case 'move_in_module':
                    $model = new exam_model();
                    $model->update_ticket_important($cm, $_POST['ticketid'], 1);
                    $model->update_no_imp_numbering($cm);
                    $model->update_imp_numbering($cm);
                    $url = new \moodle_url('/mod/exam/practic/task/manage/', array('id' => $cm->id, 'action' => 'view_tickets'));
                    redirect($url, 'Признак значимости изменен', 2);
                    break;
                case 'old_tickets':
                    exam_view::view_page(self::control_archive_tickets($cm));
                    break;
                case 'grader':
                    self::control_grader($cm);
                    break;
                case 'view_stanswer':
                    self::control_stanswer($cm);
                    break;
                case "st_stats":
                    global $PAGE;
                    $PAGE->set_heading(get_string("view_st_stats", "exampractic_task"));
                    $PAGE->activityheader->set_attrs([
                        'title' => get_string("view_st_stats", "exampractic_task")
                    ]);
                    self::control_ststats($cm);
                    break;
                case "delete_stanswer":
                {
                    self::delete_stanswer(
                        required_param('uid', PARAM_INT),
                        required_param('id', PARAM_INT),
                    );
                    $url = new \moodle_url('/mod/exam/practic/task/manage/',
                        [
                            'id' => required_param('id', PARAM_INT),
                            'action' => "st_stats"
                        ]
                    );
                    redirect($url, 'Ответ удален', 2);
                }
                case "add_stattempt":
                    self::add_stattempt(
                        required_param('id', PARAM_INT),
                        required_param('uid', PARAM_INT)

                    );
                    $url = new \moodle_url('/mod/exam/practic/task/manage/', [
                        'id' => required_param('id', PARAM_INT),
                        'action' => "st_stats"]);
                    redirect($url, 'Попытка добавлена', 2);
                    break;
                default:
                    redirect(
                        new moodle_url('/course/view.php', array('id' => $cm->course)),
                        get_string('controller_not_process', 'exampractic_task'),
                        null,
                        'error'

                    );
                    break;
            }
        } elseif (has_capability('exampractic/task:view', $context)) {
            switch ($action) {
                case 'view':
                    exam_view::view_page(self::control_student_view($cm));
                    break;
                case 'output_view':
                    return self::control_student_view($cm);
                    break;
                case 'start_exam':
                    self::confirm_control_student_view($cm);
                    break;
                case 'answer':
                    self::control_student_answer($cm);
                    break;
                case 'st_ticket':
                    $view = new exam_view();
                    $model = new exam_model();
                    $data = $model->get_tickets($cm,
                        [
                            'ticketid' => $model->get_stticket($cm),
                            'id' => optional_param('id', 0, PARAM_INT)
                        ]);
                    $ticket = self::control_stticket($data, $cm);
                    $view->set_title("Билет #" . $model->get_ticketnumber($model->get_stticket($cm)));
                    $view->output($ticket . self::answer_buttons($model, $view, $cm)
                        . $view->back_url('/mod/exam/practic/task/view.php', ['id' => $cm->id]));
                    break;
                case "view_question":
                    $view = new exam_view();
                    $view->output(self::view_question($cm) . $view->back_btn_by_url(
                            new \moodle_url('/mod/exam/practic/task/manage/',
                                array('id' => $cm->id, 'action' => 'view_questions')
                            )
                        )
                    );
                    break;
                case 'delete_exam_answer':
                    self::confirm_control_student_delete_answer($cm);
                    break;
                case 'delete_student_answer':
                    self::delete_student_answer(
                        required_param('uid', PARAM_INT),
                        required_param('tid', PARAM_INT),
                        required_param('id', PARAM_INT),
                    );
                    $url = new \moodle_url('/mod/exam/practic/task/view.php', array('id' => required_param('id', PARAM_INT)));
                    redirect($url, 'Ответ удален', 2);
                    break;
                default:
                    redirect(
                        new moodle_url('/course/view.php', array('id' => $cm->course)),
                        get_string('controller_not_process', 'exampractic_task'),
                        null,
                        'error'
                    );
                    break;
            }
        }
    }

    /***
     * @param $data
     * @return void
     */
    private function add_question_in_ticket($data)
    {
        $model = new exam_model();
        $post_data = array();
        header('Content-Type: application/json; charset=utf-8');
        if ($model->question_write_in_ticket($data['tid'], $data['qid'])) {
            $post_data['message'] = 'Question add';
            $post_data['action'] = 'add';
        } else {
            $model->post_error_data('Error to add question', 400);
        };
        echo json_encode($post_data);
    }

    /***
     * @param $data
     * @return void
     */
    private function remove_question_in_ticket($data)
    {
        $model = new exam_model();
        $post_data = array();
        header('Content-Type: application/json; charset=utf-8');
        if ($model->question_write_out_ticket($data['tid'], $data['qid'])) {
            $post_data['message'] = 'Question remove';
            $post_data['action'] = 'remove';
        } else {
            $model->post_error_data('Error to remove question', 400);
        };
        echo json_encode($post_data);
    }

    /***
     * @param $data
     * @return void
     */
    private function add_user_in_ticket($data)
    {
        $model = new exam_model();
        $post_data = array();
        header('Content-Type: application/json; charset=utf-8');
        if ($model->user_write_in_ticket($data['tid'], $data['uid'])) {
            $post_data['message'] = 'User add';
            $post_data['action'] = 'add';
        } else {
            $model->post_error_data('Error to add user', 400);
        };
        echo json_encode($post_data);
    }

    /***
     * @param $data
     * @return void
     */
    private function remove_user_in_ticket($data)
    {
        $model = new exam_model();
        $post_data = array();
        header('Content-Type: application/json; charset=utf-8');
        if ($model->user_write_out_ticket($data['tid'], $data['uid'])) {
            $post_data['message'] = 'User remove';
            $post_data['action'] = 'remove';
        } else {
            $model->post_error_data('Error to remove user', 400);
        };
        echo json_encode($post_data);
    }

    /***
     * @param $data
     * @param $action
     * @return void
     */
    public function api($data, $action)
    {
        $model = new exam_model();
        $model->is_auth($data['sesskey']);
        switch ($action) {
            case 'add_question':
                if (empty($data['qid'])) {
                    $model->post_error_data('Question ID is missing', 422);
                }
                if (empty($data['tid'])) {
                    $model->post_error_data('Ticket ID is missing', 422);
                }
                $this->add_question_in_ticket($data);
                exit;
            case 'remove_question':
                if (empty($data['qid'])) {
                    $model->post_error_data('Question ID is missing', 422);
                }
                if (empty($data['tid'])) {
                    $model->post_error_data('Ticket ID is missing', 422);
                }
                $this->remove_question_in_ticket($data);
                exit;
            case 'add_user':
                if (empty($data['uid'])) {
                    $model->post_error_data('User ID is missing', 422);
                }
                if (empty($data['tid'])) {
                    $model->post_error_data('Ticket ID is missing', 422);
                }
                $this->add_user_in_ticket($data);
                exit;
            case 'remove_user':
                if (empty($data['uid'])) {
                    $model->post_error_data('User ID is missing', 422);
                }
                if (empty($data['tid'])) {
                    $model->post_error_data('Ticket ID is missing', 422);
                }
                $this->remove_user_in_ticket($data);
                exit;
            default:
                $model->post_error_data('Bad Request');
                break;
        }
        exit;
    }
}