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

/**
 * Behat data generator for examtest_testing.
 *
 * @package   examtest_testing
 * @category  test
 * @copyright 2019 The Open University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();


/**
 * Behat data generator for examtest_testing.
 *
 * @copyright 2019 The Open University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_examtest_testing_generator extends behat_generator_base {

    protected function get_creatable_entities(): array {
        return [
            'group overrides' => [
                'singular' => 'group override',
                'datagenerator' => 'override',
                'required' => ['examtest_testing', 'group'],
                'switchids' => ['examtest_testing' => 'examtest_testing', 'group' => 'groupid'],
            ],

            'user overrides' => [
                'singular' => 'user override',
                'datagenerator' => 'override',
                'required' => ['examtest_testing', 'user'],
                'switchids' => ['examtest_testing' => 'examtest_testing', 'user' => 'userid'],
            ],

            'grade items' => [
                'singular' => 'grade item',
                'datagenerator' => 'grade_item',
                'required' => ['examtest_testing', 'name'],
                'switchids' => ['examtest_testing' => 'examtest_testingid'],
            ],
        ];
    }

    /**
     * Look up the id of a examtest_testing from its name.
     *
     * @param string $examtest_testingname the examtest_testing name, for example 'Test examtest_testing'.
     * @return int corresponding id.
     */
    protected function get_examtest_testing_id(string $examtest_testingname): int {
        global $DB;

        if (!$id = $DB->get_field('examtest_testing', 'id', ['name' => $examtest_testingname])) {
            throw new Exception('There is no examtest_testing with name "' . $examtest_testingname . '" does not exist');
        }
        return $id;
    }
}
