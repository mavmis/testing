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
 * A rule imposing the delay between attempts settings.
 *
 * @package   examtest_testingaccess_delaybetweenattempts
 * @copyright 2009 Tim Hunt
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class examtest_testingaccess_delaybetweenattempts extends access_rule_base {

    public static function make(examtest_testing_settings $examtest_testingobj, $timenow, $canignoretimelimits) {
        if (empty($examtest_testingobj->get_examtest_testing()->delay1) && empty($examtest_testingobj->get_examtest_testing()->delay2)) {
            return null;
        }

        return new self($examtest_testingobj, $timenow);
    }

    public function prevent_new_attempt($numprevattempts, $lastattempt) {
        if ($this->examtest_testing->attempts > 0 && $numprevattempts >= $this->examtest_testing->attempts) {
            // No more attempts allowed anyway.
            return false;
        }
        if ($this->examtest_testing->timeclose != 0 && $this->timenow > $this->examtest_testing->timeclose) {
            // No more attempts allowed anyway.
            return false;
        }
        $nextstarttime = $this->compute_next_start_time($numprevattempts, $lastattempt);
        if ($this->timenow < $nextstarttime) {
            if ($this->examtest_testing->timeclose == 0 || $nextstarttime <= $this->examtest_testing->timeclose) {
                return get_string('youmustwait', 'examtest_testingaccess_delaybetweenattempts',
                        userdate($nextstarttime));
            } else {
                return get_string('youcannotwait', 'examtest_testingaccess_delaybetweenattempts');
            }
        }
        return false;
    }

    /**
     * Compute the next time a student would be allowed to start an attempt,
     * according to this rule.
     * @param int $numprevattempts number of previous attempts.
     * @param stdClass $lastattempt information about the previous attempt.
     * @return number the time.
     */
    protected function compute_next_start_time($numprevattempts, $lastattempt) {
        if ($numprevattempts == 0) {
            return 0;
        }

        $lastattemptfinish = $lastattempt->timefinish;
        if ($this->examtest_testing->timelimit > 0) {
            $lastattemptfinish = min($lastattemptfinish,
                    $lastattempt->timestart + $this->examtest_testing->timelimit);
        }

        if ($numprevattempts == 1 && $this->examtest_testing->delay1) {
            return $lastattemptfinish + $this->examtest_testing->delay1;
        } else if ($numprevattempts > 1 && $this->examtest_testing->delay2) {
            return $lastattemptfinish + $this->examtest_testing->delay2;
        }
        return 0;
    }

    public function is_finished($numprevattempts, $lastattempt) {
        $nextstarttime = $this->compute_next_start_time($numprevattempts, $lastattempt);
        return $this->timenow <= $nextstarttime &&
        $this->examtest_testing->timeclose != 0 && $nextstarttime >= $this->examtest_testing->timeclose;
    }
}
