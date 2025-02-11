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
 * Restore instructions for the seb (Safe Exam Browser) examtest_testing access subplugin.
 *
 * @package    examaccess_seb
 * @category   backup
 * @author     Andrew Madden <andrewmadden@catalyst-au.net>
 * @copyright  2020 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use examaccess_seb\seb_examtest_testing_settings;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/exam/test/testing/backup/moodle2/restore_examtest_testing_access_subplugin.class.php');

/**
 * Restore instructions for the seb (Safe Exam Browser) examtest_testing access subplugin.
 *
 * @copyright  2020 Catalyst IT
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_examaccess_seb_subplugin extends restore_examtest_testing_access_subplugin {

    /**
     * Provides path structure required to restore data for seb examtest_testing access plugin.
     *
     * @return array
     */
    protected function define_examtest_testing_subplugin_structure() {
        $paths = [];

        // examtest_testing settings.
        $path = $this->get_pathfor('/examaccess_seb_examtest_testingsettings'); // Subplugin root path.
        $paths[] = new restore_path_element('examaccess_seb_examtest_testingsettings', $path);

        // Template settings.
        $path = $this->get_pathfor('/examaccess_seb_examtest_testingsettings/examaccess_seb_template');
        $paths[] = new restore_path_element('examaccess_seb_template', $path);

        return $paths;
    }

    /**
     * Process the restored data for the examaccess_seb_examtest_testingsettings table.
     *
     * @param stdClass $data Data for examaccess_seb_examtest_testingsettings retrieved from backup xml.
     */
    public function process_examaccess_seb_examtest_testingsettings($data) {
        global $DB, $USER;

        // Process examtest_testingsettings.
        $data = (object) $data;
        $data->examtest_testingid = $this->get_new_parentid('examtest_testing'); // Update examtest_testingid with new reference.
        $data->cmid = $this->task->get_moduleid();

        unset($data->id);
        $data->timecreated = $data->timemodified = time();
        $data->usermodified = $USER->id;
        $DB->insert_record(examaccess_seb\seb_examtest_testing_settings::TABLE, $data);

        // Process attached files.
        $this->add_related_files('examaccess_seb', 'filemanager_sebconfigfile', null);
    }

    /**
     * Process the restored data for the examaccess_seb_template table.
     *
     * @param stdClass $data Data for examaccess_seb_template retrieved from backup xml.
     */
    public function process_examaccess_seb_template($data) {
        global $DB;

        $data = (object) $data;

        $examtest_testingid = $this->get_new_parentid('examtest_testing');

        $template = null;
        if ($this->task->is_samesite()) {
            $template = \examaccess_seb\template::get_record(['id' => $data->id]);
        } else {
            // In a different site, try to find existing template with the same name and content.
            $candidates = \examaccess_seb\template::get_records(['name' => $data->name]);
            foreach ($candidates as $candidate) {
                if ($candidate->get('content') == $data->content) {
                    $template = $candidate;
                    break;
                }
            }
        }

        if (empty($template)) {
            unset($data->id);
            $template = new \examaccess_seb\template(0, $data);
            $template->save();
        }

        // Update the restored examtest_testing settings to use restored template.
        $DB->set_field(\examaccess_seb\seb_examtest_testing_settings::TABLE, 'templateid', $template->get('id'), ['examtest_testingid' => $examtest_testingid]);
    }

}

