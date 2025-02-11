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
 * Global configuration settings for the examaccess_seb plugin.
 *
 * @package    examaccess_seb
 * @author     Andrew Madden <andrewmadden@catalyst-au.net>
 * @author     Dmitrii Metelkin <dmitriim@catalyst-au.net>
 * @copyright  2019 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

global $ADMIN;

if ($hassiteconfig) {

    $settings->add(new admin_setting_heading(
        'examaccess_seb/supportedversions',
        '',
        $OUTPUT->notification(get_string('setting:supportedversions', 'examaccess_seb'), 'warning')));

    $settings->add(new admin_setting_configcheckbox('examaccess_seb/autoreconfigureseb',
        get_string('setting:autoreconfigureseb', 'examaccess_seb'),
        get_string('setting:autoreconfigureseb_desc', 'examaccess_seb'),
        '1'));

    $links = [
        'seb' => get_string('setting:showseblink', 'examaccess_seb'),
        'http' => get_string('setting:showhttplink', 'examaccess_seb')
    ];
    $settings->add(new admin_setting_configmulticheckbox('examaccess_seb/showseblinks',
        get_string('setting:showseblinks', 'examaccess_seb'),
        get_string('setting:showseblinks_desc', 'examaccess_seb'),
        $links, $links));

    $settings->add(new admin_setting_configtext('examaccess_seb/downloadlink',
        get_string('setting:downloadlink', 'examaccess_seb'),
        get_string('setting:downloadlink_desc', 'examaccess_seb'),
        'https://safeexambrowser.org/download_en.html',
        PARAM_URL));

    $settings->add(new admin_setting_configcheckbox('examaccess_seb/examtest_testingpasswordrequired',
        get_string('setting:examtest_testingpasswordrequired', 'examaccess_seb'),
        get_string('setting:examtest_testingpasswordrequired_desc', 'examaccess_seb'),
        '0'));

    $settings->add(new admin_setting_configcheckbox('examaccess_seb/displayblocksbeforestart',
        get_string('setting:displayblocksbeforestart', 'examaccess_seb'),
        get_string('setting:displayblocksbeforestart_desc', 'examaccess_seb'),
        '0'));

    $settings->add(new admin_setting_configcheckbox('examaccess_seb/displayblockswhenfinished',
        get_string('setting:displayblockswhenfinished', 'examaccess_seb'),
        get_string('setting:displayblockswhenfinished_desc', 'examaccess_seb'),
        '1'));
}

if (has_capability('examtest_testingaccess/seb:managetemplates', context_system::instance())) {
    $ADMIN->add('modsettingsexamtest_testingcat',
        new admin_externalpage(
            'examaccess_seb/template',
            get_string('manage_templates', 'examaccess_seb'),
            new moodle_url('/mod/exam/test/testing/accessrule/seb/template.php'),
            'examtest_testingaccess/seb:managetemplates'
        )
    );
}
