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
 * Privacy Subsystem implementation for examtest_testing.
 *
 * @package    examtest_testing
 * @category   privacy
 * @copyright  2018 Andrew Nicols <andrew@nicols.co.uk>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace examtest_testing\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\deletion_criteria;
use core_privacy\local\request\transform;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\manager;
use examtest_testing\examtest_testing_attempt;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/exam/test/testing/lib.php');
require_once($CFG->dirroot . '/mod/exam/test/testing/locallib.php');

/**
 * Privacy Subsystem implementation for examtest_testing.
 *
 * @copyright  2018 Andrew Nicols <andrew@nicols.co.uk>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    // This plugin has data.
    \core_privacy\local\metadata\provider,

    // This plugin currently implements the original plugin_provider interface.
    \core_privacy\local\request\plugin\provider,

    // This plugin is capable of determining which users have data within it.
    \core_privacy\local\request\core_userlist_provider {

    /**
     * Get the list of contexts that contain user information for the specified user.
     *
     * @param   collection  $items  The collection to add metadata to.
     * @return  collection  The array of metadata
     */
    public static function get_metadata(collection $items): collection {
        // The table 'examtest_testing' stores a record for each examtest_testing.
        // It does not contain user personal data, but data is returned from it for contextual requirements.

        // The table 'examtest_testing_attempts' stores a record of each examtest_testing attempt.
        // It contains a userid which links to the user making the attempt and contains information about that attempt.
        $items->add_database_table('examtest_testing_attempts', [
                'attempt'                    => 'privacy:metadata:examtest_testing_attempts:attempt',
                'currentpage'                => 'privacy:metadata:examtest_testing_attempts:currentpage',
                'preview'                    => 'privacy:metadata:examtest_testing_attempts:preview',
                'state'                      => 'privacy:metadata:examtest_testing_attempts:state',
                'timestart'                  => 'privacy:metadata:examtest_testing_attempts:timestart',
                'timefinish'                 => 'privacy:metadata:examtest_testing_attempts:timefinish',
                'timemodified'               => 'privacy:metadata:examtest_testing_attempts:timemodified',
                'timemodifiedoffline'        => 'privacy:metadata:examtest_testing_attempts:timemodifiedoffline',
                'timecheckstate'             => 'privacy:metadata:examtest_testing_attempts:timecheckstate',
                'sumgrades'                  => 'privacy:metadata:examtest_testing_attempts:sumgrades',
                'gradednotificationsenttime' => 'privacy:metadata:examtest_testing_attempts:gradednotificationsenttime',
            ], 'privacy:metadata:examtest_testing_attempts');

        // The table 'examtest_testing_feedback' contains the feedback responses which will be shown to users depending upon the
        // grade they achieve in the examtest_testing.
        // It does not identify the user who wrote the feedback item so cannot be returned directly and is not
        // described, but relevant feedback items will be included with the examtest_testing export for a user who has a grade.

        // The table 'examtest_testing_grades' contains the current grade for each examtest_testing/user combination.
        $items->add_database_table('examtest_testing_grades', [
                'examtest_testing'                  => 'privacy:metadata:examtest_testing_grades:examtest_testing',
                'userid'                => 'privacy:metadata:examtest_testing_grades:userid',
                'grade'                 => 'privacy:metadata:examtest_testing_grades:grade',
                'timemodified'          => 'privacy:metadata:examtest_testing_grades:timemodified',
            ], 'privacy:metadata:examtest_testing_grades');

        // The table 'examtest_testing_overrides' contains any user or group overrides for users.
        // It should be included where data exists for a user.
        $items->add_database_table('examtest_testing_overrides', [
                'examtest_testing'                  => 'privacy:metadata:examtest_testing_overrides:examtest_testing',
                'userid'                => 'privacy:metadata:examtest_testing_overrides:userid',
                'timeopen'              => 'privacy:metadata:examtest_testing_overrides:timeopen',
                'timeclose'             => 'privacy:metadata:examtest_testing_overrides:timeclose',
                'timelimit'             => 'privacy:metadata:examtest_testing_overrides:timelimit',
            ], 'privacy:metadata:examtest_testing_overrides');

        // These define the structure of the examtest_testing.

        // The table 'examtest_testing_sections' contains data about the structure of a examtest_testing.
        // It does not contain any user identifying data and does not need a mapping.

        // The table 'examtest_testing_slots' contains data about the structure of a examtest_testing.
        // It does not contain any user identifying data and does not need a mapping.

        // The table 'examtest_testing_reports' does not contain any user identifying data and does not need a mapping.

        // The table 'examtest_testing_statistics' contains abstract statistics about question usage and cannot be mapped to any
        // specific user.
        // It does not contain any user identifying data and does not need a mapping.

        // The examtest_testing links to the 'core_question' subsystem for all question functionality.
        $items->add_subsystem_link('core_question', [], 'privacy:metadata:core_question');

        // The examtest_testing has two subplugins..
        $items->add_plugintype_link('examtest_testing', [], 'privacy:metadata:examtest_testing');
        $items->add_plugintype_link('examtest_testingaccess', [], 'privacy:metadata:examtest_testingaccess');

        // Although the examtest_testing supports the core_completion API and defines custom completion items, these will be
        // noted by the manager as all activity modules are capable of supporting this functionality.

        return $items;
    }

    /**
     * Get the list of contexts where the specified user has attempted a examtest_testing, or been involved with manual marking
     * and/or grading of a examtest_testing.
     *
     * @param   int             $userid The user to search.
     * @return  contextlist     $contextlist The contextlist containing the list of contexts used in this plugin.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $resultset = new contextlist();

        // Users who attempted the examtest_testing.
        $sql = "SELECT c.id
                  FROM {context} c
                  JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {examtest_testing} q ON q.id = cm.instance
                  JOIN {examtest_testing_attempts} qa ON qa.examtest_testing = q.id
                 WHERE qa.userid = :userid AND qa.preview = 0";
        $params = ['contextlevel' => CONTEXT_MODULE, 'modname' => 'examtest_testing', 'userid' => $userid];
        $resultset->add_from_sql($sql, $params);

        // Users with examtest_testing overrides.
        $sql = "SELECT c.id
                  FROM {context} c
                  JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {examtest_testing} q ON q.id = cm.instance
                  JOIN {examtest_testing_overrides} qo ON qo.examtest_testing = q.id
                 WHERE qo.userid = :userid";
        $params = ['contextlevel' => CONTEXT_MODULE, 'modname' => 'examtest_testing', 'userid' => $userid];
        $resultset->add_from_sql($sql, $params);

        // Get the SQL used to link indirect question usages for the user.
        // This includes where a user is the manual marker on a question attempt.
        $qubaid = \core_question\privacy\provider::get_related_question_usages_for_user('rel', 'examtest_testing', 'qa.uniqueid', $userid);

        // Select the context of any examtest_testing attempt where a user has an attempt, plus the related usages.
        $sql = "SELECT c.id
                  FROM {context} c
                  JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {examtest_testing} q ON q.id = cm.instance
                  JOIN {examtest_testing_attempts} qa ON qa.examtest_testing = q.id
            " . $qubaid->from . "
            WHERE " . $qubaid->where() . " AND qa.preview = 0";
        $params = ['contextlevel' => CONTEXT_MODULE, 'modname' => 'examtest_testing'] + $qubaid->from_where_params();
        $resultset->add_from_sql($sql, $params);

        return $resultset;
    }

    /**
     * Get the list of users who have data within a context.
     *
     * @param   userlist    $userlist   The userlist containing the list of users who have data in this context/plugin combination.
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();

        if (!$context instanceof \context_module) {
            return;
        }

        $params = [
            'cmid'    => $context->instanceid,
            'modname' => 'examtest_testing',
        ];

        // Users who attempted the examtest_testing.
        $sql = "SELECT qa.userid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {examtest_testing} q ON q.id = cm.instance
                  JOIN {examtest_testing_attempts} qa ON qa.examtest_testing = q.id
                 WHERE cm.id = :cmid AND qa.preview = 0";
        $userlist->add_from_sql('userid', $sql, $params);

        // Users with examtest_testing overrides.
        $sql = "SELECT qo.userid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {examtest_testing} q ON q.id = cm.instance
                  JOIN {examtest_testing_overrides} qo ON qo.examtest_testing = q.id
                 WHERE cm.id = :cmid";
        $userlist->add_from_sql('userid', $sql, $params);

        // Question usages in context.
        // This includes where a user is the manual marker on a question attempt.
        $sql = "SELECT qa.uniqueid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {examtest_testing} q ON q.id = cm.instance
                  JOIN {examtest_testing_attempts} qa ON qa.examtest_testing = q.id
                 WHERE cm.id = :cmid AND qa.preview = 0";
        \core_question\privacy\provider::get_users_in_context_from_sql($userlist, 'qn', $sql, $params);
    }

    /**
     * Export all user data for the specified user, in the specified contexts.
     *
     * @param   approved_contextlist    $contextlist    The approved contexts to export information for.
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        if (!count($contextlist)) {
            return;
        }

        $user = $contextlist->get_user();
        $userid = $user->id;
        list($contextsql, $contextparams) = $DB->get_in_or_equal($contextlist->get_contextids(), SQL_PARAMS_NAMED);

        $sql = "SELECT
                    q.*,
                    qg.id AS hasgrade,
                    qg.grade AS bestgrade,
                    qg.timemodified AS grademodified,
                    qo.id AS hasoverride,
                    qo.timeopen AS override_timeopen,
                    qo.timeclose AS override_timeclose,
                    qo.timelimit AS override_timelimit,
                    c.id AS contextid,
                    cm.id AS cmid
                  FROM {context} c
            INNER JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
            INNER JOIN {modules} m ON m.id = cm.module AND m.name = :modname
            INNER JOIN {examtest_testing} q ON q.id = cm.instance
             LEFT JOIN {examtest_testing_overrides} qo ON qo.examtest_testing = q.id AND qo.userid = :qouserid
             LEFT JOIN {examtest_testing_grades} qg ON qg.examtest_testing = q.id AND qg.userid = :qguserid
                 WHERE c.id {$contextsql}";

        $params = [
            'contextlevel'      => CONTEXT_MODULE,
            'modname'           => 'examtest_testing',
            'qguserid'          => $userid,
            'qouserid'          => $userid,
        ];
        $params += $contextparams;

        // Fetch the individual examtest_testingzes.
        $examtest_testingzes = $DB->get_recordset_sql($sql, $params);
        foreach ($examtest_testingzes as $examtest_testing) {
            list($course, $cm) = get_course_and_cm_from_cmid($examtest_testing->cmid, 'examtest_testing');
            $examtest_testingobj = new \examtest_testing\examtest_testing_settings($examtest_testing, $cm, $course);
            $context = $examtest_testingobj->get_context();

            $examtest_testingdata = \core_privacy\local\request\helper::get_context_data($context, $contextlist->get_user());
            \core_privacy\local\request\helper::export_context_files($context, $contextlist->get_user());

            if (!empty($examtest_testingdata->timeopen)) {
                $examtest_testingdata->timeopen = transform::datetime($examtest_testing->timeopen);
            }
            if (!empty($examtest_testingdata->timeclose)) {
                $examtest_testingdata->timeclose = transform::datetime($examtest_testing->timeclose);
            }
            if (!empty($examtest_testingdata->timelimit)) {
                $examtest_testingdata->timelimit = $examtest_testing->timelimit;
            }

            if (!empty($examtest_testing->hasoverride)) {
                $examtest_testingdata->override = (object) [];

                if (!empty($examtest_testingdata->override_override_timeopen)) {
                    $examtest_testingdata->override->timeopen = transform::datetime($examtest_testing->override_timeopen);
                }
                if (!empty($examtest_testingdata->override_timeclose)) {
                    $examtest_testingdata->override->timeclose = transform::datetime($examtest_testing->override_timeclose);
                }
                if (!empty($examtest_testingdata->override_timelimit)) {
                    $examtest_testingdata->override->timelimit = $examtest_testing->override_timelimit;
                }
            }

            $examtest_testingdata->accessdata = (object) [];

            $components = \core_component::get_plugin_list('examtest_testingaccess');
            $exportparams = [
                    $examtest_testingobj,
                    $user,
                ];
            foreach (array_keys($components) as $component) {
                $classname = manager::get_provider_classname_for_component("examtest_testingaccess_$component");
                if (class_exists($classname) && is_subclass_of($classname, examtest_testingaccess_provider::class)) {
                    $result = component_class_callback($classname, 'export_examtest_testingaccess_user_data', $exportparams);
                    if (count((array) $result)) {
                        $examtest_testingdata->accessdata->$component = $result;
                    }
                }
            }

            if (empty((array) $examtest_testingdata->accessdata)) {
                unset($examtest_testingdata->accessdata);
            }

            writer::with_context($context)
                ->export_data([], $examtest_testingdata);
        }
        $examtest_testingzes->close();

        // Store all examtest_testing attempt data.
        static::export_examtest_testing_attempts($contextlist);
    }

    /**
     * Delete all data for all users in the specified context.
     *
     * @param   context                 $context   The specific context to delete data for.
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        if ($context->contextlevel != CONTEXT_MODULE) {
            // Only examtest_testing module will be handled.
            return;
        }

        $cm = get_coursemodule_from_id('examtest_testing', $context->instanceid);
        if (!$cm) {
            // Only examtest_testing module will be handled.
            return;
        }

        $examtest_testingobj = \examtest_testing\examtest_testing_settings::create($cm->instance);
        $examtest_testing = $examtest_testingobj->get_examtest_testing();

        // Handle the 'examtest_testingaccess' subplugin.
        manager::plugintype_class_callback(
                'examtest_testingaccess',
                examtest_testingaccess_provider::class,
                'delete_subplugin_data_for_all_users_in_context',
                [$examtest_testingobj]
            );

        // Delete all overrides.
        $examtest_testingobj->get_override_manager()->delete_all_overrides(shouldlog: false);

        // This will delete all question attempts, examtest_testing attempts, and examtest_testing grades for this examtest_testing.
        examtest_testing_delete_all_attempts($examtest_testing);
    }

    /**
     * Delete all user data for the specified user, in the specified contexts.
     *
     * @param   approved_contextlist    $contextlist    The approved contexts and user information to delete information for.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;

        foreach ($contextlist as $context) {
            if ($context->contextlevel != CONTEXT_MODULE) {
            // Only examtest_testing module will be handled.
                continue;
            }

            $cm = get_coursemodule_from_id('examtest_testing', $context->instanceid);
            if (!$cm) {
                // Only examtest_testing module will be handled.
                continue;
            }

            // Fetch the details of the data to be removed.
            $examtest_testingobj = \examtest_testing\examtest_testing_settings::create($cm->instance);
            $examtest_testing = $examtest_testingobj->get_examtest_testing();
            $user = $contextlist->get_user();

            // Handle the 'examtest_testingaccess' examtest_testingaccess.
            manager::plugintype_class_callback(
                    'examtest_testingaccess',
                    examtest_testingaccess_provider::class,
                    'delete_examtest_testingaccess_data_for_user',
                    [$examtest_testingobj, $user]
                );

            // Remove overrides for this user.
            $overrides = $DB->get_records('examtest_testing_overrides' , [
                'examtest_testing' => $examtest_testingobj->get_examtest_testingid(),
                'userid' => $user->id,
            ]);

            $manager = $examtest_testingobj->get_override_manager();
            $manager->delete_overrides(
                overrides: $overrides,
                shouldlog: false,
            );

            // This will delete all question attempts, examtest_testing attempts, and examtest_testing grades for this examtest_testing.
            examtest_testing_delete_user_attempts($examtest_testingobj, $user);
        }
    }

    /**
     * Delete multiple users within a single context.
     *
     * @param   approved_userlist       $userlist The approved context and user information to delete information for.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;

        $context = $userlist->get_context();

        if ($context->contextlevel != CONTEXT_MODULE) {
            // Only examtest_testing module will be handled.
            return;
        }

        $cm = get_coursemodule_from_id('examtest_testing', $context->instanceid);
        if (!$cm) {
            // Only examtest_testing module will be handled.
            return;
        }

        $examtest_testingobj = \examtest_testing\examtest_testing_settings::create($cm->instance);
        $examtest_testing = $examtest_testingobj->get_examtest_testing();

        $userids = $userlist->get_userids();

        // Handle the 'examtest_testingaccess' examtest_testingaccess.
        manager::plugintype_class_callback(
                'examtest_testingaccess',
                examtest_testingaccess_user_provider::class,
                'delete_examtest_testingaccess_data_for_users',
                [$userlist]
        );

        foreach ($userids as $userid) {
            // Remove overrides for this user.
            $overrides = $DB->get_records('examtest_testing_overrides' , [
                'examtest_testing' => $examtest_testingobj->get_examtest_testingid(),
                'userid' => $userid,
            ]);

            $manager = $examtest_testingobj->get_override_manager();
            $manager->delete_overrides(
                overrides: $overrides,
                shouldlog: false,
            );

            // This will delete all question attempts, examtest_testing attempts, and examtest_testing grades for this user in the given examtest_testing.
            examtest_testing_delete_user_attempts($examtest_testingobj, (object)['id' => $userid]);
        }
    }

    /**
     * Store all examtest_testing attempts for the contextlist.
     *
     * @param   approved_contextlist    $contextlist
     */
    protected static function export_examtest_testing_attempts(approved_contextlist $contextlist) {
        global $DB;

        $userid = $contextlist->get_user()->id;
        list($contextsql, $contextparams) = $DB->get_in_or_equal($contextlist->get_contextids(), SQL_PARAMS_NAMED);
        $qubaid1 = \core_question\privacy\provider::get_related_question_usages_for_user(
            'rel1',
            'examtest_testing',
            'qa.uniqueid',
            $userid
        );
        $qubaid2 = \core_question\privacy\provider::get_related_question_usages_for_user(
            'rel2',
            'examtest_testing',
            'qa.uniqueid',
            $userid
        );

        // The layout column causes the union in the following query to fail on Oracle, it also appears to not be used.
        // So we can filter the return values to be only those used to generate the data, this will have the benefit
        // improving performance on all databases as we will no longer be returning a text field for each row.
        $attemptfields = 'qa.id, qa.examtest_testing, qa.userid, qa.attempt, qa.uniqueid, qa.preview, qa.state, qa.timestart, ' .
            'qa.timefinish, qa.timemodified, qa.timemodifiedoffline, qa.timecheckstate, qa.sumgrades, ' .
            'qa.gradednotificationsenttime';

        $sql = "SELECT
                    c.id AS contextid,
                    cm.id AS cmid,
                    $attemptfields
                  FROM {context} c
                  JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel1
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'examtest_testing'
                  JOIN {examtest_testing} q ON q.id = cm.instance
                  JOIN {examtest_testing_attempts} qa ON qa.examtest_testing = q.id
            " . $qubaid1->from. "
                 WHERE qa.userid = :qauserid AND qa.preview = 0
                 UNION
                SELECT
                    c.id AS contextid,
                    cm.id AS cmid,
                    $attemptfields
                  FROM {context} c
                  JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel2
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'examtest_testing'
                  JOIN {examtest_testing} q ON q.id = cm.instance
                  JOIN {examtest_testing_attempts} qa ON qa.examtest_testing = q.id
            " . $qubaid2->from. "
                 WHERE " . $qubaid2->where() . " AND qa.preview = 0
        ";

        $params = array_merge(
            [
                'contextlevel1'      => CONTEXT_MODULE,
                'contextlevel2'      => CONTEXT_MODULE,
                'qauserid'          => $userid,
            ],
            $qubaid1->from_where_params(),
            $qubaid2->from_where_params(),
        );

        $attempts = $DB->get_recordset_sql($sql, $params);
        foreach ($attempts as $attempt) {
            $examtest_testing = $DB->get_record('examtest_testing', ['id' => $attempt->examtest_testing]);
            $context = \context_module::instance($attempt->cmid);
            $attemptsubcontext = helper::get_examtest_testing_attempt_subcontext($attempt, $contextlist->get_user());
            $options = examtest_testing_get_review_options($examtest_testing, $attempt, $context);

            if ($attempt->userid == $userid) {
                // This attempt was made by the user.
                // They 'own' all data on it.
                // Store the question usage data.
                \core_question\privacy\provider::export_question_usage($userid,
                        $context,
                        $attemptsubcontext,
                        $attempt->uniqueid,
                        $options,
                        true
                    );

                // Store the examtest_testing attempt data.
                $data = (object) [
                    'state' => examtest_testing_attempt::state_name($attempt->state),
                ];

                if (!empty($attempt->timestart)) {
                    $data->timestart = transform::datetime($attempt->timestart);
                }
                if (!empty($attempt->timefinish)) {
                    $data->timefinish = transform::datetime($attempt->timefinish);
                }
                if (!empty($attempt->timemodified)) {
                    $data->timemodified = transform::datetime($attempt->timemodified);
                }
                if (!empty($attempt->timemodifiedoffline)) {
                    $data->timemodifiedoffline = transform::datetime($attempt->timemodifiedoffline);
                }
                if (!empty($attempt->timecheckstate)) {
                    $data->timecheckstate = transform::datetime($attempt->timecheckstate);
                }
                if (!empty($attempt->gradednotificationsenttime)) {
                    $data->gradednotificationsenttime = transform::datetime($attempt->gradednotificationsenttime);
                }

                if ($options->marks == \question_display_options::MARK_AND_MAX) {
                    $grade = examtest_testing_rescale_grade($attempt->sumgrades, $examtest_testing, false);
                    $data->grade = (object) [
                            'grade' => examtest_testing_format_grade($examtest_testing, $grade),
                            'feedback' => examtest_testing_feedback_for_grade($grade, $examtest_testing, $context),
                        ];
                }

                writer::with_context($context)
                    ->export_data($attemptsubcontext, $data);
            } else {
                // This attempt was made by another user.
                // The current user may have marked part of the examtest_testing attempt.
                \core_question\privacy\provider::export_question_usage(
                        $userid,
                        $context,
                        $attemptsubcontext,
                        $attempt->uniqueid,
                        $options,
                        false
                    );
            }
        }
        $attempts->close();
    }
}
