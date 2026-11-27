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

use core_external\external_api;
use filter_embedquestion\attempt;
use filter_embedquestion\embed_id;
use filter_embedquestion\embed_location;
use filter_embedquestion\question_options;
use filter_embedquestion\utils;

/**
 * Turns a filter_embedquestion iframe URL into a validated attempt.
 *
 * This does in a web service what the first part of filter/embedquestion/showquestion.php does,
 * without reading anything from the HTTP request.
 *
 * Always call {@see restore_language()} when done (in a finally block).
 *
 * @package   local_embedquestionws
 * @copyright 2026 APOA
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class embed_request {
    /** @var string path of the filter's iframe script, relative to wwwroot. */
    const SHOW_PATH = '/filter/embedquestion/showquestion.php';

    /** @var embed_id which question is embedded. */
    public embed_id $embedid;

    /** @var embed_location where the question is embedded. */
    public embed_location $embedlocation;

    /** @var question_options how the question is displayed. */
    public question_options $options;

    /** @var \context the context the question is embedded in. */
    public \context $context;

    /** @var attempt the attempt. Replaced if a broken attempt has to be discarded. */
    public attempt $attempt;

    /** @var string|null language to restore when done, or null if the language was not forced. */
    protected ?string $previouslanguage = null;

    /**
     * Private constructor. Use {@see from_showurl()}.
     */
    private function __construct() {
    }

    /**
     * Parse and validate an iframe src URL, and set up the attempt object (not yet loaded).
     *
     * @param string $showurl the iframe src, as output by the filter.
     * @return self
     */
    public static function from_showurl(string $showurl): self {
        // 1. Check this is the filter's iframe URL on this site.
        $url = new \moodle_url($showurl);
        $expectedbase = (new \moodle_url(self::SHOW_PATH))->out_omit_querystring();
        if ($url->out_omit_querystring() !== $expectedbase) {
            throw new \moodle_exception('invalidshowurl', 'local_embedquestionws');
        }
        $params = $url->params();

        // 2. Login and access checks, as showquestion.php does them (require_login, then guests).
        $contextid = (int) self::get_param($params, 'contextid', PARAM_INT, true);
        $context = \context::instance_by_id($contextid);
        external_api::validate_context($context);
        if (isguestuser()) {
            throw new \moodle_exception('noguests', 'filter_embedquestion');
        }

        $request = new self();
        $request->context = $context;

        // 3. Display options. set_from_request() uses optional_param(), so use set_from_filter_options().
        // iframedescription is never in the iframe URL, and set_from_filter_options() would base64-decode it.
        $optionparams = array_intersect_key($params, question_options::get_field_types());
        unset($optionparams['iframedescription']);
        $options = new question_options();
        $options->set_from_filter_options($optionparams);
        // The set_from_request() method sets this, set_from_filter_options() does not.
        $options->context = $context;
        $request->options = $options;

        // 4. Embed id and location.
        $request->embedid = new embed_id(
            self::get_param($params, 'catid', PARAM_RAW, true),
            self::get_param($params, 'qid', PARAM_RAW, true),
            self::get_param($params, 'questionbankidnumber', PARAM_RAW),
            self::get_param($params, 'courseshortname', PARAM_RAW),
        );
        // We cannot use make_from_page(): moodle_page::set_title() formats the title and may append
        // the site name, which would change pagetitle and so break the token check below. And
        // make_from_url_params() reads required_param(). So make_for_test() is the only factory that
        // keeps the exact values that were signed.
        $request->embedlocation = embed_location::make_for_test(
            $context,
            new \moodle_url(self::get_param($params, 'pageurl', PARAM_LOCALURL, true)),
            self::get_param($params, 'pagetitle', PARAM_TEXT, true)
        );

        // 5. Token check, exactly as showquestion.php: rebuild the URL and compare tokens.
        $expectedtoken = utils::get_show_url($request->embedid, $request->embedlocation, $options)->param('token');
        $giventoken = (string) self::get_param($params, 'token', PARAM_RAW, true);
        if (!hash_equals((string) $expectedtoken, $giventoken)) {
            throw new \moodle_exception('invalidtoken', 'filter_embedquestion');
        }

        // 6. Forced language. In the iframe, showquestion.php swaps in custom_string_manager for the rest
        // of the request. In a web service that would leak into other functions in the same (batched AJAX)
        // request, so force the language for this call only, and restore it in restore_language().
        if ($options->forcedlanguage) {
            $request->previouslanguage = force_current_language($options->forcedlanguage);
        }

        // 7. The attempt object.
        try {
            $request->attempt = $request->make_attempt();
        } catch (\Throwable $e) {
            $request->restore_language();
            throw $e;
        }
        return $request;
    }

    /**
     * Get one cleaned param from the URL params.
     *
     * @param array $params the URL params.
     * @param string $name param name.
     * @param string $type PARAM_* type.
     * @param bool $required throw if missing.
     * @return mixed the cleaned value, or '' if missing and not required.
     */
    protected static function get_param(array $params, string $name, string $type, bool $required = false) {
        if (!array_key_exists($name, $params)) {
            if ($required) {
                throw new \invalid_parameter_exception('Missing parameter in showurl: ' . $name);
            }
            return '';
        }
        return clean_param($params[$name], $type);
    }

    /**
     * Make a new attempt object, and check it is valid.
     *
     * @return attempt
     */
    protected function make_attempt(): attempt {
        global $USER;
        $attempt = new attempt($this->embedid, $this->embedlocation, $USER, $this->options);
        $this->throw_if_error($attempt);
        if ($this->embedid->questionidnumber !== '*') {
            // Find problems now that start_new_attempt_at_question() would otherwise report
            // with utils::report_if_error(), which prints HTML and calls die.
            $attempt->find_questionid($this->embedid->questionidnumber);
            $this->throw_if_error($attempt);
        }
        return $attempt;
    }

    /**
     * Web service version of utils::report_if_error(), which prints HTML and calls die.
     *
     * @param attempt $attempt the attempt to check.
     */
    protected function throw_if_error(attempt $attempt): void {
        if ($attempt->is_valid()) {
            return;
        }
        if (has_capability('moodle/question:useall', $this->context)) {
            throw new \moodle_exception('embedproblem', 'local_embedquestionws', '', $attempt->get_problem_description());
        }
        throw new \moodle_exception('invalidtoken', 'filter_embedquestion');
    }

    /**
     * Find the user's current attempt, or start one. Same as the GET path of showquestion.php.
     *
     * @param bool $forcerestart the user has seen the 'corrupt attempt' error and asked to start again.
     */
    public function find_or_create_attempt(bool $forcerestart = false): void {
        try {
            $this->attempt->find_or_create_attempt();
            $this->throw_if_error($this->attempt);
        } catch (\Exception $e) {
            $deleted = $e instanceof \moodle_exception && $e->module === 'filter_embedquestion'
                    && $e->errorcode === 'attemptsdeleted';
            if ($forcerestart || $deleted || $e->getMessage() === 'filter_embedquestion/attemptsdeleted') {
                // Here showquestion.php discards the attempt and redirects to itself.
                $this->attempt->discard_broken_attempt();
                $this->attempt = $this->make_attempt();
                $this->attempt->find_or_create_attempt();
                $this->throw_if_error($this->attempt);
                return;
            }
            if (has_capability('moodle/question:useall', $this->context)) {
                throw new \moodle_exception('corruptattemptwithreason', 'filter_embedquestion', '', $e->getMessage(), $e);
            }
            throw new \moodle_exception('corruptattempt', 'filter_embedquestion', '', null, $e);
        }
    }

    /**
     * Load an existing attempt. Includes the ownership check (attempt_storage::verify_usage()).
     *
     * @param int $qubaid the usage id.
     * @param int $slot the slot.
     */
    public function continue_current_attempt(int $qubaid, int $slot): void {
        $this->attempt->continue_current_attempt($qubaid, $slot);
    }

    /**
     * Handle the question having been edited since the attempt started, as showquestion.php does.
     */
    public function handle_version_change(): void {
        if ($this->attempt->handle_version_change() === attempt::VERSION_RESTART) {
            // Here showquestion.php discards the attempt and redirects to itself.
            $this->attempt->discard_broken_attempt();
            $this->attempt = $this->make_attempt();
            $this->attempt->find_or_create_attempt();
            $this->throw_if_error($this->attempt);
        }
    }

    /**
     * Restore the language if it was forced. Safe to call more than once.
     */
    public function restore_language(): void {
        if ($this->previouslanguage !== null) {
            force_current_language($this->previouslanguage);
            $this->previouslanguage = null;
        }
    }
}
