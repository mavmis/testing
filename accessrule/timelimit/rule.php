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

use examtest_testing\form\preflight_check_form;
use examtest_testing\local\access_rule_base;
use examtest_testing\examtest_testing_settings;

/**
 * A rule representing the time limit.
 *
 * It does not actually restrict access, but we use this
 * class to encapsulate some of the relevant code.
 *
 * @package   examtest_testingaccess_timelimit
 * @copyright 2009 Tim Hunt
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class examtest_testingaccess_timelimit extends access_rule_base {

    public static function make(examtest_testing_settings $examtest_testingobj, $timenow, $canignoretimelimits) {

        if (empty($examtest_testingobj->get_examtest_testing()->timelimit) || $canignoretimelimits) {
            return null;
        }

        return new self($examtest_testingobj, $timenow);
    }

    public function description() {
        return get_string('examtest_testingtimelimit', 'examtest_testingaccess_timelimit',
                format_time($this->examtest_testing->timelimit));
    }

    public function end_time($attempt) {
        $timedue = $attempt->timestart + $this->examtest_testing->timelimit;
        if ($this->examtest_testing->timeclose) {
            $timedue = min($timedue, $this->examtest_testing->timeclose);
        }
        return $timedue;
    }

    public function time_left_display($attempt, $timenow) {
        // If this is a teacher preview after the time limit expires, don't show the time_left
        $endtime = $this->end_time($attempt);
        if ($attempt->preview && $timenow > $endtime) {
            return false;
        }
        return $endtime - $timenow;
    }

    public function is_preflight_check_required($attemptid) {
        // Warning only required if the attempt is not already started.
        return $attemptid === null;
    }

    public function add_preflight_check_form_fields(preflight_check_form $examtest_testingform,
            MoodleQuickForm $mform, $attemptid) {
        $mform->addElement('header', 'honestycheckheader',
                get_string('confirmstartheader', 'examtest_testingaccess_timelimit'));
        $mform->addElement('static', 'honestycheckmessage', '',
                get_string('confirmstart', 'examtest_testingaccess_timelimit', format_time($this->examtest_testing->timelimit)));
    }
}
