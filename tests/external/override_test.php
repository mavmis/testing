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

namespace examtest_testing\external;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../../../webservice/tests/helpers.php');

/**
 * Tests for override webservices
 *
 * @package   examtest_testing
 * @copyright 2024 Matthew Hilton <matthewhilton@catalyst-au.net>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \examtest_testing\external\get_overrides
 * @covers \examtest_testing\external\save_overrides
 * @covers \examtest_testing\external\delete_overrides
 */
final class override_test extends \externallib_advanced_testcase {
    /**
     * Creates a examtest_testing for testing.
     *
     * @return object $examtest_testing
     */
    private function create_examtest_testing(): object {
        $course = $this->getDataGenerator()->create_course();
        return $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);
    }

    /**
     * Provides values to test_get_overrides
     *
     * @return array
     */
    public static function get_override_provider(): array {
        return [
            'examtest_testing that exists' => [
                'examtest_testingid' => ':examtest_testingid',
            ],
            'examtest_testing that does not exist' => [
                'examtest_testingid' => -1,
                'expectedexception' => \dml_missing_record_exception::class,
            ],
        ];
    }

    /**
     * Tests get_overrides
     *
     * @param int|string $examtest_testingid
     * @param string $expectedexception
     * @dataProvider get_override_provider
     */
    public function test_get_overrides(int|string $examtest_testingid, string $expectedexception = ''): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $examtest_testing = $this->create_examtest_testing();

        // Create an override.
        $DB->insert_record('examtest_testing_overrides', ['examtest_testing' => $examtest_testing->id]);

        // Replace placeholders.
        if ($examtest_testingid == ":examtest_testingid") {
            $examtest_testingid = $examtest_testing->id;
        }

        if (!empty($expectedexception)) {
            $this->expectException($expectedexception);
        }

        $result = get_overrides::execute($examtest_testingid);
        $this->assertNotEmpty($result);
    }

    /**
     * Provides values to test_save_overrides
     *
     * @return array
     */
    public static function save_overrides_provider(): array {
        return [
            'good insert' => [
                'data' => [
                    'timeopen' => 999,
                ],
            ],
            'bad insert' => [
                'data' => [
                    'id' => ':existingid',
                    'timeopen' => -1,
                ],
                'expectedexception' => \invalid_parameter_exception::class,
            ],
            'good update' => [
                'data' => [
                    'timeopen' => 999,
                ],
            ],
            'bad update' => [
                'data' => [
                    'id' => ':existingid',
                    'timeopen' => -1,
                ],
                'expectedexception' => \invalid_parameter_exception::class,
            ],
        ];
    }

    /**
     * Tests save_overrides
     *
     * @dataProvider save_overrides_provider
     * @param array $data
     * @param string $expectedexception
     */
    public function test_save_overrides(array $data, string $expectedexception = ''): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $examtest_testing = $this->create_examtest_testing();
        $user = $this->getDataGenerator()->create_user();

        if (!empty($data['id'])) {
            $data['id'] = $DB->insert_record('examtest_testing_overrides', ['examtest_testing' => $examtest_testing->id, 'userid' => $user->id]);
        }

        // Make a new user to insert a new override for.
        $user = $this->getDataGenerator()->create_user();
        $data = array_merge($data, ['userid' => $user->id]);

        $payload = [
            'examtest_testingid' => $examtest_testing->id,
            'overrides' => [
                $data,
            ],
        ];

        if (!empty($expectedexception)) {
            $this->expectException($expectedexception);
        }

        $result = save_overrides::execute($payload);

        // If has reached here, but not thrown exception and was expected to, fail the test.
        if ($expectedexception) {
            $this->fail("Expected exception " . $expectedexception . " was not thrown");
        }

        $this->assertNotEmpty($result['ids']);
        $this->assertCount(1, $result['ids']);
    }

    /**
     * Provides values to test_delete_overrides
     *
     * @return array
     */
    public static function delete_overrides_provider(): array {
        return [
            'delete existing override' => [
                'id' => ':existingid',
            ],
            'delete override that does not exist' => [
                'id' => -1,
                'expectedexception' => \invalid_parameter_exception::class,
            ],
        ];
    }

    /**
     * Tests delete_overrides
     *
     * @dataProvider delete_overrides_provider
     * @param int|string $id
     * @param string $expectedexception
     */
    public function test_delete_overrides(int|string $id, string $expectedexception = ''): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $examtest_testing = $this->create_examtest_testing();
        $user = $this->getDataGenerator()->create_user();

        if ($id == ':existingid') {
            $id = $DB->insert_record('examtest_testing_overrides', ['examtest_testing' => $examtest_testing->id, 'userid' => $user->id]);
        }

        if (!empty($expectedexception)) {
            $this->expectException($expectedexception);
        }

        $result = delete_overrides::execute(['examtest_testingid' => $examtest_testing->id, 'ids' => [$id]]);

        // If has reached here, but not thrown exception and was expected to, fail the test.
        if ($expectedexception) {
            $this->fail("Expected exception " . $expectedexception . " was not thrown");
        }

        $this->assertNotEmpty($result['ids']);
        $this->assertContains($id, $result['ids']);
    }
}
