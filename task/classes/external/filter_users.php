<?php

namespace exampractic_task\external;

use external_api;
use external_function_parameters;
use external_multiple_structure;
use external_single_structure;
use external_value;
use exampractic_task\model\exam_model;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

class filter_users extends external_api
{
    /***
     * @return external_function_parameters
     */
    public static function filter_users_parameters()
    {
        return new external_function_parameters([
            'examid' => new external_value(PARAM_INT, 'ID экзамена'),
            'filter' => new external_value(PARAM_ALPHA, 'Фильтр (none, notsubmitted, requiregrading)', VALUE_DEFAULT, 'none'),
            'query' => new external_value(PARAM_TEXT, 'Текст для поиска например фио', VALUE_DEFAULT, '')
        ]);
    }

    /***
     * @param $users
     * @return array
     */
    public static function create_array($users)
    {
        $to_return = array();
        foreach ($users as $user) {
            $to_return[] = [
                'id' => $user->id,
                'username' => $user->username,
                'firstname' => $user->lastname,
                'lastname' => $user->lastname,
                'fullname' => $user->lastname . ' ' . $user->firstname . ' ' . $user->lastname,
                'email' => $user->email,
            ];
        }
        return $to_return;
    }

    /***
     * Поиск студентов по имени
     *
     * @param $courseid
     * @param $query
     * @return array
     * @throws \dml_exception
     */
    private static function search_users_by_name($courseid, $query)
    {
        global $DB;
        $query = '%' . $DB->sql_like_escape($query) . '%';
        $users = $DB->get_records_sql("
            SELECT id, username, firstname, lastname, 
                   CONCAT(firstname, ' ', lastname) AS fullname, email
            FROM {user}
            WHERE id IN (
                SELECT userid FROM {user_enrolments}
                WHERE enrolid IN (SELECT id FROM {enrol} WHERE courseid = ?)
            ) AND " . $DB->sql_like("CONCAT(firstname, ' ', lastname)", ":query", false),
            ['courseid' => $courseid, 'query' => $query]
        );

        return self::format_users_array($users);
    }


    /***
     * Поиск студентов, которым еще не поставили оценку:
     *
     * @param $examid
     * @return array
     * @throws \dml_exception
     */
    private static function get_users_require_grading($examid)
    {
        global $DB;

        $users = $DB->get_records_sql("
            SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, 
                   CONCAT(u.firstname, ' ', u.lastname) AS fullname, u.email
            FROM {examtask_answers} a
            LEFT JOIN {examtask_grades} g ON a.userid = g.userid AND a.examtaskid = g.exam
            JOIN {user} u ON u.id = a.userid
            WHERE a.examtaskid = ? AND g.grade IS NULL
        ", [$examid]);

        return self::format_users_array($users);
    }

    /***
     * Поиск студентов, которые не отправили ответ:
     *
     * @param $examid
     * @param $courseid
     * @return array
     * @throws \dml_exception
     */
    private static function get_users_not_submitted($examid, $courseid)
    {
        global $DB;
        $exam_model = new exam_model();

        // Получаем всех студентов курса
        $students = $exam_model->get_users_in_course($courseid);

        // Получаем пользователей, которые уже отправили ответ
        $submitted_users = $DB->get_records_sql("
            SELECT DISTINCT userid
            FROM {examtask_answers}
            WHERE examtaskid = ?
        ", [$examid]);

        // Фильтруем пользователей, которые НЕ отправляли ответ
        $filtered_users = array_values(array_filter($students, function ($user) use ($submitted_users) {
            return !isset($submitted_users[$user->id]);
        }));

        return self::format_users_array($filtered_users);
    }

    /***
     * @param int $examid
     * @param string $filter
     * @param string $query
     * @return array|array[]
     * @throws \dml_exception
     * @throws \invalid_parameter_exception
     * @throws \moodle_exception
     */
    public static function filter_users(int $examid, string $filter, string $query = ''): array
    {
        $params = self::validate_parameters(self::filter_users_parameters(), [
            'examid' => $examid,
            'filter' => $filter,
            'query' => $query
        ]);

        $exam_model = new exam_model();
        [$course, $cm] = get_course_and_cm_from_instance($examid, 'exam');

        $users = [];

        switch ($filter) {
            // Нет ответа
            case 'notsubmitted':
                $users = self::get_users_not_submitted($examid, $course->id);
                break;
            // Есть ответ, но нет оценки
            case 'requiregrading':
                $users = self::get_users_require_grading($examid);
                break;
            // Без фильтра (значение по умолчанию)
            case 'none':
                $users = array_values($exam_model->get_users_in_course($course->id));
                $users = self::create_array($users);
                break;
        }

        // Фильтрация по введенному запросу
        if (!empty($query)) {
            $query = mb_strtolower(trim($query)); // Приводим к нижнему регистру для удобства поиска

            $users = array_filter($users, function ($user) use ($query) {
                return (
                    stripos(mb_strtolower($user['fullname']), $query) !== false ||
                    stripos(mb_strtolower($user['firstname']), $query) !== false ||
                    stripos(mb_strtolower($user['lastname']), $query) !== false ||
                    stripos(mb_strtolower($user['email']), $query) !== false
                );
            });

            // array_filter сохраняет ключи, поэтому сбрасываем их
            $users = array_values($users);
        }

        return $users ?? [];
    }

    /***
     * Формат ответа
     * @param $users
     * @return array|array[]
     */
    private static function format_users_array($users)
    {
        return array_map(function ($user) {
            return [
                'id' => $user->id,
                'username' => $user->username ?? '', // Если username отсутствует, подставляем пустую строку
                'firstname' => $user->firstname,
                'lastname' => $user->lastname,
                'fullname' => $user->fullname ?? ($user->firstname . ' ' . $user->lastname),
                'email' => $user->email ?? ''
            ];
        }, $users);
    }

    /***
     * @return external_multiple_structure
     */
    public static function filter_users_returns()
    {
        return new external_multiple_structure(
            new external_single_structure([
                'id' => new external_value(PARAM_INT, 'User ID'),
                'username' => new external_value(PARAM_TEXT, 'User Name'),
                'firstname' => new external_value(PARAM_TEXT, 'First Name'),
                'lastname' => new external_value(PARAM_TEXT, 'First Name'),
                'fullname' => new external_value(PARAM_TEXT, 'Last Name'),
                'email' => new external_value(PARAM_TEXT, 'Email'),
            ])
        );
    }
}
