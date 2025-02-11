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

namespace examaccess_seb;

use context_module;
use moodle_url;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/test_helper_trait.php');

/**
 * PHPUnit tests for seb_examtest_testing_settings class.
 *
 * @package   examaccess_seb
 * @author    Andrew Madden <andrewmadden@catalyst-au.net>
 * @copyright 2020 Catalyst IT
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class examtest_testing_settings_test extends \advanced_testcase {
    use \examaccess_seb_test_helper_trait;

    /** @var context_module $context Test context. */
    protected $context;

    /** @var moodle_url $url Test examtest_testing URL. */
    protected $url;

    /**
     * Called before every test.
     */
    public function setUp(): void {
        parent::setUp();

        $this->resetAfterTest();

        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', [
            'course' => $this->course->id,
            'seb_requiresafeexambrowser' => settings_provider::USE_SEB_CONFIG_MANUALLY,
        ]);
        $this->context = \context_module::instance($this->examtest_testing->cmid);
        $this->url = new \moodle_url("/mod/exam/test/testing/view.php", ['id' => $this->examtest_testing->cmid]);
    }

    /**
     * Test that config is generated immediately prior to saving examtest_testing settings.
     */
    public function test_config_is_created_from_examtest_testing_settings(): void {
        // Test settings to populate the in the object.
        $settings = $this->get_test_settings([
            'examtest_testingid' => $this->examtest_testing->id,
            'cmid' => $this->examtest_testing->cmid,
        ]);

        // Obtain the existing record that is created when using a generator.
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);

        // Update the settings with values from the test function.
        $examtest_testingsettings->from_record($settings);
        $examtest_testingsettings->save();

        $config = $examtest_testingsettings->get_config();
        $this->assertEquals(
            "<?xml version=\"1.0\" encoding=\"UTF-8\"?>
<!DOCTYPE plist PUBLIC \"-//Apple//DTD PLIST 1.0//EN\" \"http://www.apple.com/DTDs/PropertyList-1.0.dtd\">
<plist version=\"1.0\"><dict><key>showTaskBar</key><true/><key>allowWlan</key><false/><key>showReloadButton</key><true/>"
                . "<key>showTime</key><false/><key>showInputLanguage</key><true/><key>allowQuit</key><true/>"
                . "<key>quitURLConfirm</key><true/><key>audioControlEnabled</key><true/><key>audioMute</key><false/>"
                . "<key>allowSpellCheck</key><false/><key>browserWindowAllowReload</key><true/><key>URLFilterEnable</key><true/>"
                . "<key>URLFilterEnableContentFilter</key><false/><key>hashedQuitPassword</key>"
                . "<string>9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08</string><key>URLFilterRules</key>"
                . "<array><dict><key>action</key><integer>1</integer><key>active</key><true/><key>expression</key>"
                . "<string>test.com</string><key>regex</key><false/></dict></array><key>startURL</key><string>$this->url</string>"
                . "<key>sendBrowserExamKey</key><true/><key>browserWindowWebView</key><integer>3</integer>"
                . "<key>examSessionClearCookiesOnStart</key><false/><key>allowPreferencesWindow</key><false/></dict></plist>\n",
            $config);
    }

    /**
     * Test that config string gets updated from examtest_testing settings.
     */
    public function test_config_is_updated_from_examtest_testing_settings(): void {
        // Test settings to populate the in the object.
        $settings = $this->get_test_settings([
            'examtest_testingid' => $this->examtest_testing->id,
            'cmid' => $this->examtest_testing->cmid,
        ]);

        // Obtain the existing record that is created when using a generator.
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);

        // Update the settings with values from the test function.
        $examtest_testingsettings->from_record($settings);
        $examtest_testingsettings->save();

        $config = $examtest_testingsettings->get_config();
        $this->assertEquals("<?xml version=\"1.0\" encoding=\"UTF-8\"?>
<!DOCTYPE plist PUBLIC \"-//Apple//DTD PLIST 1.0//EN\" \"http://www.apple.com/DTDs/PropertyList-1.0.dtd\">
<plist version=\"1.0\"><dict><key>showTaskBar</key><true/><key>allowWlan</key><false/><key>showReloadButton</key><true/>"
            . "<key>showTime</key><false/><key>showInputLanguage</key><true/><key>allowQuit</key><true/>"
            . "<key>quitURLConfirm</key><true/><key>audioControlEnabled</key><true/><key>audioMute</key><false/>"
            . "<key>allowSpellCheck</key><false/><key>browserWindowAllowReload</key><true/><key>URLFilterEnable</key><true/>"
            . "<key>URLFilterEnableContentFilter</key><false/><key>hashedQuitPassword</key>"
            . "<string>9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08</string><key>URLFilterRules</key>"
            . "<array><dict><key>action</key><integer>1</integer><key>active</key><true/><key>expression</key>"
            . "<string>test.com</string><key>regex</key><false/></dict></array><key>startURL</key><string>$this->url</string>"
            . "<key>sendBrowserExamKey</key><true/><key>browserWindowWebView</key><integer>3</integer>"
            . "<key>examSessionClearCookiesOnStart</key><false/>"
            . "<key>allowPreferencesWindow</key><false/></dict></plist>\n", $config);

        $examtest_testingsettings->set('filterembeddedcontent', 1); // Alter the settings.
        $examtest_testingsettings->save();
        $config = $examtest_testingsettings->get_config();
        $this->assertEquals("<?xml version=\"1.0\" encoding=\"UTF-8\"?>
<!DOCTYPE plist PUBLIC \"-//Apple//DTD PLIST 1.0//EN\" \"http://www.apple.com/DTDs/PropertyList-1.0.dtd\">
<plist version=\"1.0\"><dict><key>showTaskBar</key><true/><key>allowWlan</key><false/><key>showReloadButton</key><true/>"
            . "<key>showTime</key><false/><key>showInputLanguage</key><true/><key>allowQuit</key><true/>"
            . "<key>quitURLConfirm</key><true/><key>audioControlEnabled</key><true/><key>audioMute</key><false/>"
            . "<key>allowSpellCheck</key><false/><key>browserWindowAllowReload</key><true/><key>URLFilterEnable</key><true/>"
            . "<key>URLFilterEnableContentFilter</key><true/><key>hashedQuitPassword</key>"
            . "<string>9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08</string><key>URLFilterRules</key>"
            . "<array><dict><key>action</key><integer>1</integer><key>active</key><true/><key>expression</key>"
            . "<string>test.com</string><key>regex</key><false/></dict></array><key>startURL</key><string>$this->url</string>"
            . "<key>sendBrowserExamKey</key><true/><key>browserWindowWebView</key><integer>3</integer>"
            . "<key>examSessionClearCookiesOnStart</key><false/>"
            . "<key>allowPreferencesWindow</key><false/></dict></plist>\n", $config);
    }

    /**
     * Test that config key is generated immediately prior to saving examtest_testing settings.
     */
    public function test_config_key_is_created_from_examtest_testing_settings(): void {
        $settings = $this->get_test_settings();

        $examtest_testingsettings = new seb_examtest_testing_settings(0, $settings);
        $configkey = $examtest_testingsettings->get_config_key();
        $this->assertEquals("65ff7a3b8aec80e58fbe2e7968826c33cbf0ac444a748055ebe665829cbf4201",
            $configkey
        );
    }

    /**
     * Test that config key is generated immediately prior to saving examtest_testing settings.
     */
    public function test_config_key_is_updated_from_examtest_testing_settings(): void {
        $settings = $this->get_test_settings();

        $examtest_testingsettings = new seb_examtest_testing_settings(0, $settings);
        $configkey = $examtest_testingsettings->get_config_key();
        $this->assertEquals("65ff7a3b8aec80e58fbe2e7968826c33cbf0ac444a748055ebe665829cbf4201",
                $configkey);

        $examtest_testingsettings->set('filterembeddedcontent', 1); // Alter the settings.
        $configkey = $examtest_testingsettings->get_config_key();
        $this->assertEquals("d975b8a2ec4472495a8be7c64d7c8cc960dbb62472d5e88a8847ac0e5d77e533",
            $configkey);
    }

    /**
     * Test that different URL filter expressions are turned into config XML.
     *
     * @param \stdClass $settings examtest_testing settings
     * @param string $expectedxml SEB Config XML.
     *
     * @dataProvider filter_rules_provider
     */
    public function test_filter_rules_added_to_config(\stdClass $settings, string $expectedxml): void {
        $examtest_testingsettings = new seb_examtest_testing_settings(0, $settings);
        $config = $examtest_testingsettings->get_config();
        $this->assertEquals($expectedxml, $config);
    }

    /**
     * Test that browser keys are validated and retrieved as an array instead of string.
     */
    public function test_browser_exam_keys_are_retrieved_as_array(): void {
        $examtest_testingsettings = new seb_examtest_testing_settings();
        $examtest_testingsettings->set('allowedbrowserexamkeys', "one two,three\nfour");
        $retrievedkeys = $examtest_testingsettings->get('allowedbrowserexamkeys');
        $this->assertEquals(['one', 'two', 'three', 'four'], $retrievedkeys);
    }

    /**
     * Test validation of Browser Exam Keys.
     *
     * @param string $bek Browser Exam Key.
     * @param string $expectederrorstring Expected error.
     *
     * @dataProvider bad_browser_exam_key_provider
     */
    public function test_browser_exam_keys_validation_errors($bek, $expectederrorstring): void {
        $examtest_testingsettings = new seb_examtest_testing_settings();
        $examtest_testingsettings->set('allowedbrowserexamkeys', $bek);
        $examtest_testingsettings->validate();
        $errors = $examtest_testingsettings->get_errors();
        $this->assertContainsEquals($expectederrorstring, $errors);
    }

    /**
     * Test that uploaded seb file gets converted to config string.
     */
    public function test_config_file_uploaded_converted_to_config(): void {
        $url = new \moodle_url("/mod/exam/test/testing/view.php", ['id' => $this->examtest_testing->cmid]);
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
                . "<!DOCTYPE plist PUBLIC \"-//Apple//DTD PLIST 1.0//EN\" \"http://www.apple.com/DTDs/PropertyList-1.0.dtd\">\n"
                . "<plist version=\"1.0\"><dict><key>hashedQuitPassword</key><string>hashedpassword</string>"
                . "<key>allowWlan</key><false/><key>startURL</key><string>$url</string>"
                . "<key>sendBrowserExamKey</key><true/><key>browserWindowWebView</key><integer>3</integer></dict></plist>\n";
        $itemid = $this->create_module_test_file($xml, $this->examtest_testing->cmid);
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $examtest_testingsettings->set('requiresafeexambrowser', settings_provider::USE_SEB_UPLOAD_CONFIG);
        $examtest_testingsettings->save();
        $config = $examtest_testingsettings->get_config();
        $this->assertEquals($xml, $config);
    }

    /**
     * Test test_no_config_file_uploaded
     */
    public function test_no_config_file_uploaded(): void {
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $examtest_testingsettings->set('requiresafeexambrowser', settings_provider::USE_SEB_UPLOAD_CONFIG);
        $cmid = $examtest_testingsettings->get('cmid');
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage("No uploaded SEB config file could be found for examtest_testing with cmid: {$cmid}");
        $examtest_testingsettings->get_config();
    }

    /**
     * A helper function to build a config file.
     *
     * @param mixed $allowuserquitseb Required allowQuit setting.
     * @param mixed $quitpassword Required hashedQuitPassword setting.
     *
     * @return string
     */
    protected function get_config_xml($allowuserquitseb = null, $quitpassword = null) {
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<!DOCTYPE plist PUBLIC \"-//Apple//DTD PLIST 1.0//EN\" \"http://www.apple.com/DTDs/PropertyList-1.0.dtd\">\n"
            . "<plist version=\"1.0\"><dict><key>allowWlan</key><false/><key>startURL</key>"
            . "<string>https://safeexambrowser.org/start</string>"
            . "<key>sendBrowserExamKey</key><true/>";

        if (!is_null($allowuserquitseb)) {
            $allowuserquitseb = empty($allowuserquitseb) ? 'false' : 'true';
            $xml .= "<key>allowQuit</key><{$allowuserquitseb}/>";
        }

        if (!is_null($quitpassword)) {
            $xml .= "<key>hashedQuitPassword</key><string>{$quitpassword}</string>";
        }

        $xml .= "</dict></plist>\n";

        return $xml;
    }

    /**
     * Test using USE_SEB_TEMPLATE and have it override settings from the template when they are set.
     */
    public function test_using_seb_template_override_settings_when_they_set_in_template(): void {
        $xml = $this->get_config_xml(true, 'password');
        $template = $this->create_template($xml);

        $this->assertStringContainsString("<key>startURL</key><string>https://safeexambrowser.org/start</string>", $template->get('content'));
        $this->assertStringContainsString("<key>allowQuit</key><true/>", $template->get('content'));
        $this->assertStringContainsString("<key>hashedQuitPassword</key><string>password</string>", $template->get('content'));

        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $examtest_testingsettings->set('requiresafeexambrowser', settings_provider::USE_SEB_TEMPLATE);
        $examtest_testingsettings->set('templateid', $template->get('id'));
        $examtest_testingsettings->set('allowuserquitseb', 1);
        $examtest_testingsettings->save();

        $this->assertStringContainsString(
            "<key>startURL</key><string>https://www.example.com/moodle/mod/exam/test/testing/view.php?id={$this->examtest_testing->cmid}</string>",
            $examtest_testingsettings->get_config()
        );

        $this->assertStringContainsString("<key>allowQuit</key><true/>", $examtest_testingsettings->get_config());
        $this->assertStringNotContainsString("hashedQuitPassword", $examtest_testingsettings->get_config());

        $examtest_testingsettings->set('quitpassword', 'new password');
        $examtest_testingsettings->save();
        $hashedpassword = hash('SHA256', 'new password');
        $this->assertStringContainsString("<key>allowQuit</key><true/>", $examtest_testingsettings->get_config());
        $this->assertStringNotContainsString("<key>hashedQuitPassword</key><string>password</string>", $examtest_testingsettings->get_config());
        $this->assertStringContainsString("<key>hashedQuitPassword</key><string>{$hashedpassword}</string>", $examtest_testingsettings->get_config());

        $examtest_testingsettings->set('allowuserquitseb', 0);
        $examtest_testingsettings->set('quitpassword', '');
        $examtest_testingsettings->save();
        $this->assertStringContainsString("<key>allowQuit</key><false/>", $examtest_testingsettings->get_config());
        $this->assertStringNotContainsString("hashedQuitPassword", $examtest_testingsettings->get_config());
    }

    /**
     * Test using USE_SEB_TEMPLATE and have it override settings from the template when they are not set.
     */
    public function test_using_seb_template_override_settings_when_not_set_in_template(): void {
        $xml = $this->get_config_xml();
        $template = $this->create_template($xml);

        $this->assertStringContainsString("<key>startURL</key><string>https://safeexambrowser.org/start</string>", $template->get('content'));
        $this->assertStringNotContainsString("<key>allowQuit</key><true/>", $template->get('content'));
        $this->assertStringNotContainsString("<key>hashedQuitPassword</key><string>password</string>", $template->get('content'));

        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $examtest_testingsettings->set('requiresafeexambrowser', settings_provider::USE_SEB_TEMPLATE);
        $examtest_testingsettings->set('templateid', $template->get('id'));
        $examtest_testingsettings->set('allowuserquitseb', 1);
        $examtest_testingsettings->save();

        $this->assertStringContainsString("<key>allowQuit</key><true/>", $examtest_testingsettings->get_config());
        $this->assertStringNotContainsString("hashedQuitPassword", $examtest_testingsettings->get_config());

        $examtest_testingsettings->set('quitpassword', 'new password');
        $examtest_testingsettings->save();
        $hashedpassword = hash('SHA256', 'new password');
        $this->assertStringContainsString("<key>allowQuit</key><true/>", $examtest_testingsettings->get_config());
        $this->assertStringContainsString("<key>hashedQuitPassword</key><string>{$hashedpassword}</string>", $examtest_testingsettings->get_config());

        $examtest_testingsettings->set('allowuserquitseb', 0);
        $examtest_testingsettings->set('quitpassword', '');
        $examtest_testingsettings->save();
        $this->assertStringContainsString("<key>allowQuit</key><false/>", $examtest_testingsettings->get_config());
        $this->assertStringNotContainsString("hashedQuitPassword", $examtest_testingsettings->get_config());
    }

    /**
     * Test using USE_SEB_UPLOAD_CONFIG and use settings from the file if they are set.
     */
    public function test_using_own_config_settings_are_not_overridden_if_set(): void {
        $xml = $this->get_config_xml(true, 'password');
        $this->create_module_test_file($xml, $this->examtest_testing->cmid);

        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $examtest_testingsettings->set('requiresafeexambrowser', settings_provider::USE_SEB_UPLOAD_CONFIG);
        $examtest_testingsettings->set('allowuserquitseb', 0);
        $examtest_testingsettings->set('quitpassword', '');
        $examtest_testingsettings->save();

        $this->assertStringContainsString(
            "<key>startURL</key><string>https://www.example.com/moodle/mod/exam/test/testing/view.php?id={$this->examtest_testing->cmid}</string>",
            $examtest_testingsettings->get_config()
        );

        $this->assertStringContainsString("<key>allowQuit</key><true/>", $examtest_testingsettings->get_config());
        $this->assertStringContainsString("<key>hashedQuitPassword</key><string>password</string>", $examtest_testingsettings->get_config());

        $examtest_testingsettings->set('quitpassword', 'new password');
        $examtest_testingsettings->save();
        $hashedpassword = hash('SHA256', 'new password');

        $this->assertStringNotContainsString("<key>hashedQuitPassword</key><string>{$hashedpassword}</string>", $examtest_testingsettings->get_config());
        $this->assertStringContainsString("<key>allowQuit</key><true/>", $examtest_testingsettings->get_config());
        $this->assertStringContainsString("<key>hashedQuitPassword</key><string>password</string>", $examtest_testingsettings->get_config());

        $examtest_testingsettings->set('allowuserquitseb', 0);
        $examtest_testingsettings->set('quitpassword', '');
        $examtest_testingsettings->save();

        $this->assertStringContainsString("<key>allowQuit</key><true/>", $examtest_testingsettings->get_config());
        $this->assertStringContainsString("<key>hashedQuitPassword</key><string>password</string>", $examtest_testingsettings->get_config());
    }

    /**
     * Test using USE_SEB_UPLOAD_CONFIG and use settings from the file if they are not set.
     */
    public function test_using_own_config_settings_are_not_overridden_if_not_set(): void {
        $xml = $this->get_config_xml();
        $this->create_module_test_file($xml, $this->examtest_testing->cmid);

        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $examtest_testingsettings->set('requiresafeexambrowser', settings_provider::USE_SEB_UPLOAD_CONFIG);
        $examtest_testingsettings->set('allowuserquitseb', 1);
        $examtest_testingsettings->set('quitpassword', '');
        $examtest_testingsettings->save();

        $this->assertStringContainsString(
            "<key>startURL</key><string>https://www.example.com/moodle/mod/exam/test/testing/view.php?id={$this->examtest_testing->cmid}</string>",
            $examtest_testingsettings->get_config()
        );

        $this->assertStringNotContainsString("allowQuit", $examtest_testingsettings->get_config());
        $this->assertStringNotContainsString("hashedQuitPassword", $examtest_testingsettings->get_config());

        $examtest_testingsettings->set('quitpassword', 'new password');
        $examtest_testingsettings->save();

        $this->assertStringNotContainsString("allowQuit", $examtest_testingsettings->get_config());
        $this->assertStringNotContainsString("hashedQuitPassword", $examtest_testingsettings->get_config());

        $examtest_testingsettings->set('allowuserquitseb', 0);
        $examtest_testingsettings->set('quitpassword', '');
        $examtest_testingsettings->save();

        $this->assertStringNotContainsString("allowQuit", $examtest_testingsettings->get_config());
        $this->assertStringNotContainsString("hashedQuitPassword", $examtest_testingsettings->get_config());
    }

    /**
     * Test using USE_SEB_TEMPLATE populates the linkquitseb setting if a quitURL is found.
     */
    public function test_template_has_quit_url_set(): void {
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<!DOCTYPE plist PUBLIC \"-//Apple//DTD PLIST 1.0//EN\" \"http://www.apple.com/DTDs/PropertyList-1.0.dtd\">\n"
            . "<plist version=\"1.0\"><dict><key>hashedQuitPassword</key><string>hashedpassword</string>"
            . "<key>allowWlan</key><false/><key>quitURL</key><string>http://seb.quit.url</string>"
            . "<key>sendBrowserExamKey</key><true/></dict></plist>\n";

        $template = $this->create_template($xml);

        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $examtest_testingsettings->set('requiresafeexambrowser', settings_provider::USE_SEB_TEMPLATE);
        $examtest_testingsettings->set('templateid', $template->get('id'));

        $this->assertEmpty($examtest_testingsettings->get('linkquitseb'));
        $examtest_testingsettings->save();

        $this->assertNotEmpty($examtest_testingsettings->get('linkquitseb'));
        $this->assertEquals('http://seb.quit.url', $examtest_testingsettings->get('linkquitseb'));
    }

    /**
     * Test using USE_SEB_UPLOAD_CONFIG populates the linkquitseb setting if a quitURL is found.
     */
    public function test_config_file_uploaded_has_quit_url_set(): void {
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<!DOCTYPE plist PUBLIC \"-//Apple//DTD PLIST 1.0//EN\" \"http://www.apple.com/DTDs/PropertyList-1.0.dtd\">\n"
            . "<plist version=\"1.0\"><dict><key>hashedQuitPassword</key><string>hashedpassword</string>"
            . "<key>allowWlan</key><false/><key>quitURL</key><string>http://seb.quit.url</string>"
            . "<key>sendBrowserExamKey</key><true/></dict></plist>\n";

        $itemid = $this->create_module_test_file($xml, $this->examtest_testing->cmid);
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $examtest_testingsettings->set('requiresafeexambrowser', settings_provider::USE_SEB_UPLOAD_CONFIG);

        $this->assertEmpty($examtest_testingsettings->get('linkquitseb'));
        $examtest_testingsettings->save();

        $this->assertNotEmpty($examtest_testingsettings->get('linkquitseb'));
        $this->assertEquals('http://seb.quit.url', $examtest_testingsettings->get('linkquitseb'));
    }

    /**
     * Test template id set correctly.
     */
    public function test_templateid_set_correctly_when_save_settings(): void {
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $this->assertEquals(0, $examtest_testingsettings->get('templateid'));

        $template = $this->create_template();
        $templateid = $template->get('id');

        // Initially set to USE_SEB_TEMPLATE with a template id.
        $this->save_settings_with_optional_template($examtest_testingsettings, settings_provider::USE_SEB_TEMPLATE, $templateid);
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $this->assertEquals($templateid, $examtest_testingsettings->get('templateid'));

        // Case for USE_SEB_NO, ensure template id reverts to 0.
        $this->save_settings_with_optional_template($examtest_testingsettings, settings_provider::USE_SEB_NO);
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $this->assertEquals(0, $examtest_testingsettings->get('templateid'));

        // Reverting back to USE_SEB_TEMPLATE.
        $this->save_settings_with_optional_template($examtest_testingsettings, settings_provider::USE_SEB_TEMPLATE, $templateid);

        // Case for USE_SEB_CONFIG_MANUALLY, ensure template id reverts to 0.
        $this->save_settings_with_optional_template($examtest_testingsettings, settings_provider::USE_SEB_CONFIG_MANUALLY);
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $this->assertEquals(0, $examtest_testingsettings->get('templateid'));

        // Reverting back to USE_SEB_TEMPLATE.
        $this->save_settings_with_optional_template($examtest_testingsettings, settings_provider::USE_SEB_TEMPLATE, $templateid);

        // Case for USE_SEB_CLIENT_CONFIG, ensure template id reverts to 0.
        $this->save_settings_with_optional_template($examtest_testingsettings, settings_provider::USE_SEB_CLIENT_CONFIG);
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $this->assertEquals(0, $examtest_testingsettings->get('templateid'));

        // Reverting back to USE_SEB_TEMPLATE.
        $this->save_settings_with_optional_template($examtest_testingsettings, settings_provider::USE_SEB_TEMPLATE, $templateid);

        // Case for USE_SEB_UPLOAD_CONFIG, ensure template id reverts to 0.
        $xml = file_get_contents(__DIR__ . '/fixtures/unencrypted.seb');
        $this->create_module_test_file($xml, $this->examtest_testing->cmid);
        $this->save_settings_with_optional_template($examtest_testingsettings, settings_provider::USE_SEB_UPLOAD_CONFIG);
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $this->assertEquals(0, $examtest_testingsettings->get('templateid'));

        // Case for USE_SEB_TEMPLATE, ensure template id is correct.
        $this->save_settings_with_optional_template($examtest_testingsettings, settings_provider::USE_SEB_TEMPLATE, $templateid);
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $this->assertEquals($templateid, $examtest_testingsettings->get('templateid'));
    }

    /**
     * Helper function in tests to set USE_SEB_TEMPLATE and a template id on the examtest_testing settings.
     *
     * @param seb_examtest_testing_settings $examtest_testingsettings Given examtest_testing settings instance.
     * @param int $savetype Type of SEB usage.
     * @param int $templateid Template ID.
     */
    public function save_settings_with_optional_template($examtest_testingsettings, $savetype, $templateid = 0) {
        $examtest_testingsettings->set('requiresafeexambrowser', $savetype);
        if (!empty($templateid)) {
            $examtest_testingsettings->set('templateid', $templateid);
        }
        $examtest_testingsettings->save();
    }

    /**
     * Bad browser exam key data provider.
     *
     * @return array
     */
    public function bad_browser_exam_key_provider(): array {
        return [
            'Short string' => ['fdsf434r',
                    'A key should be a 64-character hex string.'],
            'Non hex string' => ['aadf6799aadf6789aadf6789aadf6789aadf6789aadf6789aadf6789aadf678!',
                    'A key should be a 64-character hex string.'],
            'Non unique' => ["aadf6799aadf6789aadf6789aadf6789aadf6789aadf6789aadf6789aadf6789"
                    . "\naadf6799aadf6789aadf6789aadf6789aadf6789aadf6789aadf6789aadf6789", 'The keys must all be different.'],
        ];
    }

    /**
     * Provide settings for different filter rules.
     *
     * @return array Test data.
     */
    public function filter_rules_provider(): array {
        return [
            'enabled simple expessions' => [
                (object) [
                    'requiresafeexambrowser' => settings_provider::USE_SEB_CONFIG_MANUALLY,
                    'examtest_testingid' => 1,
                    'cmid' => 1,
                    'expressionsallowed' => "test.com\r\nsecond.hello",
                    'regexallowed' => '',
                    'expressionsblocked' => '',
                    'regexblocked' => '',
                ],
                "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
                . "<!DOCTYPE plist PUBLIC \"-//Apple//DTD PLIST 1.0//EN\" \"http://www.apple.com/DTDs/PropertyList-1.0.dtd\">\n"
                . "<plist version=\"1.0\"><dict><key>showTaskBar</key><true/>"
                . "<key>allowWlan</key><false/><key>showReloadButton</key>"
                . "<true/><key>showTime</key><true/><key>showInputLanguage</key><true/><key>allowQuit</key><true/>"
                . "<key>quitURLConfirm</key><true/><key>audioControlEnabled</key><false/><key>audioMute</key><false/>"
                . "<key>allowSpellCheck</key><false/><key>browserWindowAllowReload</key><true/><key>URLFilterEnable</key><false/>"
                . "<key>URLFilterEnableContentFilter</key><false/><key>URLFilterRules</key><array>"
                . "<dict><key>action</key><integer>1</integer><key>active</key><true/>"
                . "<key>expression</key><string>test.com</string>"
                . "<key>regex</key><false/></dict><dict><key>action</key><integer>1</integer>"
                . "<key>active</key><true/><key>expression</key>"
                . "<string>second.hello</string><key>regex</key><false/></dict></array>"
                . "<key>startURL</key><string>https://www.example.com/moodle/mod/exam/test/testing/view.php?id=1</string>"
                . "<key>sendBrowserExamKey</key><true/><key>browserWindowWebView</key><integer>3</integer>"
                . "<key>examSessionClearCookiesOnStart</key><false/>"
                . "<key>allowPreferencesWindow</key><false/></dict></plist>\n",
            ],
            'blocked simple expessions' => [
                (object) [
                    'requiresafeexambrowser' => settings_provider::USE_SEB_CONFIG_MANUALLY,
                    'examtest_testingid' => 1,
                    'cmid' => 1,
                    'expressionsallowed' => '',
                    'regexallowed' => '',
                    'expressionsblocked' => "test.com\r\nsecond.hello",
                    'regexblocked' => '',
                ],
                "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
                . "<!DOCTYPE plist PUBLIC \"-//Apple//DTD PLIST 1.0//EN\" \"http://www.apple.com/DTDs/PropertyList-1.0.dtd\">\n"
                . "<plist version=\"1.0\"><dict><key>showTaskBar</key><true/>"
                . "<key>allowWlan</key><false/><key>showReloadButton</key>"
                . "<true/><key>showTime</key><true/><key>showInputLanguage</key><true/><key>allowQuit</key><true/>"
                . "<key>quitURLConfirm</key><true/><key>audioControlEnabled</key><false/><key>audioMute</key><false/>"
                . "<key>allowSpellCheck</key><false/><key>browserWindowAllowReload</key><true/><key>URLFilterEnable</key><false/>"
                . "<key>URLFilterEnableContentFilter</key><false/><key>URLFilterRules</key><array>"
                . "<dict><key>action</key><integer>0</integer><key>active</key><true/>"
                . "<key>expression</key><string>test.com</string>"
                . "<key>regex</key><false/></dict><dict><key>action</key><integer>0</integer>"
                . "<key>active</key><true/><key>expression</key>"
                . "<string>second.hello</string><key>regex</key><false/></dict></array>"
                . "<key>startURL</key><string>https://www.example.com/moodle/mod/exam/test/testing/view.php?id=1</string>"
                . "<key>sendBrowserExamKey</key><true/><key>browserWindowWebView</key><integer>3</integer>"
                . "<key>examSessionClearCookiesOnStart</key><false/>"
                . "<key>allowPreferencesWindow</key><false/></dict></plist>\n",
            ],
            'enabled regex expessions' => [
                (object) [
                    'requiresafeexambrowser' => settings_provider::USE_SEB_CONFIG_MANUALLY,
                    'examtest_testingid' => 1,
                    'cmid' => 1,
                    'expressionsallowed' => '',
                    'regexallowed' => "test.com\r\nsecond.hello",
                    'expressionsblocked' => '',
                    'regexblocked' => '',
                ],
                "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
                . "<!DOCTYPE plist PUBLIC \"-//Apple//DTD PLIST 1.0//EN\" \"http://www.apple.com/DTDs/PropertyList-1.0.dtd\">\n"
                . "<plist version=\"1.0\"><dict><key>showTaskBar</key><true/>"
                . "<key>allowWlan</key><false/><key>showReloadButton</key>"
                . "<true/><key>showTime</key><true/><key>showInputLanguage</key><true/><key>allowQuit</key><true/>"
                . "<key>quitURLConfirm</key><true/><key>audioControlEnabled</key><false/><key>audioMute</key><false/>"
                . "<key>allowSpellCheck</key><false/><key>browserWindowAllowReload</key><true/><key>URLFilterEnable</key><false/>"
                . "<key>URLFilterEnableContentFilter</key><false/><key>URLFilterRules</key><array>"
                . "<dict><key>action</key><integer>1</integer><key>active</key><true/>"
                . "<key>expression</key><string>test.com</string>"
                . "<key>regex</key><true/></dict><dict><key>action</key><integer>1</integer>"
                . "<key>active</key><true/><key>expression</key>"
                . "<string>second.hello</string><key>regex</key><true/></dict></array>"
                . "<key>startURL</key><string>https://www.example.com/moodle/mod/exam/test/testing/view.php?id=1</string>"
                . "<key>sendBrowserExamKey</key><true/><key>browserWindowWebView</key><integer>3</integer>"
                . "<key>examSessionClearCookiesOnStart</key><false/>"
                . "<key>allowPreferencesWindow</key><false/></dict></plist>\n",
            ],
            'blocked regex expessions' => [
                (object) [
                    'requiresafeexambrowser' => settings_provider::USE_SEB_CONFIG_MANUALLY,
                    'examtest_testingid' => 1,
                    'cmid' => 1,
                    'expressionsallowed' => '',
                    'regexallowed' => '',
                    'expressionsblocked' => '',
                    'regexblocked' => "test.com\r\nsecond.hello",
                ],
                "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
                . "<!DOCTYPE plist PUBLIC \"-//Apple//DTD PLIST 1.0//EN\" \"http://www.apple.com/DTDs/PropertyList-1.0.dtd\">\n"
                . "<plist version=\"1.0\"><dict><key>showTaskBar</key><true/>"
                . "<key>allowWlan</key><false/><key>showReloadButton</key>"
                . "<true/><key>showTime</key><true/><key>showInputLanguage</key><true/><key>allowQuit</key><true/>"
                . "<key>quitURLConfirm</key><true/><key>audioControlEnabled</key><false/><key>audioMute</key><false/>"
                . "<key>allowSpellCheck</key><false/><key>browserWindowAllowReload</key><true/><key>URLFilterEnable</key><false/>"
                . "<key>URLFilterEnableContentFilter</key><false/><key>URLFilterRules</key><array>"
                . "<dict><key>action</key><integer>0</integer><key>active</key><true/>"
                . "<key>expression</key><string>test.com</string>"
                . "<key>regex</key><true/></dict><dict><key>action</key><integer>0</integer>"
                . "<key>active</key><true/><key>expression</key>"
                . "<string>second.hello</string><key>regex</key><true/></dict></array>"
                . "<key>startURL</key><string>https://www.example.com/moodle/mod/exam/test/testing/view.php?id=1</string>"
                . "<key>sendBrowserExamKey</key><true/><key>browserWindowWebView</key><integer>3</integer>"
                . "<key>examSessionClearCookiesOnStart</key><false/>"
                . "<key>allowPreferencesWindow</key><false/></dict></plist>\n",
            ],
            'multiple simple expessions' => [
                (object) [
                    'requiresafeexambrowser' => settings_provider::USE_SEB_CONFIG_MANUALLY,
                    'examtest_testingid' => 1,
                    'cmid' => 1,
                    'expressionsallowed' => "*",
                    'regexallowed' => '',
                    'expressionsblocked' => '',
                    'regexblocked' => "test.com\r\nsecond.hello",
                ],
                "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
                . "<!DOCTYPE plist PUBLIC \"-//Apple//DTD PLIST 1.0//EN\" \"http://www.apple.com/DTDs/PropertyList-1.0.dtd\">\n"
                . "<plist version=\"1.0\"><dict><key>showTaskBar</key><true/>"
                . "<key>allowWlan</key><false/><key>showReloadButton</key>"
                . "<true/><key>showTime</key><true/><key>showInputLanguage</key><true/><key>allowQuit</key><true/>"
                . "<key>quitURLConfirm</key><true/><key>audioControlEnabled</key><false/><key>audioMute</key><false/>"
                . "<key>allowSpellCheck</key><false/><key>browserWindowAllowReload</key><true/><key>URLFilterEnable</key><false/>"
                . "<key>URLFilterEnableContentFilter</key><false/><key>URLFilterRules</key><array><dict><key>action</key>"
                . "<integer>1</integer><key>active</key><true/><key>expression</key><string>*</string>"
                . "<key>regex</key><false/></dict>"
                . "<dict><key>action</key><integer>0</integer><key>active</key><true/>"
                . "<key>expression</key><string>test.com</string>"
                . "<key>regex</key><true/></dict><dict><key>action</key><integer>0</integer>"
                . "<key>active</key><true/><key>expression</key>"
                . "<string>second.hello</string><key>regex</key><true/></dict></array>"
                . "<key>startURL</key><string>https://www.example.com/moodle/mod/exam/test/testing/view.php?id=1</string>"
                . "<key>sendBrowserExamKey</key><true/><key>browserWindowWebView</key><integer>3</integer>"
                . "<key>examSessionClearCookiesOnStart</key><false/>"
                . "<key>allowPreferencesWindow</key><false/></dict></plist>\n",
            ],
        ];
    }

    /**
     * Test that config and config key are null when expected.
     */
    public function test_generates_config_values_as_null_when_expected(): void {
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $this->assertNotNull($examtest_testingsettings->get_config());
        $this->assertNotNull($examtest_testingsettings->get_config_key());

        $examtest_testingsettings->set('requiresafeexambrowser', settings_provider::USE_SEB_NO);
        $examtest_testingsettings->save();
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $this->assertNull($examtest_testingsettings->get_config());
        $this->assertNull($examtest_testingsettings->get_config());

        $examtest_testingsettings->set('requiresafeexambrowser', settings_provider::USE_SEB_UPLOAD_CONFIG);
        $xml = file_get_contents(__DIR__ . '/fixtures/unencrypted.seb');
        $this->create_module_test_file($xml, $this->examtest_testing->cmid);
        $examtest_testingsettings->save();
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $this->assertNotNull($examtest_testingsettings->get_config());
        $this->assertNotNull($examtest_testingsettings->get_config_key());

        $examtest_testingsettings->set('requiresafeexambrowser', settings_provider::USE_SEB_CLIENT_CONFIG);
        $examtest_testingsettings->save();
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $this->assertNull($examtest_testingsettings->get_config());
        $this->assertNull($examtest_testingsettings->get_config_key());

        $template = $this->create_template();
        $templateid = $template->get('id');
        $this->save_settings_with_optional_template($examtest_testingsettings, settings_provider::USE_SEB_TEMPLATE, $templateid);
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $this->assertNotNull($examtest_testingsettings->get_config());
        $this->assertNotNull($examtest_testingsettings->get_config_key());
    }

    /**
     * Test that examtest_testingsettings cache exists after creation.
     */
    public function test_examtest_testingsettings_cache_exists_after_creation(): void {
        $expected = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $this->assertEquals($expected->to_record(), \cache::make('examaccess_seb', 'examtest_testingsettings')->get($this->examtest_testing->id));
    }

    /**
     * Test that examtest_testingsettings cache gets deleted after deletion.
     */
    public function test_examtest_testingsettings_cache_purged_after_deletion(): void {
        $this->assertNotEmpty(\cache::make('examaccess_seb', 'examtest_testingsettings')->get($this->examtest_testing->id));

        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $examtest_testingsettings->delete();

        $this->assertFalse(\cache::make('examaccess_seb', 'examtest_testingsettings')->get($this->examtest_testing->id));
    }

    /**
     * Test that we can get seb_examtest_testing_settings by examtest_testing id.
     */
    public function test_get_examtest_testing_settings_by_examtest_testing_id(): void {
        $expected = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);

        $this->assertEquals($expected->to_record(), seb_examtest_testing_settings::get_by_examtest_testing_id($this->examtest_testing->id)->to_record());

        // Check that data is getting from cache.
        $expected->set('showsebtaskbar', 0);
        $this->assertNotEquals($expected->to_record(), seb_examtest_testing_settings::get_by_examtest_testing_id($this->examtest_testing->id)->to_record());

        // Now save and check that cached as been updated.
        $expected->save();
        $this->assertEquals($expected->to_record(), seb_examtest_testing_settings::get_by_examtest_testing_id($this->examtest_testing->id)->to_record());

        // Returns false for non existing examtest_testing.
        $this->assertFalse(seb_examtest_testing_settings::get_by_examtest_testing_id(7777777));
    }

    /**
     * Test that SEB config cache exists after creation of the examtest_testing.
     */
    public function test_config_cache_exists_after_creation(): void {
        $this->assertNotEmpty(\cache::make('examaccess_seb', 'config')->get($this->examtest_testing->id));
    }

    /**
     * Test that SEB config cache gets deleted after deletion.
     */
    public function test_config_cache_purged_after_deletion(): void {
        $this->assertNotEmpty(\cache::make('examaccess_seb', 'config')->get($this->examtest_testing->id));

        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $examtest_testingsettings->delete();

        $this->assertFalse(\cache::make('examaccess_seb', 'config')->get($this->examtest_testing->id));
    }

    /**
     * Test that we can get SEB config by examtest_testing id.
     */
    public function test_get_config_by_examtest_testing_id(): void {
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $expected = $examtest_testingsettings->get_config();

        $this->assertEquals($expected, seb_examtest_testing_settings::get_config_by_examtest_testing_id($this->examtest_testing->id));

        // Check that data is getting from cache.
        $examtest_testingsettings->set('showsebtaskbar', 0);
        $this->assertNotEquals($examtest_testingsettings->get_config(), seb_examtest_testing_settings::get_config_by_examtest_testing_id($this->examtest_testing->id));

        // Now save and check that cached as been updated.
        $examtest_testingsettings->save();
        $this->assertEquals($examtest_testingsettings->get_config(), seb_examtest_testing_settings::get_config_by_examtest_testing_id($this->examtest_testing->id));

        // Returns null for non existing examtest_testing.
        $this->assertNull(seb_examtest_testing_settings::get_config_by_examtest_testing_id(7777777));
    }

    /**
     * Test that SEB config key cache exists after creation of the examtest_testing.
     */
    public function test_config_key_cache_exists_after_creation(): void {
        $this->assertNotEmpty(\cache::make('examaccess_seb', 'configkey')->get($this->examtest_testing->id));
    }

    /**
     * Test that SEB config key cache gets deleted after deletion.
     */
    public function test_config_key_cache_purged_after_deletion(): void {
        $this->assertNotEmpty(\cache::make('examaccess_seb', 'configkey')->get($this->examtest_testing->id));

        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $examtest_testingsettings->delete();

        $this->assertFalse(\cache::make('examaccess_seb', 'configkey')->get($this->examtest_testing->id));
    }

    /**
     * Test that we can get SEB config key by examtest_testing id.
     */
    public function test_get_config_key_by_examtest_testing_id(): void {
        $examtest_testingsettings = seb_examtest_testing_settings::get_record(['examtest_testingid' => $this->examtest_testing->id]);
        $expected = $examtest_testingsettings->get_config_key();

        $this->assertEquals($expected, seb_examtest_testing_settings::get_config_key_by_examtest_testing_id($this->examtest_testing->id));

        // Check that data is getting from cache.
        $examtest_testingsettings->set('showsebtaskbar', 0);
        $this->assertNotEquals($examtest_testingsettings->get_config_key(), seb_examtest_testing_settings::get_config_key_by_examtest_testing_id($this->examtest_testing->id));

        // Now save and check that cached as been updated.
        $examtest_testingsettings->save();
        $this->assertEquals($examtest_testingsettings->get_config_key(), seb_examtest_testing_settings::get_config_key_by_examtest_testing_id($this->examtest_testing->id));

        // Returns null for non existing examtest_testing.
        $this->assertNull(seb_examtest_testing_settings::get_config_key_by_examtest_testing_id(7777777));
    }

}
