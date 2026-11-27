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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_embedquestionws\local\embed_request;
use local_embedquestionws\local\question_exporter;

/**
 * Submit responses to an embedded question (the POST of showquestion.php).
 *
 * @package   local_embedquestionws
 * @copyright 2026 APOA
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class process extends external_api {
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
            'answers' => new external_multiple_structure(
                new external_single_structure([
                    'name' => new external_value(PARAM_RAW, 'Form field name, e.g. q123:1_answer or q123:1_:sequencecheck'),
                    'value' => new external_value(PARAM_RAW, 'Form field value'),
                ]),
                'The question form data, with field names exactly as in the html'
            ),
        ]);
    }

    /**
     * Process the responses and return the updated question.
     *
     * @param string $showurl the iframe src.
     * @param int $qubaid usage id.
     * @param int $slot slot.
     * @param array $answers name/value pairs.
     * @return array question data.
     */
    public static function execute(string $showurl, int $qubaid, int $slot, array $answers): array {
        [
            'showurl' => $showurl,
            'qubaid' => $qubaid,
            'slot' => $slot,
            'answers' => $answers,
        ] = self::validate_parameters(self::execute_parameters(), [
            'showurl' => $showurl,
            'qubaid' => $qubaid,
            'slot' => $slot,
            'answers' => $answers,
        ]);

        $request = embed_request::from_showurl($showurl);
        try {
            $request->continue_current_attempt($qubaid, $slot);

            // The quba's process_all_actions() needs a 'slots' key, or it processes every slot.
            $postdata = ['slots' => (string) $request->attempt->get_slot()];
            foreach ($answers as $answer) {
                if ($answer['name'] === 'slots') {
                    continue;
                }
                $postdata[$answer['name']] = $answer['value'];
            }

            try {
                $request->attempt->process_submitted_actions($postdata);
            } catch (\question_out_of_sequence_exception $e) {
                throw new \moodle_exception('submissionoutofsequencefriendlymessage', 'question');
            } catch (\Exception $e) {
                // As showquestion.php.
                throw new \moodle_exception(
                    'errorprocessingresponses',
                    'question',
                    '',
                    $e->getMessage(),
                    $e->debuginfo ?? ''
                );
            }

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
