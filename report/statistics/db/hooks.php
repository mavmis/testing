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
 * Hook callback definitions for examtest_testing_statistics
 *
 * @package   examtest_testing_statistics
 * @copyright 2023 onwards Catalyst IT EU {@link https://catalyst-eu.net}
 * @author    Mark Johnson <mark.johnson@catalyst-eu.net>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        'hook' => examtest_testing\hook\structure_modified::class,
        'callback' => examtest_testing_statistics\hook_callbacks::class . '::examtest_testing_structure_modified',
        'priority' => 500,
    ],
    [
        'hook' => examtest_testing\hook\attempt_state_changed::class,
        'callback' => examtest_testing_statistics\hook_callbacks::class . '::examtest_testing_attempt_submitted_or_deleted',
        'priority' => 500,
    ],
];
