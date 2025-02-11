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
namespace examtest_testing_statistics;

use core\dml\sql_join;
use examtest_testing\hook\attempt_state_changed;
use examtest_testing\hook\structure_modified;
use examtest_testing\examtest_testing_attempt;
use examtest_testing_statistics\task\recalculate;

/**
 * Hook callbacks
 *
 * @package   examtest_testing_statistics
 * @copyright 2023 onwards Catalyst IT EU {@link https://catalyst-eu.net}
 * @author    Mark Johnson <mark.johnson@catalyst-eu.net>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Clear the statistics cache for the examtest_testing where the structure was modified.
     *
     * @param structure_modified $hook The structure_modified hook containing the new structure.
     * @return void
     */
    public static function examtest_testing_structure_modified(structure_modified $hook) {
        global $CFG;
        require_once($CFG->dirroot . '/mod/exam/test/testing/report/statistics/statisticslib.php');
        require_once($CFG->dirroot . '/mod/exam/test/testing/report/statistics/report.php');
        $examtest_testing = $hook->get_structure()->get_examtest_testing();
        $qubaids = examtest_testing_statistics_qubaids_condition(
            $examtest_testing->id,
            new sql_join(),
            $examtest_testing->grademethod
        );

        $report = new \examtest_testing_statistics_report();
        $report->clear_cached_data($qubaids);
    }

    /**
     * Queue a statistics recalculation when an attempt is submitted or deleting.
     *
     * @param attempt_state_changed $hook
     * @return bool True if a task was queued.
     */
    public static function examtest_testing_attempt_submitted_or_deleted(attempt_state_changed $hook): bool {
        $originalattempt = $hook->get_original_attempt();
        $updatedattempt = $hook->get_updated_attempt();
        if (is_null($updatedattempt) || $updatedattempt->state === examtest_testing_attempt::FINISHED) {
            // Only recalculate on deletion or submission.
            return recalculate::queue_future_run($originalattempt->examtest_testing);
        }
        return false;
    }
}
