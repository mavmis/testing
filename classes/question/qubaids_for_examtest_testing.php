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

use examtest_testing\examtest_testing_attempt;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/question/engine/datalib.php');

/**
 * A {@see qubaid_condition} for finding all the question usages belonging to a particular examtest_testing.
 *
 * @package   examtest_testing
 * @category  question
 * @copyright 2010 The Open University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qubaids_for_examtest_testing extends \qubaid_join {

    /**
     * Constructor.
     *
     * @param int $examtest_testingid The examtest_testing to search.
     * @param bool $includepreviews Whether to include preview attempts
     * @param bool $onlyfinished Whether to only include finished attempts or not
     */
    public function __construct(int $examtest_testingid, bool $includepreviews = true, bool $onlyfinished = false) {
        $where = 'examtest_testinga.examtest_testing = :examtest_testingaexamtest_testing';
        $params = ['examtest_testingaexamtest_testing' => $examtest_testingid];

        if (!$includepreviews) {
            $where .= ' AND preview = 0';
        }

        if ($onlyfinished) {
            $where .= ' AND state = :statefinished';
            $params['statefinished'] = examtest_testing_attempt::FINISHED;
        }

        parent::__construct('{examtest_testing_attempts} examtest_testinga', 'examtest_testinga.uniqueid', $where, $params);
    }
}
