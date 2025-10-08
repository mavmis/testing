<?php

namespace exampractic_task\local\table;


use context_module;
use core_text;
use exampractic_task\local\controller\exam_controller;
use exampractic_task\model\exam_model;
use html_writer;
use moodle_url;
use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/tablelib.php');

class grading_table extends \table_sql
{

    /** @var stdClass $cm */
    private $cm = null;
    /** @var stdClass $course */
    private $course = null;
    /** @var int $perpage */
    private $perpage = 20;
    /** @var stdClass $exam */
    private $examtask = null;
    /** @var stdClass $exam */
    private $exam = null;

    /**
     * @param $uniqueid
     * @param $context
     * @throws \coding_exception
     */
    public function __construct($uniqueid, $context, $exam, $examtask, $perpage)
    {
        parent::__construct($uniqueid);
        $this->context = $context;
        $this->perpage = $perpage;
        $this->examtask = $examtask;
        $this->exam = $exam;
        $this->setup_sql();

        $columns = [];
        $headers = [];

//        if (!$this->is_downloading()) {
//            $columns[] = 'select';
//            $headers[] = get_string('select') .
//                '<div class="selectall"><label class="accesshide" for="selectall">' . get_string('selectall') . '</label>
//                    <input type="checkbox" id="selectall" name="selectall" title="' . get_string('selectall') . '"/></div>';
//        }
        $columns[] = 'fullname';
        $headers[] = get_string('fullname');

        if (has_capability('moodle/site:viewuseridentity', $context)) {
            $columns[] = 'email';
            $headers[] = get_string('email');
        }

        $columns[] = 'status';
        $headers[] = get_string('status', 'exampractic_task');

        if (!$this->is_downloading()) {
            $columns[] = 'actions';
            $headers[] = get_string('actions', 'exampractic_task');
        }

        $showmorestats = optional_param('showmorestats', 0, PARAM_BOOL);
        if (!$showmorestats) {
            $columns[] = 'theory_weight_grade';
            $headers[] = get_string('theory_weight_grade', 'exampractic_task');

            $columns[] = 'quiz_weight_grade';
            $headers[] = get_string('quiz_weight_grade', 'exampractic_task');

            $columns[] = 'practice_weight_grade';
            $headers[] = get_string('practice_weight_grade', 'exampractic_task');
        }
        if ($examtask->include_theory == 0) {
            if ($showmorestats && ($key = array_search('theory_weight_grade', $columns)) !== false) {
                unset($columns[$key]);
                unset($headers[$key]);
                $columns = array_values($columns);
                $headers = array_values($headers);
            }
        } else {
            $columns[] = 'theory_grade';
            $headers[] = get_string('theory_grade', 'exampractic_task');
        }
        if ($examtask->include_quiz == 0) {
            if ($showmorestats && ($key = array_search('quiz_weight_grade', $columns)) !== false) {
                unset($columns[$key]);
                unset($headers[$key]);
                $columns = array_values($columns);
                $headers = array_values($headers);
            }
        } else {
            $columns[] = 'quiz_grade';
            $headers[] = get_string('quiz_grade', 'exampractic_task');
        }
        if ($examtask->include_practic == 0) {
            if ($showmorestats && ($key = array_search('practice_weight_grade', $columns)) !== false) {
                unset($columns[$key]);
                unset($headers[$key]);
                $columns = array_values($columns);
                $headers = array_values($headers);
            }
        } else {
            $columns[] = 'practice_grade';
            $headers[] = get_string('practice_grade', 'exampractic_task');
        }

        $columns[] = 'finalgrade';
        $headers[] = get_string('finalgrade', 'exampractic_task');

        $columns[] = 'answertime';
        $headers[] = get_string('answertime', 'exampractic_task');

        $columns[] = 'answer';
        $headers[] = get_string('answer', 'exampractic_task');

        $columns[] = 'comment';
        $headers[] = get_string('comment', 'exampractic_task');

        $columns[] = 'gradetime';
        $headers[] = get_string('gradetime', 'exampractic_task');

        $columns[] = 'examtask_comment';
        $headers[] = get_string('examtask_comment', 'exampractic_task');

        $this->define_columns($columns);
        $this->define_headers($headers);

        $this->sortable(true, 'fullname', SORT_ASC);

        $this->initialbars(true);

        $this->no_sorting('select');
        $this->no_sorting('theory_weight_grade');
        $this->no_sorting('quiz_weight_grade');
        $this->no_sorting('practice_weight_grade');
        $this->no_sorting('gradetime');
        $this->no_sorting('actions');
        $this->no_sorting('answer');
        $this->no_sorting('comment');
        $this->no_sorting('status');
        $this->no_sorting('examtask_comment');

        $this->set_attribute('class', 'table table-striped table-hover generaltable generalbox');
        $this->set_attribute('id', 'examtask_grading_table');
    }

    protected function setup_sql()
    {
        $filter = optional_param('filter', 'nofilter', PARAM_ALPHANUMEXT);

        $fields = "
            DISTINCT u.id AS id,
            u.id AS userid,
            u.firstname,
            u.lastname,
            u.firstnamephonetic,
            u.lastnamephonetic,
            u.middlename,
            u.alternatename,
            u.email,
            et.quiz_weightingrade,
            et.practic_weightingrade,
            et.theory_weightingrade,
            
            (SELECT answer FROM {examtask_answers} 
                WHERE userid = u.id AND examtaskid = :examid1 
                ORDER BY timemodified DESC LIMIT 1) AS answer_content,
                
            (SELECT status FROM {examtask_answers} 
                WHERE userid = u.id AND examtaskid = :examid11
                ORDER BY timemodified DESC LIMIT 1) AS answer_status,  
                
            (SELECT attempt FROM {examtask_answers} 
                WHERE userid = u.id AND examtaskid = :examid12
                ORDER BY timemodified DESC LIMIT 1) AS attempt,
                
            (SELECT grade FROM {examtask_grades} 
                WHERE userid = u.id AND exam = :examid2 AND tasktype = 1 
                ORDER BY timemodified DESC LIMIT 1) AS theory_grade,
                
            (SELECT grade FROM {examtask_grades} 
                WHERE userid = u.id AND exam = :examid3 AND tasktype = 0 
                ORDER BY timemodified DESC LIMIT 1) AS practice_grade,
                
            (SELECT grade FROM {exam_grades} 
                WHERE userid = u.id AND exam = :examid4
                ORDER BY timemodified DESC LIMIT 1) AS quiz_grade,
                
            (SELECT finalgrade 
                FROM {grade_grades} gg
                JOIN {grade_items} gi ON gi.id = gg.itemid
                WHERE gg.userid = u.id
                    AND gi.courseid = et.course
                    AND gi.iteminstance = et.id
                    AND gi.itemmodule = 'exam'
                ORDER BY gg.timemodified DESC LIMIT 1) AS finalgrade,
            
            (SELECT timemodified 
                FROM {examtask_answers} ea
                WHERE ea.examtaskid = :examid5 
                    AND ea.userid = u.id
                ORDER BY ea.timemodified DESC LIMIT 1) AS answertime,
                
            (SELECT timemodified 
                FROM {examtask_grades} eg
                WHERE eg.exam = :examid6 
                    AND eg.userid = u.id
                    AND eg.tasktype = 0
                ORDER BY eg.timemodified DESC LIMIT 1) AS gradetimetheory,
                
            (SELECT timemodified 
                FROM {examtask_grades} eg
                WHERE eg.exam = :examid7 
                    AND eg.userid = u.id
                    AND eg.tasktype = 1
                ORDER BY eg.timemodified DESC LIMIT 1) AS gradetimepractic,
            
            (SELECT commenttext 
                FROM {examtask_comments} ec
                WHERE ec.exam = :examid8    
                    AND ec.userid = u.id
                ORDER BY ec.id DESC LIMIT 1) AS commenttext,
                
            (SELECT commentformat 
                FROM {examtask_comments} ec
                WHERE ec.exam = :examid9    
                    AND ec.userid = u.id
                ORDER BY ec.id DESC LIMIT 1) AS commentformat,
            
            (SELECT allowed
                FROM {examtask_attempt_reopen} etr
                WHERE etr.examtaskid = :examid13    
                AND etr.userid = u.id
                ORDER BY etr.id DESC LIMIT 1) AS allowed
        ";

        $from = "
            {user} u
            JOIN {user_enrolments} ue ON ue.userid = u.id
            JOIN {enrol} e ON e.id = ue.enrolid
            JOIN {examtask} et ON et.course = e.courseid
            LEFT JOIN {context} ctx ON ctx.instanceid = e.courseid AND ctx.contextlevel = 50
            LEFT JOIN {role_assignments} ra ON ra.contextid = ctx.id AND ra.userid = u.id
            LEFT JOIN {role} r ON r.id = ra.roleid
        ";

        $where = "
            et.id = :examid10
            AND (r.id IS NULL OR r.archetype NOT IN ('teacher', 'editingteacher', 'manager'))
        ";

        $params = [
            'examid1' => $this->examtask->id,
            'examid2' => $this->examtask->id,
            'examid3' => $this->examtask->id,
            'examid4' => $this->examtask->id,
            'examid5' => $this->examtask->id,
            'examid6' => $this->examtask->id,
            'examid7' => $this->examtask->id,
            'examid8' => $this->examtask->id,
            'examid9' => $this->examtask->id,
            'examid10' => $this->examtask->id,
            'examid11' => $this->examtask->id,
            'examid12' => $this->examtask->id,
            'examid13' => $this->examtask->id
        ];

        switch ($filter) {
            case 'noanswer':
                $where .= " AND NOT EXISTS (
                SELECT 1 FROM {examtask_answers} ea 
                WHERE ea.userid = u.id AND ea.examtaskid = :examid14
            )";
                $params['examid14'] = $this->examtask->id;
                break;
            
            case 'requiregrading':
                $where .= " AND EXISTS (
                    SELECT 1
                    FROM {examtask_answers} ea
                    WHERE ea.userid = u.id
                    AND ea.examtaskid = :examid14
                    AND ea.status = 1
                )";
                $params['examid14'] = $this->examtask->id;
                $params['examid15'] = $this->examtask->id;
                break;
            case 'hasfeedback':
                $where .= " AND EXISTS (
                SELECT 1 FROM {examtask_comments} ec 
                WHERE ec.userid = u.id AND ec.exam = :examid16 
                AND ec.commenttext IS NOT NULL AND ec.commenttext != ''
            )";
                $params['examid16'] = $this->examtask->id;
                break;

            case 'hasnofeedback':
                $where .= " AND NOT EXISTS (
                SELECT 1 FROM {examtask_comments} ec 
                WHERE ec.userid = u.id AND ec.exam = :examid17 
                AND ec.commenttext IS NOT NULL AND ec.commenttext != ''
            )";
                $params['examid17'] = $this->examtask->id;
                break;

        }

        $this->set_sql($fields, $from, $where, $params);
    }

    public function get_rows_per_page()
    {
        return $this->perpage;
    }

    /**
     * @return array
     * @throws \coding_exception
     */
    protected function get_headers()
    {
        return [
            get_string('select', 'exampractic_task'),
            get_string('lastname'),
            get_string('firstname'),
            get_string('email'),
            get_string('status', 'exampractic_task'),
            get_string('theory_weight_grade', 'exampractic_task'),
            get_string('quiz_weight_grade', 'exampractic_task'),
            get_string('practice_weight_grade', 'exampractic_task'),
            get_string('theory_grade', 'exampractic_task'),
            get_string('quiz_grade', 'exampractic_task'),
            get_string('practice_grade', 'exampractic_task'),
            get_string('finalgrade', 'exampractic_task'),
            get_string('answertime', 'exampractic_task'),
            get_string('answer', 'exampractic_task'),
            get_string('comment', 'exampractic_task'),
            get_string('gradetime', 'exampractic_task'),
            get_string('examtask_comment', 'exampractic_task'),
            get_string('actions', 'exampractic_task')
        ];
    }

    /**
     * @return string[]
     */
    protected function get_columns()
    {
        return [
            'select',
            'lastname',
            'firstname',
            'email',
            'status',
            'theory_weight_grade',
            'quiz_weight_grade',
            'practice_weight_grade',
            'theory_grade',
            'quiz_grade',
            'practice_grade',
            'finalgrade',
            'answertime',
            'answer',
            'comment',
            'gradetime',
            'examtask_comment',
            'actions'
        ];
    }

    /**
     * @return stdClass|null
     */
    public function get_cm()
    {
        return $this->cm;
    }

    /**
     * @return stdClass|null
     */
    public function get_course()
    {
        return $this->course;
    }

    /**
     * @return \context
     */
    public function get_context(): \context
    {
        return $this->context;
    }

    /**
     * @param stdClass $cm
     * @return void
     */
    public function set_cm(stdClass $cm = null)
    {
        if (empty($cm)) {
            $this->cm = get_coursemodule_from_id('exam', $this->context->instanceid);
        } else {
            $this->cm = $cm;
        }
    }

    /**
     * @param stdClass $course
     * @return void
     */
    public function set_course(stdClass $course)
    {
        $this->course = $course;
    }

    /**
     * @param context_module $context
     * @return void
     */
    public function set_context(context_module $context)
    {
        $this->context = $context;
    }

    /**
     * @param $row
     * @return string
     */
    public function col_select($row)
    {
        global $OUTPUT;
        return html_writer::checkbox('selectedusers[]', $row->userid, false, '',
            ['id' => 'selectuser_' . $row->userid, 'class' => 'usercheckbox']);
    }

    /**
     * @param $row
     * @return string
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public function col_user($row)
    {

        global $OUTPUT;

        $user = \core_user::get_user($row->userid);
        $userpic = $OUTPUT->user_picture($user, ['size' => 35, 'link' => true]);
        $userlink = html_writer::link(
            new \moodle_url('/user/view.php', ['id' => $user->id, 'course' => $this->context->get_course_context()->instanceid]),
            fullname($user)
        );

        return $userpic . ' ' . $userlink;
    }

    /**
     * @param $row
     * @return mixed
     * @throws \dml_exception
     */
    public function col_email($row)
    {
        $user = \core_user::get_user($row->userid);
        return $user->email;
    }

    /**
     * @param $row
     * @return string
     */
    public function col_status($row)
    {
        $output = '';
        $to_grade = html_writer::div(get_string('sent_to_grade', 'exampractic_task'), 'submissionstatussubmitted');
        $to_regrade = html_writer::div(get_string('sent_to_regrade', 'exampractic_task'), 'submissionstaturessubmitted');
        $graded = html_writer::div(get_string('graded', 'exampractic_task'), 'submissiongraded');
        $no_graded = html_writer::div(get_string('not_graded', 'exampractic_task'), 'submissions_not_graded');
        $no_answer = html_writer::div(get_string('notsubmitted', 'exampractic_task'), 'submissionnoanswer');
        $late = html_writer::div(get_string('answer_status_late', 'exampractic_task', userdate(time())), 'latesubmission');
        $on_time = html_writer::div(get_string('answer_status_on_time', 'exampractic_task', userdate(time())), 'ontimesubmission');

        if (empty($row->answertime)) {
            if (!empty($row->theory_grade) || !empty($row->practice_grade)) {
                $output .= $graded;
            }
            return $no_answer . $output;
        }
        if ($row->answertime < $this->exam->timeclose && $this->exam->timeclose != 0) {
            $output .= $on_time;
        } else if ($row->answertime > $this->exam->timeclose && $this->exam->timeclose != 0) {
            $output .= $late;
        } else {
            if ($row->answer_status == 1) {
                $output .= $to_regrade;
            } else {
                $output .= $to_grade;
            }
        }
        if (($row->theory_grade >= 0 || $row->practice_grade >= 0) && $row->finalgrade != 0) {
            $output .= $graded;
        } else {
            $output .= $no_graded;
        }

        return $output;
    }

    /**
     * @param $row
     * @return bool|string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function col_actions($row)
    {
        global $OUTPUT;
        $actions = [
            get_string("task_grade", 'exampractic_task') => new \moodle_url('/mod/exam/practic/task/manage/',
                ['userid' => $row->userid, 'id' => $this->context->instanceid, 'action' => 'grader'])
        ];
        if (($this->examtask->attemptreopenmethod == 'manual' && $row->attempt < $this->examtask->maxattempts
                && $row->answer_status == 0 && !empty($row->answer_content) && $row->allowed == 0)
            || ($this->examtask->maxattempts == -1 && $this->examtask->attemptreopenmethod == 'manual' && $row->answer_status == 0 && $row->allowed == 0)) {
            $actions[get_string("addattempt", 'exampractic_task')] = new moodle_url(
                '/mod/exam/practic/task/manage/',
                [
                    'id' => $this->context->instanceid,
                    'uid' => $row->userid,
                    'action' => 'add_stattempt'
                ]
            );
        }

        if (!empty($row->answer_content)) {
            $actions[get_string("view_ticket", 'exampractic_task')] = new moodle_url(
                '/mod/exam/practic/task/manage/', ['id' => $this->context->instanceid, 'uid' => $row->userid, 'action' => 'view_stanswer']);
            $actions[get_string("delete_answer_exam", 'exampractic_task')] = new \moodle_url(
                '/mod/exam/practic/task/manage',
                [
                    'id' => $this->context->instanceid,
                    'uid' => $row->userid,
                    'action' => 'delete_stanswer'
                ]
            );
        }

        $menu = new \action_menu();
        $menu->set_menu_trigger(get_string('edit'));

        foreach ($actions as $key => $url) {
            $menu->add(new \action_menu_link_secondary($url, null, $key));
        }

        return $OUTPUT->render($menu);
    }

    /**
     * @param $row
     * @return string
     */
    public function col_finalgrade($row)
    {
        $showmorestats = optional_param('showmorestats', 0, PARAM_BOOL);
        $finalgrade = $row->finalgrade ?? '-';

        if ($showmorestats && is_numeric($finalgrade)) {
            $components = [];

            if (is_numeric($row->theory_grade) && is_numeric($row->theory_weightingrade)) {
                $theory_calc = $row->theory_grade * $row->theory_weightingrade;
                $components[] = get_string('theory', 'exampractic_task') . ": {$row->theory_grade} × {$row->theory_weightingrade} = " . round($theory_calc, 2);
            }

            if (is_numeric($row->quiz_grade) && is_numeric($row->quiz_weightingrade)) {
                $quiz_calc = $row->quiz_grade * $row->quiz_weightingrade;
                $components[] = get_string('quiz', 'exampractic_task') . ": {$row->quiz_grade} × {$row->quiz_weightingrade} = " . round($quiz_calc, 2);
            }

            if (is_numeric($row->practice_grade) && is_numeric($row->practic_weightingrade)) {
                $practice_calc = $row->practice_grade * $row->practic_weightingrade;
                $components[] = get_string('practice', 'exampractic_task') . ": {$row->practice_grade} × {$row->practic_weightingrade} = " . round($practice_calc, 2);
            }

            $tooltip = get_string('finalgrade', 'exampractic_task') . ": {$finalgrade}";
            if (!empty($components)) {
                $tooltip .= "\n\n\n" . implode("\n", $components);
            }

            return html_writer::span($finalgrade, 'final-grade-value', [
                'title' => $tooltip,
                'data-toggle' => 'tooltip',
                'data-placement' => 'top',
                'style' => 'cursor: help;'
            ]);
        }

        return $finalgrade;
    }

    /**
     * @param $row
     * @return string
     */
    public function col_theory_weight_grade($row)
    {
        $showmorestats = optional_param('showmorestats', 0, PARAM_BOOL);
        $weight = $row->theory_weightingrade ?? '-';

        if ($showmorestats && is_numeric($weight)) {
            $display = $weight;
            $tooltip = "Weight: {$weight}";

            if (is_numeric($row->theory_grade)) {
                $calculated = $weight * $row->theory_grade;
                $display = "{$weight}×" . round($row->theory_grade, 2) . '=' . round($calculated, 2);
                $tooltip .= "\nCalculation: {$weight} × {$row->theory_grade} = " . round($calculated, 2);
            }

            return html_writer::span($display, 'weight-value', [
                'title' => $tooltip,
                'data-toggle' => 'tooltip',
                'data-placement' => 'top',
                'style' => 'cursor: help;'
            ]);
        }

        return $weight;
    }

    /**
     * @param $row
     * @return string
     */
    public function col_quiz_weight_grade($row)
    {
        $showmorestats = optional_param('showmorestats', 0, PARAM_BOOL);
        $weight = $row->quiz_weightingrade ?? '-';

        if ($showmorestats && is_numeric($weight)) {
            $display = $weight;
            $tooltip = "Weight: {$weight}";

            if (is_numeric($row->quiz_grade)) {
                $calculated = $weight * $row->quiz_grade;
                $display = "{$weight}×" . round($row->quiz_grade, 2) . '=' . round($calculated, 2);
                $tooltip .= "\nCalculation: {$weight} × {$row->quiz_grade} = " . round($calculated, 2);
            }

            return html_writer::span($display, 'weight-value', [
                'title' => $tooltip,
                'data-toggle' => 'tooltip',
                'data-placement' => 'top',
                'style' => 'cursor: help;'
            ]);
        }

        return $weight;
    }

    /**
     * @param $row
     * @return string
     */
    public function col_practice_weight_grade($row)
    {
        $showmorestats = optional_param('showmorestats', 0, PARAM_BOOL);
        $weight = $row->practic_weightingrade ?? '-';

        if ($showmorestats && is_numeric($weight)) {
            $display = $weight;
            $tooltip = "Weight: {$weight}";

            if (is_numeric($row->practice_grade)) {
                $calculated = $weight * $row->practice_grade;
                $display = "{$weight}×" . round($row->practice_grade, 2) . '=' . round($calculated, 2);
                $tooltip .= "\nCalculation: {$weight} × {$row->practice_grade} = " . round($calculated, 2);
            }

            return html_writer::span($display, 'weight-value', [
                'title' => $tooltip,
                'data-toggle' => 'tooltip',
                'data-placement' => 'top',
                'style' => 'cursor: help;'
            ]);
        }

        return $weight;
    }

    /**
     * @param $row
     * @return string
     */
    public function col_theory_grade($row)
    {
        $showmorestats = optional_param('showmorestats', 0, PARAM_BOOL);
        $grade = $row->theory_grade ?? '-';

        if ($showmorestats && is_numeric($grade)) {
            $display = $grade;
            $tooltip = get_string('grade', 'exampractic_task') . ": {$grade} ";

            if (is_numeric($row->theory_weightingrade)) {
                $calculated = $row->theory_weightingrade * $grade;
                $display = round($grade) . "×" . round($row->theory_weightingrade, 2) . '=' . round($calculated, 2);
                $tooltip .= get_string('calculation', 'exampractic_task') . ": {$grade} × {$row->theory_weightingrade} = " . round($calculated, 2);
            }

            return html_writer::span($display, 'grade-value', [
                'title' => $tooltip,
                'data-toggle' => 'tooltip',
                'data-placement' => 'top',
                'style' => 'cursor: help;'
            ]);
        }

        return $grade;
    }

    /**
     * @param $row
     * @return string
     */
    public function col_quiz_grade($row)
    {
        $showmorestats = optional_param('showmorestats', 0, PARAM_BOOL);
        $grade = $row->quiz_grade ?? '-';

        if ($showmorestats && is_numeric($grade)) {
            $display = $grade;
            $tooltip = get_string('grade', 'exampractic_task') . ": {$grade} ";

            if (is_numeric($row->quiz_weightingrade)) {
                $calculated = $row->quiz_weightingrade * $grade;
                $display = round($grade) . "×" . round($row->quiz_weightingrade, 2) . '=' . round($calculated, 2);

                $tooltip .= get_string('calculation', 'exampractic_task') . ": {$grade} × {$row->quiz_weightingrade} = " . round($calculated, 2);
            }

            return html_writer::span($display, 'grade-value', [
                'title' => $tooltip,
                'data-toggle' => 'tooltip',
                'data-placement' => 'top',
                'style' => 'cursor: help;'
            ]);
        }

        return $grade;
    }

    /**
     * @param $row
     * @return string
     */
    public function col_practice_grade($row)
    {
        $showmorestats = optional_param('showmorestats', 0, PARAM_BOOL);
        $grade = $row->practice_grade ?? '-';

        if ($showmorestats && is_numeric($grade)) {
            $display = $grade;
            $tooltip = get_string('grade', 'exampractic_task') . ": {$grade} ";

            if (is_numeric($row->practic_weightingrade)) {
                $calculated = $row->practic_weightingrade * $grade;
                $display = round($grade) . "×" . round($row->practic_weightingrade, 2) . '=' . round($calculated, 2);
                $tooltip .= get_string('calculation', 'exampractic_task') . ": {$grade} × {$row->practic_weightingrade} = " . round($calculated, 2);
            }

            return html_writer::span($display, 'grade-value', [
                'title' => $tooltip,
                'data-toggle' => 'tooltip',
                'data-placement' => 'top',
                'style' => 'cursor: help;'
            ]);
        }

        return $grade;
    }

    /**
     * @param $row
     * @return string
     */
    public function col_answertime($row)
    {
        if (empty($row->answertime)) {
            return '-';
        }
        return userdate($row->answertime);
    }

    /**
     * @param $row
     * @return string
     */
    public function col_gradetime($row)
    {
        $date = null;
        if (!empty($row->gradetimetheory)) {
            $date = $row->gradetimetheory;
        }
        if (!empty($row->gradetimepractic)) {
            $date = $row->gradetimepractic;
        }
        if (empty($date)) {
            return '-';
        }
        return userdate($date);
    }

    /**
     * @param $row
     * @return string
     * @throws \coding_exception
     * @throws \moodle_exception
     */
    public function col_answer($row)
    {
        global $OUTPUT;
        if (empty($row->answer_content)) {
            return html_writer::span('–', 'exam-answer-empty');
        }
        $plaintext = trim(strip_tags($row->answer_content));

        $shorttext = core_text::substr($plaintext, 0, 100);
        if (core_text::strlen($plaintext) > 40) {
            $shorttext .= '…';
        }
        $viewurl = new moodle_url('/mod/exam/practic/task/manage/', [
            'id' => $this->context->instanceid,
            'uid' => $row->userid,
            'action' => 'view_stanswer'
        ]);
        $icon = $OUTPUT->pix_icon('t/preview', get_string('viewanswer', 'exampractic_task'));
        return html_writer::div(
            html_writer::link($viewurl, $icon, [
                'title' => get_string('viewanswer', 'exampractic_task'),
                'class' => 'exam-answer-link'
            ]) . '</br>' .
            html_writer::span(s($shorttext), 'exam-answer-preview'),
            'exam-answer-cell'
        );
    }

    /**
     * @param $row
     * @return string
     */
    public function col_comment($row)
    {
        $exam_controller = new exam_controller();
        return html_writer::div($exam_controller::comment_area($this->cm, $row->userid) ?? '',
            'exam_comment_area_cell');
    }

    /**
     * @param $row
     * @return string
     */
    public function col_examtask_comment($row)
    {
        if (!empty($row->commenttext)) {
            return format_text($row->commenttext, $row->commentformat);
        } else {
            return '-';
        }
    }
}