<?php

namespace exampractic_task\form;

use exampractic_task\local\controller\exam_controller;
use exampractic_task\model\exam_model;
use html_writer;
use moodle_url;
use moodleform;
use exampractic_task\navigation\views\examtask_exist;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

class exam_grader_form extends moodleform
{
    /***
     * @param $ticket
     * @return string
     * @throws \coding_exception
     */
    public function ticket_section($ticket)
    {
        global $PAGE;
        return $PAGE->get_renderer('exampractic_task', null, RENDERER_TARGET_GENERAL)->render_ticket($ticket);
    }

    /***
     * @param $answer
     * @return mixed
     */
    public function answer_section($answer)
    {
        global $PAGE;
        return $PAGE->get_renderer('exampractic_task', null, RENDERER_TARGET_GENERAL)->render_answer($answer);
    }

    /***
     * json ticket obj to render snapshot
     * @param $ticket
     * @return mixed
     */
    public function ticket_snapshot($ticket)
    {
        global $PAGE;
        return $PAGE->get_renderer('exampractic_task', null, RENDERER_TARGET_GENERAL)
            ->render_ticket_snapshot($ticket, $this->_customdata['course']);
    }

    /***
     * @return void
     * @throws \coding_exception
     */
    public function definition()
    {
        $mform = $this->_form;
        $exam_controller = new exam_controller();
        // Вывод билета
        $mform->addElement('header', 'ticket', get_string('ticket_in_bank', 'exampractic_task'));
        $mform->setExpanded('ticket', false);
        $mform->addElement('html', $this->ticket_section($this->_customdata['ticket'] ?? null));

        // Вывод снапшота ответа
        $mform->addElement('header', 'ticket_snapshot', get_string('ticket_snapshot', 'exampractic_task'));
        $mform->setExpanded('ticket_snapshot', true);
        $mform->addElement('html', $this->ticket_snapshot($this->_customdata['answer']->content ?? null));

        // Вывод ответа
        $mform->addElement('header', 'answer', get_string('answer', 'exampractic_task'));
        $mform->setExpanded('answer', true);
        $mform->addElement('html', $this->answer_section($this->_customdata['answer'] ?? null));

        //Статус блок
        $mform->addElement('header', 'answer_status', get_string('answer_status', 'exampractic_task'));
        $mform->setExpanded('answer_status', true);

        // Comment
        $mform->addElement('static', 'comment', get_string('comment', 'exampractic_task'),
            $exam_controller::comment_area($this->_customdata['cm'], $this->_customdata['user']->id) ?? '');

        // Максимальная оценка
        $maxgrade = isset($this->_customdata['instance']->grade) ? $this->_customdata['instance']->grade : '-';
        $mform->addElement('static', 'max_grade', get_string('max_grade', 'exampractic_task'), $maxgrade);

        // Итоговая оценка в журнале
//        $currentgrade = '-';
//        $gradesinfo = grade_get_grades(
//            $this->_customdata['instance']->course,
//            'mod',
//            'exam',
//            $this->_customdata['instance']->id,
//            $this->_customdata['user']->id
//        );
//        if (!empty($gradesinfo->items) && !empty($gradesinfo->items[0]->grades)) {
//            $grades = $gradesinfo->items[0]->grades;
//            if (isset($grades[$this->_customdata['user']->id]) && $grades[$this->_customdata['user']->id]->grade !== null) {
//                $currentgrade = $grades[$this->_customdata['user']->id]->grade;
//            }
//        }
//        $mform->addElement('static', 'current_grade', get_string('current_grade', 'exampractic_task'), $currentgrade);

        // Время ответа на билет
        $answer_time = '-';
        if (!empty($this->_customdata['answer']) && !empty($this->_customdata['answer']->timemodified)) {
            $answer_time = userdate($this->_customdata['answer']->timemodified);
        }
        $mform->addElement('static', 'answer_time', get_string('submission_time', 'exampractic_task'), $answer_time);

        // Время дед лайна
        if ($this->_customdata['instance']->timeclose != 0) {
            $mform->addElement('static', 'deadline', get_string('deadline', 'exampractic_task'),
                userdate($this->_customdata['instance']->timeclose));
        }

        // Feedback
        if (examtask_exist::comment_exist($this->_customdata['instance']->id ?? null)) {
            $mform->addElement('header', 'feedback', get_string('feedback', 'exampractic_task'));
            $mform->addElement('editor', 'feedback_comment', get_string('comment', 'exampractic_task'),
                array('rows' => 10, 'maxbytes' => 0, 'trusttext' => true, 'enable_filemanagement' => false));
            $mform->setType('feedback_comment', PARAM_RAW);
        }

        // Grade
        $mform->addElement('header', 'grader', get_string('grade', 'exampractic_task'));

        // Проверяем, включены ли теория и практика
        if (examtask_exist::theorytask_exist($this->_customdata['instance']->id ?? null)) {
            $mform->addElement('text', 'theory_grade', get_string('theory_part', 'exampractic_task'));
            $mform->setType('theory_grade', PARAM_INT);
            $mform->addRule('theory_grade', get_string('required'), 'required', null, 'client');
        }

        if (examtask_exist::practictask_exist($this->_customdata['instance']->id ?? null)) {
            $mform->addElement('text', 'practic_grade', get_string('practic_part', 'exampractic_task'));
            $mform->setType('practic_grade', PARAM_INT);
            $mform->addRule('practic_grade', get_string('required'), 'required', null, 'client');
        }

        // Кнопки управления
        $buttonarray = [];
        $buttonarray[] = $mform->createElement('submit', 'save', get_string('save', 'exampractic_task'));
        $buttonarray[] = $mform->createElement('submit', 'save_return', get_string('save_return', 'exampractic_task'));
        $buttonarray[] = $mform->createElement('cancel', 'cancel', get_string('cancel', 'exampractic_task'));


        $mform->addGroup($buttonarray, 'buttonar', '', [' '], false);

    }

    /***
     * @return false|mixed
     * @throws \dml_exception
     */
    public function get_max_grade()
    {
        global $DB;
        return $DB->get_field('exam', 'grade', ['id' => $this->_customdata['instance']->id]);
    }

    /***
     * @param $data
     * @param $files
     * @return array
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public function validation($data, $files)
    {
        $errors = [];
        $rawgrade = $this->get_max_grade();
        if (!empty($data['theory_grade']) && $data['theory_grade'] > $rawgrade) {
            $errors['theory_grade'] = get_string('error_max_grade', 'exampractic_task', $rawgrade);
        }
        if (!empty($data['practic_grade']) && $data['practic_grade'] > $rawgrade) {
            $errors['practic_grade'] = get_string('error_max_grade', 'exampractic_task', $rawgrade);
        }
        if (!empty($data['practic_grade']) && $data['practic_grade'] < 0) {
            $errors['practic_grade'] = get_string('error_min_grade', 'exampractic_task', 0);
        }
        if (!empty($data['theory_grade']) && $data['theory_grade'] < 0) {
            $errors['theory_grade'] = get_string('error_min_grade', 'exampractic_task', 0);
        }
        return $errors;
    }

}
