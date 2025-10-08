<?php

namespace exampractic_task\form;

use moodleform;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

class exam_sttats_form extends moodleform
{
    /**
     * Определение элементов формы
     *
     * @return void
     * @throws \coding_exception
     */
    public function definition()
    {
        $mform = $this->_form;

        $id       = optional_param('id', 0, PARAM_INT);
        $action   = optional_param('action', 'st_stats', PARAM_ALPHANUMEXT);
        $tifirst  = optional_param('tifirst', '', PARAM_RAW_TRIMMED); // поддерживает кириллицу
        $tilast   = optional_param('tilast', '', PARAM_RAW_TRIMMED);  // поддерживает кириллицу
        $perpagec = optional_param('perpage', 20, PARAM_INT);
        $filter   = optional_param('filter', 'nofilter', PARAM_ALPHANUMEXT);

        $mform->addElement('hidden', 'id', $id);
        $mform->setType('id', PARAM_INT);

        $mform->addElement('hidden', 'action', $action);
        $mform->setType('action', PARAM_ALPHANUMEXT);

        $mform->addElement('hidden', 'tifirst', $tifirst);
        $mform->setType('tifirst', PARAM_RAW_TRIMMED);

        $mform->addElement('hidden', 'tilast', $tilast);
        $mform->setType('tilast', PARAM_RAW_TRIMMED);

        $options = [
            10  => 10,
            20  => 20,
            30  => 30,
            40  => 40,
            50  => 50,
            100 => 100,
            0   => get_string('all')
        ];

        $mform->addElement('select', 'perpage', get_string('answerperpage', 'exampractic_task'), $options);
        $mform->setDefault('perpage', $perpagec);
        $mform->setType('perpage', PARAM_INT);

        $filteroptions = [
            'nofilter' => get_string('nofilter', 'exampractic_task'),
            'noanswer' => get_string('no_answers', 'exampractic_task'),
            'requiregrading' => get_string('requiregrading', 'exampractic_task'),
            'hasfeedback' => get_string('hasfeedback', 'exampractic_task'),
            'hasnofeedback' => get_string('nofeedback', 'exampractic_task'),
        ];

        $mform->addElement('select', 'filter', get_string('options', 'exampractic_task'), $filteroptions);
        $mform->setDefault('filter', $filter);
        $mform->setType('filter', PARAM_ALPHANUMEXT);

        $mform->addElement('checkbox', 'showmorestats', get_string('showmorestats', 'exampractic_task'));
        $mform->addHelpButton('showmorestats', 'showmorestats', 'exampractic_task');

        $this->add_action_buttons(false, get_string('apply', 'exampractic_task'));
    }
}
