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

use examtest_testing\local\access_rule_base;
use examtest_testing\examtest_testing_settings;

/**
 * A rule enforcing open and close dates.
 *
 * @package   examtest_testingaccess_openclosedate
 * @copyright 2009 Tim Hunt
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class examtest_testingaccess_openclosedate extends access_rule_base {

    public static function make(examtest_testing_settings $examtest_testingobj, $timenow, $canignoretimelimits) {
        // This rule is always used, even if the examtest_testing has no open or close date.
        return new self($examtest_testingobj, $timenow);
    }

    public function prevent_access() {
        $message = get_string('notavailable', 'examtest_testingaccess_openclosedate');

        if ($this->timenow < $this->examtest_testing->timeopen) {
            return $message;
        }

        if (!$this->examtest_testing->timeclose) {
            return false;
        }

        if ($this->timenow <= $this->examtest_testing->timeclose) {
            return false;
        }

        if ($this->examtest_testing->overduehandling != 'graceperiod') {
            return $message;
        }

        if ($this->timenow <= $this->examtest_testing->timeclose + $this->examtest_testing->graceperiod) {
            return false;
        }

        return $message;
    }

    public function is_finished($numprevattempts, $lastattempt) {
        return $this->examtest_testing->timeclose && $this->timenow > $this->examtest_testing->timeclose;
    }

    public function end_time($attempt) {
        if ($this->examtest_testing->timeclose) {
            return $this->examtest_testing->timeclose;
        }
        return false;
    }

    public function time_left_display($attempt, $timenow) {
        // If this is a teacher preview after the close date, do not show
        // the time.
        if ($attempt->preview && $timenow > $this->examtest_testing->timeclose) {
            return false;
        }
        // Otherwise, return to the time left until the close date, providing that is
        // less than EXAMTEST_TESTING_SHOW_TIME_BEFORE_DEADLINE.
        $endtime = $this->end_time($attempt);
        if ($endtime !== false && $timenow > $endtime - EXAMTEST_TESTING_SHOW_TIME_BEFORE_DEADLINE) {
            return $endtime - $timenow;
        }
        return false;
    }
}
