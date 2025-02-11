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
 * examtest_testing events tests.
 *
 * @package    examtest_testing
 * @category   phpunit
 * @copyright  2013 Adrian Greeve
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace examtest_testing\event;

use examtest_testing\examtest_testing_attempt;
use examtest_testing\examtest_testing_settings;
use context_module;

/**
 * Unit tests for examtest_testing events.
 *
 * @package    examtest_testing
 * @category   phpunit
 * @copyright  2013 Adrian Greeve
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class events_test extends \advanced_testcase {

    /**
     * Set up a examtest_testing.
     *
     * The examtest_testing contains two questions, a short-answer one and a numerical one.
     *
     * @return examtest_testing_settings the generated examtest_testing.
     */
    protected function prepare_examtest_testing() {

        $this->resetAfterTest(true);

        // Create a course
        $course = $this->getDataGenerator()->create_course();

        // Make a examtest_testing.
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');

        $examtest_testing = $examtest_testinggenerator->create_instance(['course' => $course->id, 'questionsperpage' => 0,
                'grade' => 100.0, 'sumgrades' => 2]);

        get_coursemodule_from_instance('examtest_testing', $examtest_testing->id, $course->id);

        // Create a couple of questions.
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');

        $cat = $questiongenerator->create_question_category();
        $saq = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);
        $numq = $questiongenerator->create_question('numerical', null, ['category' => $cat->id]);

        // Add them to the examtest_testing.
        examtest_testing_add_examtest_testing_question($saq->id, $examtest_testing);
        examtest_testing_add_examtest_testing_question($numq->id, $examtest_testing);

        // Make a user to do the examtest_testing.
        $user1 = $this->getDataGenerator()->create_user();
        $this->setUser($user1);

        return examtest_testing_settings::create($examtest_testing->id, $user1->id);
    }

    /**
     * Setup a examtest_testing attempt at the examtest_testing created by {@link prepare_examtest_testing()}.
     *
     * @param \examtest_testing\examtest_testing_settings $examtest_testingobj the generated examtest_testing.
     * @param bool $ispreview Make the attempt a preview attempt when true.
     * @return array with three elements, array($examtest_testingobj, $quba, $attempt)
     */
    protected function prepare_examtest_testing_attempt($examtest_testingobj, $ispreview = false) {
        // Start the attempt.
        $quba = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
        $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);

        $timenow = time();
        $attempt = examtest_testing_create_attempt($examtest_testingobj, 1, false, $timenow, $ispreview);
        examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, 1, $timenow);
        examtest_testing_attempt_save_started($examtest_testingobj, $quba, $attempt);

        return [$examtest_testingobj, $quba, $attempt];
    }

    /**
     * Setup some convenience test data with a single attempt.
     *
     * @param bool $ispreview Make the attempt a preview attempt when true.
     * @return array with three elements, array($examtest_testingobj, $quba, $attempt)
     */
    protected function prepare_examtest_testing_data($ispreview = false) {
        $examtest_testingobj = $this->prepare_examtest_testing();
        return $this->prepare_examtest_testing_attempt($examtest_testingobj, $ispreview);
    }

    public function test_attempt_submitted(): void {

        list($examtest_testingobj, $quba, $attempt) = $this->prepare_examtest_testing_data();
        $attemptobj = examtest_testing_attempt::create($attempt->id);

        // Catch the event.
        $sink = $this->redirectEvents();

        $timefinish = time();
        $attemptobj->process_finish($timefinish, false);
        $events = $sink->get_events();
        $sink->close();

        // Validate the event.
        $this->assertCount(3, $events);
        $event = $events[2];
        $this->assertInstanceOf('\examtest_testing\event\attempt_submitted', $event);
        $this->assertEquals('examtest_testing_attempts', $event->objecttable);
        $this->assertEquals($examtest_testingobj->get_context(), $event->get_context());
        $this->assertEquals($attempt->userid, $event->relateduserid);
        $this->assertEquals(null, $event->other['submitterid']); // Should be the user, but PHP Unit complains...
        $this->assertEventContextNotUsed($event);
    }

    public function test_attempt_becameoverdue(): void {

        list($examtest_testingobj, $quba, $attempt) = $this->prepare_examtest_testing_data();
        $attemptobj = examtest_testing_attempt::create($attempt->id);

        // Catch the event.
        $sink = $this->redirectEvents();
        $timefinish = time();
        $attemptobj->process_going_overdue($timefinish, false);
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $event = $events[0];
        $this->assertInstanceOf('\examtest_testing\event\attempt_becameoverdue', $event);
        $this->assertEquals('examtest_testing_attempts', $event->objecttable);
        $this->assertEquals($examtest_testingobj->get_context(), $event->get_context());
        $this->assertEquals($attempt->userid, $event->relateduserid);
        $this->assertNotEmpty($event->get_description());
        // Submitterid should be the user, but as we are in PHP Unit, CLI_SCRIPT is set to true which sets null in submitterid.
        $this->assertEquals(null, $event->other['submitterid']);
        $this->assertEventContextNotUsed($event);
    }

    public function test_attempt_abandoned(): void {

        list($examtest_testingobj, $quba, $attempt) = $this->prepare_examtest_testing_data();
        $attemptobj = examtest_testing_attempt::create($attempt->id);

        // Catch the event.
        $sink = $this->redirectEvents();
        $timefinish = time();
        $attemptobj->process_abandon($timefinish, false);
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $event = $events[0];
        $this->assertInstanceOf('\examtest_testing\event\attempt_abandoned', $event);
        $this->assertEquals('examtest_testing_attempts', $event->objecttable);
        $this->assertEquals($examtest_testingobj->get_context(), $event->get_context());
        $this->assertEquals($attempt->userid, $event->relateduserid);
        // Submitterid should be the user, but as we are in PHP Unit, CLI_SCRIPT is set to true which sets null in submitterid.
        $this->assertEquals(null, $event->other['submitterid']);
        $this->assertEventContextNotUsed($event);
    }

    public function test_attempt_started(): void {
        $examtest_testingobj = $this->prepare_examtest_testing();

        $quba = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
        $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);

        $timenow = time();
        $attempt = examtest_testing_create_attempt($examtest_testingobj, 1, false, $timenow);
        examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, 1, $timenow);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        examtest_testing_attempt_save_started($examtest_testingobj, $quba, $attempt);
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\attempt_started', $event);
        $this->assertEquals('examtest_testing_attempts', $event->objecttable);
        $this->assertEquals($attempt->id, $event->objectid);
        $this->assertEquals($attempt->userid, $event->relateduserid);
        $this->assertEquals($examtest_testingobj->get_context(), $event->get_context());
        $this->assertEquals(\context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
    }

    /**
     * Test the attempt question restarted event.
     *
     * There is no external API for replacing a question, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_attempt_question_restarted(): void {
        list($examtest_testingobj, $quba, $attempt) = $this->prepare_examtest_testing_data();

        $params = [
            'objectid' => 1,
            'relateduserid' => 2,
            'courseid' => $examtest_testingobj->get_courseid(),
            'context' => \context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $examtest_testingobj->get_examtest_testingid(),
                'page' => 2,
                'slot' => 3,
                'newquestionid' => 2
            ]
        ];
        $event = \examtest_testing\event\attempt_question_restarted::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\attempt_question_restarted', $event);
        $this->assertEquals(\context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the attempt updated event.
     *
     * There is no external API for updating an attempt, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_attempt_updated(): void {
        list($examtest_testingobj, $quba, $attempt) = $this->prepare_examtest_testing_data();

        $params = [
            'objectid' => 1,
            'relateduserid' => 2,
            'courseid' => $examtest_testingobj->get_courseid(),
            'context' => \context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $examtest_testingobj->get_examtest_testingid(),
                'page' => 0
            ]
        ];
        $event = \examtest_testing\event\attempt_updated::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\attempt_updated', $event);
        $this->assertEquals(\context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the attempt auto-saved event.
     *
     * There is no external API for auto-saving an attempt, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_attempt_autosaved(): void {
        list($examtest_testingobj, $quba, $attempt) = $this->prepare_examtest_testing_data();

        $params = [
            'objectid' => 1,
            'relateduserid' => 2,
            'courseid' => $examtest_testingobj->get_courseid(),
            'context' => \context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $examtest_testingobj->get_examtest_testingid(),
                'page' => 0
            ]
        ];

        $event = \examtest_testing\event\attempt_autosaved::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\attempt_autosaved', $event);
        $this->assertEquals(\context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the edit page viewed event.
     *
     * There is no external API for updating a examtest_testing, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_edit_page_viewed(): void {
        $this->resetAfterTest();

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);

        $params = [
            'courseid' => $course->id,
            'context' => \context_module::instance($examtest_testing->cmid),
            'other' => [
                'examtest_testingid' => $examtest_testing->id
            ]
        ];
        $event = \examtest_testing\event\edit_page_viewed::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\edit_page_viewed', $event);
        $this->assertEquals(\context_module::instance($examtest_testing->cmid), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the attempt deleted event.
     */
    public function test_attempt_deleted(): void {
        list($examtest_testingobj, $quba, $attempt) = $this->prepare_examtest_testing_data();

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        examtest_testing_delete_attempt($attempt, $examtest_testingobj->get_examtest_testing());
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\attempt_deleted', $event);
        $this->assertEquals(\context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test that preview attempt deletions are not logged.
     */
    public function test_preview_attempt_deleted(): void {
        // Create examtest_testing with preview attempt.
        list($examtest_testingobj, $quba, $previewattempt) = $this->prepare_examtest_testing_data(true);

        // Delete a preview attempt, capturing events.
        $sink = $this->redirectEvents();
        examtest_testing_delete_attempt($previewattempt, $examtest_testingobj->get_examtest_testing());

        // Verify that no events were generated.
        $this->assertEmpty($sink->get_events());
    }

    /**
     * Test the report viewed event.
     *
     * There is no external API for viewing reports, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_report_viewed(): void {
        $this->resetAfterTest();

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);

        $params = [
            'context' => $context = \context_module::instance($examtest_testing->cmid),
            'other' => [
                'examtest_testingid' => $examtest_testing->id,
                'reportname' => 'overview'
            ]
        ];
        $event = \examtest_testing\event\report_viewed::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\report_viewed', $event);
        $this->assertEquals(\context_module::instance($examtest_testing->cmid), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the attempt reviewed event.
     *
     * There is no external API for reviewing attempts, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_attempt_reviewed(): void {
        $this->resetAfterTest();

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);

        $params = [
            'objectid' => 1,
            'relateduserid' => 2,
            'courseid' => $course->id,
            'context' => \context_module::instance($examtest_testing->cmid),
            'other' => [
                'examtest_testingid' => $examtest_testing->id
            ]
        ];
        $event = \examtest_testing\event\attempt_reviewed::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\attempt_reviewed', $event);
        $this->assertEquals(\context_module::instance($examtest_testing->cmid), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the attempt summary viewed event.
     *
     * There is no external API for viewing the attempt summary, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_attempt_summary_viewed(): void {
        $this->resetAfterTest();

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);

        $params = [
            'objectid' => 1,
            'relateduserid' => 2,
            'courseid' => $course->id,
            'context' => \context_module::instance($examtest_testing->cmid),
            'other' => [
                'examtest_testingid' => $examtest_testing->id
            ]
        ];
        $event = \examtest_testing\event\attempt_summary_viewed::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\attempt_summary_viewed', $event);
        $this->assertEquals(\context_module::instance($examtest_testing->cmid), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the user override created event.
     *
     * There is no external API for creating a user override, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_user_override_created(): void {
        $this->resetAfterTest();

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);

        $params = [
            'objectid' => 1,
            'relateduserid' => 2,
            'context' => \context_module::instance($examtest_testing->cmid),
            'other' => [
                'examtest_testingid' => $examtest_testing->id
            ]
        ];
        $event = \examtest_testing\event\user_override_created::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\user_override_created', $event);
        $this->assertEquals(\context_module::instance($examtest_testing->cmid), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the group override created event.
     *
     * There is no external API for creating a group override, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_group_override_created(): void {
        $this->resetAfterTest();

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);

        $params = [
            'objectid' => 1,
            'context' => \context_module::instance($examtest_testing->cmid),
            'other' => [
                'examtest_testingid' => $examtest_testing->id,
                'groupid' => 2
            ]
        ];
        $event = \examtest_testing\event\group_override_created::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\group_override_created', $event);
        $this->assertEquals(\context_module::instance($examtest_testing->cmid), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the user override updated event.
     *
     * There is no external API for updating a user override, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_user_override_updated(): void {
        $this->resetAfterTest();

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);

        $params = [
            'objectid' => 1,
            'relateduserid' => 2,
            'context' => \context_module::instance($examtest_testing->cmid),
            'other' => [
                'examtest_testingid' => $examtest_testing->id
            ]
        ];
        $event = \examtest_testing\event\user_override_updated::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\user_override_updated', $event);
        $this->assertEquals(\context_module::instance($examtest_testing->cmid), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the group override updated event.
     *
     * There is no external API for updating a group override, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_group_override_updated(): void {
        $this->resetAfterTest();

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);

        $params = [
            'objectid' => 1,
            'context' => \context_module::instance($examtest_testing->cmid),
            'other' => [
                'examtest_testingid' => $examtest_testing->id,
                'groupid' => 2
            ]
        ];
        $event = \examtest_testing\event\group_override_updated::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\group_override_updated', $event);
        $this->assertEquals(\context_module::instance($examtest_testing->cmid), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the user override deleted event.
     */
    public function test_user_override_deleted(): void {
        global $DB;

        $this->resetAfterTest();

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);
        $examtest_testingsettings = examtest_testing_settings::create($examtest_testing->id);

        // Create an override.
        $override = new \stdClass();
        $override->examtest_testing = $examtest_testing->id;
        $override->userid = 2;
        $override->id = $DB->insert_record('examtest_testing_overrides', $override);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $examtest_testingsettings->get_override_manager()->delete_overrides(overrides: [$override]);
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\user_override_deleted', $event);
        $this->assertEquals(\context_module::instance($examtest_testing->cmid), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the group override deleted event.
     */
    public function test_group_override_deleted(): void {
        global $DB;

        $this->resetAfterTest();

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);
        $examtest_testingsettings = examtest_testing_settings::create($examtest_testing->id);

        // Create an override.
        $override = new \stdClass();
        $override->examtest_testing = $examtest_testing->id;
        $override->groupid = 2;
        $override->id = $DB->insert_record('examtest_testing_overrides', $override);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $examtest_testingsettings->get_override_manager()->delete_overrides(overrides: [$override]);
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\group_override_deleted', $event);
        $this->assertEquals(\context_module::instance($examtest_testing->cmid), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the attempt viewed event.
     *
     * There is no external API for continuing an attempt, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_attempt_viewed(): void {
        $this->resetAfterTest();

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);

        $params = [
            'objectid' => 1,
            'relateduserid' => 2,
            'courseid' => $course->id,
            'context' => \context_module::instance($examtest_testing->cmid),
            'other' => [
                'examtest_testingid' => $examtest_testing->id,
                'page' => 0
            ]
        ];
        $event = \examtest_testing\event\attempt_viewed::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\attempt_viewed', $event);
        $this->assertEquals(\context_module::instance($examtest_testing->cmid), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the attempt previewed event.
     */
    public function test_attempt_preview_started(): void {
        $examtest_testingobj = $this->prepare_examtest_testing();

        $quba = \question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
        $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);

        $timenow = time();
        $attempt = examtest_testing_create_attempt($examtest_testingobj, 1, false, $timenow, true);
        examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, 1, $timenow);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        examtest_testing_attempt_save_started($examtest_testingobj, $quba, $attempt);
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\attempt_preview_started', $event);
        $this->assertEquals(\context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the question manually graded event.
     *
     * There is no external API for manually grading a question, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_question_manually_graded(): void {
        list($examtest_testingobj, $quba, $attempt) = $this->prepare_examtest_testing_data();

        $params = [
            'objectid' => 1,
            'courseid' => $examtest_testingobj->get_courseid(),
            'context' => \context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $examtest_testingobj->get_examtest_testingid(),
                'attemptid' => 2,
                'slot' => 3
            ]
        ];
        $event = \examtest_testing\event\question_manually_graded::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\question_manually_graded', $event);
        $this->assertEquals(\context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the attempt regraded event.
     *
     * There is no external API for regrading attempts, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_attempt_regraded(): void {
        $this->resetAfterTest();

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);

        $params = [
            'objectid' => 1,
            'relateduserid' => 2,
            'courseid' => $course->id,
            'context' => \context_module::instance($examtest_testing->cmid),
            'other' => [
                'examtest_testingid' => $examtest_testing->id
            ]
        ];
        $event = \examtest_testing\event\attempt_regraded::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\attempt_regraded', $event);
        $this->assertEquals(\context_module::instance($examtest_testing->cmid), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the attempt notify manual graded event.
     * There is no external API for notification email when manual grading of user's attempt is completed,
     * so the unit test will simply create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_attempt_manual_grading_completed(): void {
        $this->resetAfterTest();
        list($examtest_testingobj, $quba, $attempt) = $this->prepare_examtest_testing_data();
        $attemptobj = examtest_testing_attempt::create($attempt->id);

        $params = [
            'objectid' => $attemptobj->get_attemptid(),
            'relateduserid' => $attemptobj->get_userid(),
            'courseid' => $attemptobj->get_course()->id,
            'context' => \context_module::instance($attemptobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $attemptobj->get_examtest_testingid()
            ]
        ];
        $event = \examtest_testing\event\attempt_manual_grading_completed::create($params);

        // Catch the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $sink->close();

        // Validate the event.
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertInstanceOf('\examtest_testing\event\attempt_manual_grading_completed', $event);
        $this->assertEquals('examtest_testing_attempts', $event->objecttable);
        $this->assertEquals($examtest_testingobj->get_context(), $event->get_context());
        $this->assertEquals($attempt->userid, $event->relateduserid);
        $this->assertNotEmpty($event->get_description());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the page break created event.
     *
     * There is no external API for creating page break, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_page_break_created(): void {
        $examtest_testingobj = $this->prepare_examtest_testing();

        $params = [
            'objectid' => 1,
            'context' => context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $examtest_testingobj->get_examtest_testingid(),
                'slotnumber' => 3,
            ]
        ];
        $event = \examtest_testing\event\page_break_created::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\page_break_created', $event);
        $this->assertEquals(context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the page break deleted event.
     *
     * There is no external API for deleting page break, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_page_deleted_created(): void {
        $examtest_testingobj = $this->prepare_examtest_testing();

        $params = [
            'objectid' => 1,
            'context' => context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $examtest_testingobj->get_examtest_testingid(),
                'slotnumber' => 3,
            ]
        ];
        $event = \examtest_testing\event\page_break_deleted::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\page_break_deleted', $event);
        $this->assertEquals(context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the examtest_testing grade updated event.
     *
     * There is no external API for updating examtest_testing grade, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_examtest_testing_grade_updated(): void {
        $examtest_testingobj = $this->prepare_examtest_testing();

        $params = [
            'objectid' => $examtest_testingobj->get_examtest_testingid(),
            'context' => context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'oldgrade' => 1,
                'newgrade' => 3,
            ]
        ];
        $event = \examtest_testing\event\examtest_testing_grade_updated::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\examtest_testing_grade_updated', $event);
        $this->assertEquals(context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the examtest_testing re-paginated event.
     *
     * There is no external API for re-paginating examtest_testing, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_examtest_testing_repaginated(): void {
        $examtest_testingobj = $this->prepare_examtest_testing();

        $params = [
            'objectid' => $examtest_testingobj->get_examtest_testingid(),
            'context' => context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'slotsperpage' => 3,
            ]
        ];
        $event = \examtest_testing\event\examtest_testing_repaginated::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\examtest_testing_repaginated', $event);
        $this->assertEquals(context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the section break created event.
     *
     * There is no external API for creating section break, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_section_break_created(): void {
        $examtest_testingobj = $this->prepare_examtest_testing();

        $params = [
            'objectid' => 1,
            'context' => context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $examtest_testingobj->get_examtest_testingid(),
                'firstslotid' => 1,
                'firstslotnumber' => 2,
                'title' => 'New title'
            ]
        ];
        $event = \examtest_testing\event\section_break_created::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\section_break_created', $event);
        $this->assertEquals(context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertStringContainsString($params['other']['title'], $event->get_description());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the section break deleted event.
     *
     * There is no external API for deleting section break, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_section_break_deleted(): void {
        $examtest_testingobj = $this->prepare_examtest_testing();

        $params = [
            'objectid' => 1,
            'context' => context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $examtest_testingobj->get_examtest_testingid(),
                'firstslotid' => 1,
                'firstslotnumber' => 2
            ]
        ];
        $event = \examtest_testing\event\section_break_deleted::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\section_break_deleted', $event);
        $this->assertEquals(context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the section shuffle updated event.
     *
     * There is no external API for updating section shuffle, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_section_shuffle_updated(): void {
        $examtest_testingobj = $this->prepare_examtest_testing();

        $params = [
            'objectid' => 1,
            'context' => context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $examtest_testingobj->get_examtest_testingid(),
                'firstslotnumber' => 2,
                'shuffle' => true
            ]
        ];
        $event = \examtest_testing\event\section_shuffle_updated::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\section_shuffle_updated', $event);
        $this->assertEquals(context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the section title updated event.
     *
     * There is no external API for updating section title, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_section_title_updated(): void {
        $examtest_testingobj = $this->prepare_examtest_testing();

        $params = [
            'objectid' => 1,
            'context' => context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $examtest_testingobj->get_examtest_testingid(),
                'firstslotid' => 1,
                'firstslotnumber' => 2,
                'newtitle' => 'New title'
            ]
        ];
        $event = \examtest_testing\event\section_title_updated::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\section_title_updated', $event);
        $this->assertEquals(context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertStringContainsString($params['other']['newtitle'], $event->get_description());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the slot created event.
     *
     * There is no external API for creating slot, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_slot_created(): void {
        $examtest_testingobj = $this->prepare_examtest_testing();

        $params = [
            'objectid' => 1,
            'context' => context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $examtest_testingobj->get_examtest_testingid(),
                'slotnumber' => 1,
                'page' => 1
            ]
        ];
        $event = \examtest_testing\event\slot_created::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\slot_created', $event);
        $this->assertEquals(context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the slot deleted event.
     *
     * There is no external API for deleting slot, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_slot_deleted(): void {
        $examtest_testingobj = $this->prepare_examtest_testing();

        $params = [
            'objectid' => 1,
            'context' => context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $examtest_testingobj->get_examtest_testingid(),
                'slotnumber' => 1,
            ]
        ];
        $event = \examtest_testing\event\slot_deleted::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\slot_deleted', $event);
        $this->assertEquals(context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the slot mark updated event.
     *
     * There is no external API for updating slot mark, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_slot_mark_updated(): void {
        $examtest_testingobj = $this->prepare_examtest_testing();

        $params = [
            'objectid' => 1,
            'context' => context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $examtest_testingobj->get_examtest_testingid(),
                'previousmaxmark' => 1,
                'newmaxmark' => 2,
            ]
        ];
        $event = \examtest_testing\event\slot_mark_updated::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\slot_mark_updated', $event);
        $this->assertEquals($examtest_testingobj->get_context(), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test examtest_testing_grade_item_created.
     *
     * @covers \examtest_testing\event\examtest_testing_grade_item_created
     */
    public function test_examtest_testing_grade_item_created(): void {
        global $USER;

        $examtest_testingobj = $this->prepare_examtest_testing();
        $stucture = $examtest_testingobj->get_structure();

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $stucture->create_grade_item((object) ['examtest_testingid' => $examtest_testingobj->get_examtest_testingid(), 'name' => 'Test']);
        $events = $sink->get_events();
        /** @var slot_grade_item_updated $event */
        $event = reset($events);

        // Check that the event data is valid.
        $stucture = $examtest_testingobj->get_structure();
        $gradeitem = array_values($stucture->get_grade_items())[0];
        $this->assertInstanceOf(examtest_testing_grade_item_created::class, $event);
        $this->assertEquals($examtest_testingobj->get_context(), $event->get_context());
        $this->assertEventContextNotUsed($event);
        $this->assertEquals(new \moodle_url('/mod/exam/test/testing/editgrading.php', ['cmid' => $examtest_testingobj->get_cmid()]),
            $event->get_url());
        $this->assertEquals("The user with id '$USER->id' created examtest_testing grade item with id '$gradeitem->id' " .
            "for the examtest_testing with course module id '{$examtest_testingobj->get_cmid()}'.",
            $event->get_description());
    }

    /**
     * Test examtest_testing_grade_item_updated.
     *
     * @covers \examtest_testing\event\examtest_testing_grade_item_updated
     */
    public function test_examtest_testing_grade_item_updated(): void {
        global $USER;

        $examtest_testingobj = $this->prepare_examtest_testing();
        /** @var \examtest_testing_generator $examtest_testinggenerator */
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');
        $gradeitem = $examtest_testinggenerator->create_grade_item(
            ['examtest_testingid' => $examtest_testingobj->get_examtest_testingid(), 'name' => 'Awesomeness!']);
        $stucture = $examtest_testingobj->get_structure();

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $stucture->update_grade_item((object) ['id' => $gradeitem->id, 'name' => 'Test']);
        $events = $sink->get_events();
        /** @var slot_grade_item_updated $event */
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf(examtest_testing_grade_item_updated::class, $event);
        $this->assertEquals($examtest_testingobj->get_context(), $event->get_context());
        $this->assertEventContextNotUsed($event);
        $this->assertEquals(new \moodle_url('/mod/exam/test/testing/editgrading.php', ['cmid' => $examtest_testingobj->get_cmid()]),
            $event->get_url());
        $this->assertEquals("The user with id '$USER->id' updated examtest_testing grade item with id '$gradeitem->id' " .
            "for the examtest_testing with course module id '{$examtest_testingobj->get_cmid()}'.",
            $event->get_description());
    }

    /**
     * Test examtest_testing_grade_item_deleted.
     *
     * @covers \examtest_testing\event\examtest_testing_grade_item_deleted
     */
    public function test_examtest_testing_grade_item_deleted(): void {
        global $USER;

        $examtest_testingobj = $this->prepare_examtest_testing();
        /** @var \examtest_testing_generator $examtest_testinggenerator */
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');
        $gradeitem = $examtest_testinggenerator->create_grade_item(
            ['examtest_testingid' => $examtest_testingobj->get_examtest_testingid(), 'name' => 'Awesomeness!']);
        $stucture = $examtest_testingobj->get_structure();

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $stucture->delete_grade_item($gradeitem->id);
        $events = $sink->get_events();
        /** @var slot_grade_item_updated $event */
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf(examtest_testing_grade_item_deleted::class, $event);
        $this->assertEquals($examtest_testingobj->get_context(), $event->get_context());
        $this->assertEventContextNotUsed($event);
        $this->assertEquals(new \moodle_url('/mod/exam/test/testing/editgrading.php', ['cmid' => $examtest_testingobj->get_cmid()]),
            $event->get_url());
        $this->assertEquals("The user with id '$USER->id' deleted examtest_testing grade item with id '$gradeitem->id' " .
            "for the examtest_testing with course module id '{$examtest_testingobj->get_cmid()}'.",
            $event->get_description());
    }

    /**
     * Test slot_grade_item_updated.
     *
     * @covers \examtest_testing\event\slot_grade_item_updated
     */
    public function test_slot_grade_item_updated(): void {
        global $USER;

        $examtest_testingobj = $this->prepare_examtest_testing();
        /** @var \examtest_testing_generator $examtest_testinggenerator */
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');
        $gradeitem = $examtest_testinggenerator->create_grade_item(
            ['examtest_testingid' => $examtest_testingobj->get_examtest_testingid(), 'name' => 'Awesomeness!']);
        $stucture = $examtest_testingobj->get_structure();
        $slot = $stucture->get_slot_by_number(1);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $stucture->update_slot_grade_item($slot, $gradeitem->id);
        $events = $sink->get_events();
        /** @var slot_grade_item_updated $event */
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf(slot_grade_item_updated::class, $event);
        $this->assertEquals($examtest_testingobj->get_context(), $event->get_context());
        $this->assertEventContextNotUsed($event);
        $this->assertEquals(new \moodle_url('/mod/exam/test/testing/editgrading.php', ['cmid' => $examtest_testingobj->get_cmid()]),
            $event->get_url());
        $this->assertEquals("The user with id '$USER->id' updated the slot with id '{$slot->id}' " .
            "belonging to the examtest_testing with course module id '{$examtest_testingobj->get_cmid()}'. " .
            "The grade item this slot contributes to was changed from '' to '$gradeitem->id'.",
            $event->get_description());

        // Check nothing logged if the value is not changed.
        $sink = $this->redirectEvents();
        $stucture->update_slot_grade_item($slot, $gradeitem->id);
        $events = $sink->get_events();
        $this->assertCount(0, $events);
    }

    /**
     * Test the slot moved event.
     *
     * There is no external API for moving slot, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_slot_moved(): void {
        $examtest_testingobj = $this->prepare_examtest_testing();

        $params = [
            'objectid' => 1,
            'context' => context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $examtest_testingobj->get_examtest_testingid(),
                'previousslotnumber' => 1,
                'afterslotnumber' => 2,
                'page' => 1
            ]
        ];
        $event = \examtest_testing\event\slot_moved::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\slot_moved', $event);
        $this->assertEquals(context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test the slot require previous updated event.
     *
     * There is no external API for updating slot require previous option, so the unit test will simply
     * create and trigger the event and ensure the event data is returned as expected.
     */
    public function test_slot_requireprevious_updated(): void {
        $examtest_testingobj = $this->prepare_examtest_testing();

        $params = [
            'objectid' => 1,
            'context' => context_module::instance($examtest_testingobj->get_cmid()),
            'other' => [
                'examtest_testingid' => $examtest_testingobj->get_examtest_testingid(),
                'requireprevious' => true
            ]
        ];
        $event = \examtest_testing\event\slot_requireprevious_updated::create($params);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $event = reset($events);

        // Check that the event data is valid.
        $this->assertInstanceOf('\examtest_testing\event\slot_requireprevious_updated', $event);
        $this->assertEquals(context_module::instance($examtest_testingobj->get_cmid()), $event->get_context());
        $this->assertEventContextNotUsed($event);
    }
}
