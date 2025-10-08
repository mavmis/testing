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
 * exampractic module upgrade
 *
 * @package    exampractic_task
 * @copyright  2006 onwards Eloy Lafuente (stronk7) {@link http://stronk7.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// This file keeps track of upgrades to
// the exampractic module
//
// Sometimes, changes between versions involve
// alterations to database structures and other
// major things that may break installations.
//
// The upgrade function in this file will attempt
// to perform all the necessary actions to upgrade
// your older installation to the current version.
//
// If there's something it cannot do itself, it
// will tell you what you need to do.
//
// The commands in here will all be database-neutral,
// using the methods of database_manager class
//
// Please do not forget to use upgrade_set_timeout()
// before any action that may take longer time to finish.

function xmldb_exampractic_task_upgrade($oldversion)
{
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2024112846) {
        $table = new xmldb_table('exampractic_tickets');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('exampracticid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('content', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null, 'Content of the discipline ticket json');
        $table->add_field('important', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null, 'Important for ticket');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null, 'Timestamp of creation');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('exampractic_fk_id', XMLDB_KEY_FOREIGN, ['exampracticid'], 'exampractic', ['id']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
//        $table = new xmldb_table('disciplines');
//
//        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
//        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
//        $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
//        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
//
//        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
//        $table->add_key('courseid_fk', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']); // Внешний ключ создаст индекс автоматически
//        $table->add_key('cmid_fk', XMLDB_KEY_FOREIGN, ['cmid'], 'course_modules', ['id']); // Внешний ключ создаст индекс автоматически
//
//// Проверка существования таблицы и создание.
//        if (!$dbman->table_exists($table)) {
//            $dbman->create_table($table);
//        }
//        $table = new xmldb_table('disciplines_tickets');
//
//        // Add fields to table.
//        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null, 'Primary key');
//        $table->add_field('disciplinesid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null, 'ID of the linked discipline');
//        $table->add_field('content', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null, 'Content of the discipline ticket');
//        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null, 'Timestamp of creation');
//
//        // Add keys to table.
//        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
//
//        // Add indexes to table.
//        $table->add_index('disciplinesid', XMLDB_INDEX_NOTUNIQUE, ['disciplinesid']);
//
//        // Conditionally create the table if it does not exist.
//        if (!$DB->get_manager()->table_exists($table)) {
//            $DB->get_manager()->create_table($table);
//        }
//
//        // Update the version to reflect the change.
//// Установка точки сохранения обновления.
//        upgrade_mod_savepoint(true, 2024112039, 'exam');
//        // Define table exam_answers to be created
//        $table = new xmldb_table('exam_answers');
//
//        // Define fields for the table
//        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
//        $table->add_field('examid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
//        $table->add_field('ticketid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
//        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
//        $table->add_field('answer', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
//        $table->add_field('answerformat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
//        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
//
//        // Define primary key
//        $table->add_key('primary', XMLDB_KEY_PRIMARY, array('id'));
//
//        // Define foreign keys using add_key with XMLDB_KEY_FOREIGN
//        // Foreign key for 'examid' field
//        $table->add_key('exam_fk_id', XMLDB_KEY_FOREIGN, array('examid'), 'exam', array('id'));
//
//        // Foreign key for 'ticketid' field
//        $table->add_key('ticket_fk_id', XMLDB_KEY_FOREIGN, array('ticketid'), 'exam_tickets', array('id'));
//
//        // Foreign key for 'userid' field
//        $table->add_key('user_fk_id', XMLDB_KEY_FOREIGN, array('userid'), 'users', array('id'));
//
//        // Remove index definition for exam_fk_id (since it's already created by foreign key)
//        // Remove this line:
//        // $table->add_index('exam_fk_id', XMLDB_INDEX_NOTUNIQUE, array('examid'));
//
//        // Check if the table already exists
//        if (!$DB->get_manager()->table_exists($table)) {
//            // If the table doesn't exist, create it
//            $DB->get_manager()->create_table($table);
//        }
//
//        // Return true if upgrade was successful
//        return true;
//        $table = new xmldb_table('exam_question');
//
//        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
//
//        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'Short name of the question');
//
//        $table->add_field('questiontext', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null, 'Full text of the question');
//
//        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null, 'Timestamp of question creation');
//
//        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'Timestamp of question modification');
//
//        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
//
//        if (!$dbman->table_exists($table)) {
//            $dbman->create_table($table);
//        }
//
//
//
//        $table = new xmldb_table('disciplines_tickets');
//        $table = new xmldb_table('exam_answers');
//
//        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
//        $table->add_field('examid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
//        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
//        $table->add_field('answer', XMLDB_TYPE_TEXT, null, null, null, null, null);
//        $table->add_field('answerformat', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
//        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
//
//        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
//
//        $table->add_index('examid', XMLDB_INDEX_NOTUNIQUE, ['examid']);
//        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
//
//
//        if (!$dbman->table_exists($table)) {
//            $dbman->create_table($table);
//        }
//
        upgrade_mod_savepoint(true, 2024112899, 'exam');
    }

    return true;
}

