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

namespace examtest_testing;

use basic_testcase;
use examtest_testing\question\display_options;
use examtest_testing\examtest_testing_settings;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

/**
 * Unit tests for the examtest_testing class
 *
 * @package    examtest_testing
 * @copyright  2008 The Open University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \examtest_testing\examtest_testing_settings
 */
class examtest_testingobj_test extends basic_testcase {
    /**
     * Test cases for {@see test_cannot_review_message()}.
     *
     * @return array[]
     */
    public static function cannot_review_message_testcases(): array {
        return [
            // Review       Time close
            // Later close  examtest_testing attempt    When                Expected
            // examtest_testing with no close date.
            [false, false, null, null, display_options::DURING, ''],
            [false, false, null, -60, display_options::IMMEDIATELY_AFTER, 'noreview'],
            [false, false, null, -180, display_options::LATER_WHILE_OPEN, 'noreview'],
            [false, false, null, -180, display_options::AFTER_CLOSE, 'noreview'],
            [false, true, null, null, display_options::DURING, ''],
            [false, true, null, -60, display_options::IMMEDIATELY_AFTER, 'noreview'],
            [false, true, null, -180, display_options::LATER_WHILE_OPEN, 'noreview'],
            [false, true, null, -180, display_options::AFTER_CLOSE, 'noreview'],
            // examtest_testing with a close in the future date, review only after close.
            [false, true, 300, null, display_options::DURING, ''],
            [false, true, 300, -60, display_options::IMMEDIATELY_AFTER, 300],
            [false, true, 300, -180, display_options::LATER_WHILE_OPEN, 300],
            // examtest_testing with a close in the future date, review later while open, or after close.
            [true, true, 300, null, display_options::DURING, ''],
            [true, true, 300, -60, display_options::IMMEDIATELY_AFTER, 60],
            [true, false, 300, -60, display_options::IMMEDIATELY_AFTER, 60],
            // examtest_testing with no closer date, review later while open.
            [true, false, 300, null, display_options::DURING, ''],
            [true, false, 300, -60, display_options::IMMEDIATELY_AFTER, 60],
        ];
    }

    /**
     * Unit test for {@see examtest_testing_settings::cannot_review_message()}.
     *
     * @dataProvider cannot_review_message_testcases
     * @param bool $reviewlater whether the examtest_testing allows reivew 'later while the examtest_testing is still open'.
     * @param bool $reviewafterclose whether the examtest_testing allows rievew 'after the examtest_testing is closed'.
     * @param int|null $examtest_testingcloseoffset examtest_testing close date, relative to now. Null means not set.
     * @param int|null $attemptsubmitoffset examtest_testing attempt sumbite time relative to now. Null means not submitted yet.
     * @param int $attemptstate current state of the attempt, one of the display_options constants.
     * @param string|int $expectation expected result: '' means '', 'noreview' means noreview lang string,
     *      int means noreviewuntil with that time relative to now.
     */
    public function test_cannot_review_message(
        bool $reviewlater,
        bool $reviewafterclose,
        ?int $examtest_testingcloseoffset,
        ?int $attemptsubmitoffset,
        int $attemptstate,
        string|int $expectation
    ): void {
        $examtest_testing = new stdClass();
        $now = time();

        $cm = new stdClass();
        $cm->id = 123;

        // Prepare examtest_testing settings.
        $examtest_testing->reviewattempt = display_options::DURING;
        if ($reviewlater) {
            $examtest_testing->reviewattempt |= display_options::LATER_WHILE_OPEN;
        }
        if ($reviewafterclose) {
            $examtest_testing->reviewattempt |= display_options::AFTER_CLOSE;
        }
        $examtest_testing->attempts = 0;

        if ($examtest_testingcloseoffset === null) {
            $examtest_testing->timeclose = 0;
        } else {
            $examtest_testing->timeclose = $now + $examtest_testingcloseoffset;
        }
        if ($attemptsubmitoffset === null) {
            $submittime = 0;
        } else {
            $submittime = $now + $attemptsubmitoffset;
        }

        $examtest_testingobj = new examtest_testing_settings($examtest_testing, $cm, new stdClass(), false);

        // Prepare expected message.
        if ($expectation === 'noreview') {
            $expectation = get_string('noreview', 'examtest_testing');
        } else if (is_int($expectation)) {
            $expectation = get_string('noreviewuntil', 'examtest_testing', userdate($now + $expectation));
        }

        // Test.
        $this->assertEquals($expectation,
            $examtest_testingobj->cannot_review_message($attemptstate, false, $submittime));
    }
}
