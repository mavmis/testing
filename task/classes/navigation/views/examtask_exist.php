<?php

namespace exampractic_task\navigation\views;

class examtask_exist {
    public static function practictask_exist($instanceid) {
        global $DB;
        return $DB->record_exists('examtask', [
                'id' => $instanceid,
                'include_practic' => 1
            ]);
    }
    public static function theorytask_exist($instanceid) {
        global $DB;
        return $DB->record_exists('examtask', [
                'id' => $instanceid,
                'include_theory' => 1
            ]);
    }
    public static function quiz_exist($instanceid) {
        global $DB;
        return $DB->record_exists('examtask', [
                'id' => $instanceid,
                'include_quiz' => 1
        ]);
    }
    public static function comment_exist($instanceid){
        global $DB;
        return $DB->record_exists('examtask', [
                'id' => $instanceid,
                'comment_task' => 1
        ]);
    }
    public static function comment_student_exist($instanceid, $userid){
        global $DB;
        return $DB->record_exists('examtask_comments', [
            'exam' => $instanceid,
            'userid' => $userid
        ]);
    }
}