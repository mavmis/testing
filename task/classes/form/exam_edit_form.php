<?php

namespace exampractic_task\form;

use moodleform;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

class exam_edit_form extends moodleform
{
    public function definition()
    {
        $mform = $this->_form;
        $this->_form->updateAttributes(['id' => 'exam-answer-form']);
        $mform->addElement('editor', 'textanswer', get_string('answertext', 'exampractic_task'), null, array(
            'maxfiles' => EDITOR_UNLIMITED_FILES,
            'noclean' => true,
        ));
        $mform->setType('textanswer', PARAM_RAW);
        $this->add_action_buttons(true, get_string('post_answer', 'exampractic_task'));
    }
}

