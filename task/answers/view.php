<?php

// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * exam module
 *
 * @package exampractic_task
 * @copyright  2003 onwards Martin Dougiamas  {@link http://moodle.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once("../../../../../config.php");
require_once($CFG->dirroot . '/mod/exam/practic/task/lib.php');

use exampractic_task\local\controller\exam_controller;

$id = optional_param('id',NULL, PARAM_INT); // Course module ID.
$l = optional_param('l',0,PARAM_INT);     // exam ID
$action = optional_param('action','view',PARAM_ALPHANUMEXT);
if ($id) {
    $PAGE->set_url('/mod/exam/practic/task/view.php', array('id' => $id));
    $cm = get_coursemodule_from_id('exam', $id, 0, false, MUST_EXIST);
    $exam = $DB->get_record('exam', array('id' => $cm->instance), '*', MUST_EXIST);

} else {
    $PAGE->set_url('/mod/exam/practic/task/view.php', array('l' => $l));
    if (! $exam = $DB->get_record("exam", array("id"=>$l))) {
        throw new \moodle_exception('invalidcoursemodule');
    }
    if (! $cm = get_coursemodule_from_instance("exam", $exam->id, $course->id, true)) {
        throw new \moodle_exception('invalidcoursemodule');
    }
}


$course = $DB->get_record('course', array('id' => $cm->course), '*', MUST_EXIST);
$context = context_module::instance($cm->id);

require_login($course, true, $cm);
$PAGE->set_title(format_string($exam->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);


if (has_capability('exampractic/task:manage', $context)) {
    exam_controller::output($cm, $action);
}else{
    exam_controller::output($cm, 'redir');
}
