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

namespace local_embedquestionws\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_embedquestionws\local\embed_request;
use local_embedquestionws\local\question_exporter;

/**
 * Start a new attempt at an embedded question (the "Start again" button).
 *
 * As in the filter, the new attempt is a new slot in the same question usage.
 *
 * @package   local_embedquestionws
 * @copyright 2026 APOA
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restart extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'showurl' => new external_value(PARAM_URL, 'The iframe src URL output by filter_embedquestion, unmodified'),
            'qubaid' => new external_value(PARAM_INT, 'Question usage id, from get_question'),
            'slot' => new external_value(PARAM_INT, 'Slot, from get_question'),
        ]);
    }

    /**
     * Start again and return the new attempt.
     *
     * @param string $showurl the iframe src.
     * @param int $qubaid usage id.
     * @param int $slot slot.
     * @return array question data.
     */
    public static function execute(string $showurl, int $qubaid, int $slot): array {
        [
            'showurl' => $showurl,
            'qubaid' => $qubaid,
            'slot' => $slot,
        ] = self::validate_parameters(self::execute_parameters(), [
            'showurl' => $showurl,
            'qubaid' => $qubaid,
            'slot' => $slot,
        ]);

        $request = embed_request::from_showurl($showurl);
        try {
            $request->continue_current_attempt($qubaid, $slot);
            $request->attempt->start_new_attempt_at_question();
            $request->handle_version_change();
            $request->attempt->log_view();
            return question_exporter::export($request->attempt, $request->options);
        } finally {
            $request->restore_language();
        }
    }

    /**
     * Describes the return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return question_exporter::structure();
    }
}
