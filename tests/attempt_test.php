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

namespace examtest_testing;

use core_question\local\bank\condition;
use core_question\local\bank\question_version_status;
use core_question_generator;
use examtest_testing_generator;
use question_engine;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

/**
 * Tests for the examtest_testing_attempt class.
 *
 * @package   examtest_testing
 * @category  test
 * @copyright 2014 Tim Hunt
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \examtest_testing\examtest_testing_attempt
 */
class attempt_test extends \advanced_testcase {

    /**
     * Create examtest_testing and attempt data with layout.
     *
     * @param string $layout layout to set. Like examtest_testing attempt.layout. E.g. '1,2,0,3,4,0,'.
     * @param string $navmethod examtest_testing navigation method (defaults to free)
     * @return examtest_testing_attempt the new examtest_testing_attempt object
     */
    protected function create_examtest_testing_and_attempt_with_layout($layout, $navmethod = EXAMTEST_TESTING_NAVMETHOD_FREE) {
        $this->resetAfterTest(true);

        // Make a user to do the examtest_testing.
        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        // Make a examtest_testing.
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');
        $examtest_testing = $examtest_testinggenerator->create_instance(['course' => $course->id,
            'grade' => 100.0, 'sumgrades' => 2, 'navmethod' => $navmethod]);

        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id, $user->id);

        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $questiongenerator->create_question_category();

        $page = 1;
        foreach (explode(',', $layout) as $slot) {
            if ($slot == 0) {
                $page += 1;
                continue;
            }

            $question = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);
            examtest_testing_add_examtest_testing_question($question->id, $examtest_testing, $page);
        }

        $attempt = examtest_testing_prepare_and_start_new_attempt($examtest_testingobj, 1, null, false, [], [], $user->id);
        return examtest_testing_attempt::create($attempt->id);
    }

    public function test_attempt_url(): void {
        $attempt = $this->create_examtest_testing_and_attempt_with_layout('1,2,0,3,4,0,5,6,0');

        $attemptid = $attempt->get_attempt()->id;
        $cmid = $attempt->get_cmid();
        $url = '/mod/exam/test/testing/attempt.php';
        $params = ['attempt' => $attemptid, 'cmid' => $cmid, 'page' => 2];

        $this->assertEquals(new \moodle_url($url, $params), $attempt->attempt_url(null, 2));

        $params['page'] = 1;
        $this->assertEquals(new \moodle_url($url, $params), $attempt->attempt_url(3));

        $questionattempt = $attempt->get_question_attempt(4);
        $expecteanchor = $questionattempt->get_outer_question_div_unique_id();
        $this->assertEquals(new \moodle_url($url, $params, $expecteanchor), $attempt->attempt_url(4));

        $questionattempt = $attempt->get_question_attempt(3);
        $expecteanchor = '#' . $questionattempt->get_outer_question_div_unique_id();
        $this->assertEquals(new \moodle_url('#'), $attempt->attempt_url(null, 2, 2));
        $this->assertEquals(new \moodle_url($expecteanchor), $attempt->attempt_url(3, -1, 1));

        $questionattempt = $attempt->get_question_attempt(4);
        $expecteanchor = $questionattempt->get_outer_question_div_unique_id();
        $this->assertEquals(new \moodle_url(null, null, $expecteanchor, null), $attempt->attempt_url(4, -1, 1));

        // Summary page.
        $url = '/mod/exam/test/testing/summary.php';
        unset($params['page']);
        $this->assertEquals(new \moodle_url($url, $params), $attempt->summary_url());

        // Review page.
        $url = '/mod/exam/test/testing/review.php';
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url());

        $params['page'] = 1;
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(3, -1, false));
        $this->assertEquals(new \moodle_url($url, $params, $expecteanchor), $attempt->review_url(4, -1, false));

        unset($params['page']);
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(null, 2, true));
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(1, -1, true));

        $params['page'] = 2;
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(null, 2, false));
        unset($params['page']);

        $params['showall'] = 0;
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(null, 0, false));
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(1, -1, false));

        $params['page'] = 1;
        unset($params['showall']);
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(3, -1, false));

        $params['page'] = 2;
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(null, 2));
        $this->assertEquals(new \moodle_url('#'), $attempt->review_url(null, -1, null, 0));

        $questionattempt = $attempt->get_question_attempt(3);
        $expecteanchor = '#' . $questionattempt->get_outer_question_div_unique_id();
        $this->assertEquals(new \moodle_url($expecteanchor), $attempt->review_url(3, -1, null, 0));

        $questionattempt = $attempt->get_question_attempt(4);
        $expecteanchor = '#' . $questionattempt->get_outer_question_div_unique_id();
        $this->assertEquals(new \moodle_url($expecteanchor), $attempt->review_url(4, -1, null, 0));
        $this->assertEquals(new \moodle_url('#'), $attempt->review_url(null, 2, true, 0));

        $questionattempt = $attempt->get_question_attempt(1);
        $expecteanchor = '#' . $questionattempt->get_outer_question_div_unique_id();
        $this->assertEquals(new \moodle_url($expecteanchor), $attempt->review_url(1, -1, true, 0));
        $this->assertEquals(new \moodle_url($expecteanchor), $attempt->review_url(1, -1, false, 0));
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(null, 2, false, 0));
        $this->assertEquals(new \moodle_url('#'), $attempt->review_url(null, 0, false, 0));

        $params['page'] = 1;
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(3, -1, false, 0));

        // Setup another attempt.
        $attempt = $this->create_examtest_testing_and_attempt_with_layout(
            '1,2,3,4,5,6,7,8,9,10,0,11,12,13,14,15,16,17,18,19,20,0,' .
            '21,22,23,24,25,26,27,28,29,30,0,31,32,33,34,35,36,37,38,39,40,0,' .
            '41,42,43,44,45,46,47,48,49,50,0,51,52,53,54,55,56,57,58,59,60,0');

        $attemptid = $attempt->get_attempt()->id;
        $cmid = $attempt->get_cmid();
        $params = ['attempt' => $attemptid, 'cmid' => $cmid];
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url());

        $params['page'] = 2;
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(null, 2));

        $params['page'] = 1;
        unset($params['showall']);
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(11, -1, false));

        $questionattempt = $attempt->get_question_attempt(12);
        $expecteanchor = $questionattempt->get_outer_question_div_unique_id();
        $this->assertEquals(new \moodle_url($url, $params, $expecteanchor), $attempt->review_url(12, -1, false));

        $params['showall'] = 1;
        unset($params['page']);
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(null, 2, true));

        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(1, -1, true));
        $params['page'] = 2;
        unset($params['showall']);
        $this->assertEquals(new \moodle_url($url, $params),  $attempt->review_url(null, 2, false));
        unset($params['page']);
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(null, 0, false));
        $params['page'] = 1;
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(11, -1, false));
        $this->assertEquals(new \moodle_url($url, $params, $expecteanchor), $attempt->review_url(12, -1, false));
        $params['page'] = 2;
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(null, 2));
        $this->assertEquals(new \moodle_url('#'), $attempt->review_url(null, -1, null, 0));

        $questionattempt = $attempt->get_question_attempt(3);
        $expecteanchor = $questionattempt->get_outer_question_div_unique_id();
        $this->assertEquals(new \moodle_url(null, null, $expecteanchor), $attempt->review_url(3, -1, null, 0));

        $questionattempt = $attempt->get_question_attempt(4);
        $expecteanchor = $questionattempt->get_outer_question_div_unique_id();
        $this->assertEquals(new \moodle_url(null, null, $expecteanchor), $attempt->review_url(4, -1, null, 0));

        $questionattempt = $attempt->get_question_attempt(1);
        $expecteanchor = '#' . $questionattempt->get_outer_question_div_unique_id();
        $this->assertEquals(new \moodle_url($expecteanchor), $attempt->review_url(1, -1, true, 0));
        $this->assertEquals(new \moodle_url('#'), $attempt->review_url(null, 2, true, 0));

        $params['page'] = 2;
        $questionattempt = $attempt->get_question_attempt(1);
        $expecteanchor = '#' . $questionattempt->get_outer_question_div_unique_id();
        $this->assertEquals(new \moodle_url($expecteanchor), $attempt->review_url(1, -1, false, 0));
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(null, 2, false, 0));
        $this->assertEquals(new \moodle_url('#'), $attempt->review_url(null, 0, false, 0));

        $params['page'] = 1;
        $this->assertEquals(new \moodle_url($url, $params), $attempt->review_url(11, -1, false, 0));
    }

    /**
     * Tests attempt page titles when all questions are on a single page.
     */
    public function test_attempt_titles_single(): void {
        $attempt = $this->create_examtest_testing_and_attempt_with_layout('1,2,0');

        // Attempt page.
        $this->assertEquals('examtest_testing 1', $attempt->attempt_page_title(0));

        // Summary page.
        $this->assertEquals('examtest_testing 1: Attempt summary', $attempt->summary_page_title());

        // Review page.
        $this->assertEquals('examtest_testing 1: Attempt review', $attempt->review_page_title(0));
    }

    /**
     * Tests attempt page titles when questions are on multiple pages, but are reviewed on a single page.
     */
    public function test_attempt_titles_multiple_single(): void {
        $attempt = $this->create_examtest_testing_and_attempt_with_layout('1,2,0,3,4,0,5,6,0');

        // Attempt page.
        $this->assertEquals('examtest_testing 1 (page 1 of 3)', $attempt->attempt_page_title(0));
        $this->assertEquals('examtest_testing 1 (page 2 of 3)', $attempt->attempt_page_title(1));
        $this->assertEquals('examtest_testing 1 (page 3 of 3)', $attempt->attempt_page_title(2));

        // Summary page.
        $this->assertEquals('examtest_testing 1: Attempt summary', $attempt->summary_page_title());

        // Review page.
        $this->assertEquals('examtest_testing 1: Attempt review', $attempt->review_page_title(0, true));
    }

    /**
     * Tests attempt page titles when questions are on multiple pages, and they are reviewed on multiple pages as well.
     */
    public function test_attempt_titles_multiple_multiple(): void {
        $attempt = $this->create_examtest_testing_and_attempt_with_layout(
                '1,2,3,4,5,6,7,8,9,10,0,11,12,13,14,15,16,17,18,19,20,0,' .
                '21,22,23,24,25,26,27,28,29,30,0,31,32,33,34,35,36,37,38,39,40,0,' .
                '41,42,43,44,45,46,47,48,49,50,0,51,52,53,54,55,56,57,58,59,60,0');

        // Attempt page.
        $this->assertEquals('examtest_testing 1 (page 1 of 6)', $attempt->attempt_page_title(0));
        $this->assertEquals('examtest_testing 1 (page 2 of 6)', $attempt->attempt_page_title(1));
        $this->assertEquals('examtest_testing 1 (page 6 of 6)', $attempt->attempt_page_title(5));

        // Summary page.
        $this->assertEquals('examtest_testing 1: Attempt summary', $attempt->summary_page_title());

        // Review page.
        $this->assertEquals('examtest_testing 1: Attempt review (page 1 of 6)', $attempt->review_page_title(0));
        $this->assertEquals('examtest_testing 1: Attempt review (page 2 of 6)', $attempt->review_page_title(1));
        $this->assertEquals('examtest_testing 1: Attempt review (page 6 of 6)', $attempt->review_page_title(5));

        // When all questions are shown.
        $this->assertEquals('examtest_testing 1: Attempt review', $attempt->review_page_title(0, true));
        $this->assertEquals('examtest_testing 1: Attempt review', $attempt->review_page_title(1, true));
    }

    public function test_is_participant(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $student2 = $this->getDataGenerator()->create_and_enrol($course, 'student', [], 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $examtest_testing = $this->getDataGenerator()->create_module('examtest_testing', ['course' => $course->id]);
        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id);

        // Login as student.
        $this->setUser($student);
        // Convert to a lesson object.
        $this->assertEquals(true, $examtest_testingobj->is_participant($student->id),
            'Student is enrolled, active and can participate');

        // Login as student2.
        $this->setUser($student2);
        $this->assertEquals(false, $examtest_testingobj->is_participant($student2->id),
            'Student is enrolled, suspended and can NOT participate');

        // Login as an admin.
        $this->setAdminUser();
        $this->assertEquals(false, $examtest_testingobj->is_participant($USER->id),
            'Admin is not enrolled and can NOT participate');

        $this->getDataGenerator()->enrol_user(2, $course->id);
        $this->assertEquals(true, $examtest_testingobj->is_participant($USER->id),
            'Admin is enrolled and can participate');

        $this->getDataGenerator()->enrol_user(2, $course->id, [], 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $this->assertEquals(true, $examtest_testingobj->is_participant($USER->id),
            'Admin is enrolled, suspended and can participate');
    }

    /**
     * Test examtest_testing_prepare_and_start_new_attempt function
     */
    public function test_examtest_testing_prepare_and_start_new_attempt(): void {
        global $USER;
        $this->resetAfterTest();

        // Create course.
        $course = $this->getDataGenerator()->create_course();
        // Create students.
        $student1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $student2 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        // Create examtest_testing.
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');
        $examtest_testing = $examtest_testinggenerator->create_instance(['course' => $course->id, 'grade' => 100.0, 'sumgrades' => 2, 'layout' => '1,0']);
        // Create question and add it to examtest_testing.
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $questiongenerator->create_question_category();
        $question = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);
        examtest_testing_add_examtest_testing_question($question->id, $examtest_testing, 1);

        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id);

        // Login as student1.
        $this->setUser($student1);
        // Create attempt for student1.
        $attempt = examtest_testing_prepare_and_start_new_attempt($examtest_testingobj, 1, null, false, [], []);
        $this->assertEquals($student1->id, $attempt->userid);
        $this->assertEquals(0, $attempt->preview);

        // Login as student2.
        $this->setUser($student2);
        // Create attempt for student2.
        $attempt = examtest_testing_prepare_and_start_new_attempt($examtest_testingobj, 1, null, false, [], []);
        $this->assertEquals($student2->id, $attempt->userid);
        $this->assertEquals(0, $attempt->preview);

        // Login as admin.
        $this->setAdminUser();
        // Create attempt for student1.
        $attempt = examtest_testing_prepare_and_start_new_attempt($examtest_testingobj, 2, null, false, [], [], $student1->id);
        $this->assertEquals($student1->id, $attempt->userid);
        $this->assertEquals(0, $attempt->preview);
        $student1attempt = $attempt; // Save for extra verification below.
        // Create attempt for student2.
        $attempt = examtest_testing_prepare_and_start_new_attempt($examtest_testingobj, 2, null, false, [], [], $student2->id);
        $this->assertEquals($student2->id, $attempt->userid);
        $this->assertEquals(0, $attempt->preview);
        // Create attempt for user id that the same with current $USER->id.
        $attempt = examtest_testing_prepare_and_start_new_attempt($examtest_testingobj, 2, null, false, [], [], $USER->id);
        $this->assertEquals($USER->id, $attempt->userid);
        $this->assertEquals(1, $attempt->preview);

        // Check that the userid stored in the first step is the user the attempt is for,
        // not the user who triggered the creation.
        $quba = question_engine::load_questions_usage_by_activity($student1attempt->uniqueid);
        $step = $quba->get_question_attempt(1)->get_step(0);
        $this->assertEquals($student1->id, $step->get_user_id());
    }

    /**
     * Test examtest_testing_prepare_and_start_new_attempt function
     */
    public function test_examtest_testing_prepare_and_start_new_attempt_random_draft(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        // Create course.
        $course = $this->getDataGenerator()->create_course();
        // Create examtest_testing.
        /** @var examtest_testing_generator $examtest_testinggenerator */
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');
        $examtest_testing = $examtest_testinggenerator->create_instance(['course' => $course->id]);

        // Create question with 2 versions. V1 ready. V2 draft.
        /** @var core_question_generator $questiongenerator */
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category();
        $question = $questiongenerator->create_question('shortanswer', null,
                ['questiontext' => 'V1', 'category' => $category->id]);
        $questiongenerator->update_question($question, null,
                ['questiontext' => 'V2', 'status' => question_version_status::QUESTION_STATUS_DRAFT]);

        // Add a random question form that category.
        $filtercondition = [
            'filter' => [
                'category' => [
                    'jointype' => condition::JOINTYPE_DEFAULT,
                    'values' => [$category->id],
                    'filteroptions' => ['includesubcategories' => false],
                ],
            ],
        ];
        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id);
        $examtest_testingobj->get_structure()->add_random_questions(1, 1, $filtercondition);
        $examtest_testingobj->get_grade_calculator()->recompute_examtest_testing_sumgrades();

        // Create an attempt.
        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id);
        $attempt = examtest_testing_prepare_and_start_new_attempt($examtest_testingobj, 1, null);
        $this->assertEquals(1, $attempt->preview);
    }

    /**
     * Test check_page_access function
     * @covers \examtest_testing_attempt::check_page_access
     */
    public function test_check_page_access(): void {
        $timenow = time();

        // Free navigation.
        $attempt = $this->create_examtest_testing_and_attempt_with_layout('1,0,2,0,3,0,4,0,5,0', EXAMTEST_TESTING_NAVMETHOD_FREE);

        // Check access.
        $this->assertTrue($attempt->check_page_access(4));
        $this->assertTrue($attempt->check_page_access(3));
        $this->assertTrue($attempt->check_page_access(2));
        $this->assertTrue($attempt->check_page_access(1));
        $this->assertTrue($attempt->check_page_access(0));
        $this->assertTrue($attempt->check_page_access(2));

        // Access page 2.
        $attempt->set_currentpage(2);
        $attempt = examtest_testing_attempt::create($attempt->get_attempt()->id);

        // Check access.
        $this->assertTrue($attempt->check_page_access(0));
        $this->assertTrue($attempt->check_page_access(1));
        $this->assertTrue($attempt->check_page_access(2));
        $this->assertTrue($attempt->check_page_access(3));
        $this->assertTrue($attempt->check_page_access(4));

        // Sequential navigation.
        $attempt = $this->create_examtest_testing_and_attempt_with_layout('1,0,2,0,3,0,4,0,5,0', EXAMTEST_TESTING_NAVMETHOD_SEQ);

        // Check access.
        $this->assertTrue($attempt->check_page_access(0));
        $this->assertTrue($attempt->check_page_access(1));
        $this->assertFalse($attempt->check_page_access(2));
        $this->assertFalse($attempt->check_page_access(3));
        $this->assertFalse($attempt->check_page_access(4));

        // Access page 1.
        $attempt->set_currentpage(1);
        $attempt = examtest_testing_attempt::create($attempt->get_attempt()->id);
        $this->assertTrue($attempt->check_page_access(1));

        // Access page 2.
        $attempt->set_currentpage(2);
        $attempt = examtest_testing_attempt::create($attempt->get_attempt()->id);
        $this->assertTrue($attempt->check_page_access(2));

        $this->assertTrue($attempt->check_page_access(3));
        $this->assertFalse($attempt->check_page_access(4));
        $this->assertFalse($attempt->check_page_access(1));
    }

    /**
     * Starting a new attempt with a question in draft status should throw an exception.
     *
     * @covers ::examtest_testing_start_new_attempt()
     * @return void
     */
    public function test_start_new_attempt_with_draft(): void {
        $this->resetAfterTest();

        // Create course.
        $course = $this->getDataGenerator()->create_course();
        // Create students.
        $student1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $student2 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        // Create examtest_testing.
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');
        $examtest_testing = $examtest_testinggenerator->create_instance(['course' => $course->id, 'grade' => 100.0, 'sumgrades' => 2, 'layout' => '1,0']);
        // Create question and add it to examtest_testing.
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $questiongenerator->create_question_category();
        $question = $questiongenerator->create_question('shortanswer', null,
                ['category' => $cat->id, 'status' => question_version_status::QUESTION_STATUS_DRAFT]);
        examtest_testing_add_examtest_testing_question($question->id, $examtest_testing, 1);

        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id);
        $quba = question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
        $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);
        $attempt = examtest_testing_create_attempt($examtest_testingobj, 1, false, time(), false, $student1->id);

        $this->expectExceptionObject(new \moodle_exception('questiondraftonly', 'examtest_testing', '', $question->name));
        examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, 1, time());
    }

    /**
     * Starting a new attempt built on last with a question in draft status should throw an exception.
     *
     * @covers ::examtest_testing_start_attempt_built_on_last()
     * @return void
     */
    public function test_examtest_testing_start_attempt_built_on_last_with_draft(): void {
        global $DB;
        $this->resetAfterTest();

        // Create course.
        $course = $this->getDataGenerator()->create_course();
        // Create students.
        $student1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $student2 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        // Create examtest_testing.
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');
        $examtest_testing = $examtest_testinggenerator->create_instance(['course' => $course->id, 'grade' => 100.0, 'sumgrades' => 2, 'layout' => '1,0']);
        // Create question and add it to examtest_testing.
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $questiongenerator->create_question_category();
        $question = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);
        examtest_testing_add_examtest_testing_question($question->id, $examtest_testing, 1);

        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id);
        $quba = question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
        $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);
        $attempt = examtest_testing_create_attempt($examtest_testingobj, 1, false, time(), false, $student1->id);
        $attempt = examtest_testing_start_new_attempt($examtest_testingobj, $quba, $attempt, 1, time());
        $attempt = examtest_testing_attempt_save_started($examtest_testingobj, $quba, $attempt);
        $DB->set_field('question_versions', 'status', question_version_status::QUESTION_STATUS_DRAFT,
                ['questionid' => $question->id]);
        // We need to reset the cache since the question has been edited by changing its status to draft.
        \question_bank::notify_question_edited($question->id);
        $examtest_testingobj = examtest_testing_settings::create($examtest_testing->id);
        $quba = question_engine::make_questions_usage_by_activity('examtest_testing', $examtest_testingobj->get_context());
        $quba->set_preferred_behaviour($examtest_testingobj->get_examtest_testing()->preferredbehaviour);
        $newattempt = examtest_testing_create_attempt($examtest_testingobj, 2, $attempt, time(), false, $student1->id);

        $this->expectExceptionObject(new \moodle_exception('questiondraftonly', 'examtest_testing', '', $question->name));
        examtest_testing_start_attempt_built_on_last($quba, $newattempt, $attempt);
    }

    public function test_get_grade_item_totals(): void {
        $attemptobj = $this->create_examtest_testing_and_attempt_with_layout('1,2,3,0');
        /** @var examtest_testing_generator $examtest_testinggenerator */
        $examtest_testinggenerator = $this->getDataGenerator()->get_plugin_generator('examtest_testing');

        // Set up some section grades.
        $listeninggrade = $examtest_testinggenerator->create_grade_item(['examtest_testingid' => $attemptobj->get_examtest_testingid(), 'name' => 'Listening']);
        $readinggrade = $examtest_testinggenerator->create_grade_item(['examtest_testingid' => $attemptobj->get_examtest_testingid(), 'name' => 'Reading']);
        $structure = $attemptobj->get_examtest_testingobj()->get_structure();
        $structure->update_slot_grade_item($structure->get_slot_by_number(1), $listeninggrade->id);
        $structure->update_slot_grade_item($structure->get_slot_by_number(2), $listeninggrade->id);
        $structure->update_slot_grade_item($structure->get_slot_by_number(3), $readinggrade->id);

        // Reload the attempt and verify.
        $attemptobj = examtest_testing_attempt::create($attemptobj->get_attemptid());
        $grades = $attemptobj->get_grade_item_totals();

        // All grades zero because student has not done the examtest_testing yet, but this is a sufficent test.
        $this->assertEquals('Listening', $grades[$listeninggrade->id]->name);
        $this->assertEquals(0, $grades[$listeninggrade->id]->grade);
        $this->assertEquals(2, $grades[$listeninggrade->id]->maxgrade);
        $this->assertEquals('Reading', $grades[$readinggrade->id]->name);
        $this->assertEquals(0, $grades[$readinggrade->id]->grade);
        $this->assertEquals(1, $grades[$readinggrade->id]->maxgrade);
    }
}
