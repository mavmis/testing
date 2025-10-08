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
 * Library of functions and constants for module exam *
 * @package    exampractic_task
 * @copyright  1999 onwards Martin Dougiamas  {@link http://moodle.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();
error_log('lib.php for mod_exam loaded');
define("EXAM_MAX_NAME_LENGTH", 50);
define('EXAM_FILEAREA', 'introattachments');
define('EXAM_ANSWAREA', 'textanswers');
define('EXAM_QUESTION', 'question');


use exampractic_task\model\exam_model;
use exampractic_task\output\exam_view;

/***
 * @param $exam
 * @return lang_string|mixed|string
 * @throws coding_exception
 */
function get_task_name($exam)
{
    // Return exam name if not empty.
    if ($exam->name) {
        return $exam->name;
    }

    $context = context_module::instance($exam->coursemodule);
    $intro = format_text($exam->intro, $exam->introformat, ['filter' => false, 'context' => $context]);
    $name = html_to_text(format_string($intro, true, ['context' => $context]));
    $name = preg_replace('/@@PLUGINFILE@@\/[[:^space:]]+/i', '', $name);
    // Remove double space and also nbsp; characters.
    $name = preg_replace('/\s+/u', ' ', $name);
    $name = trim($name);
    if (core_text::strlen($name) > EXAM_MAX_NAME_LENGTH) {
        $name = core_text::substr($name, 0, EXAM_MAX_NAME_LENGTH) . "...";
    }

    if (empty($name)) {
        // arbitrary name
        $name = get_string('modulename', 'exampractic_task');
    }

    return $name;
}

/***
 * File serving function for exam plugin.
 *
 * @param $course
 * @param $cm
 * @param $context
 * @param $filearea
 * @param $args
 * @param $forcedownload
 * @param array $options
 * @return false|void
 * @throws coding_exception
 */
function exampractic_task_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = array())
{
    if ($context->contextlevel != CONTEXT_MODULE && $context->contextlevel != CONTEXT_COURSE) {
        return false;
    }

    // Обрабатываем допустимые filearea.
    if (!in_array($filearea, [EXAM_FILEAREA, 'exam', EXAM_ANSWAREA, EXAM_QUESTION])) {
        return false;
    }

    $itemid = array_shift($args);
    $filename = array_pop($args);
    $filepath = '/' . implode('/', $args) . '/';

    $fs = get_file_storage();
    $file = $fs->get_file(
        $context->id,
        'exampractic_task',
        $filearea,
        $itemid,
        $filepath,
        $filename
    );

    if (!$file || $file->is_directory()) {
        return false;
    }

    if ($filearea === 'introattachments') {
        $forcedownload = true;
    }

    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Given an object containing all the necessary data,
 * (defined by the form in mod_form.php) this function
 * will create a new instance and return the id number
 * of the new instance.
 *
 * @param object $exam
 *
 * @return bool|int
 * @global object
 */

function task_add_instance($exam)
{
    global $DB;
    $task = new stdClass();
    $task->course = $exam->course;

    if ($exam->include_quiz) {
        $task->include_quiz = $exam->include_quiz;
        $task->quizid = $exam->id;
    }
    if ($exam->include_theory) {
        $task->include_theory = $exam->include_theory;
    }
    if ($exam->include_practice) {
        $task->include_practic = $exam->include_practice;
    }

    $task->quiz_weightingrade = (float)$exam->quiz_weightingrade;
    $task->practic_weightingrade = (float)$exam->practice_weightingrade;
    $task->theory_weightingrade = (float)$exam->theory_weightingrade;

    $task->submissiondrafts = $exam->submissiondrafts;
    $task->requiresubmissionstatement = $exam->requiresubmissionstatement;
    $task->attemptreopenmethod = $exam->attemptreopenmethod;

    if (isset($exam->maxattempts)) {
        $task->maxattempts = $exam->maxattempts;
    } else {
        $task->maxattempts = 0;
    }
    if ($task->attemptreopenmethod == EXAM_ATTEMPT_REOPEN_METHOD_NONE){
        $task->maxattempts = 0;
    }
    $task->timelimit_task = $exam->timelimit_task;
    $task->comment_task = $exam->task_comment;

    $task->timecreated = time();
    $task->timemodified = time();

    $id = $DB->insert_record('examtask', $task);
    return $id;
}

/**
 * Given an object containing all the necessary data,
 * (defined by the form in mod_form.php) this function
 * will update an existing instance with new data.
 *
 * @param object $exam
 *
 * @return bool
 * @global object
 */
function task_update_instance($exam)
{
    global $DB;
    $task = new stdClass();
    $task->id = $exam->instance;
    if ($exam->include_quiz) {
        $task->include_quiz = $exam->include_quiz;
        $task->quizid = $exam->instance;
    } else {
        $task->include_quiz = 0;
    }
    if ($exam->include_theory) {
        $task->include_theory = $exam->include_theory;
    } else {
        $task->include_theory = 0;
    }
    if ($exam->include_practice) {
        $task->include_practic = $exam->include_practice;
    } else {
        $task->include_practic = 0;
    }
    $task->quiz_weightingrade = (float)$exam->quiz_weightingrade;
    $task->practic_weightingrade = (float)$exam->practice_weightingrade;
    $task->theory_weightingrade = (float)$exam->theory_weightingrade;

    $task->attemptreopenmethod = $exam->attemptreopenmethod;

    if (isset($exam->maxattempts)) {
        $task->maxattempts = $exam->maxattempts;
    } else {
        $task->maxattempts = 0;
    }
    if ($task->attemptreopenmethod == EXAM_ATTEMPT_REOPEN_METHOD_NONE){
        $task->maxattempts = 0;
    }
    $task->timelimit_task = $exam->timelimit_task;
    $task->comment_task = $exam->task_comment;

    $task->timemodified = time();

    $id = $DB->update_record('examtask', $task);

    return $id;
}

/**
 * Given an ID of an instance of this module,
 * this function will permanently delete the instance
 * and any data that depends on it.
 *
 * @param int $id
 *
 * @return bool
 * @global object
 */
function task_delete_instance($id) {
    global $DB;

    if (!$exam = $DB->get_record('examtask', ['id' => $id])) {
        return false;
    }

    if (!$cm = get_coursemodule_from_instance('exam', $id)) {
        return false;
    }

    $context = \context_module::instance($cm->id);
    $fs = get_file_storage();
    if ($answers = $DB->get_records('examtask_answers', ['examtaskid' => $id])) {
        foreach ($answers as $answer) {
            $fs->delete_area_files($context->id, 'exampractic_task', 'textanswers', $answer->id);
            $DB->delete_records('examtask_answers', ['id' => $answer->id]);
        }
    }

    $DB->delete_records('examtask_attempt_reopen', ['examtaskid' => $id]);
    $DB->delete_records('examtask_comments', ['exam' => $id]);
    $DB->delete_records('examtask_grades', ['exam' => $id]);
    $DB->delete_records('examtask_tickets', ['examtaskid' => $id]);

    $DB->delete_records('examtask', ['id' => $id]);

    return true;
}


/***
 * Добавление ответа для билета
 *
 * @param $exam
 *
 * @return bool|int
 * @throws \coding_exception
 * @throws \dml_exception
 */
function task_answer_add_instance($exam)
{
    global $DB;

    $exam_model = new exam_model();
    $exam->attempt = 1;
    $exam->status = 0;
    $exam->timecreated = time();
    $exam->timemodified = time();
    $exam->content = examtask_generate_ticket_snapshot($exam->ticketid, $exam_model);

    // Вставка записи
    $id = $DB->insert_record("examtask_answers", $exam);
    if (!empty($exam->textanswer['itemid'])) {
        $context = context_module::instance($exam->cm->id);
        $exam->answer = file_save_draft_area_files(
            $exam->textanswer['itemid'],
            $context->id,
            'exampractic_task',
            EXAM_ANSWAREA,
            $id,
            ['subdirs' => true],
            $exam->textanswer['text']
        );
        $exam->id = $id;
        $DB->update_record("examtask_answers", $exam);
    }

    return $id;
}

/**
 * Генерация JSON-снапшота билета (вопросов) по ticketid.
 *
 * @param int $ticketid
 * @param exam_model|null $model
 * @return string JSON
 * @throws \dml_exception
 */
function examtask_generate_ticket_snapshot(int $ticketid, ?exam_model $model = null): string
{
    if (!$model) {
        $model = new exam_model();
    }

    $ticket = $model->get_ticket($ticketid);
    $tcont = json_decode($ticket->content, false);
    $questions = $model->get_question_by_arr($tcont->ticket);

    $snapshot = new stdClass();
    $snapshot->ticket_number = $tcont->ticket_number ?? null;
    $snapshot->questions = [];

    foreach ($questions as $q) {
        $snapshot->questions[] = [
            'id' => $q->id,
            'name' => $q->name,
            'description' => $q->description,
            'description_format' => $q->format,
            'type' => $q->type,
            'important' => $q->important,
        ];
    }

    return json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}


/***
 * Обновление ответа для билета
 *
 * @param $exam
 *
 * @return bool
 * @throws \coding_exception
 * @throws \dml_exception
*/
function task_answer_update_instance($exam)
{
    global $DB;
    $exam->timemodified = time();
    $exam->status = 1;
    $attempts = $DB->get_record('examtask_answers', ['id' => $exam->id], 'attempt, examtaskid');
    $exam->attempt = $attempts->attempt + 1;
    $exam->content = examtask_generate_ticket_snapshot($exam->ticketid);
    if (isset($exam->textanswer) && is_array($exam->textanswer)) {
        $context = context_module::instance($exam->cm->id);
        $exam->answer = file_save_draft_area_files(
            $exam->textanswer['itemid'],
            $context->id,
            'exampractic_task',
            EXAM_ANSWAREA,
            $exam->id,
            ['subdirs' => true],
            $exam->textanswer['text']
        );
        $exam->answerformat = $exam->textanswer['format'];
    } else if (!empty($exam->textanswer['text'])) {
        $exam->answer = $exam->textanswer['text'];
    }
    if ($DB->get_record('examtask', ['id' => $exam->cm->instance], 'attemptreopenmethod')->attemptreopenmethod == 'manual'){
        examtask_change_attempt_reopen($exam);
    }
    return $DB->update_record("examtask_answers", $exam);
}

/**
 * @param $exam
 * @return bool
 * @throws dml_exception
 */
function examtask_change_attempt_reopen($exam){
    global $DB, $USER;
    $reopen = $DB->get_record('examtask_attempt_reopen', ['examtaskid' => $exam->cm->instance, 'userid' => $exam->userid],
        'id');
    if (empty($reopen)){
        return false;
    } else {
        $reopen->allowed = 0;
        $reopen->timemodified = time();
        $DB->update_record("examtask_attempt_reopen", $reopen);
        return true;
    }
}
/**
 * Удаление ответа для билета
 *
 * @param int $id
 *
 * @return bool
 * @throws \coding_exception
 * @throws \dml_exception
 */
function task_answer_delete_instance($id)
{
    global $DB;

    if (!$exam = $DB->get_record("exam_answers", array("id" => $id))) {
        debugging("Запись с id $id не найдена в таблице exam", DEBUG_DEVELOPER);
        return false;
    }

    if (!$DB->delete_records("exam_answers", array("id" => $id))) {
        $result = false;
        debugging("Не удалось удалить запись с id $id из таблицы exam", DEBUG_DEVELOPER);
    } else {
        $result = true;
        debugging("Запись с id $id успешно удалена из таблицы exam", DEBUG_DEVELOPER);
    }

    $event = \core\event\user_deleted::create(array(
        'objectid' => $id,
        'context' => context_course::instance($exam->course),
        'userid' => $USER->id,
    ));

    $event->add_record_snapshot('exam_answers', $exam);
    $event->trigger();

    return $result ?? false;
}

/***
 * @param $data
 * @param $cm
 * @return bool
 * @throws coding_exception
 * @throws dml_exception
 */
function task_question_add_instance($data, $cm)
{
    global $DB;

    $qustion = new \stdClass();
    $qustion->name = $data->name;
    $qustion->course = $cm->course;
    $qustion->important = $data->important;
    $qustion->timemodified = time();
    $qustion->timecreated = time();
    $qustion->type = $data->question_type;

    if (isset($data->questiontext) && is_array($data->questiontext)) {
        $qustion->description = $data->questiontext['text'];
        $qustion->format = $data->questiontext['format'];
    } else {
        debugging('No question text', DEBUG_DEVELOPER);
    }
    $id = $DB->insert_record("examtask_question", $qustion);

    if (!empty($data->questiontext['itemid'])) {
        $context = context_course::instance($cm->course);
        $qustion->description = file_save_draft_area_files(
            $data->questiontext['itemid'],
            $context->id,
            'exampractic_task',
            'question',
            $id,
            array('subdirs' => true),
            $data->questiontext['text']
        );
        $qustion->format = $data->questiontext['format'];
    } else {
        $qustion->description = $data->questiontext['text'];
        $qustion->format = $data->questiontext['format'];
    }
    $qustion->id = $id;
    return $DB->update_record("examtask_question", $qustion);
}

/***
 * @param $data
 * @param $cm
 * @return bool
 * @throws coding_exception
 * @throws dml_exception
 */
function task_question_update_instance($data, $cm)
{
    global $DB;

    $question = new \stdClass();
    $question->name = $data->name;
    $question->important = $data->important;
    $question->timemodified = time();
    $question->type = $data->question_type;

    $context = context_course::instance($cm->course);
    if (!empty($data->questiontext['itemid'])) {
        $question->description = file_save_draft_area_files(
            $data->questiontext['itemid'],
            $context->id,
            'exampractic_task',
            EXAM_QUESTION,
            $data->qid,
            array('subdirs' => true),
            $data->questiontext['text']
        );
    }

    $question->format = $data->questiontext['format'];

    $question->id = $data->qid;

    return $DB->update_record("examtask_question", $question);
}

/***
 * Добавление файла
 *
 * @param $data
 *
 * @return void
 * @throws \coding_exception
 */
function task_set_mainfile($data)
{
    global $DB;
    $fs = get_file_storage();
    $cmid = $data->coursemodule;
    $draftitemid = $data->introattachments;

    $context = context_module::instance($cmid);
    if ($draftitemid) {
        $options = array('subdirs' => true, 'embed' => false);
        file_save_draft_area_files(
            $draftitemid,
            $context->id,
            'exampractic_task',
            EXAM_FILEAREA,
            0,
            $options);
    }
    $files = $fs->get_area_files($context->id, 'mod_exam', EXAM_FILEAREA, 0, 'sortorder', false);

    $file = reset($files);
    file_set_sortorder($context->id, 'mod_exam', EXAM_FILEAREA, 0, $file->get_filepath(), $file->get_filename(), 1);
}

/**
 * Sets the special exam display on course page.
 *
 * @param cm_info $cm Course-module object
 */
function task_cm_info_view(cm_info $cm)
{
    $cm->set_custom_cmlist_item(true);
}

/**
 * Given a course_module object, this function returns any
 * "extra" information that may be needed when printing
 * this activity in a course listing.
 * See get_array_of_activities() in course/lib.php
 *
 * @param object $coursemodule
 *
 * @return cached_cm_info|null
 * @global object
 */
function task_get_coursemodule_info($coursemodule)
{
    global $DB;

    if ($exam = $DB->get_record('exam', array('id' => $coursemodule->instance), '*')) {

        if (empty($exam->name)) {
            $exam->name = get_string('exampractic_task', "examname_empty", $exam->id);
            $DB->set_field('exam', 'name', $exam->name, array('id' => $exam->id));
        }
        $info = new cached_cm_info();
        $context = context_module::instance($coursemodule->id);

        $info->content =
            mod_exam\output\exam_view::init_default($exam, $coursemodule);;

        $draftitemid = file_get_submitted_draft_itemid('introattachments');
        file_prepare_draft_area(
            $draftitemid,
            $context->id,
            'exampractic_task',
            EXAM_FILEAREA,
            0,
            array('subdirs' => 0)
        );
        return $info;
    } else {
        return null;
    }
}


/**
 * Serves the files from the mod_exam file areas.
 *
 * @param stdClass $course The course object.
 * @param stdClass $cm The course module object.
 * @param stdClass $context The mod_exam's context.
 * @param string $filearea The name of the file area.
 * @param array $args Extra arguments (itemid, path).
 * @param bool $forcedownload Whether or not force download.
 * @param array $options Additional options affecting the file serving.
 * @category    files
 *
 * @package     mod_exam
 */
function task_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, $options = array())
{
    global $DB, $CFG;

    if ($context->contextlevel != CONTEXT_MODULE) {
        send_file_not_found();
    }

    require_login($course, true, $cm);
    send_file_not_found();
}

/**
 * @param string $feature FEATURE_xx constant for requested feature
 *
 * @return mixed True if module supports feature, false if not, null if doesn't know or string for the module
 *               purpose.
 * @uses FEATURE_GROUPINGS
 * @uses FEATURE_MOD_INTRO
 * @uses FEATURE_COMPLETION_TRACKS_VIEWS
 * @uses FEATURE_GRADE_HAS_GRADE
 * @uses FEATURE_GRADE_OUTCOMES
 * @uses FEATURE_IDNUMBER
 * @uses FEATURE_GROUPS
 */
function task_supports($feature)
{
    switch ($feature) {
        case FEATURE_IDNUMBER:
            return true;
        case FEATURE_GROUPS:
            return false;
        case FEATURE_GROUPINGS:
            return false;
        case FEATURE_MOD_INTRO:
            return true;
        case FEATURE_COMPLETION_TRACKS_VIEWS:
            return false;
        case FEATURE_GRADE_HAS_GRADE:
            return false;
        case FEATURE_GRADE_OUTCOMES:
            return false;
        case FEATURE_RATE:
            return true;
        case FEATURE_MOD_ARCHETYPE:
            return MOD_ARCHETYPE_RESOURCE;
        case FEATURE_BACKUP_MOODLE2:
            return true;
        case FEATURE_NO_VIEW_LINK:
            return true;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_CONTENT;

        default:
            return null;
    }
}

/**
 * Handle a file that has been uploaded
 *
 * @param object $uploadinfo details of the file / content that has been uploaded
 *
 * @return int instance id of the newly created mod
 */
function task_dndupload_handle($uploadinfo)
{
    global $USER, $DB;

    $data = new stdClass();
    $data->course = $uploadinfo->course->id;
    $data->name = $uploadinfo->displayname;
    $data->intro = '';
    $data->exam = '';
    $data->introformat = FORMAT_HTML;
    $data->coursemodule = $uploadinfo->coursemodule;

    if (!empty($uploadinfo->draftitemid)) {
        $context = context_module::instance($uploadinfo->coursemodule);

        file_save_draft_area_files($uploadinfo->draftitemid, $context->id, 'mod_exam', 'intro', 0);

        $data->intro = file_rewrite_pluginfile_urls(
            $uploadinfo->content,
            'pluginfile.php',
            $context->id,
            'exampractic_task',
            'intro',
            0
        );
    } elseif (!empty($uploadinfo->content)) {
        $data->intro = $uploadinfo->content;
        $data->introformat = $uploadinfo->type === 'text/html' ? FORMAT_HTML : FORMAT_PLAIN;
    }

    return exam_add_instance($data, null);
}

/**
 * Создание или обновление элемента оценивания для модуля exam
 *
 * @param stdClass $exam объект exam с дополнительным полем cmidnumber
 * @param mixed $grades Необязательный параметр с массивом или объектом оценок; 'reset' для сброса оценок в
 *                        журнале
 *
 * @return int 0, если выполнено успешно, код ошибки в противном случае
 */
function task_grade_item_update($exam, $grades = null)
{
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    $params = array('itemname' => $exam->name, 'idnumber' => $exam->cmidnumber);
    $params['grademax'] = 5;
    $params['grademin'] = 0;
    $params['gradetype'] = GRADE_TYPE_VALUE;

    if ($grades === 'reset') {
        $params['reset'] = true;
        $grades = NULL;
    }

    return grade_update('mod/glossary', $exam->course, 'mod', 'exam', $exam->cmidnumber, 0, $grades, $params);
}

/**
 * Resize the image, if required, then generate an img tag and, if required, a link to the full-size image
 *
 * @param stored_file $file the image file to process
 * @param int $maxwidth the maximum width allowed for the image
 * @param int $maxheight the maximum height allowed for the image
 *
 * @return string HTML fragment to add to the exam
 */
function task_generate_resized_image(stored_file $file, $maxwidth, $maxheight)
{
    global $CFG;

    $fullurl = moodle_url::make_draftfile_url($file->get_itemid(), $file->get_filepath(), $file->get_filename());
    $link = null;
    $attrib = array('alt' => $file->get_filename(), 'src' => $fullurl);

    if ($imginfo = $file->get_imageinfo()) {
        // Work out the new width / height, bounded by maxwidth / maxheight
        $width = $imginfo['width'];
        $height = $imginfo['height'];
        if (!empty($maxwidth) && $width > $maxwidth) {
            $height *= (float)$maxwidth / $width;
            $width = $maxwidth;
        }
        if (!empty($maxheight) && $height > $maxheight) {
            $width *= (float)$maxheight / $height;
            $height = $maxheight;
        }

        $attrib['width'] = $width;
        $attrib['height'] = $height;

        // If the size has changed and the image is of a suitable mime type, generate a smaller version
        if ($width != $imginfo['width']) {
            $mimetype = $file->get_mimetype();
            if ($mimetype === 'image/gif' or $mimetype === 'image/jpeg' or $mimetype === 'image/png') {
                require_once($CFG->libdir . '/gdlib.php');
                $data = $file->generate_image_thumbnail($width, $height);

                if (!empty($data)) {
                    $fs = get_file_storage();
                    $record = array(
                        'contextid' => $file->get_contextid(),
                        'component' => $file->get_component(),
                        'filearea' => $file->get_filearea(),
                        'itemid' => $file->get_itemid(),
                        'filepath' => '/',
                        'filename' => 's_' . $file->get_filename(),
                    );
                    $smallfile = $fs->create_file_from_string($record, $data);

                    // Replace the image 'src' with the resized file and link to the original
                    $attrib['src'] = moodle_url::make_draftfile_url($smallfile->get_itemid(), $smallfile->get_filepath(),
                        $smallfile->get_filename());
                    $link = $fullurl;
                }
            }
        }

    } else {
        // Assume this is an image type that get_imageinfo cannot handle (e.g. SVG)
        $attrib['width'] = $maxwidth;
    }

    $attrib['class'] = "img-fluid";
    $img = html_writer::empty_tag('img', $attrib);
    if ($link) {
        return html_writer::link($link, $img);
    } else {
        return $img;
    }
}

/**
 * Check if the module has any update that affects the current user since a given time.
 *
 * @param cm_info $cm course module data
 * @param int $from the time to check updates from
 * @param array $filter if we need to check only specific updates
 *
 * @return stdClass an object with the different type of areas indicating if they were updated or not
 * @since Moodle 3.2
 */
function task_check_updates_since(cm_info $cm, $from, $filter = array())
{
    $updates = course_check_module_updates_since($cm, $from, array(), $filter);
    return $updates;
}

/**
 * This function receives a calendar event and returns the action associated with it, or null if there is
 * none.
 *
 * This is used by block_myoverview in order to display the event appropriately. If null is returned then the
 * event is not displayed on the block.
 *
 * @param calendar_event $event
 * @param \core_calendar\action_factory $factory
 * @param int $userid User id to use for all capability checks, etc. Set to 0 for current user (default).
 *
 * @return \core_calendar\local\event\entities\action_interface|null
 */
function task_core_calendar_provide_event_action(
    calendar_event                $event,
    \core_calendar\action_factory $factory,
    int                           $userid = 0)
{
    $cm = get_fast_modinfo($event->courseid, $userid)->instances['exam'][$event->instance];

    if (!$cm->uservisible) {
        // The module is not visible to the user for any reason.
        return null;
    }

    $completion = new \completion_info($cm->get_course());

    $completiondata = $completion->get_data($cm, false, $userid);

    if ($completiondata->completionstate != COMPLETION_INCOMPLETE) {
        return null;
    }

    return $factory->create_instance(
        get_string('view'),
        new \moodle_url('/mod/exam/view.php', ['id' => $cm->id]),
        1,
        true
    );
}

/***
 * @return string[]
 */
function task_comment_areas()
{
    return array('exam_comments');
}

/***
 * @param $comment_param
 * @return true[]
 */
function exampractic_task_comment_permissions($comment_param)
{
    return array('post' => true, 'view' => true);
}

/***
 * @param $comment_param
 * @return true[]
 */
function task_comment_permissions($comment_param)
{
    return array('post' => true, 'view' => true);
}

/***
 * @param $comment_param
 * @return true
 * @throws coding_exception
 * @throws comment_exception
 * @throws dml_exception
 */
function exampractic_task_comment_validate($comment_param)
{
    global $DB;
    if ($comment_param->commentarea != 'exam_comments') {
        throw new comment_exception('invalidcommentarea');
    }
    if (!$record = $DB->get_record('exam', array('id' => $comment_param->cm->instance))) {
        throw new comment_exception('invalidcommentitemid');
    }
    if (!$course = $DB->get_record('course', array('id' => $record->course))) {
        throw new comment_exception('coursemisconf');
    }
    if (!$cm = get_coursemodule_from_instance('exam', $record->id, $course->id)) {
        throw new comment_exception('invalidcoursemodule');
    }
    return true;
}

/**
 * Adds module specific settings to the settings block
 *
 * @param settings_navigation $settings The settings navigation object
 * @param navigation_node $feedbacknode The node to add module settings to
 */
function task_extend_settings_navigation(settings_navigation $settings, navigation_node $feedbacknode): void
{
    $context = $settings->get_page()->cm->context;

    if (has_capability('exampractic/task:generate_tickets', $context)) {
        $feedbacknode->add(
            get_string('view_st_stats', 'exampractic_task'),
            new moodle_url('/mod/exam/practic/task/manage/', ['id' => $settings->get_page()->cm->id, 'action' => 'st_stats']),                                // URL (null, если это контейнер)
            navigation_node::TYPE_SETTING,
            null,
            'exampractic_stats',
            new pix_icon('i/settings', get_string('settings'), 'core')
        );
        // manager
        $ticketnode = $feedbacknode->add(
            get_string('tickets', 'exampractic_task'),
            null,
            navigation_node::TYPE_CONTAINER,
            null,
            'examtask_ticket'
        );

        $ticketnode->add(
            get_string('create', 'exampractic_task'), // Название пункта.
            new moodle_url('/mod/exam/practic/task/manage/', ['id' => $settings->get_page()->cm->id, 'action' => 'manage']),
            navigation_node::TYPE_CUSTOM
        );
        $ticketnode->add(
            get_string('view', 'exampractic_task'), // Название пункта.
            new moodle_url('/mod/exam/practic/task/manage/', ['id' => $settings->get_page()->cm->id, 'action' => 'view_tickets']),
            navigation_node::TYPE_CUSTOM
        );
        $ticketnode->add(
            get_string('archive', 'exampractic_task'), // Название пункта.
            new moodle_url('/mod/exam/practic/task/manage/', ['id' => $settings->get_page()->cm->id, 'action' => 'old_tickets']),
            navigation_node::TYPE_CUSTOM
        );

        // Практические теоретические вопросы
        $practicnode = $feedbacknode->add(
            get_string('theorypractic_part', 'exampractic_task'),
            null,
            navigation_node::TYPE_CONTAINER,
            null,
            'exampractic_task'
        );
        $practicnode->add(
            get_string('create_question', 'exampractic_task'),
            new moodle_url('/mod/exam/practic/task/manage/', ['id' => $settings->get_page()->cm->id, 'action' => 'create_question']),
            navigation_node::TYPE_CUSTOM
        );
        $practicnode->add(
            get_string('view_questions', 'exampractic_task'),
            new moodle_url('/mod/exam/practic/task/manage/', ['id' => $settings->get_page()->cm->id, 'action' => 'view_questions']),
            navigation_node::TYPE_CUSTOM
        );
        $practicnode->add(
            get_string('results', 'exampractic_task'),
            new moodle_url('/mod/exam/practic/task/manage/', ['id' => $settings->get_page()->cm->id, 'action' => 'st_stats']),
            navigation_node::TYPE_CUSTOM
        );
    }
}