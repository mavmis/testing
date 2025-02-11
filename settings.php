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
 * Administration settings definitions for the examtest_testing module.
 *
 * @package   examtest_testing
 * @copyright 2010 Petr Skoda
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use examtest_testing\admin\review_setting;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/exam/test/testing/lib.php');

// First get a list of examtest_testing reports with there own settings pages. If there none,
// we use a simpler overall menu structure.
$reports = core_component::get_plugin_list_with_file('examtest_testing', 'settings.php', false);
$reportsbyname = [];
foreach ($reports as $report => $reportdir) {
    $strreportname = get_string($report . 'report', 'examtest_testing_'.$report);
    $reportsbyname[$strreportname] = $report;
}
core_collator::ksort($reportsbyname);

// First get a list of examtest_testing reports with there own settings pages. If there none,
// we use a simpler overall menu structure.
$rules = core_component::get_plugin_list_with_file('examtest_testingaccess', 'settings.php', false);
$rulesbyname = [];
foreach ($rules as $rule => $ruledir) {
    $strrulename = get_string('pluginname', 'examtest_testingaccess_' . $rule);
    $rulesbyname[$strrulename] = $rule;
}
core_collator::ksort($rulesbyname);

// Create the examtest_testing settings page.
if (empty($reportsbyname) && empty($rulesbyname)) {
    $pagetitle = get_string('modulename', 'examtest_testing');
} else {
    $pagetitle = get_string('generalsettings', 'admin');
}
$examtest_testingsettings = new admin_settingpage('modsettingexamtest_testing', $pagetitle, 'moodle/site:config');

if ($ADMIN->fulltree) {
    // Introductory explanation that all the settings are defaults for the add examtest_testing form.
    $examtest_testingsettings->add(new admin_setting_heading('examtest_testingintro', '', get_string('configintro', 'examtest_testing')));

    // Time limit.
    $setting = new admin_setting_configduration('examtest_testing/timelimit',
            get_string('timelimit', 'examtest_testing'), get_string('configtimelimitsec', 'examtest_testing'),
            '0', 60);
    $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, false);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Delay to notify graded attempts.
    $examtest_testingsettings->add(new admin_setting_configduration('examtest_testing/notifyattemptgradeddelay',
        get_string('attemptgradeddelay', 'examtest_testing'), get_string('attemptgradeddelay_desc', 'examtest_testing'), 5 * HOURSECS, HOURSECS));

    // What to do with overdue attempts.
    $setting = new \examtest_testing\admin\overdue_handling_setting('examtest_testing/overduehandling',
            get_string('overduehandling', 'examtest_testing'), get_string('overduehandling_desc', 'examtest_testing'),
            ['value' => 'autosubmit', 'adv' => false], null);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Grace period time.
    $setting = new admin_setting_configduration('examtest_testing/graceperiod',
            get_string('graceperiod', 'examtest_testing'), get_string('graceperiod_desc', 'examtest_testing'),
            '86400');
    $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, false);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Minimum grace period used behind the scenes.
    $examtest_testingsettings->add(new admin_setting_configduration('examtest_testing/graceperiodmin',
            get_string('graceperiodmin', 'examtest_testing'), get_string('graceperiodmin_desc', 'examtest_testing'),
            60, 1));

    // Number of attempts.
    $options = [get_string('unlimited')];
    for ($i = 1; $i <= EXAMTEST_TESTING_MAX_ATTEMPT_OPTION; $i++) {
        $options[$i] = $i;
    }
    $setting = new admin_setting_configselect('examtest_testing/attempts',
            get_string('attemptsallowed', 'examtest_testing'), get_string('configattemptsallowed', 'examtest_testing'),
            0, $options);
    $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, false);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Grading method.
    $setting = new \examtest_testing\admin\grade_method_setting('examtest_testing/grademethod',
            get_string('grademethod', 'examtest_testing'), get_string('configgrademethod', 'examtest_testing'),
            ['value' => EXAMTEST_TESTING_GRADEHIGHEST, 'adv' => false], null);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Maximum grade.
    $setting = new admin_setting_configtext('examtest_testing/maximumgrade',
            get_string('maximumgrade'), get_string('configmaximumgrade', 'examtest_testing'), 10, PARAM_INT);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Questions per page.
    $perpage = [];
    $perpage[0] = get_string('never');
    $perpage[1] = get_string('aftereachquestion', 'examtest_testing');
    for ($i = 2; $i <= EXAMTEST_TESTING_MAX_QPP_OPTION; ++$i) {
        $perpage[$i] = get_string('afternquestions', 'examtest_testing', $i);
    }
    $setting = new admin_setting_configselect('examtest_testing/questionsperpage',
            get_string('newpageevery', 'examtest_testing'), get_string('confignewpageevery', 'examtest_testing'),
            1, $perpage);
    $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, false);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Navigation method.
    $setting = new admin_setting_configselect('examtest_testing/navmethod',
            get_string('navmethod', 'examtest_testing'), get_string('confignavmethod', 'examtest_testing'),
            EXAMTEST_TESTING_NAVMETHOD_FREE, examtest_testing_get_navigation_options());
    $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, true);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Shuffle within questions.
    $setting = new admin_setting_configcheckbox('examtest_testing/shuffleanswers',
            get_string('shufflewithin', 'examtest_testing'), get_string('configshufflewithin', 'examtest_testing'),
            1);
    $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, false);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Preferred behaviour.
    $setting = new admin_setting_question_behaviour('examtest_testing/preferredbehaviour',
            get_string('howquestionsbehave', 'question'), get_string('howquestionsbehave_desc', 'examtest_testing'),
            'deferredfeedback');
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Can redo completed questions.
    $setting = new admin_setting_configselect('examtest_testing/canredoquestions',
            get_string('canredoquestions', 'examtest_testing'), get_string('canredoquestions_desc', 'examtest_testing'),
            0,
            [0 => get_string('no'), 1 => get_string('canredoquestionsyes', 'examtest_testing')]);
    $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, true);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Each attempt builds on last.
    $setting = new admin_setting_configcheckbox('examtest_testing/attemptonlast',
            get_string('eachattemptbuildsonthelast', 'examtest_testing'),
            get_string('configeachattemptbuildsonthelast', 'examtest_testing'),
            0);
    $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, true);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Review options.
    $examtest_testingsettings->add(new admin_setting_heading('reviewheading',
            get_string('reviewoptionsheading', 'examtest_testing'), ''));
    foreach (review_setting::fields() as $field => $name) {
        $default = review_setting::all_on();
        $forceduring = null;
        if ($field == 'attempt') {
            $forceduring = true;
        } else if ($field == 'overallfeedback') {
            $default = $default ^ review_setting::DURING;
            $forceduring = false;
        }
        $examtest_testingsettings->add(new review_setting('examtest_testing/review' . $field,
                $name, '', $default, $forceduring));
    }

    // Show the user's picture.
    $setting = new \examtest_testing\admin\user_image_setting('examtest_testing/showuserpicture',
            get_string('showuserpicture', 'examtest_testing'), get_string('configshowuserpicture', 'examtest_testing'),
            ['value' => 0, 'adv' => false], null);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Decimal places for overall grades.
    $options = [];
    for ($i = 0; $i <= EXAMTEST_TESTING_MAX_DECIMAL_OPTION; $i++) {
        $options[$i] = $i;
    }
    $setting = new admin_setting_configselect('examtest_testing/decimalpoints',
            get_string('decimalplaces', 'examtest_testing'), get_string('configdecimalplaces', 'examtest_testing'),
            2, $options);
    $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, false);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Decimal places for question grades.
    $options = [-1 => get_string('sameasoverall', 'examtest_testing')];
    for ($i = 0; $i <= EXAMTEST_TESTING_MAX_Q_DECIMAL_OPTION; $i++) {
        $options[$i] = $i;
    }
    $setting = new admin_setting_configselect('examtest_testing/questiondecimalpoints',
            get_string('decimalplacesquestion', 'examtest_testing'),
            get_string('configdecimalplacesquestion', 'examtest_testing'),
            -1, $options);
    $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, false);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Show blocks during examtest_testing attempts.
    $setting = new admin_setting_configcheckbox('examtest_testing/showblocks',
            get_string('showblocks', 'examtest_testing'), get_string('configshowblocks', 'examtest_testing'),
            0);
    $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, true);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Password.
    $setting = new admin_setting_configpasswordunmask('examtest_testing/examtest_testingpassword',
            get_string('requirepassword', 'examtest_testing'), get_string('configrequirepassword', 'examtest_testing'),
            '');
    $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, false);
    $setting->set_required_flag_options(admin_setting_flag::ENABLED, false);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // IP restrictions.
    $setting = new admin_setting_configtext('examtest_testing/subnet',
            get_string('requiresubnet', 'examtest_testing'), get_string('configrequiresubnet', 'examtest_testing'),
            '', PARAM_TEXT);
    $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, true);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Enforced delay between attempts.
    $setting = new admin_setting_configduration('examtest_testing/delay1',
            get_string('delay1st2nd', 'examtest_testing'), get_string('configdelay1st2nd', 'examtest_testing'),
            0, 60);
    $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, true);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);
    $setting = new admin_setting_configduration('examtest_testing/delay2',
            get_string('delaylater', 'examtest_testing'), get_string('configdelaylater', 'examtest_testing'),
            0, 60);
    $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, true);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    // Browser security.
    $setting = new \examtest_testing\admin\browser_security_setting('examtest_testing/browsersecurity',
            get_string('showinsecurepopup', 'examtest_testing'), get_string('configpopup', 'examtest_testing'),
            ['value' => '-', 'adv' => true], null);
    $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
    $examtest_testingsettings->add($setting);

    $examtest_testingsettings->add(new admin_setting_configtext('examtest_testing/initialnumfeedbacks',
            get_string('initialnumfeedbacks', 'examtest_testing'), get_string('initialnumfeedbacks_desc', 'examtest_testing'),
            2, PARAM_INT, 5));

    // Allow user to specify if setting outcomes is an advanced setting.
    if (!empty($CFG->enableoutcomes)) {
        $examtest_testingsettings->add(new admin_setting_configcheckbox('examtest_testing/outcomes_adv',
            get_string('outcomesadvanced', 'examtest_testing'), get_string('configoutcomesadvanced', 'examtest_testing'),
            '0'));
    }

    // Autosave frequency.
    $examtest_testingsettings->add(new admin_setting_configduration('examtest_testing/autosaveperiod',
            get_string('autosaveperiod', 'examtest_testing'), get_string('autosaveperiod_desc', 'examtest_testing'), 60, 1));
}

// Now, depending on whether any reports have their own settings page, add
// the examtest_testing setting page to the appropriate place in the tree.
if (empty($reportsbyname) && empty($rulesbyname)) {
    $ADMIN->add('modsettings', $examtest_testingsettings);
} else {
    $ADMIN->add('modsettings', new admin_category('modsettingsexamtest_testingcat',
            get_string('modulename', 'examtest_testing'), $module->is_enabled() === false));
    $ADMIN->add('modsettingsexamtest_testingcat', $examtest_testingsettings);

    // Add settings pages for the examtest_testing report subplugins.
    foreach ($reportsbyname as $strreportname => $report) {
        $reportname = $report;

        $settings = new admin_settingpage('modsettingsexamtest_testingcat'.$reportname,
                $strreportname, 'moodle/site:config', $module->is_enabled() === false);
        include($CFG->dirroot . "/mod/exam/test/testing/report/$reportname/settings.php");
        if (!empty($settings)) {
            $ADMIN->add('modsettingsexamtest_testingcat', $settings);
        }
    }

    // Add settings pages for the examtest_testing access rule subplugins.
    foreach ($rulesbyname as $strrulename => $rule) {
        $settings = new admin_settingpage('modsettingsexamtest_testingcat' . $rule,
                $strrulename, 'moodle/site:config', $module->is_enabled() === false);
        include($CFG->dirroot . "/mod/exam/test/testing/accessrule/$rule/settings.php");
        if (!empty($settings)) {
            $ADMIN->add('modsettingsexamtest_testingcat', $settings);
        }
    }
}

$settings = null; // We do not want standard settings link.
