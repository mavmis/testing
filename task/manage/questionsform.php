<?php
defined('MOODLE_INTERNAL') || die();
require_once($CFG->libdir . '/formslib.php');

class exam_question_form extends moodleform
{
    public function definition()
    {
        $mform = $this->_form;

        $mform->addElement('text', 'name', get_string('questionname', 'exampractic_task'));
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', get_string('required'), 'required', null, 'client');

        // Добавляем чекбокс
        $mform->addElement('advcheckbox', 'important', get_string('important', 'exampractic_task'),
            get_string('important', 'exampractic_task'));
        $mform->setType('important', PARAM_BOOL);
        $mform->addHelpButton('important', 'important', 'exampractic_task');

        $mform->addElement('select', 'question_type', get_string('select_question_type', 'exampractic_task'),
            [
                0 => get_string("practic_question", 'exampractic_task'),
                1 => get_string("theory_question", 'exampractic_task'),
            ]
        );
//
//        $mform->addElement('editor', 'customtext', get_string('customtext', 'mtext'),
//            null, array('maxfiles' => EDITOR_UNLIMITED_FILES, 'noclean' => true));
//        $mform->setType('text', PARAM_TEXT);
//

        $mform->addElement('editor', 'questiontext', get_string('questiontext',
            'mod_exam'), null, array('maxfiles' => EDITOR_UNLIMITED_FILES, 'noclean' => true));
        $mform->setType('questiontext', PARAM_RAW);
        $mform->addRule('questiontext', get_string('required'), 'required', null, 'client');

        $this->add_action_buttons();
    }

    /**
     * Устанавливает начальные значения формы.
     *
     * @param array $default_values
     */
    public function set_data($default_values)
    {
        parent::set_data($default_values);
    }
}
