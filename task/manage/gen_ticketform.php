<?php
defined('MOODLE_INTERNAL') || die();
require_once($CFG->libdir . '/formslib.php');

class exam_gentickets_form extends moodleform
{
    public function definition()
    {
        $mform = $this->_form;

        $mform->addElement('text', 'theory_questions_count', get_string('theory_questions_count', 'exampractic_task'));
        $mform->setType('theory_questions_count', PARAM_INT);
        $mform->setDefault('theory_questions_count', 0);
        $mform->addRule('theory_questions_count', get_string('required'), 'required', null, 'client');
        $mform->addRule('theory_questions_count', get_string('numeric', 'exampractic_task'), 'numeric', null, 'client');

        $mform->addElement('text', 'practice_questions_count', get_string('practice_questions_count', 'exampractic_task'));
        $mform->setType('practice_questions_count', PARAM_INT);
        $mform->setDefault('practice_questions_count', 0);
        $mform->addRule('practice_questions_count', get_string('required'), 'required', null, 'client');
        $mform->addRule('practice_questions_count', get_string('numeric', 'exampractic_task'), 'numeric', null, 'client');

        $mform->addElement('text', 'tickets_count', get_string('tickets_count', 'exampractic_task'));
        $mform->setType('tickets_count', PARAM_INT);
        $mform->addRule('tickets_count', get_string('required'), 'required', null, 'client');
        $mform->addRule('tickets_count', get_string('numeric', 'exampractic_task'), 'numeric', null, 'client');

        $this->add_action_buttons(true, get_string('create_tickets', 'exampractic_task'));
    }

    public function validation($data, $files)
    {
        $errors = parent::validation($data, $files);
        if ($data['theory_questions_count'] < 0) {
            $errors['theory_questions_count'] = get_string('error_positive_number', 'exampractic_task');
        }
        if ($data['practice_questions_count'] < 0) {
            $errors['practice_questions_count'] = get_string('error_positive_number', 'exampractic_task');
        }
        if ($data['tickets_count'] < 0) {
            $errors['tickets_count'] = get_string('error_positive_number', 'exampractic_task');
        }
        if (isset($data['practice_questions_count']) && $data['practice_questions_count'] < 0) {
            $errors['practice_questions_count'] = get_string('error_positive_number', 'exampractic_task');
        }
        if (isset($data['theory_questions_count']) && ($data['theory_questions_count'] == 0 && $data['practice_questions_count'] == 0)) {
            $errors['theory_questions_count'] = get_string('question_count_null', 'exampractic_task');
        }
        return $errors;
    }
}

