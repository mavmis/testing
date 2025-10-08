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
 * exam external functions and service definitions.
 *
 * @package    exampractic_task
 * @category   external
 * @copyright  2017 Juan Leyva <juan@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @since      Moodle 3.3
 */

defined('MOODLE_INTERNAL') || die;


$functions = [
    'exampractic_task_filter_users' => [
        'classname' => 'exampractic_task\external\filter_users',
        'methodname' => 'filter_users',
        'description' => 'Возвращает список пользователей на основе фильтра.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'exampractic/task:manage',
        'enabled' => 1,
        'services' => array(MOODLE_OFFICIAL_MOBILE_SERVICE)
    ]
];
