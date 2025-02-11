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
 * A rule implementing the password check.
 *
 * @package   examtest_testingaccess_password
 * @copyright 2009 Tim Hunt
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class examtest_testingaccess_password extends access_rule_base {

    public static function make(examtest_testing_settings $examtest_testingobj, $timenow, $canignoretimelimits) {
        if (empty($examtest_testingobj->get_examtest_testing()->password)) {
            return null;
        }

        return new self($examtest_testingobj, $timenow);
    }

    public function description() {
        return get_string('requirepasswordmessage', 'examtest_testingaccess_password');
    }

    public function is_preflight_check_required($attemptid) {
        global $SESSION;
        return empty($SESSION->passwordcheckedexamtest_testingzes[$this->examtest_testing->id]);
    }

    public function add_preflight_check_form_fields(preflight_check_form $examtest_testingform,
            MoodleQuickForm $mform, $attemptid) {

        $mform->addElement('header', 'passwordheader', get_string('password'));
        $mform->addElement('static', 'passwordmessage', '',
                get_string('requirepasswordmessage', 'examtest_testingaccess_password'));

        // Don't use the 'proper' field name of 'password' since that get's
        // Firefox's password auto-complete over-excited.
        $mform->addElement('passwordunmask', 'examtest_testingpassword',
                get_string('examtest_testingpassword', 'examtest_testingaccess_password'), ['autofocus' => 'true']);
    }

    public function validate_preflight_check($data, $files, $errors, $attemptid) {

        $enteredpassword = $data['examtest_testingpassword'];
        if (strcmp($this->examtest_testing->password, $enteredpassword) === 0) {
            return $errors; // Password is OK.

        } else if (isset($this->examtest_testing->extrapasswords)) {
            // Group overrides may have additional passwords.
            foreach ($this->examtest_testing->extrapasswords as $password) {
                if (strcmp($password, $enteredpassword) === 0) {
                    return $errors; // Password is OK.
                }
            }
        }

        $errors['examtest_testingpassword'] = get_string('passworderror', 'examtest_testingaccess_password');
        return $errors;
    }

    public function notify_preflight_check_passed($attemptid) {
        global $SESSION;
        $SESSION->passwordcheckedexamtest_testingzes[$this->examtest_testing->id] = true;
    }

    public function current_attempt_finished() {
        global $SESSION;
        // Clear the flag in the session that says that the user has already
        // entered the password for this examtest_testing.
        if (!empty($SESSION->passwordcheckedexamtest_testingzes[$this->examtest_testing->id])) {
            unset($SESSION->passwordcheckedexamtest_testingzes[$this->examtest_testing->id]);
        }
    }
}
