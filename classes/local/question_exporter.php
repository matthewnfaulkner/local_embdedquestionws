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

namespace local_embedquestionws\local;

use core_external\external_files;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use filter_embedquestion\attempt;
use filter_embedquestion\question_options;

/**
 * Exports an embedded question attempt in the same shape as the questions in mod_quiz_get_attempt_data.
 *
 * The Moodle app types those as CoreQuestionQuestionWSData and renders them with core-question.
 * Adapted from mod_quiz_external::question_structure() and get_attempt_questions_data().
 *
 * @package   local_embedquestionws
 * @copyright 2026 APOA
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_exporter {
    /**
     * Describes the returned question data.
     *
     * @return external_single_structure
     */
    public static function structure(): external_single_structure {
        return new external_single_structure([
            'slot' => new external_value(PARAM_INT, 'slot number'),
            'type' => new external_value(PARAM_ALPHANUMEXT, 'question type, i.e: multichoice'),
            'page' => new external_value(PARAM_INT, 'page, always 0'),
            'questionnumber' => new external_value(PARAM_RAW, 'The question number to display (a non-breaking space or "i")'),
            'html' => new external_value(PARAM_RAW, 'the question rendered'),
            'responsefileareas' => new external_multiple_structure(
                new external_single_structure([
                    'area' => new external_value(PARAM_NOTAGS, 'File area name'),
                    'files' => new external_files('Response files for the question', VALUE_OPTIONAL),
                ]),
                'Response file areas including files',
                VALUE_OPTIONAL
            ),
            'sequencecheck' => new external_value(PARAM_INT, 'the number of real steps in this attempt', VALUE_OPTIONAL),
            'lastactiontime' => new external_value(
                PARAM_INT,
                'the timestamp of the most recent step in this question attempt',
                VALUE_OPTIONAL
            ),
            'hasautosavedstep' => new external_value(PARAM_BOOL, 'whether this question attempt has autosaved data', VALUE_OPTIONAL),
            'flagged' => new external_value(PARAM_BOOL, 'whether the question is flagged, always false'),
            'state' => new external_value(
                PARAM_ALPHA,
                'the state in terms of correctness. Only returned if the embed options show correctness.',
                VALUE_OPTIONAL
            ),
            'stateclass' => new external_value(PARAM_NOTAGS, 'machine-readable class name for the state', VALUE_OPTIONAL),
            'status' => new external_value(PARAM_RAW, 'Human readable state of the question.', VALUE_OPTIONAL),
            'mark' => new external_value(PARAM_RAW, 'the mark awarded, if the embed options show it', VALUE_OPTIONAL),
            'maxmark' => new external_value(PARAM_FLOAT, 'the maximum mark, if the embed options show it', VALUE_OPTIONAL),
            'settings' => new external_value(PARAM_RAW, 'Question settings (JSON encoded).', VALUE_OPTIONAL),
            'qubaid' => new external_value(PARAM_INT, 'question usage id: pass back to process, restart and fill_correct'),
            'finished' => new external_value(PARAM_BOOL, 'whether this attempt is finished, so "Start again" should be shown'),
            'canfillcorrect' => new external_value(PARAM_BOOL, 'whether the user may use fill_correct'),
            'behaviour' => new external_value(PARAM_ALPHANUMEXT, 'the question behaviour in use'),
        ], 'The embedded question data.');
    }

    /**
     * Export the current question of an attempt.
     *
     * @param attempt $attempt the loaded attempt.
     * @param question_options $options display options.
     * @return array matching {@see structure()}.
     */
    public static function export(attempt $attempt, question_options $options): array {
        global $PAGE;

        $quba = $attempt->get_question_usage();
        $slot = $attempt->get_slot();
        $qa = $quba->get_question_attempt($slot);
        $questiondef = $qa->get_question(true);
        $finished = $quba->get_question_state($slot)->is_finished();

        // As attempt::render_question().
        $displaynumber = $questiondef->length ? "\u{00a0}" : 'i';

        $settings = $questiondef->get_question_definition_for_external_rendering($qa, $options);

        $question = [
            'slot' => $slot,
            'type' => $questiondef->get_type_name(),
            'page' => 0,
            'questionnumber' => $displaynumber,
            'flagged' => false,
            'sequencecheck' => $qa->get_sequence_check_count(),
            'lastactiontime' => $qa->get_last_step()->get_timecreated(),
            'hasautosavedstep' => $qa->has_autosaved_step(),
        ];

        $showcorrectness = $options->correctness && $qa->has_marks();
        if ($showcorrectness) {
            $question['state'] = (string) $quba->get_question_state($slot);
        }
        $question['stateclass'] = $quba->get_question_state_class($slot, $options->correctness);
        $question['status'] = $quba->get_question_state_string($slot, $options->correctness);

        if ($options->marks >= \question_display_options::MAX_ONLY) {
            $question['maxmark'] = $qa->get_max_mark();
        }
        if ($options->marks >= \question_display_options::MARK_AND_MAX) {
            $question['mark'] = $qa->format_mark($options->markdp);
        }

        // Response files (for questions like essay that allow attachments).
        $contextid = $quba->get_owning_context()->id;
        $responsefileareas = [];
        foreach ($questiondef->qtype->response_file_areas() as $area) {
            if ($files = $qa->get_last_qt_files($area, $contextid)) {
                $responsefileareas[$area]['area'] = $area;
                $responsefileareas[$area]['files'] = [];
                foreach ($files as $file) {
                    $responsefileareas[$area]['files'][] = [
                        'filename' => $file->get_filename(),
                        'fileurl' => $qa->get_response_file_url($file),
                        'filesize' => $file->get_filesize(),
                        'filepath' => $file->get_filepath(),
                        'mimetype' => $file->get_mimetype(),
                        'timemodified' => $file->get_timemodified(),
                    ];
                }
            }
        }

        // Core question renderer, not the filter's: the app supplies its own form and buttons.
        // The field names keep the standard q{qubaid}:{slot}_ prefix and :sequencecheck input.
        $question['html'] = $quba->render_question($slot, $options, $displaynumber) . $PAGE->requires->get_end_code();
        $question['responsefileareas'] = array_values($responsefileareas);
        $question['settings'] = !empty($settings) ? json_encode($settings) : null;

        // Extra fields for the embed.
        $question['qubaid'] = $quba->get_id();
        $question['finished'] = $finished;
        // As attempt::render_question() decides whether to show 'Fill with correct'.
        $question['canfillcorrect'] = question_has_capability_on($questiondef, 'use')
                && !$finished
                && $questiondef->get_correct_response() !== null;
        $question['behaviour'] = $quba->get_preferred_behaviour();

        return $question;
    }
}
