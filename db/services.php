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
 * Web service definitions for local_embedquestionws.
 *
 * @package   local_embedquestionws
 * @copyright 2026 APOA
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_embedquestionws_get_question' => [
        'classname'   => \local_embedquestionws\external\get_question::class,
        'description' => 'Find or start the current user\'s attempt at an embedded question and return it for rendering.',
        'type'        => 'write',
        'ajax'        => true,
        'services'    => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_embedquestionws_process' => [
        'classname'   => \local_embedquestionws\external\process::class,
        'description' => 'Submit responses to an embedded question attempt.',
        'type'        => 'write',
        'ajax'        => true,
        'services'    => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_embedquestionws_restart' => [
        'classname'   => \local_embedquestionws\external\restart::class,
        'description' => 'Start a new attempt at an embedded question.',
        'type'        => 'write',
        'ajax'        => true,
        'services'    => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_embedquestionws_fill_correct' => [
        'classname'   => \local_embedquestionws\external\fill_correct::class,
        'description' => 'Fill an embedded question with the correct response (requires question use capability).',
        'type'        => 'write',
        'ajax'        => true,
        'services'    => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
];
