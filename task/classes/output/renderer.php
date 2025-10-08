<?php

namespace exampractic_task\output;

use context_course;
use flexible_table;
use html_table;
use html_table_cell;
use html_table_row;
use paging_bar;
use plugin_renderer_base, stdClass, html_writer, moodle_url, context_module;

defined('MOODLE_INTERNAL') || die();

class renderer extends plugin_renderer_base
{
    /***
     * Страница с рассмотрением экземпляра модуля на стороне студента
     *
     * @param $course
     * @param $instance
     * @param $cm
     * @param $data
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function view_student_page($course, $instance, $cm, $data)
    {
        $output = '';
        if (!$data['have_tickets']) {
            $output .= $this->no_tikcet_in_course();
        } else {
            $action_btn = $data['action_buttons'];
            foreach ($action_btn as $action) {
                $output .= $this->single_button(
                    new \moodle_url(
                        '/mod/exam/practic/task/view.php',
                        array(
                            'id' => $action['id'],
                            'action' => $action['action']
                        )
                    ),
                    $action['label']
                );
            }
        }
        $output .= $this->view_generaltable($data['generaltable']);;
        return $output;
    }

    /**
     * @param $grade
     * @param $grademax
     * @return string|null
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function view_grade_grader($grade, $grademax)
    {
        if ($grade == null) {
            return null;
        }
        $o = html_writer::start_div('feedback');
        $o .= html_writer::tag('h3', get_string("grades", 'exampractic_task'));
        $o .= html_writer::start_div('box boxaligncenter feedbacktable');
        $o .= html_writer::start_div('table-responsive');

        foreach ($grade as $key => $value) {
            $table = new html_table();
            $table->attributes['class'] = 'generaltable withborder';

            $cell1 = new html_table_cell(get_string('grade', 'exampractic_task'));
            if ($value->grade > $grademax) {
                $cell2 = new html_table_cell(format_float($grademax, 2) . '/' . format_float($grademax, 2));
            } else {
                $cell2 = new html_table_cell(format_float($value->grade, 2) . '/' . format_float($grademax, 2));
            }
            $row = new html_table_row();
            $row->cells = array($cell1, $cell2);
            $row->attributes['class'] = 'withborder--row';
            $table->data[] = $row;

            $row = new html_table_row();
            $cell1 = new html_table_cell(get_string('graded', 'exampractic_task'));
            $cell2 = new html_table_cell(userdate($value->timemodified));
            $row->cells = array($cell1, $cell2);
            $row->attributes['class'] = 'withborder--row';
            $table->data[] = $row;

            if ($value->tasktype == 1) { // 1 - Теория
                $row = new html_table_row();
                $cell1 = new html_table_cell(get_string('theory_part', 'exampractic_task'));
                $cell2 = new html_table_cell(get_string('theory_part', 'exampractic_task'));
                $row->cells = array($cell1, $cell2);
                $row->attributes['class'] = 'withborder--row';
                $table->data[] = $row;
            } elseif ($value->tasktype == 0) { // 0 - Практика
                $row = new html_table_row();
                $cell1 = new html_table_cell(get_string('practic_part', 'exampractic_task'));
                $cell2 = new html_table_cell(get_string('practic_part', 'exampractic_task'));
                $row->cells = array($cell1, $cell2);
                $row->attributes['class'] = 'withborder--row';
                $table->data[] = $row;
            }

            $row = new html_table_row();
            $cell1 = new html_table_cell(get_string('grader', 'exampractic_task'));
            $cell2 = new html_table_cell(html_writer::tag('a', $value->grader->lastname . ' ' .
                $value->grader->firstname, ['href' => new moodle_url('/user/profile.php', ['id' => $value->grader->id])]));
            $row->cells = array($cell1, $cell2);
            $row->attributes['class'] = 'withborder--row';
            $table->data[] = $row;
            $o .= \html_writer::table($table);
        }
        $o .= html_writer::end_div();
        $o .= html_writer::end_div();
        $o .= html_writer::end_div();
        return $o;
    }

    /**
     * @param $feedback
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function view_feedback_comment($feedback)
    {
        $o = html_writer::start_div('feedback');
        $o .= html_writer::tag('h3', get_string("feedback", 'exampractic_task'));
        $o .= html_writer::start_div('box boxaligncenter feedbacktable');
        $o .= html_writer::start_div('table-responsive');

        $table = new html_table();
        $table->attributes['class'] = 'generaltable withborder';

        if (!empty($feedback->commenttext)) {
            $row = new html_table_row();
            $cell1 = new html_table_cell(get_string('comment', 'exampractic_task'));

            $commenttext = format_text($feedback->commenttext, $feedback->commentformat);
            $cell2 = new html_table_cell($commenttext);

            $row->cells = array($cell1, $cell2);
            $row->attributes['class'] = 'withborder--row';
            $table->data[] = $row;
        }

        if (!empty($feedback->grader)) {
            $row = new html_table_row();
            $cell1 = new html_table_cell(get_string('grader', 'exampractic_task'));
            $cell2 = new html_table_cell(html_writer::tag('a',
                $feedback->grader->lastname . ' ' . $feedback->grader->firstname,
                ['href' => new moodle_url('/user/profile.php', ['id' => $feedback->grader->id])]
            ));
            $row->cells = array($cell1, $cell2);
            $row->attributes['class'] = 'withborder--row';
            $table->data[] = $row;
        }

        $o .= \html_writer::table($table);

        $o .= html_writer::end_div();
        $o .= html_writer::end_div();
        $o .= html_writer::end_div();
        return $o;
    }
    /***
     * Создание таблицы с первичной информацией на странице просмотра модуля. Пример массива данных
     * $cols = array(
     *     get_string('answer_status', 'exampractic_task') => 'Отправлено',
     *     get_string('grade_status', 'exampractic_task') => 'Оценено',
     *     get_string('timemodified', 'exampractic_task') => userdate(time()),
     *     get_string('answer') => 'Ответ',
     *     get_string('comment', 'exampractic_task') => 'Комментарий'
     * );
     *
     * @param array $cols
     * @return string
     * @throws \coding_exception
     */
    public function view_generaltable(array $cols, string $header_text = '')
    {
        $output = '';
        $table = new html_table();
        $table->data = array();

        // Добавляем CSS-класс для таблицы
        $table->attributes['class'] = 'generaltable withborder';

        foreach ($cols as $key => $value) {

            // Проверяем, является ли $value массивом
            if (is_array($value) && isset($value['value']) && isset($value['class'])) {
                $cell_value = $value['value']; // Значение ячейки
                $cell_class = $value['class']; // Класс для ячейки
            } else {
                // Если $value не массив, используем его как значение
                $cell_value = $value;
                $cell_class = '';
            }

            $cell1 = new html_table_cell($key);
            $cell2 = new html_table_cell($cell_value);
            $cell2->attributes['class'] = 'column-value ' . $cell_class;

            $row = new \html_table_row();
            $row->cells = array($cell1, $cell2);
            $row->attributes['class'] = 'withborder--row';


            $table->data[] = $row;
        }

        $output .= $this->generaltable_header(['label' => $header_text]);
        $output .= html_writer::table($table);
        return $output;
    }

    /**
     * Confirm button exam
     *
     * @param $cmid
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function view_confirm_start_exam_button($cmid)
    {
        $output = '';
        $output .= $this->confirm(
            get_string('confirm_start_exam', 'exampractic_task'),
            new \moodle_url('/mod/exam/practic/task/view.php', array('id' => $cmid, 'action' => 'answer')),
            new \moodle_url('/mod/exam/practic/task/view.php', array('id' => $cmid, 'action' => 'view')),
            [
                'method' => 'get',
                'hidden' => [
                    'token' => sesskey(),
                    'action' => 'confirm'
                ]
            ]
        );
        return $output;
    }

    /***
     * Подтвердить удаление ответа на билет для конкретно элемента модуля
     *
     * @param $cmid
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function view_confirm_delete_exam_answer($cmid, $data)
    {
        $output = '';
        $output .= $this->confirm(
            get_string('confirm_delete_exam', 'exampractic_task'),
            new \moodle_url(
                '/mod/exam/practic/task/view.php',
                array(
                    'id' => $cmid,
                    'action' => 'delete_student_answer',
                    'tid' => $data['tid'],
                    'uid' => $data['userid']
                )
            ),
            new \moodle_url(
                '/mod/exam/practic/task/view.php',
                array(
                    'id' => $cmid,
                    'action' => 'view'
                )
            ),
            [
                'method' => 'post',
                'hidden' => [
                    'token' => sesskey(),
                    'action' => 'confirm'
                ],
            ]
        );
        return $output;
    }

    /**
     * Страница с выводом информации о том что нет билетов
     *
     * @param $cm
     * @return string
     * @throws \moodle_exception
     */
    public function view_page_back_in_course($cm)
    {
        $output = '';
        $output .= $this->header();
        $output .= $this->no_tikcet_in_course();
        $output .= $this->continue_button(
            new \moodle_url('/mod/exam/practic/task/view.php', array('id' => $cm->id, 'action' => 'view'))
        );
        $output .= $this->footer();
        return $output;
    }

    /***
     * Страница ответа студента на билет
     *
     * @param $ticket_number
     * @param $questions
     * @param $form
     * @param $back_url
     * @return string
     * @throws \coding_exception
     */
    public function view_ticket($ticket_number, $questions)
    {
        $html = '<div class="exam-container">';
        $html .= $this->render_ticket_header($ticket_number);

        foreach ($questions as $question) {
            $html .= $this->render_question($question);
        }
        $html .= '</div>';
        return $html;
    }

    /***
     * Страница ответа студента на билет
     *
     * @param $ticket_number
     * @param $questions
     * @param $form
     * @param $back_url
     * @return string
     * @throws \coding_exception
     */
    public function view_page_answer_student_submission($instance, $ticket_number, $questions, $form, $back_url)
    {
        $html = $this->header();
        $html .= $this->view_ticket($ticket_number, $questions);
        if (!empty($instance->timelimit_task) && $instance->timelimit_task != 0){
            $html .= $this->render_from_template('mod_exam/timer', []);
        }
        $html .= $this->render_form($form);
        $html .= $this->single_button($back_url, get_string('back', 'exampractic_task'));
        $html .= $this->footer();

        return $html;
    }

    /***
     * Возвращает контейнер с элементами из items
     *
     * @param array $items
     * @return string
     */
    public function render_navitems(array $items)
    {
        $output = '';
        $output .= \html_writer::start_div('container-fluid tertiary-navigation');
        $output .= \html_writer::start_div('row');

        foreach ($items as $item) {
            $output .= \html_writer::start_div('navitem');
            $output .= \html_writer::link(
                $item['href'],
                $item['label'],
                ['class' => $item['class'] . ' mr-1']
            );
            $output .= \html_writer::end_div();
        }

        $output .= \html_writer::end_div();
        $output .= \html_writer::end_div();

        return $output;
    }

    /***
     * Рендер формы
     *
     * @param $form
     * @return false|string
     */
    protected function render_form($form)
    {
        ob_start();
        $form->display();
        return ob_get_clean();
    }

    /***
     * Заголовок таблицы при первичном просмотре
     *
     * @param array|null $options
     * @return string
     * @throws \coding_exception
     */
    public function generaltable_header(array $options = null)
    {
        $header_text = $options['label'] ?? get_string('generaltable_header', 'exampractic_task');
        $classes = $options['classes'] ?? 'generaltable_header';

        return \html_writer::tag('h3', $header_text, ['class' => $classes]);
    }


    /***
     * Вывод заголовка с номером билета
     *
     * @param int $ticket_number
     * @return string
     * @throws \coding_exception
     */
    public function render_ticket_header(int $ticket_number)
    {
        $content = html_writer::start_div('ticket-header card mb-4');
        // Заголовок с иконкой
        $icon = $this->pix_icon('i/ticket', '', 'moodle', ['class' => 'icon-ticket']);
        $content .= html_writer::tag('h2', $icon . get_string('ticketnum', 'exampractic_task', $ticket_number),
            ['class' => 'card-header h4']);
        return $content . html_writer::end_div();
    }

    /***
     * @param $ticket
     * @return string
     * @throws \coding_exception
     */
    public function render_ticket($ticket)
    {
        if ($ticket == null) {
            return '<div class="errorbox">' . get_string('no_tickets_found_st', 'exampractic_task') . '</div>';
        }
        $exam_model = new \exampractic_task\model\exam_model();
        $content = json_decode($ticket->content, false);
        $questions = $exam_model->get_question_by_arr($content->ticket);

        return $this->render_ticket_header($content->ticket_number) .
            $this->render_questions(array_values($questions));
    }

    /***
     * @return string
     * @throws \coding_exception
     */
    public function render_ticket_snapshot($ticket, $course)
    {
        if ($ticket == null) {
            return '<div class="errorbox">' . get_string('no_tickets_found_st', 'exampractic_task') . '</div>';
        }
        $content = json_decode($ticket, false);
        return $this->render_ticket_header($content->ticket_number)
            . $this->render_questions($content->questions, $course);
    }

    /***
     * Render answer
     *
     * @param $answer
     * @return string
     * @throws \coding_exception
     */
    public function render_answer($answer)
    {
        if ($answer == null) {
            return '<div class="errorbox">' . get_string('no_answer_st', 'exampractic_task') . '</div>';
        }
        $html = html_writer::start_div('question-card card mb-3', ['id' => 'question-' . $answer->id]);
        $html .= html_writer::start_div('card-body');
        $context = context_module::instance(get_coursemodule_from_instance('exam', $answer->examtaskid)->id);
        $html .= format_text(
            file_rewrite_pluginfile_urls(
                text: $answer->answer,
                file: 'pluginfile.php',
                contextid: $context->id,
                component: 'exampractic_task',
                filearea: 'textanswers',
                itemid: $answer->id
            ),
            FORMAT_HTML,
            [
                'context' => $context->id,
                'para' => true,
                'overflowdiv' => true
            ]
        );

        $html .= html_writer::end_div() . html_writer::end_div();
        return $html;
    }

    /***
     * @param $data
     * @param $cm
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function render_grading_navigation($data, $cm)
    {
        $output = html_writer::start_tag('div', ['class' => 'container-fluid', 'data-region' => 'grading-navigation-panel']);
        $output .= html_writer::start_tag('div', ['class' => 'row', 'data-region' => 'grading-navigation']);

        // Информация о задании и курсе
        $output .= html_writer::start_tag('div', ['class' => 'col-md-4', 'data-region' => 'assignment-info']);
        $output .= html_writer::link(
            new moodle_url('/course/view.php', ['id' => $data['course']->id]),
            get_string("course") . ': ' . format_string($data['course']->fullname),
            ['title' => 'Курс: ' . format_string($data['course']->fullname)]
        );
        $output .= '<br/>';
        $output .= html_writer::link(
            new moodle_url('/mod/exam/view.php', ['id' => $cm->id]),
            get_string("module", "exampractic_task") . ': ' . format_string($data['instance']->name),
            ['title' => 'Задание: ' . format_string($data['instance']->name)]
        );
        if (has_capability('moodle/course:manageactivities', context_module::instance($cm->id))) {
            $output .= html_writer::link(
                new moodle_url('/course/modedit.php', ['update' => $cm->id, 'return' => 1]),
                html_writer::tag('i', '', ['class' => 'icon fa fa-cog fa-fw', 'aria-hidden' => 'true']),
                ['aria-label' => 'Редактировать настройки', 'title' => 'Редактировать настройки']
            );
        }
        $output .= '<br/>';
        $output .= html_writer::link(
            new moodle_url('/mod/exam/practic/task/manage/', ['id' => $cm->id, 'action' => 'st_stats']),
            get_string('view_all_answers', "exampractic_task")
        );
        $output .= html_writer::end_tag('div');

        /// Информация о пользователе
        $output .= html_writer::start_tag('div', ['class' => 'col-md-4', 'data-region' => 'user-info']);
        $output .= html_writer::start_tag('h4');

        if (!empty($data['user'])) {
            $output .= html_writer::start_tag('a', ['href' => new moodle_url('/user/view.php',
                [
                    'id' => $data['user']->id,
                    'course' => $data['course']->id
                ]
            )]);

            $output .= html_writer::tag('img', '', [
                'src' => new moodle_url('/user/pix.php', ['file' => '/' . $data['user']->id . '/f1.jpg']),
                'class' => 'img-rounded',
                'height' => '40',
                'alt' => fullname($data['user'])
            ]);

            $output .= fullname($data['user']);

            $output .= html_writer::start_tag('em', ['class' => 'nowrap']);
            $output .= html_writer::tag('small', $data['user']->email, ['title' => $data['user']->email]);
            $output .= html_writer::end_tag('em');

            $output .= html_writer::start_tag('em', ['class' => 'nowrap']);
            if (!empty($data['instance']->timeclose)) {
                $output .= html_writer::tag('small', get_string('post_date', 'exampractic_task')
                    . userdate($data['instance']->timeclose),
                    ['title' => get_string('post_date', 'exampractic_task') . userdate($data['instance']->timeclose)]);
            }
            $output .= html_writer::end_tag('em');

            $output .= html_writer::end_tag('a');
        } else {
            $output .= html_writer::tag('strong', 'Тестовый показ', ['class' => 'text-muted']);
        }

        $output .= html_writer::end_tag('h4');
        $output .= html_writer::end_tag('div');


        // Селектор пользователей
        $output .= html_writer::start_tag('div', ['class' => 'col-md-4', 'data-region' => 'user-selector']);
        $output .= $this->uid_selector($data['user'], $data['users'], $data['instance']);
        $output .= html_writer::end_tag('div');

        $output .= html_writer::end_tag('div');
        $output .= html_writer::end_tag('div');

        return $output;
    }

    /***
     * @param $cm
     * @param $form
     * @param $output
     * @return string
     */
    public function render_grader_body($cm, $form, $output)
    {
        $html = '<div data-region="grade-panel" class="fullwidth">
                    <div data-region="grade" data-assignmentid="' . $cm->instance . '">';
        $html .= $this->render_form($form);
        $html .= '</div>';
        $html .= '</div>';

        return $html;
    }


    /***
     * @param $uid
     * @param $usersid
     * @param $instance
     * @return string
     * @throws \coding_exception
     */
    public function uid_selector($uid, $usersid, $instance)
    {
        $output = '';
        $output .= html_writer::start_tag('div', ['class' => 'alignment']);
        // Кнопки навигации
        $output .= html_writer::tag('a', '◄', [
            'href' => '#previous',
            'data-action' => 'previous-user',
            'aria-label' => get_string('previous_user', 'exampractic_task'),
            'title' => get_string('previous_user', 'exampractic_task'),
        ]);

        // Поле ввода и селектор
        $output .= html_writer::start_tag('span', ['data-region' => 'input-field']);
        $output .= html_writer::tag('label', get_string('edit_user', 'exampractic_task'), [
            'for' => 'form_autocomplete_input-12345',
            'class' => 'sr-only'
        ]);

        // Скрытый селектор (используется для хранения текущего значения)
        $output .= html_writer::tag('select', '', [
            'id' => 'change-user-select',
            'data-action' => 'change-user',
            'data-currentuserid' => $uid->id ?? null, // ID текущего пользователя
            'data-examid' => $instance->id, // ID задания
            'data-groupid' => '0', // ID группы
            'data-selected' => $uid->id ?? null, // Выбранный пользователь
            'aria-hidden' => 'true',
            'tabindex' => '-1',
            'style' => 'visibility: hidden; display: none;'
        ]);

        // Поле ввода для автозаполнения
        $output .= html_writer::start_tag('div', ['class' => 'form-autocomplete-input d-md-inline-block mr-md-2 position-relative']);
        $output .= html_writer::tag('input', '', [
            'type' => 'text',
            'id' => 'form_autocomplete_input-12345',
            'class' => 'form-control',
            'list' => 'form_autocomplete_suggestions-12345',
            'placeholder' => 'Изменить пользователя',
            'role' => 'combobox',
            'aria-expanded' => 'false',
            'autocomplete' => 'off',
            'autocorrect' => 'off',
            'autocapitalize' => 'off',
            'aria-autocomplete' => 'list',
            'aria-owns' => 'form_autocomplete_suggestions-12345 form_autocomplete_selection-12345',
            'data-fieldtype' => 'autocomplete',
            'style' => 'min-width: 21ch;',
            'data-initial-value' => ''
        ]);
        $output .= html_writer::tag('span', '▼', [
            'class' => 'form-autocomplete-downarrow position-absolute p-1',
            'id' => 'form_autocomplete_downarrow-12345'
        ]);
        $output .= html_writer::end_tag('div');

        // Список предложений (скрыт по умолчанию)
        $output .= html_writer::tag('ul', '', [
            'class' => 'form-autocomplete-suggestions',
            'id' => 'form_autocomplete_suggestions-12345',
            'role' => 'listbox',
            'aria-label' => get_string('autocomplete_suggestions', "exampractic_task"),
            'tabindex' => '-1',
            'aria-hidden' => 'true',
            'style' => 'display: none;'
        ]);

        $output .= html_writer::end_tag('span'); // Закрытие input-field

        // Кнопка навигации "Следующий пользователь"
        $output .= html_writer::tag('a', '►', [
            'href' => '#next',
            'data-action' => 'next-user',
            'aria-label' => get_string("next_user", 'exampractic_task'),
            'title' => get_string("next_user", 'exampractic_task')
        ]);
        $output .= '<br/>';

        // Информация о количестве пользователей
        $output .= html_writer::tag('span', '1' . get_string('of', 'exampractic_task') . sizeof($usersid), [
            'data-region' => 'user-count',
            'class' => 'm-1 h-5'
        ]);

        // Кнопка фильтров
        $output .= html_writer::start_tag('a', [
            'href' => '#',
            'data-region' => 'user-filters',
            'title' => get_string("user-filters", 'exampractic_task'),
            'aria-expanded' => 'false',
            'aria-controls' => 'filter-configuration-12345'
        ]);

        $output .= html_writer::tag('i', '', [
            'class' => 'icon fa fa-filter fa-fw',
            'aria-hidden' => 'true'
        ]);
        $output .= get_string("reset_table", 'exampractic_task');
        $output .= html_writer::end_tag('a');

        $selected_filter = optional_param('filter', 'none', PARAM_ALPHA);

// Форма фильтров (скрыта по умолчанию)
        $output .= html_writer::start_tag('div', [
            'data-region' => 'configure-filters',
            'id' => 'filter-configuration-12345',
            'class' => 'card card-large p-2',
            'aria-hidden' => 'true',
            'style' => 'display: none;'
        ]);
        $output .= html_writer::start_tag('form', ['id' => 'yui_3_18_1_1_12345_19']);
        $output .= html_writer::start_tag('span', ['class' => 'row px-3 py-1']);
        $output .= html_writer::tag('label', 'Фильтр', [
            'for' => 'filter-general-12345',
            'class' => 'text-right w-25 p-2 m-0'
        ]);

        $output .= html_writer::start_tag('select', [
            'name' => 'filter',
            'class' => 'custom-select w-50',
            'id' => 'filter-general-12345',
            'data-initial-value' => $selected_filter
        ]);

        $options = [
            'none' => get_string('none_filter', 'exampractic_task'),
            'notsubmitted' => get_string('notsubmitted', 'exampractic_task'),
            'requiregrading' => get_string('requiregrading', 'exampractic_task')
        ];

        foreach ($options as $value => $label) {
            $attributes = ['value' => $value];
            if ($value === $selected_filter) {
                $attributes['selected'] = 'selected';
            }
            $output .= html_writer::tag('option', $label, $attributes);
        }

        $output .= html_writer::end_tag('select');
        $output .= html_writer::end_tag('span');
        $output .= html_writer::end_tag('form');
        $output .= html_writer::end_tag('div'); // Закрытие configure-filters
        $output .= html_writer::end_tag('div'); // Закрытие alignment

        return $output;
    }

    /***
     * @param $questions
     * @return string
     * @throws \coding_exception
     */
    public function render_questions($questions, $course = null)
    {
        $html = '';
        foreach ($questions as $question) {
            $html .= $this->render_question($question, $course);
        }
        return $html;
    }

    /***
     * @param $student
     * @param $users
     * @return mixed|null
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
     * @param $student
     * @param $users
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function render_footer_nav($student, $users)
    {
        global $PAGE;
        // URL для сохранения и перехода к следующему пользователю
        $saveandnext_url = new moodle_url($PAGE->url, ['userid' => $this->get_next_userid($student, $users),
            'id' => optional_param('id', 0, PARAM_INT)]);

        // URL для отмены и возврата к элементу модуля
        $cancel_url = new moodle_url('/mod/exam/view.php', ['id' => optional_param('id', 0, PARAM_INT)]);

        // Создаем HTML-кнопки
        $buttons = html_writer::div(
            html_writer::tag('button', get_string('save', 'exampractic_task'), [
                'type' => 'submit',
                'class' => 'btn btn-primary m-1',
                'id' => 'savechanges',
            ]) .
            html_writer::tag('button', get_string('save_return', 'exampractic_task'), [
                'type' => 'submit',
                'class' => 'btn btn-primary m-1',
                'id' => 'saveandnext',
                'formaction' => $saveandnext_url
            ]) .
            html_writer::tag('a', get_string('cancel', 'exampractic_task'), [
                'href' => $cancel_url,
                'class' => 'btn btn-secondary m-1',
                'id' => 'cancelbutton'
            ]),
            'd-flex justify-content-between p-3 border-top bg-white'
        );

        return $buttons;
    }

    /***
     * Рендер вопроса
     *
     * @param stdClass $question
     * @param $course
     * @return string
     * @throws \coding_exception
     */
    public function render_question(stdClass $question, $course = null)
    {
        $content = html_writer::start_div('question-card card mb-3', ['id' => 'question-' . $question->id]);

        // Заголовок вопроса
        $content .= html_writer::start_tag('div', ['class' => 'question-title card-header']);
        $content .= html_writer::tag('h4', format_string($question->name), ['class' => 'question-heading']);
        $content .= html_writer::tag('p', $question->type == 0
            ? get_string('practical', 'exampractic_task')
            : get_string('theoretical', 'exampractic_task'), ['class' => 'question-type']);
        $content .= html_writer::end_tag('div');
        // Содержание вопроса
        $content .= html_writer::start_div('card-body');
        $content .= format_text(
            file_rewrite_pluginfile_urls(
                $question->description,
                'pluginfile.php',
                context_course::instance($question->course ?? $course->id)->id,
                'exampractic_task',
                'question',
                $question->id
            ),
            FORMAT_HTML,
            [
                'context' => context_course::instance($question->course ?? $course->id)->id,
                'para' => true,
                'overflowdiv' => true

            ]
        );

        // Дополнительные элементы (пример)
        if ($question->important) {
            $content .= $this->pix_icon('i/star', "sssss", 'moodle',
                ['class' => 'question-important-icon']);
        }

        return $content . html_writer::end_div() . html_writer::end_div();
    }

    /**
     * @param $answer
     * @return string
     * @throws \coding_exception
     */
    public function render_student_answer($answer)
    {
        if (!$answer) {
            return html_writer::div(get_string('no_answer_submitted', 'exampractic_task'), 'alert alert-warning');
        }
        return '';
    }

    /***
     * @param array $tickets
     * @param $cm
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function render_tickets_table(array $tickets, $cm)
    {
        global $PAGE;
        $params = $_GET;
        $sort = optional_param('sort', 'name', PARAM_ALPHA);
        $order = optional_param('order', 'asc', PARAM_ALPHA);
        $reverse = ($order === 'asc') ? 'desc' : 'asc';

        unset($params['sort'], $params['order']);
        $baseurl = new moodle_url('/mod/exam/practic/task/manage/', array_merge($params, [
            'id' => $cm->id,
            'action' => 'view_tickets'
        ]));

        $html = '<div style="overflow-x:auto;">
            <table class="generaltable exam-questions-table" style="width: 100%;">
                <thead class="exam-questions-head">
                    <tr class="exam-questions-head--elements">
                        <th>' . 'Номер' . '</a></th>
                        <th>' . get_string('questions', 'exampractic_task') . '</th>
                        <th>' . get_string('users') . '</th>
                        <th>' . get_string('important', 'exampractic_task') . '</th>
                        <th>' . get_string('settings', 'exampractic_task') . '</th>
                    </tr>
                </thead>
                <tbody>';

        foreach ($tickets as $ticket) {
            $ticket->cmid = $cm->id;
            $html .= $this->render_ticket_row($ticket);
        }
        $html .= '</tbody></table></div>';
        $PAGE->requires->js_call_amd("exampractic_task/toggle_elem", "init");
        return $html;

//        $html = '<div style="overflow-x:auto;">
//        <table class="generaltable exam-tickets-table" style="width: 100%;">
//            <thead>
//                <tr>
//                    <th> Номер</th>
//                    <th> Вопросы</th>
//                    <th> Пользователи</th>
//                    <th> Настройка</th>
//                </tr>
//            </thead>
//            <tbody>';
//
//        foreach ($tickets as $ticket) {
//            $html .= '<tr>
//            <td>' . format_string($ticket->number) . '</td>
//            <td>' . implode(', ', $ticket->questions) . '</td>
//            <td>' . implode(', ', array_map('fullname', $ticket->users)) . '</td>
//            <td class="action-icons">';
//            $html .= $this->create_ticket_icon($cm,'delete_ticket', $ticket, 'fa-trash', 'danger');
//            $html .= $this->create_ticket_icon($cm,'edit_ticket', $ticket, 'fa-cog', 'secondary');
//            $html .= $this->create_ticket_icon($cm,'view_ticket', $ticket, 'fa-eye', 'info');
//            $html .= $this->create_ticket_icon($cm,'archive_ticket', $ticket, 'fa-archive', 'warning');
//            $html .= '</td></tr>';
//        }
//        return $html;
    }

    /***
     * @param $ticket
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    private function render_ticket_row($ticket)
    {
        $questionlinks = [];
        foreach ($ticket->questions as $question) {
            $desc = shorten_text(strip_tags($question->description, '<p><br><b><i><ul><ol><li>'), 20);
            $label = format_string($question->name . ' - ' . $desc);
            $url = new moodle_url('/mod/exam/practic/task/manage/', [
                'id' => $ticket->cmid,
                'qid' => $question->id,
                'action' => 'setting_question'
            ]);
            $questionlinks[] = html_writer::link($url, $label, ['target' => '_blank', 'class' => 'question-link']);
        }

        $userlinks = [];
        foreach ($ticket->users as $user) {
            $url = new moodle_url('/user/profile.php', ['id' => $user->id]);
            $userlinks[] = html_writer::link($url, $user->firstname . ' ' . $user->lastname,
                ['target' => '_blank', 'class' => 'user-link']);
        }

        $importance = $ticket->important == 1
            ? get_string("important_in_procces", 'exampractic_task')
            : '-';

        $firstquestion = array_shift($questionlinks);
        $questionshtml = html_writer::div($firstquestion, 'question-first');

        if (!empty($questionlinks)) {
            // Кнопка новая — универсальное скрытие
            $buttonNew = html_writer::tag('button', '+', [
                'class' => 'toggle-hidden',
                'data-target' => 'desc-' . $ticket->id,
                'type' => 'button'
            ]);

            $hidden = html_writer::div(implode('<br>', $questionlinks), 'full-desc', [
                'id' => 'desc-' . $ticket->id,
                'style' => 'display:none;'
            ]);

            $questionshtml = html_writer::div($buttonNew . $questionshtml . $hidden, 'question-container');
        }
        $firstuser = array_shift($userlinks);
        $usershtml = html_writer::div($firstuser, 'user-first');
        if (!empty($userlinks)) {
            $buttonNew = html_writer::tag('button', '+', [
                'class' => 'toggle-hidden',
                'data-target' => 'users-' . $ticket->id,
                'type' => 'button'
            ]);
            $hidden = html_writer::div(implode('<br>', $userlinks), 'users-hidden', [
                'id' => 'users-' . $ticket->id,
                'style' => 'display:none;'
            ]);

            $usershtml = html_writer::div($buttonNew . $usershtml . $hidden, 'user-container');
        }
        $row = html_writer::start_tag('tr');
        $row .= html_writer::tag('td',
            format_string($ticket->number),
            ['class' => 'ticket-number']
        );
        $row .= html_writer::tag('td',
            $questionshtml,
            ['class' => 'ticket-questions']
        );
        $row .= html_writer::tag('td',
            $usershtml,
            ['class' => 'ticket-users']
        );
        $row .= html_writer::tag('td',
            $importance,
            ['class' => 'ticket-importance']
        );
        $params = array(
            'id' => $ticket->cmid,
            'ticketid' => $ticket->id
        );
        // Кнопки
        $actions = $this->create_icon_link('delete_ticket', $params, 'fa-trash', 'danger');
        //$actions .= $this->create_icon_link('setting_ticket', $params, 'fa-cog', 'secondary');
        $actions .= $this->create_icon_link('view_ticket', $params, 'fa-eye', 'info');
        $actions .= $ticket->important == 1
            ? $this->create_icon_link('move_out_module', $params, 'fa-archive', 'warning')
            : $this->create_icon_link('move_in_module', $params, 'fa-archive', 'warning');
        $row .= html_writer::tag('td',
            $actions,
            ['class' => 'action-icons']
        );
        $row .= html_writer::end_tag('tr');
        return $row;
    }

    /***
     * @param $action
     * @param $params
     * @param $icon
     * @param $color
     * @return string
     * @throws \coding_exception
     */
    private function create_icon_link($action, $params, $icon, $color)
    {
        $params['action'] = $action;
        $formcontent = '';

        foreach ($params as $name => $value) {
            $formcontent .= html_writer::empty_tag('input', [
                'type' => 'hidden',
                'name' => $name,
                'value' => $value
            ]);
        }
        $buttonicon = html_writer::tag('i', '', ['class' => 'fa ' . $icon . ' text-' . $color]);
        $formcontent .= html_writer::empty_tag('input', [
            'type' => 'hidden',
            'name' => 'sesskey',
            'value' => sesskey()
        ]);
        $formcontent .= html_writer::tag('button', $buttonicon, [
            'type' => 'submit',
            'class' => 'btn btn-sm btn-light',
            'title' => get_string($action, 'exampractic_task')
        ]);
        return html_writer::tag('form', $formcontent, [
            'method' => 'post',
            'action' => new moodle_url('/mod/exam/practic/task/manage/'),
            'style' => 'display:inline-block; margin: 0 2px;',
        ]);
    }


    /**
     * Генерирует таблицу с вопросами.
     * @throws \moodle_exception
     */
    public function render_table_form($data, $cm, array $options = null, $selected = null)
    {
        global $PAGE;
        $html = '';
        if (is_array($options)) {
            $pagingbar = new paging_bar(
                $options['total'],
                $options['page'],
                $options['perpage'],
                new moodle_url('/mod/exam/practic/task/manage/', array_merge($_GET, ['id' => $cm->id, 'action' => 'view_questions']))
            );
            $html .= $this->render($pagingbar);
        }
        if ($selected == 'tickets') {
            $html .= $this->render_tickets_table($data, $cm);
        } else if ($selected == 'questions') {
            $html .= $this->render_questions_table($data, $cm);
        }
        if ($pagingbar != null) {
            $html .= $this->render($pagingbar);
        }
        $PAGE->requires->js_call_amd("exampractic_task/toggle_elem", "init");
        return $html;
    }

    /***
     * Рендер таблицы с вопросами
     *
     * @param $questions
     * @param $cm
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    private function render_questions_table($questions, $cm)
    {
        $params = $_GET;
        $sort = optional_param('sort', 'name', PARAM_ALPHA);
        $order = optional_param('order', 'asc', PARAM_ALPHA);
        $reverse = ($order === 'asc') ? 'desc' : 'asc';

        unset($params['sort'], $params['order']);
        $baseurl = new moodle_url('/mod/exam/practic/task/manage/', array_merge($params, [
            'id' => $cm->id,
            'action' => 'view_questions'
        ]));

        $html = '<div style="overflow-x:auto;">
            <table class="generaltable exam-questions-table" style="width: 100%;">
                <thead class="exam-questions-head">
                    <tr class="exam-questions-head--elements">
                        <th style="width: 10%;"><a href="' . new moodle_url($baseurl, ['sort' => 'name', 'order' =>
                ($sort === 'name' ? $reverse : 'asc')]) . '">' .
            get_string('name_quesiton', 'exampractic_task') . '</a></th>
                        <th style="width: 10%;">' . get_string('status', 'exampractic_task') . '</th>
                        <th style="width: 10%;"><a href="' . new moodle_url($baseurl, ['sort' => 'type', 'order' =>
                ($sort === 'type' ? $reverse : 'asc')]) . '">' .
            get_string('tasktype', 'exampractic_task') . '</a></th>
                        <th style="width: 50%;">' . get_string('description', 'exampractic_task') . '</th>
                        <th style="width: 20%;">' . get_string('settings', 'exampractic_task') . '</th>
                    </tr>
                </thead>
                <tbody>';

        foreach ($questions as $question) {
            $html .= $this->render_question_row($question);
        }
        $html .= '</tbody></table></div>';
        return $html;
    }


    /***
     * Рендер таблицы с вопросами строка
     *
     * @param $questions
     * @param $cm
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    private function render_question_row($question)
    {
        $clean_description = strip_tags($question->description, '<p><br><b><i><ul><ol><li>');
        $short_description = shorten_text($clean_description, 40);
        $tasktype = $question->type == 0 ? get_string('practical', 'exampractic_task') : get_string('theoretical', 'exampractic_task');

        $html = '<tr class="question-row">
            <td>' . format_string($question->name) . '</td>
            <td>' . format_string($question->important ? get_string('important_in_procces', 'exampractic_task') : '-') . '</td>
            <td>' . format_string($tasktype) . '</td>
            <td>
                <button class="toggle-description" data-question-id="' . $question->id . '">+</button>
                <span class="short-desc">' . $short_description . '</span>
                <div class="full-desc" id="desc-' . $question->id . '" style="display: none;">' . format_text($clean_description, $question->format) . '</div>
            </td>
            <td class="action-icons">';
        $html .= $this->create_action_icon('delete_question', $question, 'fa-trash', 'danger');
        $html .= $this->create_action_icon('setting_question', $question, 'fa-cog', 'secondary');
        $html .= $this->create_action_icon('view_question', $question, 'fa-eye', 'info');
        $html .= '</td></tr>';
        return $html;
    }

    /***
     * Создание иконки для взаимодействия
     * @param $action
     * @param $question
     * @param $icon
     * @param $color
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    private function create_action_icon($action, $question, $icon, $color)
    {
        $params = [
            'id' => $question->cmid,
            'qid' => $question->id,
            'action' => $action,
            'sesskey' => sesskey()
        ];
        return html_writer::link(
            new moodle_url('/mod/exam/practic/task/manage/', $params),
            html_writer::tag('i', '', ['class' => 'fa ' . $icon . ' text-' . $color]),
            ['class' => 'btn btn-sm btn-light', 'title' => get_string($action, 'exampractic_task')]
        );
    }

    /***
     * @return string
     * @throws \coding_exception
     */
    public function no_tikcet_in_course()
    {
        return (
            ' <div class="alert alert-warning alert-block fade in" role = "alert" data-aria-autofocus="true">'
            . get_string('no_actually_tickets_found', 'exampractic_task') .
            ' </div > '
        );
    }

    /**
     * @param moodle_url $baseurl
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function render_initial_bar(\moodle_url $baseurl) {
        $letters = ['А','Б','В','Г','Д','Е','Ё','Ж','З','И','К','Л','М','Н','О','П','Р','С','Т','У','Ф','Х','Ц','Ч','Ш','Щ','Э','Ю','Я'];

        $currentfirst = optional_param('tifirst', '', PARAM_RAW_TRIMMED);
        $currentlast  = optional_param('tilast', '', PARAM_RAW_TRIMMED);
        $perpage      = optional_param('perpage', 0, PARAM_INT);

        $generate_alpha = function($letters, $urlvar, $otherletter, $othervar) use ($baseurl, $perpage) {
            $alpha = [];
            foreach ($letters as $letter) {
                $letterurl = new \moodle_url($baseurl);
                $letterurl->param($urlvar, $letter);
                $letterurl->param($othervar, $otherletter);
                $letterurl->param('perpage', $perpage);
                $alpha[$letter] = $letter; // <-- объект moodle_url
            }
            return $alpha;
        };

        $alpha_first = $generate_alpha($letters, 'tifirst', $currentlast, 'tilast');
        $alpha_last  = $generate_alpha($letters, 'tilast', $currentfirst, 'tifirst');

        $initialsfirst = new \initials_bar($currentfirst, 'firstinitial',
            get_string('firstname', 'core'), 'tifirst', $baseurl, $alpha_first);
        $initialslast  = new \initials_bar($currentlast,  'lastinitial',
            get_string('lastname', 'core'),  'tilast',  $baseurl, $alpha_last);

        return $this->render($initialsfirst) . $this->render($initialslast);
    }

    /**
     * @param $examtask
     * @param $cm
     * @return void
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function navigation_examtask($examtask, $cm)
    {
        global $PAGE;
        $items = [];

        if (!empty($examtask->include_theory) || !empty($examtask->include_practic)) {
            $items = [
                [
                    'text' => get_string('view_st_stats', 'exampractic_task'),
                    'href' => (new moodle_url('/mod/exam/practic/task/manage/', [
                        'id' => $cm->id,
                        'action' => 'st_stats'
                    ]))->out(false),
                    'key' => 'exampractic_stats'
                ],
                [
                    'text' => get_string('tickets', 'exampractic_task'),
                    'href' => (new moodle_url('/mod/exam/practic/task/manage/', [
                        'id' => $cm->id,
                        'action' => 'manage'
                    ]))->out(false),
                    'key' => 'examtask_ticket'
                ],
                [
                    'text' => get_string('theorypractic_part', 'exampractic_task'),
                    'href' => (new moodle_url('/mod/exam/practic/task/manage/', [
                        'id' => $cm->id,
                        'action' => 'create_question'
                    ]))->out(false),
                    'key' => 'exampractic_task'
                ]
            ];
        }

        $PAGE->requires->js_call_amd(
            'mod_exam/moremenu_additional',
            'init',
            [[
                'examtask' => [
                    'include_theory' => !empty($examtask->include_theory) ? 1 : 0,
                    'include_practic' => !empty($examtask->include_practic) ? 1 : 0,
                    'id' => $examtask->id
                ],
                'items' => $items
            ]]
        );
    }

    /**
     * @param $context
     * @param $instanceid
     * @return string
     * @throws \coding_exception
     */
    public function render_st_stats_table($context, $perpage, $examtask, $exam) {
        global $PAGE;
        $sort = optional_param('tsort', 'lastname', PARAM_ALPHA);
        $order = optional_param('tdir', SORT_ASC, PARAM_INT);
        $table = new \exampractic_task\local\table\grading_table('examtask_grading', $context,
            $exam, $examtask, $perpage);
        $table->sortable(true, $sort, $order);
        $table->pagesize = $perpage;
        $table->set_cm();
        $table->define_baseurl($PAGE->url);

        ob_start();
        $table->out($perpage, true);
        $tablehtml = ob_get_clean();

        return html_writer::div(
            $tablehtml,
            'no-overflow',
            ['id' => 'examtask-grading-wrapper']
        );
    }



}
