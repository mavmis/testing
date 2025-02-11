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
 * Definition of log events for the examtest_testing module.
 *
 * @package    examtest_testing
 * @category   log
 * @copyright  2010 Petr Skoda (http://skodak.org)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$logs = [
    ['module' => 'examtest_testing', 'action' => 'add', 'mtable' => 'examtest_testing', 'field' => 'name'],
    ['module' => 'examtest_testing', 'action' => 'update', 'mtable' => 'examtest_testing', 'field' => 'name'],
    ['module' => 'examtest_testing', 'action' => 'view', 'mtable' => 'examtest_testing', 'field' => 'name'],
    ['module' => 'examtest_testing', 'action' => 'report', 'mtable' => 'examtest_testing', 'field' => 'name'],
    ['module' => 'examtest_testing', 'action' => 'attempt', 'mtable' => 'examtest_testing', 'field' => 'name'],
    ['module' => 'examtest_testing', 'action' => 'submit', 'mtable' => 'examtest_testing', 'field' => 'name'],
    ['module' => 'examtest_testing', 'action' => 'review', 'mtable' => 'examtest_testing', 'field' => 'name'],
    ['module' => 'examtest_testing', 'action' => 'editquestions', 'mtable' => 'examtest_testing', 'field' => 'name'],
    ['module' => 'examtest_testing', 'action' => 'preview', 'mtable' => 'examtest_testing', 'field' => 'name'],
    ['module' => 'examtest_testing', 'action' => 'start attempt', 'mtable' => 'examtest_testing', 'field' => 'name'],
    ['module' => 'examtest_testing', 'action' => 'close attempt', 'mtable' => 'examtest_testing', 'field' => 'name'],
    ['module' => 'examtest_testing', 'action' => 'continue attempt', 'mtable' => 'examtest_testing', 'field' => 'name'],
    ['module' => 'examtest_testing', 'action' => 'edit override', 'mtable' => 'examtest_testing', 'field' => 'name'],
    ['module' => 'examtest_testing', 'action' => 'delete override', 'mtable' => 'examtest_testing', 'field' => 'name'],
    ['module' => 'examtest_testing', 'action' => 'view summary', 'mtable' => 'examtest_testing', 'field' => 'name'],
];
