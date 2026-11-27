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
 * Find or start the current user's attempt at an embedded question (the GET of showquestion.php).
 *
 * @package   local_embedquestionws
 * @copyright 2026 APOA
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_question extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'showurl' => new external_value(PARAM_URL, 'The iframe src URL output by filter_embedquestion, unmodified'),
            'forcerestart' => new external_value(
                PARAM_BOOL,
                'Discard a broken attempt and start again (after a "corruptattempt" error)',
                VALUE_DEFAULT,
                false
            ),
        ]);
    }

    /**
     * Find or start the attempt and return it.
     *
     * @param string $showurl the iframe src.
     * @param bool $forcerestart discard a broken attempt.
     * @return array question data.
     */
    public static function execute(string $showurl, bool $forcerestart = false): array {
        [
            'showurl' => $showurl,
            'forcerestart' => $forcerestart,
        ] = self::validate_parameters(self::execute_parameters(), [
            'showurl' => $showurl,
            'forcerestart' => $forcerestart,
        ]);

        $request = embed_request::from_showurl($showurl);
        try {
            $request->find_or_create_attempt($forcerestart);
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
