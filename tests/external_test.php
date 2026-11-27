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

namespace local_embedquestionws;

use core_external\external_api;
use filter_embedquestion\embed_location;
use filter_embedquestion\question_options;
use filter_embedquestion\utils;
use local_embedquestionws\external\get_question;
use local_embedquestionws\external\process;
use local_embedquestionws\external\restart;

/**
 * Tests for the embedded question web services.
 *
 * @package   local_embedquestionws
 * @copyright 2026 APOA
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \local_embedquestionws\external\get_question
 * @covers    \local_embedquestionws\external\process
 * @covers    \local_embedquestionws\external\restart
 * @covers    \local_embedquestionws\local\embed_request
 * @covers    \local_embedquestionws\local\question_exporter
 */
final class external_test extends \advanced_testcase {
    /** @var \stdClass course. */
    protected \stdClass $course;

    /** @var \stdClass enrolled student. */
    protected \stdClass $student;

    /** @var string the iframe src URL. */
    protected string $showurl;

    /**
     * Create a course with an embeddable true/false question and the iframe URL for it.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();

        $this->course = $generator->create_course();
        $qbank = $generator->create_module('qbank', ['course' => $this->course->id]);

        /** @var \filter_embedquestion_generator $embedgenerator */
        $embedgenerator = $generator->get_plugin_generator('filter_embedquestion');
        $question = $embedgenerator->create_embeddable_question('truefalse', null, null, [
            'contextid' => \context_module::instance($qbank->cmid)->id,
        ]);
        [$embedid] = $embedgenerator->get_embed_id_and_context($question);

        $this->student = $generator->create_and_enrol($this->course, 'student');

        $coursecontext = \context_course::instance($this->course->id);
        $location = embed_location::make_for_test(
            $coursecontext,
            new \moodle_url('/course/view.php', ['id' => $this->course->id]),
            'Test page'
        );
        $options = new question_options();
        $options->behaviour = 'interactive';
        $options->correctness = 1;
        $options->marks = \question_display_options::MARK_AND_MAX;
        $this->showurl = utils::get_show_url($embedid, $location, $options)->out(false);
    }

    /**
     * Call get_question and clean the result.
     *
     * @param string|null $showurl URL, defaults to the one from setUp.
     * @return array
     */
    protected function get_question(?string $showurl = null): array {
        $result = get_question::execute($showurl ?? $this->showurl);
        return external_api::clean_returnvalue(get_question::execute_returns(), $result);
    }

    /**
     * Call process and clean the result.
     *
     * @param array $data question data from a previous call.
     * @param array $fields field name suffix => value, e.g. ['answer' => 1, '-submit' => 1].
     * @param int|null $sequencecheck override the sequence check.
     * @return array
     */
    protected function process(array $data, array $fields, ?int $sequencecheck = null): array {
        $prefix = 'q' . $data['qubaid'] . ':' . $data['slot'] . '_';
        $answers = [['name' => $prefix . ':sequencecheck', 'value' => (string) ($sequencecheck ?? $data['sequencecheck'])]];
        foreach ($fields as $name => $value) {
            $answers[] = ['name' => $prefix . $name, 'value' => (string) $value];
        }
        $result = process::execute($this->showurl, $data['qubaid'], $data['slot'], $answers);
        return external_api::clean_returnvalue(process::execute_returns(), $result);
    }

    public function test_get_question_returns_question_data(): void {
        $this->setUser($this->student);
        $data = $this->get_question();

        $this->assertEquals('truefalse', $data['type']);
        $this->assertEquals(1, $data['slot']);
        $this->assertStringContainsString('q' . $data['qubaid'] . ':1_answer', $data['html']);
        $this->assertStringContainsString('q' . $data['qubaid'] . ':1_:sequencecheck', $data['html']);
        $this->assertEquals(1, $data['sequencecheck']);
        $this->assertFalse($data['finished']);
        $this->assertFalse($data['canfillcorrect']);
        $this->assertEquals('interactive', $data['behaviour']);
    }

    /**
     * Skip unless report_embedquestion is installed.
     *
     * Without it, filter_embedquestion's base attempt_storage never finds an existing attempt,
     * so every page view (in the browser too) starts a new one.
     */
    protected function require_report_embedquestion(): void {
        if (!class_exists('\\report_embedquestion\\attempt_storage')) {
            $this->markTestSkipped('Attempts are only reused when report_embedquestion is installed.');
        }
    }

    public function test_get_question_reuses_attempt(): void {
        $this->require_report_embedquestion();
        $this->setUser($this->student);
        $first = $this->get_question();
        $second = $this->get_question();
        $this->assertEquals($first['qubaid'], $second['qubaid']);
        $this->assertEquals($first['slot'], $second['slot']);
    }

    public function test_process_correct_answer(): void {
        $this->setUser($this->student);
        $data = $this->process($this->get_question(), ['answer' => 1, '-submit' => 1]);

        $this->assertEquals('gradedright', $data['state']);
        $this->assertTrue($data['finished']);
        $this->assertEquals(1, $data['maxmark']);
    }

    public function test_restart_starts_new_attempt(): void {
        $this->setUser($this->student);
        $first = $this->process($this->get_question(), ['answer' => 1, '-submit' => 1]);

        $result = restart::execute($this->showurl, $first['qubaid'], $first['slot']);
        $data = external_api::clean_returnvalue(restart::execute_returns(), $result);

        // As in the filter, the new attempt is a new slot in the same usage.
        $this->assertEquals($first['qubaid'], $data['qubaid']);
        $this->assertEquals(2, $data['slot']);
        $this->assertEquals('todo', $data['state']);
        $this->assertFalse($data['finished']);
    }

    public function test_get_question_after_restart_uses_new_attempt(): void {
        $this->require_report_embedquestion();
        $this->setUser($this->student);
        $first = $this->get_question();
        restart::execute($this->showurl, $first['qubaid'], $first['slot']);

        // The web page (and get_question) now picks up the new attempt.
        $again = $this->get_question();
        $this->assertEquals($first['qubaid'], $again['qubaid']);
        $this->assertEquals(2, $again['slot']);
    }

    public function test_tampered_token_rejected(): void {
        $this->setUser($this->student);
        $url = new \moodle_url($this->showurl);
        $url->param('token', str_repeat('0', 64));

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('invalidtoken', 'filter_embedquestion'));
        get_question::execute($url->out(false));
    }

    public function test_changed_param_rejected(): void {
        $this->setUser($this->student);
        $url = new \moodle_url($this->showurl);
        $url->param('behaviour', 'deferredfeedback');

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('invalidtoken', 'filter_embedquestion'));
        get_question::execute($url->out(false));
    }

    public function test_other_users_attempt_rejected(): void {
        $this->setUser($this->student);
        $data = $this->get_question();

        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($other);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('notyourattempt', 'filter_embedquestion'));
        $this->process($data, ['answer' => 1, '-submit' => 1]);
    }

    public function test_guest_rejected(): void {
        $this->setGuestUser();
        // Either require_login (no guest access to the course) or the noguests check stops it.
        $this->expectException(\moodle_exception::class);
        $this->get_question();
    }

    public function test_guest_rejected_on_front_page(): void {
        global $CFG;
        $CFG->forcelogin = false;

        // Embed on the front page, where guests can log in, so the noguests check is reached.
        $url = new \moodle_url($this->showurl);
        $sitecontext = \context_course::instance(SITEID);
        $location = embed_location::make_for_test($sitecontext, new \moodle_url('/'), 'Front page');
        $options = new question_options();
        $options->set_from_filter_options($url->params());
        $embedid = new \filter_embedquestion\embed_id($url->param('catid'), $url->param('qid'));
        $siteurl = utils::get_show_url($embedid, $location, $options)->out(false);

        $this->setGuestUser();
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('noguests', 'filter_embedquestion'));
        get_question::execute($siteurl);
    }

    public function test_stale_sequencecheck(): void {
        $this->setUser($this->student);
        $data = $this->get_question();

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('submissionoutofsequencefriendlymessage', 'question'));
        $this->process($data, ['answer' => 1, '-submit' => 1], $data['sequencecheck'] + 5);
    }

    public function test_url_from_other_script_rejected(): void {
        $this->setUser($this->student);
        $url = new \moodle_url($this->showurl);
        $other = new \moodle_url('/mod/forum/view.php', $url->params());

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('invalidshowurl', 'local_embedquestionws'));
        get_question::execute($other->out(false));
    }
}
