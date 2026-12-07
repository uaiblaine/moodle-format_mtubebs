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

namespace format_mtubebs\external;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The section 0 service loads what it calls, whatever the course's format.
 *
 * course_get_format() loads only the lib.php of the course's own format, so for a course of
 * another format the service's call to format_mtubebs_set_ajax_page_url() was a fatal error.
 * The fatal shows only in a process where nothing loaded this format's lib.php first: run the
 * file alone to see it (mdl phpunit m503 course/format/mtubebs/tests/external/get_content_html_test.php).
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(get_content_html::class)]
final class get_content_html_test extends \advanced_testcase {
    /**
     * A course of another format gets its section 0 rendered by that format, and no fatal error.
     */
    public function test_a_course_of_another_format_is_rendered(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['format' => 'topics', 'numsections' => 1]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $_POST['sesskey'] = sesskey();

        $response = \core_external\external_api::call_external_function('format_mtubebs_get_content_html', [
            'courseid' => $course->id,
        ]);

        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertNotSame('', json_decode($response['data']['data'])->html);
    }
}
