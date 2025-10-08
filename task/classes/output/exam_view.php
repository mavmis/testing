<?php

namespace exampractic_task\output;

use exampractic_task\model\exam_model;

class exam_view
{
    public static function init_default($form, $cm)
    {
        $to_return =
            exam_model::get_imgtitle($cm);
//            model::get_pluginfile_urls($form, $cm->id, false);
//            format_module_intro('exam', $form, $cm->id, false) .
//            model::generate_file_list(\context_module::instance($cm->id)->id);
        return $to_return;
    }

    /***
     * @param $content
     * @return void
     */
    public static function view_page($content)
    {
        global $OUTPUT;
        echo $OUTPUT->header();
        echo $content;
        echo $OUTPUT->footer();
    }

    /***
     * @param $form
     * @param $cm
     * @return void
     */
    public function view($form, $cm)
    {
        $this->view_page(self::init_default($form, $cm));
    }

    /***
     * @param $exam
     * @param $cm
     * @param $comment
     * @return string
     */
    public static function viewcomment($exam, $cm, $comment)
    {
        return (
            '<div>' . $comment->output(true) . '</div>'
        );
    }

    /***
     * @param $cm
     *
     * @return string
     * @throws \moodle_exception
     */
    public function set_stcertified($cm)
    {
        $html =
            '<div class="block-answer"><h1 class="block-answer--action">Редактировать ответ</h1>'
            . \html_writer::link(new \moodle_url('/mod/exam/practic/task/view.php', array('id' => $cm->id, 'action' => "answer")), 'Редактировать ответ', array('class' => 'btn btn-primary'))
            . '</div>'
            . '<div class="block-answer"><h1 class="block-answer--action">Просмотр попытки</h1>'
            . \html_writer::link(new \moodle_url('/mod/exam/practic/task/view.php', array('id' => $cm->id, 'action' => "view_answer")), 'Просмотр', array('class' => 'btn btn-primary'))
            . '</div>';
        return $html;
    }

    /***
     * @param $cm
     *
     * @return string
     * @throws \moodle_exception
     */
    public function set_firstanswer($cm)
    {
        $html =
            '<div class="block-answer"><h1 class="block-answer--action">Добавить ответ</h1>'
            . \html_writer::link(new \moodle_url('/mod/exam/practic/task/view.php', array('id' => $cm->id, 'action' => "answer")), 'Добавить ответ', array('class' => 'btn btn-primary'))
            . '</div>';
        return $html;
    }

    /***
     * @param $html
     * @return void
     * @throws \coding_exception
     */
    public function output($html)
    {
        global $PAGE;
        $PAGE->requires->css(new \moodle_url('/mod/exam/practic/task/public/style.css'));
        self::view_page($html);
    }

    /***
     * @param $cm
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function back_btn($cm)
    {
        global $CFG;
        $referer = $_SERVER['HTTP_REFERER'] ?? null;

        if ($referer && strpos($referer, $CFG->wwwroot) === 0) {
            $url = new \moodle_url($referer);
        } else {
            $url = new \moodle_url('/mod/exam/view.php', ['id' => $cm->id]);
        }
        return \html_writer::link(
            $url,
            get_string('back', 'moodle'),
            ['class' => 'btn btn-secondary back_btn']
        );
    }

    /***
     * @param $url
     * @return string
     * @throws \coding_exception
     */
    public function back_btn_by_url($url)
    {
        return \html_writer::link(
            $url,
            get_string('back', 'moodle'),
            ['class' => 'btn btn-secondary back_btn']
        );
    }

    /***
     * @param $url
     * @param $data
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function back_url($url, $data)
    {
        $courseurl = new \moodle_url($url, $data);

        return \html_writer::link(
            $courseurl,
            get_string('back', 'moodle'), // Локализированная строка для "Назад к курсу".
            ['class' => 'btn btn-secondary back_btn']     // Добавляем класс для стилизации.
        );
    }

    /***
     * @return string
     */
    public function answerlogo()
    {
        return (
        '<div class="answerlogo"><h1>Ответ</h1></div>'
        );
    }

    /***
     * @param $form
     * @return void
     */
    public function display_form($form, $html = '')
    {
        global $OUTPUT;
        echo $OUTPUT->header();
        echo $html;
        echo $form->display();
        echo $OUTPUT->footer();
    }

    /***
     * @param $data
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function view_tickets($data)
    {
        global $OUTPUT;

        if (empty($data) || empty($data['tickets'])) {
            return '<div class="no-tickets-message"><p>' . get_string('no_tickets_found', 'exampractic_task') . '</p></div>';
        }

        $html = '';
        $id = required_param('id', PARAM_INT);

        foreach ($data['tickets'] as $key => $ticket) {
            $ticket['id'] = $id;
            $ticket['ticketid'] = $key;

            if (isset($ticket['userid']) && is_array($ticket['userid'])) {
                $ticket['userid'] = implode(', ', $ticket['userid']);
            }

            $html .= $OUTPUT->render_from_template('exampractic_task/ticket', $ticket);
        }
        return $html;
    }

    /***
     * @param $title
     * @return void
     * @throws \coding_exception
     */
    public function set_title($title)
    {
        global $PAGE;
        $PAGE->set_title(get_string('tickets_management', 'exampractic_task'));

        $PAGE->activityheader->set_attrs([
            'hidecompletion' => true,
            'title' => $title,
            'description' => ''
        ]);
    }

    /***
     * @param $data
     * @return string
     * @throws \moodle_exception
     */
    public function view_questions($data)
    {
        global $OUTPUT;

        $to_return = '';
        foreach ($data as $record) {
            $to_return .= $OUTPUT->render_from_template('exampractic_task/question', $record);
        }
        return $to_return;
    }

    /***
     * @param $data
     * @return string
     * @throws \moodle_exception
     */
    public function view_stquestions($data)
    {
        global $OUTPUT;

        $to_return = '';
        foreach ($data as $record) {
            $to_return .= $OUTPUT->render_from_template('exampractic_task/stquestion', $record);
        }
        return $to_return;

    }

    /**
     * @return string
     */
    public function no_tickets()
    {
        global $OUTPUT;
        return $OUTPUT->render_from_template('exampractic_task/no_tickets',
            ['no_tickets' => get_string('no_tickets_found', 'exampractic_task')]);

    }

    /***
     * @return bool|string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function no_questions()
    {
        global $OUTPUT;
        return $OUTPUT->render_from_template('exampractic_task/no_tickets',
            ['no_tickets' => get_string('no_question', 'exampractic_task')]
        );
    }

    /***
     * @param string $html
     * @param string $tag
     *
     * @return string
     *
     * @todo Узкое место так как функция оставляет только текст, убирает медиа контент
     */
    private function clean_html(string $html, string $tag)
    {
        $dom = new \DOMDocument();

        // Отключаем предупреждения, если HTML содержит ошибки
        libxml_use_internal_errors(true);
        $dom->loadHTML('<meta http-equiv="content-type" content="text/html; charset=utf-8">' . $html);
        libxml_clear_errors();

        $paragraphs = $dom->getElementsByTagName($tag);
        $cleaned = [];
        foreach ($paragraphs as $p) {
            $cleaned[] = trim($p->textContent);
        }

        return implode("\n", $cleaned);
    }

    /***
     * Form to view current questions int ticket and in course
     * @param $questions
     * @param $data
     *
     * @return bool|string
     * @throws \moodle_exception
     */
    public function ticket_form($questions, $data)
    {
        global $OUTPUT, $PAGE;
        $to_print = [
            'question_in_ticket' => [],
            'question_in_course' => []
        ];

        foreach ($questions['question_in_ticket'] as $val) {
            $to_print['question_in_ticket'][] = [
                'id' => $val->id,
                'name' => $val->name,
                'description' => $this->clean_html($val->description, 'p')
            ];
        }

        foreach ($questions['question_in_course'] as $val) {
            $to_print['question_in_course'][] = [
                'id' => $val->id,
                'name' => $val->name,
                'description' => $this->clean_html($val->description, 'p')
            ];
        }


        $PAGE->requires->js_call_amd('exampractic_task/setting', 'init', [$data]);
        $html = $OUTPUT->render_from_template('exampractic_task/form_to_add_questions', $to_print);
        return $html;
    }

    /***
     * @param $users
     * @param $data
     * @return bool|string
     * @throws \moodle_exception
     */
    public function ticket_form_users($users, $data)
    {
        global $OUTPUT, $PAGE;

        $to_print = [
            'user_in_ticket' => [],
            'user_in_course' => []
        ];

        $ticket_user_ids = array_map(function ($val) {
            return $val->id;
        }, $users['user_in_ticket']);

        foreach ($users['user_in_ticket'] as $val) {
            $to_print['user_in_ticket'][] = [
                'id' => $val->id,
                'name' => $val->firstname . ' ' . $val->lastname,
            ];
        }

        foreach ($users['user_in_course'] as $val) {
            if (!in_array($val->id, $ticket_user_ids)) {
                $to_print['user_in_course'][] = [
                    'id' => $val->id,
                    'name' => $val->firstname . ' ' . $val->lastname,
                ];
            }
        }

        $PAGE->requires->js_call_amd('exampractic_task/setting_users', 'init', [$data]);
        $html = $OUTPUT->render_from_template('exampractic_task/form_to_add_users', $to_print);
        return $html;
    }

    /***
     * @param $cm
     * @return array
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function get_view_tickets_link($cm)
    {
        return [
            (new \moodle_url('/mod/exam/practic/task/manage', ['id' => $cm->id, 'action' => "old_tickets"]))
                ->out(false) => get_string('archive_tickets', 'exampractic_task'),
            (new \moodle_url('/mod/exam/practic/task/manage', ['id' => $cm->id, 'action' => "view_tickets"]))
                ->out(false) => get_string('actually_tickets', 'exampractic_task'),
            (new \moodle_url('/mod/exam/practic/task/manage', ['id' => $cm->id, 'action' => "manage"]))
                ->out(false) => get_string('create_tickets', 'exampractic_task')
        ];
    }

    /**
     * @param $cm
     * @return array
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function get_view_question_link($cm)
    {
        return [
            (new \moodle_url('/mod/exam/practic/task/manage', ['id' => $cm->id, 'action' => "create_question"]))
                ->out(false) => get_string('create_question', 'exampractic_task'),
            (new \moodle_url('/mod/exam/practic/task/manage', ['id' => $cm->id, 'action' => "view_questions"]))
                ->out(false) => get_string('view_questions', 'exampractic_task')
        ];
    }

    /***
     * @param $cm
     * @return array[]
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function get_view_archive_tickets_link($cm)
    {
        return [
            [
                'link_href' => new \moodle_url('/mod/exam/practic/task/manage',
                    array('id' => $cm->id, 'action' => "view_tickets"), get_string('tickets', 'exampractic_task')),
                'link_class' => 'archive_tickets',
                'link_text' => get_string('actually_tickets', 'exampractic_task'),
            ],
            [
                'link_href' => new \moodle_url('/mod/exam/practic/task/manage',
                    array('id' => $cm->id, 'action' => "manage"), get_string('create_tickets', 'exampractic_task')),
                'link_class' => 'archive_tickets',
                'link_text' => get_string('create_tickets', 'exampractic_task'),
            ]
        ];
    }

    /***
     * @param $data
     * @return string
     * @throws \moodle_exception
     */
    public function view_tickets_footer($data)
    {
        global $OUTPUT, $PAGE;
        $html = '<div class="tickets-footer">';
        foreach ($data as $record) {
            $html .= $OUTPUT->render_from_template('exampractic_task/tickets_footer_links', $record);
        }
        $html .= "</div>";
        return $html;
    }

}