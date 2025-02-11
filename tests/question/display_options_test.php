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

namespace examtest_testing\question;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

/**
 * Unit tests for {@see display_options}.
 *
 * @package    examtest_testing
 * @category   test
 * @copyright  2010 The Open University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \examtest_testing\question\display_options
 */
class display_options_test extends \basic_testcase {
    public function test_num_attempts_access_rule(): void {
        $examtest_testing = new \stdClass();
        $examtest_testing->decimalpoints = 2;
        $examtest_testing->questiondecimalpoints = -1;
        $examtest_testing->reviewattempt          = 0x11110;
        $examtest_testing->reviewcorrectness      = 0x10000;
        $examtest_testing->reviewmaxmarks         = 0x10000; // Max marks is set.
        $examtest_testing->reviewmarks            = 0x00000; // Marks is not set.
        $examtest_testing->reviewspecificfeedback = 0x10000;
        $examtest_testing->reviewgeneralfeedback  = 0x01000;
        $examtest_testing->reviewrightanswer      = 0x00100;
        $examtest_testing->reviewoverallfeedback  = 0x00010;

        $options = display_options::make_from_examtest_testing($examtest_testing,
            display_options::DURING);

        $this->assertEquals(true, $options->attempt);
        $this->assertEquals(display_options::VISIBLE, $options->correctness);
        $this->assertEquals(display_options::MAX_ONLY, $options->marks);
        $this->assertEquals(display_options::VISIBLE, $options->feedback);
        // The next two should be controlled by the same settings as ->feedback.
        $this->assertEquals(display_options::VISIBLE, $options->numpartscorrect);
        $this->assertEquals(display_options::VISIBLE, $options->manualcomment);
        $this->assertEquals(2, $options->markdp);

        $examtest_testing->questiondecimalpoints = 5;
        $examtest_testing->reviewmaxmarks         = 0x11000; // Max marks is set.
        $examtest_testing->reviewmarks            = 0x11000; // Marks is also set.
        $options = display_options::make_from_examtest_testing($examtest_testing,
            display_options::IMMEDIATELY_AFTER);

        $this->assertEquals(display_options::MARK_AND_MAX, $options->marks);
        $this->assertEquals(display_options::VISIBLE, $options->generalfeedback);
        $this->assertEquals(display_options::HIDDEN, $options->feedback);
        // The next two should be controlled by the same settings as ->feedback.
        $this->assertEquals(display_options::HIDDEN, $options->numpartscorrect);
        $this->assertEquals(display_options::HIDDEN, $options->manualcomment);
        $this->assertEquals(5, $options->markdp);

        $examtest_testing->reviewmaxmarks         = 0x00000; // Max marks is NOT set.
        $examtest_testing->reviewmarks            = 0x00000; // Marks is also NOT set.
        $options = display_options::make_from_examtest_testing($examtest_testing,
            display_options::LATER_WHILE_OPEN);

        $this->assertEquals(display_options::HIDDEN, $options->marks);
        $this->assertEquals(display_options::VISIBLE, $options->rightanswer);
        $this->assertEquals(display_options::HIDDEN, $options->generalfeedback);

        $options = display_options::make_from_examtest_testing($examtest_testing,
            display_options::AFTER_CLOSE);

        $this->assertEquals(display_options::VISIBLE, $options->overallfeedback);
        $this->assertEquals(display_options::HIDDEN, $options->rightanswer);
    }
}
