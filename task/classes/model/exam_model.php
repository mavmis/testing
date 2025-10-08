<?php

namespace exampractic_task\model;

use coding_exception;
use context_course;
use context_module;
use core\content;
use core\session\exception;
use core_comment\reportbuilder\local\entities\comment;
use core_reportbuilder\local\filters\text;
use moodle_exception;
use moodle_url;
use stdClass;

defined('MOODLE_INTERNAL') || die();

class exam_model
{
    private $context;
    private $cm;
    private $itemid;
    private $token;
    private $key = 'mod_exam';

    /***
     * Получить любой экземпляр модуля
     * @param $cm
     * @return false|mixed|stdClass
     * @throws \dml_exception
     */
    public function get_instance_from_cm($cm)
    {
        global $DB;
        return $DB->get_record($cm->modname, array('id' => $cm->instance), '*', MUST_EXIST);
    }

    /***
     * Получить экземпляр модуля для cm
     * @param $cm
     * @return false|mixed|stdClass
     * @throws \dml_exception
     */
    public function get_exam_instance_from_cm($cm)
    {
        global $DB;
        return $DB->get_record('exam', array('id' => $cm->instance), '*', MUST_EXIST);
    }

    public function get_examtask($id, $fields = '*')
    {
        global $DB;
        return $DB->get_record('examtask', array('id' => $id), $fields, MUST_EXIST);
    }
    /***
     * Получает общее количество вопросов в курсе.
     * @param $courseid
     * @return int
     * @throws \dml_exception
     */
    public function get_questions_count($courseid)
    {
        global $DB;
        return $DB->count_records('examtask_question', ['course' => $courseid]);
    }

    /***
     * Получает общее количество вопросов в курсе.
     * @param $courseid
     * @return int
     * @throws \dml_exception
     */
    public function get_tickets_count($courseid, $examid, $important)
    {
        global $DB;
        return $DB->count_records('examtask_tickets', ['examtaskid' => $examid, 'important' => $important,
            'courseid' => $courseid]);
    }

    /***
     * @param $courseid
     * @param $examid
     * @param $important
     * @param $start
     * @param $perpage
     * @param $sort
     * @param $order
     * @return array
     * @throws \dml_exception
     */
    public function get_tickets_paginated($courseid, $examid, $important, $start, $perpage, $sort = 'important', $order = 'asc')
    {
        global $DB;

        $validsort = ['important', 'type'];
        if (!in_array($sort, $validsort)) {
            $sort = 'important';
        }

        $validorder = ['asc', 'desc'];
        if (!in_array($order, $validorder)) {
            $order = 'asc';
        }

        return $DB->get_records(
            'examtask_tickets',
            [
                'courseid' => $courseid,
                'examtaskid' => $examid,
                'important' => $important
            ],
            "$sort $order",
            '*',
            $start,
            $perpage
        );
    }

    /***
     * Получает список вопросов для курса с учетом пагинации.
     * @param $courseid
     * @param $start
     * @param $perpage
     * @return array
     * @throws \dml_exception
     */
    public function get_questions_paginated($courseid, $start, $perpage, $sort = 'name', $order = 'asc')
    {
        global $DB;

        $validsort = ['name', 'type'];
        if (!in_array($sort, $validsort)) {
            $sort = 'name';
        }

        $validorder = ['asc', 'desc'];
        if (!in_array($order, $validorder)) {
            $order = 'asc';
        }

        return $DB->get_records(
            'examtask_question',
            ['course' => $courseid],
            "$sort $order",
            '*',
            $start,
            $perpage
        );
    }


    /***
     * Обрабатывает контент вопросов (например, вставляет изображения из файлового менеджера).
     * @param $cm
     * @param $record
     * @return array|string|string[]
     */
    public function process_question_content($cm, $record)
    {
        return $this->rewrite_pluginfile_question($cm, $record);
    }

    /***
     * @param $file
     * @param $contextid
     * @return moodle_url
     */
    private static function get_file_url($file, $contextid)
    {
        return \moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename(),
            false
        );
    }

    /**
     * @param $contextid
     *
     * @return string
     * @throws \coding_exception
     */
    public static function generate_file_list($contextid)
    {
        // Получаем файловое хранилище
        $fs = get_file_storage();
        $files = $fs->get_area_files(
            $contextid,
            'exampractic_task',
            EXAM_FILEAREA,
            0,
            'sortorder DESC, id ASC',
            false,
            0,
            0,
            1
        );
        $result = '<ul>';

        foreach ($files as $file) {
            $filename = $file->get_filename();
            $fileurl = self::get_file_url($file, $contextid);

            $result .= '<li>' .
                '<div>' .
                \html_writer::link($fileurl, $filename, ['target' => '_blank']) .
                '</div>' .
                '</li>';
        }

        $result .= '</ul>';
        return $result;
    }

    /**
     * @param $form
     * @param $cmid
     * @param $filter
     *
     * @return string
     * @throws \coding_exception
     */
    public static function get_pluginfile_urls($form, $cmid, $filter = true)
    {
        global $CFG;
        require_once("$CFG->libdir/filelib.php");
        $context = \context_module::instance($cmid);
        $options = array('noclean' => true, 'para' => false, 'filter' => $filter, 'context' => $context, 'overflowdiv' => true);
        $intro = file_rewrite_pluginfile_urls(
            $form->exam,
            'pluginfile.php',
            $context->id,
            'exampractic_task',
            'exam',
            0
        );

        return $intro;
    }

    /**
     * @param $cm
     *
     * @return string|null
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public static function get_imgtitle($cm)
    {
        global $OUTPUT, $DB;
        if ($exam = $DB->get_record('exam', array('id' => $cm->instance), 'name')) {

            $moduleUrl = new \moodle_url('/mod/exam/practic/task/view.php', array('id' => $cm->id));
            $moduleIcon = $OUTPUT->image_url('monologo', 'exampractic_task');
            $moduleTitle = format_string($exam->name, true);

            return '<div>
                    <a href="' . $moduleUrl . '">
                        <img src="' . $moduleIcon . '" alt="" width="40" height="40">
                    </a>
                    <a href="' . $moduleUrl . '">' . $moduleTitle . '</a>
                </div>
            ';
        } else {
            return null;
        }
    }

    /**
     * @param $id id Course module id
     * @param $l  exam exam id
     *
     * @return \comment
     * @throws \coding_exception
     */
    public function set_coments($cm, $l = null)
    {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/comment/lib.php');
        $course = $DB->get_record('course', array('id' => $cm->course), '*', MUST_EXIST);
        $exam = $DB->get_record('exam', array('id' => $cm->instance), '*', MUST_EXIST);
        $context = \context_module::instance($cm->id);

        $cmt = new \stdClass();
        $cmt->component = 'exampractic_task';
        $cmt->context = \context_module::instance($cm->id);
        $cmt->course = $course;
        $cmt->cm = $cm;
        $cmt->area = 'exam_comments';
        $cmt->itemid = $cm->id;
        $cmt->showcount = true;
        $cmt->itemid = $exam->id;
        $cmt->viewcap = 'exampractic/task:viewcomment';
        $cmt->postcap = 'exampractic/task:editcomment';

        $comment = new \comment($cmt);
        $comment->set_view_permission(true);
        $comment->set_post_permission(true);

        \comment::init();

        return $comment;
    }

    /**
     * @param $cm
     *
     * @return mixed|stdClass
     * @throws \dml_exception
     */
    public static function get_examtask_record($cm)
    {
        global $DB;
        if ($exam = $DB->get_record('examtask', array('id' => $cm->instance), '*')) {
            return $exam;
        } else {
            throw new comment_exception('Invalid exam instance in db');
        }

    }

    /***
     * @param $courseid
     *
     * @return array
     */
    public static function get_course_users($courseid)
    {
        global $DB;
        $context = \context_course::instance($courseid);
        $users = get_enrolled_users($context, 'exampractic/task:view', 0, 'u.id, u.firstname, u.lastname, u.email', false);

        return $users;
    }

    /***
     * @param $courseid
     *
     * @return array
     * @throws \dml_exception
     */
    public static function get_course_stusers($courseid)
    {
        global $DB;

        $context = \context_course::instance($courseid);

        // Получаем идентификатор роли студента
        $studentroleid = $DB->get_field('role', 'id', array('shortname' => 'student'));

        // Получаем пользователей, зачисленных в контекст модуля, но фильтруем только по роли студента
        $sql = "
            SELECT u.id, u.firstname, u.lastname, u.email
            FROM {user} u
            JOIN {role_assignments} ra ON ra.userid = u.id
            JOIN {context} c ON c.id = ra.contextid
            WHERE c.id = :contextid
              AND ra.roleid = :roleid
              AND u.deleted = 0";
        $params = ['contextid' => $context->id, 'roleid' => $studentroleid];

        $users = $DB->get_records_sql($sql, $params);


        return $users;
    }

    public static function get_st_user($courseid, $userid)
    {
        global $DB;

        $context = \context_course::instance($courseid);

        $studentroleid = $DB->get_field('role', 'id', array('shortname' => 'student'));

        $sql = "
            SELECT u.id, u.firstname, u.lastname, u.email
            FROM {user} u
            JOIN {role_assignments} ra ON ra.userid = u.id
            JOIN {context} c ON c.id = ra.contextid
            WHERE c.id = :contextid
              AND ra.roleid = :roleid
              AND u.deleted = 0
              AND u.id = :userid";
        $params = ['contextid' => $context->id, 'roleid' => $studentroleid, 'userid' => $userid];

        $users = $DB->get_records_sql($sql, $params);


        return $users;
    }

    /***
     * @param $itemid
     *
     * @return array
     * @throws \dml_exception
     */
    public function get_grades_for_itemid($itemid)
    {
        global $DB;
        $sql = "SELECT g.id AS gradeid, g.finalgrade, g.rawgrade, g.timemodified,
               u.id AS userid, u.firstname, u.lastname, u.email
        FROM {grade_grades} g
        JOIN {user} u ON u.id = g.userid
        JOIN {grade_items} gi ON gi.id = g.itemid
        WHERE gi.id = :itemid
          AND g.finalgrade IS NOT NULL
          AND u.deleted = 0";
        $params = ['itemid' => $itemid];
        $grades = $DB->get_records_sql($sql, $params);
        return $grades;
    }

    /***
     * @param $instanceid
     * @param $userid
     * @return array
     * @throws \dml_exception
     */

    public function get_user_grades($instanceid, $userid)
    {
        global $DB;
        $grades = $DB->get_records('examtask_grades', ['exam' => $instanceid, 'userid' => $userid]);
        return $grades;
    }

    /**
     * @return mixed
     */
    public function getContext()
    {
        return $this->context;
    }

    /**
     * @param mixed $context
     */
    public function setContext($context): void
    {
        $this->context = $context;
    }

    /***
     * @return mixed
     */
    public function getCm()
    {
        return $this->cm;
    }

    /**
     * @param mixed $cm
     */
    public function setCm($cm): void
    {
        $this->cm = $cm;
    }

    /**
     * @return mixed
     */
    public function getItemid()
    {
        return $this->itemid;
    }

    /***
     * @param $itemid
     *
     * @return void
     */
    public function setItemid($itemid): void
    {
        $this->itemid = $itemid;
    }

    /***
     * @param $cmid
     *
     * @return void
     * @throws \dml_exception
     */
    public function setItemid_by_cmid($cmid)
    {
        global $DB;
        $sql = "SELECT gi.id
        FROM {grade_items} gi
        JOIN {course_modules} cm ON gi.iteminstance = cm.instance
        JOIN {modules} m ON m.id = cm.module
        WHERE cm.id = :cmid
          AND gi.itemmodule = m.name
          AND gi.courseid = course";
        $params = ['cmid' => $cmid];

        $this->itemid = $DB->get_record_sql($sql, $params)->id;

    }

    /**
     * @param $all_users   object
     * @param $grade_users object
     *
     * @return mixed
     */
    public function switch_users_grade($all_users, $grade_users)
    {
        $grades_by_user = [];
        foreach ($grade_users as $grade) {
            $grades_by_user[$grade->userid] = $grade->finalgrade;
        }

        foreach ($all_users as $user_id => $user) {
            $user->finalgrade = $grades_by_user[$user_id] ?? null;
        }
        return $all_users;
    }

    /***
     * @param array $params
     *
     * @return string
     * @throws \Random\RandomException
     */
    public function set_token($cm)
    {
//        global $DB, $USER;
////        $token = bin2hex(random_bytes(16)); // Генерация токена
//        $secret_key = 'key';
//        $token = hash_hmac('sha256', $USER->id . time(), $secret_key);
//        echo json_encode(['token' => $token]);
//        echo'<pre>'; print_r($token); echo '</pre>';
//
//        $sesskey = sesskey();
//        echo'<pre>sesskey'; print_r($sesskey); echo '</pre>';
//
//        return $token;
        // пример с использованием токена
        global $USER;

        $data = [
            'cm' => $cm,
            'teacher_context_id' => \context_user::instance($USER->id)->id,
        ];

        $payload = json_encode($data);

        $signature = hash_hmac('sha256', $payload, $this->key);
        $this->token = base64_encode($payload . '.' . $signature);
    }

    public function read_token($token)
    {
        if ($token == null) {
            return null;
        }

        $received_token = base64_decode($token);
        list($payload, $signature) = explode('.', $received_token);

        $expected_signature = hash_hmac('sha256', $payload, $this->key);
        if (!hash_equals($expected_signature, $signature)) {
            throw new moodle_exception('invalidtoken', 'mod_exam');
        }

        return json_decode($payload, true);
    }

    /** Get context for user
     *
     * @param $cm
     *
     * @return \core\context\user
     */
    public function get_userContext()
    {
        global $USER;

        return \context_user::instance($USER->id);
    }

    /***
     * @return mixed
     */
    public static function get_userid()
    {
        global $USER;
        return $USER->id;
    }

    /***
     * @return mixed
     */
    public function get_username()
    {
        global $USER;
        return $USER->username;
    }

    /***
     * @return string
     */
    public function get_fullname()
    {
        global $USER;
        return fullname($USER);
    }

    /***
     * @param object $instance
     * @param int $userid
     * @param float $gradevalue
     *
     * @return void
     */
    public function update_grade($instance, $userid, $gradevalue)
    {
        $grades = array(
            'userid' => $userid,
            'rawgrade' => $gradevalue
        );

        grade_update(
            'mod/exam',
            $instance->course,
            'mod',
            'exam',
            $instance->id,
            0,
            $grades
        );
    }

    /***
     * @return mixed
     */
    public function get_token()
    {
        return $this->token;
    }

    /***
     * Добавляет статус ответа для пользователя. Выполняется проверка соответсвия с записью из таблицы
     * examtask_answers для пользователя из $data as $key => $st
     *
     * @param $cm
     * @param $data
     *
     * @return array
     * @throws \dml_exception
     */
    public function st_status($cm, $data)
    {
        global $DB;
        foreach ($data as $key => $st) {
            $record = $DB->get_record('examtask_answers', [
                'examtaskid' => $cm->instance,
                'userid' => $st->id,
            ]);
            if (!is_null($st->finalgrade)) {
                $st->status = 'Оценено';
            } elseif ($record) {
                $st->status = 'Отправлено';
            } else {
                $st->status = 'Нет ответа';
            }
            $data[$key] = $st;
        }
        return $data;
    }

    /***
     * @param $USER
     * @param $cm
     *
     * @return bool
     */
    public function have_answer($uid, $cm)
    {
        global $DB;
        $record = $DB->get_record('examtask_answers', [
            'examtaskid' => $cm->instance,
            'userid' => $uid,
        ]);
        if ($record) {
            return true;
        }
        return false;
    }

    public function set_answer_button($cm, $data)
    {
        $base_url = new \moodle_url('/mod/exam/practic/task/answers/view.php');
        foreach ($data as $key => $student) {
            if (isset($student->status)) {
                $params = [
                    'userid' => $student->id, // Предполагается, что 'id' - это userid студента.
                    'action' => 'view_answer',
                    'id' => $cm->id          // ID модуля курса.
                ];

            }
            $data[$key]->src_to_answer = $base_url->out(false, $params);
        }
        return $data;
    }

    /***
     * @param $cm
     *
     * @return object
     * @throws \dml_exception
     */
    public static function get_answer($instance, $userid)
    {
        global $DB;
        $answer = $DB->get_record(
            'examtask_answers',
            array(
                'examtaskid' => $instance,
                'userid' => $userid
            ),
            '*',
            IGNORE_MISSING
        );
        return $answer;
    }

    // tickets
    public function set_discipline($cm)
    {
        global $DB, $CFG;
        $this->set_tickets($cm);
    }

    private function get_allquestions($questions_count, $tickets_count, $cmid)
    {
        global $DB;
        $total_questions = $questions_count * $tickets_count;

        $sql = "SELECT id
            FROM {examtask_question}
            WHERE important = 1
            ORDER BY RAND()
            LIMIT $total_questions";


        $questions = $DB->get_records_sql($sql);

        return $questions;
    }

    private function get_questions($cm)
    {
        global $DB;


        $course_modules = $DB->get_records_sql(
            "SELECT cm.id, cm.instance
         FROM {course_modules} cm
         JOIN {modules} m ON cm.module = m.id
         WHERE cm.course = :courseid AND m.name = :modname",
            ['courseid' => $cm->course, 'modname' => $cm->modname]
        );
        if (!$course_modules) {
            return null;
        }
        $all_questions = [];
        foreach ($course_modules as $module) {
            $questions = $DB->get_records_sql(
                "SELECT *
             FROM {examtask_question}
             WHERE important = 1 AND cmid = :cmid",
                ['cmid' => $module->id]
            );
            if ($questions) {
                $all_questions = array_merge($all_questions, $questions);
            }

        }
        return !empty($all_questions) ? $all_questions : null;
    }

    private function get_questions_course($q_count, $t_count, $course, $type)
    {
        global $DB;
        $total = $q_count * $t_count;

        $sql = "SELECT * 
            FROM {examtask_question} 
            WHERE important = 1 
              AND course = :courseid
              AND type   = :type
            ORDER BY RAND() 
            LIMIT $total";

        $data = $DB->get_records_sql($sql, ['courseid' => $course, 'type' => $type]);

        return !empty($data) ? $data : null;
    }


    /**
     * @param $cmid
     * TODO: поправить метод
     *
     * @return array|null
     * @throws \dml_exception
     */
    public function get_all_tickets($cmid)
    {
        global $DB;
        /*
        Узкое место потому что при получении всех cmid для курса, там могут быть и другие записи в базе данных
        и поэтому когда в цикле происходит считывание из базы данных некоторые записи не находятся
         */
        $course_module = $DB->get_record('course_modules', ['id' => $cmid], 'course, module', IGNORE_MISSING);
        if (!$course_module) {
            return null; // Если модуль не найден, возвращаем null
        }

        $course_id = $course_module->course;

        // Получаем все cmid для данного курса
        $course_modules = $DB->get_records('course_modules', ['course' => $course_id, 'module' => $course_module->module], '', 'instance');
        if (!$course_modules) {
            return null; // Если нет связанных модулей, возвращаем null
        }

        $all_tickets = [];

        foreach ($course_modules as $module) {
            $tickets = $DB->get_records('examtask_tickets', ['examtaskid' => $module->instance]);
            if ($tickets) {
                $all_tickets = array_merge($all_tickets, $tickets);
            }
        }
        return !empty($all_tickets) ? $all_tickets : null;
    }

    /***
     * @param $courseid
     * @return array|null
     * @throws \dml_exception
     */
    public function get_all_questions($courseid)
    {
        global $DB;
        // Получаем все вопросы, относящиеся к курсу
        $all_questions = $DB->get_records('examtask_question', ['course' => $courseid]);
        return !empty($all_questions) ? array_values($all_questions) : null;
    }


    public function get_question($id)
    {
        global $DB;
        $record = $DB->get_records('examtask_question', ['id' => $id], 'true', '*', IGNORE_MISSING);
        return $record ?? null;
    }

    /***
     * @param $id
     * @param $courseid
     * @return bool
     * @throws \dml_exception
     */
    public function delete_question($id, $courseid)
    {
        global $DB;
        $fs = new \file_storage();
        $fs->delete_area_files(context_course::instance($courseid)->id, 'exampractic_task', 'question', $id);
        return $DB->delete_records('examtask_question', ['course' => $courseid, 'id' => $id]) != null ?? false;
    }

    /***
     * @param $cm
     * @return void
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws moodle_exception
     */
    public function set_tickets($cm)
    {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/mod/exam/practic/task/manage/gen_ticketform.php');
        $form = new \exam_gentickets_form();
        if ($form->is_cancelled()) {
            redirect(new moodle_url('/mod/exam/practic/task/view.php', ['id' => $cm->id]));
        } else if ($data = $form->get_data()) {
            $practice_questions_count = $data->practice_questions_count;
            $theory_questions_count = $data->theory_questions_count;
            $tickets_count = $data->tickets_count;
            $practice_questions = [];
            $theory_questions = [];

            if ($practice_questions_count > 0) {
                $practice_questions = $this->get_questions_course(
                    $practice_questions_count, $tickets_count, $cm->course, 0
                );
                if (!$practice_questions || count($practice_questions) < ($tickets_count * $practice_questions_count)) {
                    redirect(new moodle_url('/mod/exam/practic/task/view.php', ['id' => $cm->id]),
                        get_string('not_enough_practice_questions', 'exampractic_task'));
                }
            }
            if ($theory_questions_count > 0) {
                $theory_questions = $this->get_questions_course(
                    $theory_questions_count, $tickets_count, $cm->course, 1
                );
                if (!$theory_questions || count($theory_questions) < ($tickets_count * $theory_questions_count)) {
                    redirect(new moodle_url('/mod/exam/practic/task/view.php', ['id' => $cm->id]),
                        get_string('not_enough_theory_questions', 'exampractic_task'));
                }
            }
            $tickets = [];
            $practice_questions_ids = array_keys($practice_questions);
            $theory_questions_ids = array_keys($theory_questions);

            for ($i = 0; $i < $tickets_count; $i++) {
                $ticket = [];

                if ($practice_questions_count > 0) {
                    $ticket = array_merge($ticket, array_slice(
                        $practice_questions_ids,
                        $i * $practice_questions_count,
                        $practice_questions_count
                    ));
                }

                if ($theory_questions_count > 0) {
                    $ticket = array_merge($ticket, array_slice(
                        $theory_questions_ids,
                        $i * $theory_questions_count,
                        $theory_questions_count
                    ));
                }

                $tickets[] = [
                    'ticket_number' => $i + 1,
                    'ticket' => $ticket
                ];
            }

            $update = self::cm_have_tickets($cm);
            if ($update) {
                $this->update_ticket($cm);
            }

            foreach ($tickets as $ticket) {
                $DB->insert_record('examtask_tickets', [
                    'examtaskid' => $cm->instance,
                    'courseid' => $cm->course,
                    'content' => json_encode([
                        'ticket_number' => $ticket['ticket_number'],
                        'ticket' => $ticket['ticket'],
                        'userid' => null,
                        'cmid' => $cm->id,
                        'important' => 1
                    ]),
                    'important' => 1,
                    'timecreated' => time()
                ]);
            }
        }
    }

    /***
     * @param $cm
     * @return bool
     * @throws \dml_exception
     */
    public static function cm_have_tickets($cm)
    {
        global $DB;
        return $DB->record_exists('examtask_tickets', ['courseid' => $cm->course, 'examtaskid' => $cm->instance]);
    }

    /***
     * @param $cm
     * @return bool
     * @throws \dml_exception
     */
    public static function cm_have_imp_tickets($cm)
    {
        global $DB;
        return $DB->record_exists('examtask_tickets', ['courseid' => $cm->course, 'examtaskid' => $cm->instance,
            'important' => 1]);
    }

    /***
     * Удаляет билет от ticketid, для cmid
     *
     * @param object $cm
     * @param $data
     *
     * @return void
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws \moodle_exception
     * В данном участке кода надо вместо использования функциии mtrace сформировать строку которая вернется в конце
     * и будет выведена после редиректа
     */
    public function delete_ticket($cm, $data)
    {
        global $DB;
        if (!$this->cm_have_tickets($cm)) {
            return;
        }

        $context = \context_module::instance($cm->id);
        if (!has_capability('moodle/course:manageactivities', $context)) {
            throw new \moodle_exception('no_permission', 'exampractic_task');
        }

        foreach ($data as $ticket) {
            if (!empty($ticket['ticketid'])) {
                $deleted = $DB->delete_records('examtask_tickets', [
                    'id' => $ticket['ticketid']
                ]);
                if ($deleted) {
                    \core\notification::success(get_string('ticket_deleted', 'exampractic_task', $ticket['ticketid']));
                } else {
                    \core\notification::error(get_string('ticket_delete_error', 'exampractic_task', $ticket['ticketid']));
                }
            }
        }
    }

    /***
     * @param object $cm
     *
     * @return void
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public function update_imp_numbering($cm)
    {
        global $DB;
        $tickets = $this->get_important_tickets($cm);
        if (!$tickets) {
            return;
        }
        $ticket_number = 1;
        foreach ($tickets as $ticket) {
            $content = json_decode($ticket->content, true);
            if (isset($content['ticket_number'])) {
                $content['ticket_number'] = $ticket_number++;
                $content['important'] = 1;
            }
            $DB->update_record('examtask_tickets', [
                'id' => $ticket->id,
                'content' => json_encode($content),
                'important' => 1,
                'timemodified' => time(),
                'cmid' => $cm->id
            ]);
        }
    }

    /***
     * @param object $cm
     *
     * @return void
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public function update_no_imp_numbering($cm)
    {
        global $DB;
        $tickets = $this->get_old_important_tickets($cm);
        if (!$tickets) {
            return;
        }
        $ticket_number = 1;
        foreach ($tickets as $ticket) {
            $content = json_decode($ticket->content, true);
            if (isset($content['ticket_number'])) {
                $content['ticket_number'] = $ticket_number++;
                $content['important'] = 0;
            }
            $DB->update_record('examtask_tickets', [
                'id' => $ticket->id,
                'content' => json_encode($content),
                'important' => 0,
                'timemodified' => time(),
                'cmid' => $cm->id
            ]);
        }
    }

    /***
     * @param object $cm
     *
     * @return void
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public function update_ticket($cm)
    {
        global $DB;
        $tickets = $this->get_ticket_by_examid($cm->instance);
        if (!$tickets) {
            throw new \moodle_exception('no_tickets_found', 'exampractic_task');
        }
        $ticket_number = 1;
        foreach ($tickets as $ticket) {
            $content = json_decode($ticket->content, true);
            if (isset($content['ticket_number'])) {
                $content['ticket_number'] = $ticket_number++;
                $content['important'] = 0;
            }
            $DB->update_record('examtask_tickets', [
                'id' => $ticket->id,
                'content' => json_encode($content),
                'important' => 0,
                'timemodified' => time(),
                'cmid' => $cm->id
            ]);
        }
    }

    /***
     * @param object $cm
     * @param $data
     *
     * @return array
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public function get_tickets($cm, $data)
    {
        global $DB, $USER;

        $ticketid = $data['ticketid'];

        $ticket = $DB->get_record('examtask_tickets', ['id' => $ticketid]);

        if (!$ticket) {
            return null;
        }

        $ticket_content = json_decode($ticket->content, true);
        if (!$ticket_content) {
            throw new \moodle_exception('invalid_ticket_content', 'exampractic_task');
        }

        $can_view = false;

        $context = \context_module::instance($cm->id);
        if (has_capability('exampractic/task:manage', $context)) {
            $can_view = true;
        }

        if (!$can_view && isset($ticket_content['userid']) && is_array($ticket_content['userid'])) {
            if (in_array($USER->id, $ticket_content['userid'])) {
                $can_view = true;
            }
        }

        if (!$can_view) {
            throw new \moodle_exception('no_permission_to_view_ticket', 'exampractic_task');
        }


        return $ticket;
    }


    public static function pluginfile_urls($text, $cmid, $filearea, $context, $area = null, $filter = true)
    {
        global $CFG;
        require_once("$CFG->libdir/filelib.php");
        $context = \context_module::instance($cmid);
        $intro = file_rewrite_pluginfile_urls(
            $text,
            'pluginfile.php',
            $context->id,
            'exampractic_task',
            $filearea,
            0,
            $area
        );
//        model::generate_file_list(\context_module::instance($cmid)->id);

        return $intro;
    }

    public function get_ticketnumber($ticketid)
    {
        global $DB;

        $record = $DB->get_record('examtask_tickets', ['id' => $ticketid], '*', IGNORE_MISSING);

        if ($record && !empty($record->content)) {
            $content = json_decode($record->content, true);
            if (isset($content['ticket_number'])) {
                return $content['ticket_number'];
            }
        }

        // Возвращаем null, если номер билета не найден.
        return null;
    }

    public function st_have_tickets($tickets)
    {
        global $USER;
        if ($tickets != null) {
            foreach ($tickets as $ticket) {
                $content = json_decode($ticket->content, true);
                if (!empty($content['userid']) && in_array($USER->id, (array)$content['userid'])) {
                    return $content;
                }
            }
        }
        return null;
    }

    public function set_ticket_for_st($cm)
    {
        global $DB, $USER;
        $tickets = self::get_important_tickets($cm);
        $content = self::st_have_tickets($tickets);
        if (!$tickets || $content != null) {
            return $content;
        }
        $random_ticket = array_rand($tickets);
        $random_ticket_content = json_decode($tickets[$random_ticket]->content, true);

        if ($random_ticket_content) {
            $random_ticket_content['userid'][] = $USER->id;

            $tickets[$random_ticket]->content = json_encode($random_ticket_content);
            $DB->update_record('examtask_tickets', $tickets[$random_ticket]);

            return $random_ticket_content;
        }

        return null;
    }

    /**
     * @param $cm
     * @return null
     * @throws \dml_exception
     */
    public function get_stticket($cm)
    {
        global $USER;
        $tickets = self::get_important_tickets($cm);
        if ($tickets == null) {
            return null;
        }
        foreach ($tickets as $ticket) {
            $content = json_decode($ticket->content, true);
            if (isset($content['userid']) && is_array($content['userid']) && in_array($USER->id, $content['userid'])) {
                return $ticket->id;
            }
        }
        return null;
    }

    /**
     * @param $cm
     * @param $uid
     * @return null
     * @throws \dml_exception
     */
    public function get_ticket_by_user($cm, $uid)
    {
        $tickets = self::get_important_tickets($cm);
        if ($tickets == null) {
            return null;
        }
        foreach ($tickets as $ticket) {
            $content = json_decode($ticket->content, true);
            if (isset($content['userid']) && is_array($content['userid']) && in_array($uid, $content['userid'])) {
                return $ticket->id;
            }
        }
        return null;
    }

    /**
     * @param $cmid
     * @return bool|null
     * @throws \dml_exception
     * @throws coding_exception
     */
    public static function cm_have_questions($cmid)
    {
        global $DB;
        $cm = get_coursemodule_from_id('exam', $cmid);
        $course_modules = $DB->get_records_sql(
            "SELECT cm.id, cm.instance
         FROM {course_modules} cm
         JOIN {modules} m ON cm.module = m.id
         WHERE cm.course = :courseid AND m.name = :modname",
            ['courseid' => $cm->course, 'modname' => $cm->modname]
        );

        if (!$course_modules) {
            return null;
        }

        foreach ($course_modules as $module) {
            $questions = $DB->get_records_sql(
                "SELECT *
             FROM {examtask_tickets}
             WHERE examtaskid = :examid",
                ['examid' => $module->instance]
            );
            if ($questions) {
                return true;
            }

        }
        return false;
    }

    /***
     * @param $cm
     * @param $data
     * @param $filter
     * @return array|string|string[]
     */
    public function rewrite_pluginfile_question($cm, $data, $filter = true)
    {
        global $CFG;
        require_once("$CFG->libdir/filelib.php");
        require_once($CFG->dirroot . '/mod/exam/practic/task/lib.php');
        $context = \context_course::instance($cm->course);

        $options = array('noclean' => true, 'para' => false, 'filter' => $filter, 'context' => $context, 'overflowdiv' => true);

        return file_rewrite_pluginfile_urls(
            $data->description,
            'pluginfile.php',
            $context->id,
            'exampractic_task',
            EXAM_QUESTION,
            $data->id,
            $options
        );

    }

    /***
     * @param $tid
     * @return array
     * @throws \dml_exception
     */
    public function get_ticket_by_examid($examid)
    {
        global $DB;
        return $DB->get_records_sql(
            "SELECT *
             FROM {examtask_tickets}
             WHERE examtaskid = :examid",
            ['examid' => $examid]
        );
    }

    /***
     * @param $tid
     * @return false|mixed|stdClass
     * @throws \dml_exception
     */
    public function get_ticket($tid)
    {
        global $DB;
        return $DB->get_record('examtask_tickets', ['id' => $tid], '*');
    }

    public function get_course_tickets($cmid)
    {
        global $DB;

        $cm = get_coursemodule_from_id('exam', $cmid);

        $course_modules = $DB->get_records_sql(
            "SELECT cm.id, cm.instance
         FROM {course_modules} cm
         JOIN {modules} m ON cm.module = m.id
         WHERE cm.course = :courseid AND m.name = :modname",
            ['courseid' => $cm->course, 'modname' => $cm->modname]
        );

        if (!$course_modules) {
            return null;
        }

        $all_tickets = [];
        foreach ($course_modules as $module) {
            $questions = $this->get_ticket_by_examid($module->instance);
            if ($questions) {
                $all_tickets = array_merge($all_tickets, $questions);
            }

        }
        return !empty($all_tickets) ? $all_tickets : null;

    }

    public function update_tickets_important($cm, $important)
    {
        $tickets = $this->get_course_tickets($cm->id);
        $data = new stdClass();
        global $DB;
        foreach ($tickets as $ticket) {
            $content = json_decode($ticket->content, true);
            $content['important'] = $important;
            $data->id = $ticket->id;
            $data->content = json_encode($content);
            $data->timecreated = time();
            $DB->update_record('examtask_tickets', $data);
        }
    }

    /***
     * @param $cm
     * @param $tid
     * @param $important
     * @return void
     * @throws \dml_exception
     */
    public function update_ticket_important($cm, $tid, $important)
    {
        global $DB;
        $ticket = $this->get_ticket($tid);

        $content = json_decode($ticket->content, true);
        $content['important'] = $important;

        $data = new \stdClass();
        $data->id = $ticket->id;
        $data->content = json_encode($content);
        $data->timecreated = time();
        $data->important = $important;

        $DB->update_record('examtask_tickets', $data);
    }

    /***
     * @param $cm
     * @return array|null
     * @throws \dml_exception
     */
    public function get_important_tickets($cm)
    {
        global $DB;
        $all_tickets = [];
        $tickets = $DB->get_records('examtask_tickets', ['examtaskid' => $cm->instance, 'important' => 1, 'courseid' => $cm->course]);
        if ($tickets) {
            $all_tickets = array_merge($all_tickets, $tickets);
        }
        return !empty($all_tickets) ? $all_tickets : null;
    }

    /***
     * @param $cmid
     * @return array|null
     * @throws \dml_exception
     */
    public function get_old_important_tickets($cm)
    {
        global $DB;
        $all_tickets = [];
        $tickets = $DB->get_records('examtask_tickets', ['examtaskid' => $cm->instance, 'important' => 0, 'courseid' => $cm->course]);
        if ($tickets) {
            $all_tickets = array_merge($all_tickets, $tickets);
        }
        return !empty($all_tickets) ? $all_tickets : null;
    }

    public function get_answer_form($cm)
    {
        global $CFG, $DB, $USER;

        require_once($CFG->dirroot . '/mod/exam/practic/task/answerform.php');
        $url = new \moodle_url('/mod/exam/practic/task/setanswer/', array('cmid' => $cm->id));

        $form = new \exam_edit_form($url);
        $form->cm = $cm;

        $examid = $cm->instance;

        $answer = $DB->get_record(
            'examtask_answers',
            array('examtaskid' => $examid, 'userid' => $USER->id),
            '*',
            IGNORE_MISSING
        );
        return $form;
    }

    /***
     * @param $data
     * @return array
     */
    public function get_question_by_arr($data)
    {
        $to_return = [];
        foreach ($data as $question) {
            $question_data = $this->get_question($question);
            if ($question_data != null) {
                $to_return[$question] = $question_data[$question];
            }
        }
        return $to_return;
    }

    /***
     * Get id list questions in course
     *
     * @param $courseid
     *
     * @return array|null
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public function get_question_id_list($courseid)
    {
        global $DB;

        // Получить вопросы для курса
        $records = $DB->get_records('examtask_question', ['course' => $courseid], '', 'id');

        return $records ? $records : null;
    }

    /***
     * Get users in current tid
     *
     * @param int $tid
     *
     * @return mixed
     */
    public function get_users_in_ticket(int $tid)
    {
        global $DB;
        $ticket = $this->get_ticket($tid);
        $content = json_decode($ticket->content);

        if (empty($content) || empty($content->userid) || !is_array($content->userid)) {
            return [];
        }

        $courseid = $ticket->courseid;
        $context = \context_course::instance($courseid);
        $valid_userids = [];
        $invalid_userids = [];

        foreach ($content->userid as $userid) {
            $user_exists = $DB->record_exists('user', ['id' => $userid, 'deleted' => 0]);
            $is_enrolled = is_enrolled($context, $userid);

            if ($user_exists && $is_enrolled) {
                $valid_userids[] = $userid;
            } else {
                $invalid_userids[] = $userid;
            }
        }

        if (!empty($invalid_userids)) {
            $content->userid = $valid_userids;
            $DB->update_record('examtask_tickets', (object)[
                'id' => $tid,
                'content' => json_encode($content),
            ]);
        }

        return $valid_userids;
    }

    /***
     * @param array $uid
     * @return array
     * @throws \dml_exception
     * @throws coding_exception
     */
    public function get_users_by_arr(array $uid)
    {
        global $DB;
        if (empty($uid)) {
            return [];
        }

        list($in_sql, $params) = $DB->get_in_or_equal($uid, SQL_PARAMS_NAMED);
        $sql = "SELECT id, firstname, lastname
            FROM {user}
            WHERE id $in_sql AND deleted = 0";

        $users = $DB->get_records_sql($sql, $params);

        // Преобразуем результат в массив с нужной структурой
        $result = [];
        foreach ($users as $user) {
            $user_obj = new stdClass();
            $user_obj->id = $user->id;
            $user_obj->firstname = $user->firstname;
            $user_obj->lastname = $user->lastname;
            $result[] = $user_obj;
        }


        return $result;
    }


    /***
     * Get all student users in current courseid
     *
     * @param int $courseid
     *
     * @return array
     */
    public function get_users_in_course(int $courseid)
    {
        $context = \context_course::instance($courseid);
        $students = get_enrolled_users($context, 'exampractic/task:submit'); // Проверяет пользователей, которые имеют возможность отправлять задания
        return $students;
    }

    /***
     * @param $instance
     * @return int
     * @throws \dml_exception
     */
    public function get_answers_count_for_examid($instance)
    {
        global $DB;
        return $DB->count_records('examtask_answers', ['examtaskid' => $instance]);
    }

    /***
     * @param $instance
     * @return false|mixed
     * @throws \dml_exception
     */
    public function get_answers_count_need_grade($instance)
    {
        global $DB;

        $sql = "
            SELECT COUNT(ea.id) AS student_count
            FROM {examtask_answers} ea
            JOIN {user} u ON u.id = ea.userid
            WHERE ea.examtaskid = :instance
            AND ea.status = 1
        ";

        $params = ['instance' => $instance];

        return $DB->get_field_sql($sql, $params);
    }

//    /***
//     * @param $userid
//     * @param $ticketid
//     * @return bool
//     * @throws \dml_exception
//     */
//    public static function get_user_response_status($userid, $ticketid)
//    {
//        global $DB;
//        $record = $DB->get_record('examtask_answers', array('userid' => $userid, 'ticketid' => $ticketid));
//        return $record ? true : false;
//    }

    /***
     * Проверка на включение идентификатора пользователя на json билета
     *
     * @param int $userid
     * @param int $examtaskid
     * @param int tid
     * @throws \dml_exception
     */
    public static function is_user_in_ticket(int $userid, int $tid, $courseid)
    {
        global $DB;
        $ticket = $DB->get_record('examtask_tickets', ['id' => $tid, 'courseid' => $courseid], 'id, content', MUST_EXIST);
        if (!$ticket) {
            throw new moodle_exception('Ticket not found', 'exam');
        } else {
            $content = json_decode($ticket->content, true);
            foreach ($content['userid'] as $users) {
                if ($users == $userid) {
                    return true;
                }
            }
        }
        return false;
    }

    /***
     * @param $qid
     * @param stdClass $question
     * @return void
     * @throws \dml_exception
     */
    public function update_ticket_db($qid, stdClass $question)
    {
        global $DB;
        $question->id = $qid;
        $DB->update_record('examtask_tickets', $question);
    }

    /***
     * @param int $tid
     * @param array $qid
     *
     * @return bool
     */
    public function question_write_in_ticket(int $tid, array $qid)
    {
        $ticket = $this->get_ticket($tid);
        if ($ticket == null) {
            return false;
        }

        $content = json_decode($ticket->content, false);
        $content->ticket = array_unique(array_merge($content->ticket, $qid));

        sort($content->ticket, SORT_REGULAR);

        $ticket->content = json_encode($content);
        $this->update_ticket_db($tid, $ticket);
        return true;
    }

    /***
     * @param int $tid
     * @param array $qid
     *
     * @return bool
     */
    public function question_write_out_ticket(int $tid, array $qid)
    {
        $ticket = $this->get_ticket($tid);
        if ($ticket == null) {
            return false;
        }

        $content = json_decode($ticket->content, false);
        $content->ticket = array_values(array_unique(array_diff($content->ticket, $qid), SORT_REGULAR));

        $ticket->content = json_encode($content);
        $this->update_ticket_db($tid, $ticket);
        return true;
    }

    /***
     * @param $session
     * @return mixed
     */
    public function get_auth($session)
    {
        return $_SESSION['USER']->sesskey;
    }

    /***
     * @return void
     */
    private function unauth()
    {
        header('Content-Type: application/json');
        http_response_code(401);
        echo json_encode(['status' => 'Unauthorized']);
        exit;
    }

    /***
     * @param $message
     * @param $status_code
     * @return void
     */
    public function post_error_data($message = 'Invalid data provided', $status_code = 400)
    {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($status_code);

        $response = [
            'error' => true,
            'message' => $message,
            'code' => $status_code
        ];

        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    /***
     * @param $sesskey
     * @return true|void
     */
    public function is_auth($sesskey)
    {
        if (isloggedin() && confirm_sesskey($sesskey)) {
            return true;
        } else {
            $this->unauth();
        }
    }

    /***
     * @param int $tid
     * @param array $uid
     * @return bool
     * @throws \dml_exception
     */
    public function user_write_in_ticket(int $tid, array $uid)
    {
        $ticket = $this->get_ticket($tid);
        if ($ticket == null) {
            return false;
        }

        $content = json_decode($ticket->content, false);

        if ($content->userid == null) {
            $content->userid = $uid;
        } else {
            $content->userid = array_unique(array_merge($content->userid, $uid));
        }

        sort($content->userid, SORT_REGULAR);
        $ticket->content = json_encode($content);

        $this->update_ticket_db($tid, $ticket);
        return true;
    }

    /***
     * @param int $tid
     * @param array $uid
     * @return bool
     * @throws \dml_exception
     */
    public function user_write_out_ticket(int $tid, array $uid)
    {
        $ticket = $this->get_ticket($tid);
        if ($ticket == null) {
            return false;
        }

        $content = json_decode($ticket->content, false);
        if ($content->userid == null) {
            $content->userid = array_values(array_unique($uid), SORT_REGULAR);
        } else {
            $content->userid = array_values(array_unique(array_diff($content->ticket, $uid), SORT_REGULAR));

        }
        $ticket->content = json_encode($content);

        $this->update_ticket_db($tid, $ticket);
        return true;
    }

    /**
     * @param $userid
     * @param $examtaskid
     * @return bool
     * @throws \dml_exception
     */
    public function student_is_can_edit_answer($userid, $examtaskid): bool
    {
        global $DB;
        $examtask = $DB->get_record('examtask', ['id' => $examtaskid],
            'maxattempts, attemptreopenmethod, timelimit_task', IGNORE_MISSING);
        if (!$examtask) {
            return false;
        }
        if ((int)$examtask->maxattempts === 0) {
            return false;
        }

        $attempts = $DB->get_record('examtask_answers', [
            'examtaskid' => $examtaskid,
            'userid' => $userid
        ], 'attempt');
        if (empty($attempts)) {
            return true;
        }
        switch ($examtask->attemptreopenmethod) {
            case 'none':
                return false;
                break;
            case 'manual':
                $manualreopen = $DB->get_record('examtask_attempt_reopen', [
                    'examtaskid' => $examtaskid,
                    'userid' => $userid,
                    'allowed' => 1
                ]);
                return $manualreopen && $attempts->attempt < $examtask->maxattempts || ($examtask->maxattempts == -1 && $manualreopen);
                break;

            case 'untilpass':
                $passinggrade = $this->get_passing_grade($examtaskid);
                $grade = $DB->get_record('grade_grades', ['itemid' => $passinggrade->id, 'userid' => $userid]);
                $taskgrade = $this->get_user_grades($examtaskid, $userid);
                if (empty($taskgrade)) {
                    return false;
                }
                if ($grade->finalgrade < $passinggrade->gradepass &&
                    ($examtask->maxattempts == -1 || $attempts->attempt < $examtask->maxattempts)) {
                    return true;
                }
                return false;
                break;

            default:
                return false;
        }
    }

    public function student_gradepass($userid, $examtaskid): bool
    {
        global $DB;
        $examtask = $DB->get_record('examtask', ['id' => $examtaskid],
            'maxattempts, attemptreopenmethod, timelimit_task', IGNORE_MISSING);

        $passinggrade = $this->get_passing_grade($examtaskid);
        $grade = $DB->get_record('grade_grades', ['itemid' => $passinggrade->id, 'userid' => $userid]);


        if ($grade->finalgrade <= $passinggrade->gradepass) {
            return true;
        }
        return false;

    }

    /**
     * @param $examid
     * @return false|mixed|stdClass
     * @throws \dml_exception
     */
    public function get_passing_grade($examid)
    {
        global $DB;
        return $DB->get_record('grade_items', [
            'iteminstance' => $examid,
            'itemmodule' => 'exam',
            'itemtype' => 'mod'
        ], 'id, gradepass, grademax, grademin');

    }

    /***
     * @param $instance
     * @param $tid
     * @param $userid
     * @return bool
     * @throws \dml_exception
     */
    public function student_delete_answer($cm, $tid, $userid)
    {
        global $DB;
        $answer = $DB->get_record('examtask_answers', array(
            'examtaskid' => $cm->instance,
            'ticketid' => $tid,
            'userid' => $userid
        ));
        $fs = new \file_storage();
        $fs->delete_area_files(context_module::instance($cm->id)->id, 'exampractic_task', 'textanswers', $answer->id);
        return $DB->delete_records('examtask_answers', array('id' => $answer->id));
    }

    /**
     * @param $cm
     * @param $userid
     * @return bool
     * @throws \dml_exception
     */
    public function delete_stanswer($cm, $userid)
    {
        global $DB;
        $answer = $DB->get_record('examtask_answers', array(
            'examtaskid' => $cm->instance,
            'userid' => $userid
        ));
        $fs = new \file_storage();
        $fs->delete_area_files(context_module::instance($cm->id)->id, 'exampractic_task', 'textanswers', $answer->id);
        return $DB->delete_records('examtask_answers', array('id' => $answer->id));
    }

    /**
     * @param $cm
     * @param $uid
     * @return bool
     * @throws \dml_exception
     */
    public function add_stattempt($cm, $uid)
    {
        global $DB, $USER;
        $reopen = $DB->get_record('examtask_attempt_reopen', ['examtaskid' => $cm->instance, 'userid' => $uid],
            'id');
        if (empty($reopen)) {
            $reopen = new \stdClass();
            $reopen->examtaskid = $cm->instance;
            $reopen->userid = $uid;
            $reopen->allowed = 1;
            $reopen->reopenby = $USER->id;
            $reopen->timecreated = time();
            $reopen->timemodified = time();
            $DB->insert_record("examtask_attempt_reopen", $reopen);
            return true;
        } else {
            $answer = $DB->get_record("examtask_answers", ['examtaskid' => $cm->instance, 'userid' => $uid], 'id, attempt');
            $examtask = $DB->get_record("examtask", ['id' => $cm->instance, 'course' => $cm->course], 'id, maxattempts');
            if ($answer->attempt < $examtask->maxattempts || $examtask->maxattempts == -1) {
                $reopen->allowed = 1;
                $reopen->reopenby = $USER->id;
                $reopen->timemodified = time();
                $DB->update_record("examtask_attempt_reopen", $reopen);
            }
        }
        return false;
    }

    /**
     * @param $examid
     * @return bool
     * @throws \dml_exception
     */
    public function student_is_can_delete_answer($examid)
    {
        global $DB;
        $examtask = $DB->get_record('examtask', ['id' => $examid],
            'deleteaccess', IGNORE_MISSING);
        if ($examtask->deleteaccess == 1) {
            return true;
        }
        return false;
    }

    /***
     * Проверка что пользователь удаляет именно свой ответ
     * @param $userId
     * @return bool
     */
    public function verify_Session_User($userId)
    {
        return isset($_SESSION['USER']) && $_SESSION['USER']->id == $userId;
    }

    /***
     * Получение статуса ответа
     *
     * @param $userid
     * @param $instanceid
     * @param $cm
     * @return array
     * @throws \dml_exception
     */
    public function get_answer_status($userid, $instanceid, $cm)
    {
        global $DB;
        $instance = $this->get_exam_instance_from_cm($cm);
        $timeclose = $instance->timeclose;
        $timeopen = $instance->timeopen;
        $has_answer = $DB->record_exists('examtask_answers', ['userid' => $userid, 'examtaskid' => $instanceid]);
        return array(
            'has_answer' => $has_answer,
            'timeopen' => $timeopen,
            'timeclose' => $timeclose
        );
    }

    /***
     * @param $userid
     * @param $instanceid
     * @return mixed|null
     * @throws \dml_exception
     */
    public function get_grade_status($userid, $instanceid)
    {
        global $DB;

        $grade_item = $DB->get_record('grade_items', ['iteminstance' => $instanceid, 'itemmodule' => 'exam']);
        if (!$grade_item) {
            return null;
        }
        $grade = $DB->get_record('grade_grades', ['itemid' => $grade_item->id, 'userid' => $userid]);

        // Проверяем, есть ли незаполненные оценки в examtask_grades
        $sql = "SELECT COUNT(*) as missing_grades
            FROM {examtask_grades}
            WHERE exam = :instanceid
            AND userid = :userid
            AND (grade IS NULL OR grade = '')";

        $missing_grades = $DB->count_records_sql($sql, [
            'instanceid' => $instanceid,
            'userid' => $userid
        ]);
        if ($missing_grades > 0) {
            return null;
        }

        $has_examtask_grades = $DB->record_exists('examtask_grades', [
            'exam' => $instanceid,
            'userid' => $userid
        ]);

        if (!$has_examtask_grades) {
            return null;
        }

        return $grade;
    }


    /***
     * Получение времени последнего ответа
     *
     * @param $userid
     * @param $instanceid
     * @return false|string
     * @throws \dml_exception
     */
    public function get_last_answer_time($userid, $instanceid)
    {
        global $DB;
        $answer = $DB->get_record('examtask_answers', ['userid' => $userid, 'examtaskid' => $instanceid]);
        if ($answer) {
            return userdate($answer->timemodified);
        } else {
            return false;
        }
    }

    /***
     * Получение времени последнего ответа
     *
     * @param $userid
     * @param $instanceid
     * @return \lang_string|string
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public function get_answer_content($userid, $instanceid, $cm)
    {
        global $DB;
        $answer = $DB->get_record('examtask_answers',
            [
                'userid' => $userid,
                'examtaskid' => $instanceid
            ]
        );
        $context = \context_module::instance($cm->id);
        return $answer
            ? format_text(
                file_rewrite_pluginfile_urls(
                    $answer->answer,
                    'pluginfile.php',
                    $context->id,
                    'exampractic_task',
                    'textanswers',
                    $answer->id,
                    array()
                ),
                $answer->answerformat
            )
            : get_string('no_answers', 'exampractic_task');
    }

    /**
     * @param $instanceid
     * @param $uid
     * @return void
     * @throws \dml_exception
     */
    public function change_answer_status($instanceid, $uid)
    {
        global $DB;
        $record = $DB->get_record('examtask_answers', [
            'examtaskid' => $instanceid,
            'userid' => $uid
        ], 'id, status', IGNORE_MISSING);

        if ($record) {
            $record->status = 0;
            $DB->update_record('examtask_answers', $record);
        }
    }

    /***
     * @param $examid
     * @param $userid
     * @param $params
     * @return int|null
     * @throws \dml_exception
     */
    public function recalculate_final_grade($examid, $userid, $params = [])
    {
        global $DB;
        // Получаем настройки экзамена (включенные элементы и веса)
        $exam = $DB->get_record('examtask', ['id' => $examid], '*', MUST_EXIST);

        // Флаги включенных частей
        $include_theory = $exam->include_theory ?? 0;
        $include_practice = $exam->include_practic ?? 0;
        $include_quiz = $exam->include_quiz ?? 0;

        // Получаем веса
        $theory_weight = $exam->theory_weightingrade ?? 0;
        $practice_weight = $exam->practic_weightingrade ?? 0;
        $quiz_weight = $exam->quiz_weightingrade ?? 0;

        // Получаем оценки пользователя
        $theor_prac_grades = $DB->get_records('examtask_grades', ['exam' => $examid, 'userid' => $userid]);
        $quiz_grades = $DB->get_record('exam_grades', ['exam' => $examid, 'userid' => $userid], 'grade');

        $theory_grade = 0;
        $practice_grade = 0;

        foreach ($theor_prac_grades as $grade) {
            if ($grade->tasktype == 1) { // 1 - Теория
                $theory_grade = $grade->grade;
            } elseif ($grade->tasktype == 0) { // 0 - Практика
                $practice_grade = $grade->grade;
            }
        }

        // Вычисляем итоговую оценку
        $final_grade = 0;
        if ($include_theory) {
            $final_grade += $theory_grade * $theory_weight;
        }
        if ($include_practice) {
            $final_grade += $practice_grade * $practice_weight;
        }
        if ($include_quiz && $quiz_grades != null) {
            $final_grade += $quiz_grades->grade * $quiz_weight;
        }
//        echo "       Theory: ";
//        echo $theory_grade * $theory_weight;
//        echo "       Practice: ";
//        echo $practice_grade * $practice_weight;
//        echo "       Quiz: ";
//        echo $quiz_grades->grade;
//        echo "       Final: ";
//        echo $final_grade; // for, while, do while, foreach,
//        throw new coding_exception('stop calc grade');
        return $this->save_grade_to_gradebook($examid, $userid, $final_grade, $params);
    }

    /***
     * @param stdClass $grade
     * @return void
     * @throws \dml_exception
     */
    public function insert_exam_grade(StdClass $grade)
    {
        global $DB;
        $DB->insert_record('exam_grades', $grade);
    }

    /***
     * @param stdClass $grade
     * @return void
     * @throws \dml_exception
     */
    public function update_exam_grade(stdClass $grade)
    {
        global $DB;
        $DB->update_record('exam_grades', $grade);
    }

    /**
     * @param $examid
     * @param $userid
     * @param $final_grade
     * @return int|void
     * @throws \dml_exception
     */
    private function save_grade_to_gradebook($examid, $userid, $final_grade, $params)
    {
        global $DB;
        $grade_item = $DB->get_record('grade_items', ['iteminstance' => $examid, 'itemmodule' => 'exam']);
        if (!$grade_item) {
            return;
        }
        $grades = array(
            'userid' => $userid,
            'rawgrade' => $final_grade
        );
        return grade_update(
            'mod/exam',
            $grade_item->courseid,
            'mod',
            'exam',
            $examid,
            0,
            $grades,
            $params
        );
    }

    /**
     * @param $instanceid
     * @param $userid
     * @return false|mixed|stdClass
     * @throws \dml_exception
     */
    public function get_examtask_comments($instanceid, $userid)
    {
        global $DB;
        return $DB->get_record('examtask_comments', ['exam' => $instanceid, 'userid' => $userid]);
    }
    public function st_attempt_start($instanceid){
        global $DB, $USER;
        $attempt = $DB->get_record('examtask_attempt', [
            'examtaskid' => $instanceid,
            'userid' => $USER->id
        ]);

        if (!$attempt) {
            $attempt = new stdClass();
            $attempt->examtaskid = $instanceid;
            $attempt->userid = $USER->id;
            $attempt->timestart = time();
            $attempt->id = $DB->insert_record('examtask_attempt', $attempt);
        }
        return $attempt;
    }
}