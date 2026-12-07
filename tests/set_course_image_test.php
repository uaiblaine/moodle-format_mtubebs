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

namespace format_mtubebs;

use format_mtubebs\external\set_course_image;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the course image upload.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(set_course_image::class)]
final class set_course_image_test extends \core_external\tests\externallib_testcase {
    /** @var string A 1 x 1 PNG image. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    /**
     * Create a course and log in as a user who can edit it.
     *
     * @return \stdClass
     */
    protected function create_course(): \stdClass {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['format' => 'mtubebs']);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        return $course;
    }

    /**
     * Upload a course image.
     *
     * @param \stdClass $course
     * @param string $filename
     * @param string $content Raw file content.
     * @return array
     */
    protected function upload(\stdClass $course, string $filename, string $content): array {
        return set_course_image::execute((int) $course->id, $filename, base64_encode($content));
    }

    /**
     * Name of the stored course image, or null.
     *
     * @param \stdClass $course
     * @return string|null
     */
    protected function stored_name(\stdClass $course): ?string {
        $files = get_file_storage()->get_area_files(
            \context_course::instance($course->id)->id,
            'course',
            'overviewfiles',
            0,
            'id',
            false
        );
        return $files ? reset($files)->get_filename() : null;
    }

    /**
     * An image of a type the site accepts is stored.
     */
    public function test_accepted_image_is_stored(): void {
        $course = $this->create_course();

        $result = $this->upload($course, 'cover.png', base64_decode(self::PNG));

        $this->assertTrue($result['success']);
        $this->assertSame('cover.png', $this->stored_name($course));
    }

    /**
     * A type the administrator removed from the course overview files types is refused.
     */
    public function test_type_the_site_does_not_accept_is_refused(): void {
        set_config('courseoverviewfilesext', '.jpg');
        $course = $this->create_course();

        $this->expectException(\moodle_exception::class);
        try {
            $this->upload($course, 'cover.png', base64_decode(self::PNG));
        } finally {
            $this->assertNull($this->stored_name($course));
        }
    }

    /**
     * A type outside the web images is refused even when the site accepts all file types.
     */
    public function test_non_image_is_refused_when_all_types_are_accepted(): void {
        set_config('courseoverviewfilesext', '*');
        $course = $this->create_course();

        $this->expectException(\moodle_exception::class);
        $this->upload($course, 'page.html', '<html><script>alert(1)</script></html>');
    }

    /**
     * Content of another type than its file name says is refused.
     *
     * @param string $filename
     * @param string $content
     */
    #[DataProvider('mismatched_content_provider')]
    public function test_content_of_another_type_is_refused(string $filename, string $content): void {
        $course = $this->create_course();

        $this->expectException(\moodle_exception::class);
        try {
            $this->upload($course, $filename, $content);
        } finally {
            $this->assertNull($this->stored_name($course));
        }
    }

    /**
     * Data provider for test_content_of_another_type_is_refused.
     *
     * @return array[]
     */
    public static function mismatched_content_provider(): array {
        return [
            'HTML named as an SVG' => ['cover.svg', '<html><script>alert(1)</script></html>'],
            'PNG named as a JPEG' => ['cover.jpg', base64_decode(self::PNG)],
            'gzipped SVG' => ['cover.svgz', gzencode('<svg xmlns="http://www.w3.org/2000/svg"/>')],
        ];
    }

    /**
     * Only the web image types that the site accepts are offered.
     */
    public function test_accepted_extensions(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/format/mtubebs/lib.php');
        $course = $this->create_course();

        set_config('courseoverviewfilesext', '.png,.pdf');
        $this->assertSame(['.png'], format_mtubebs_course_image_accepted_extensions((int) $course->id));

        set_config('courseoverviewfileslimit', 0);
        $this->assertSame([], format_mtubebs_course_image_accepted_extensions((int) $course->id));
    }

    /**
     * Call the service as the page does.
     *
     * @param int $courseid
     * @param string $filename
     * @param string $encoded Base64 encoded content, as the page posts it.
     * @return array The web service response.
     */
    protected function call(int $courseid, string $filename, string $encoded): array {
        $_POST['sesskey'] = sesskey();
        return \core_external\external_api::call_external_function('format_mtubebs_set_course_image', [
            'courseid' => $courseid,
            'filename' => $filename,
            'filecontent' => $encoded,
        ]);
    }

    /**
     * The names of the files in the course overview area, sorted.
     *
     * @param \stdClass $course
     * @return string[]
     */
    protected function area_names(\stdClass $course): array {
        $names = [];
        foreach (
            get_file_storage()->get_area_files(
                \context_course::instance($course->id)->id,
                'course',
                'overviewfiles',
                0,
                'filename',
                false
            ) as $file
        ) {
            $names[] = $file->get_filename();
        }
        return $names;
    }

    /**
     * Store a file in the course overview area as core's course edit form would.
     *
     * @param \stdClass $course
     * @param string $filename
     * @param string $content
     */
    protected function store(\stdClass $course, string $filename, string $content): void {
        get_file_storage()->create_file_from_string([
            'contextid' => \context_course::instance($course->id)->id,
            'component' => 'course',
            'filearea' => 'overviewfiles',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
    }

    /**
     * A payload larger than the upload limit is refused on its encoded length, before it is decoded.
     *
     * The oversized payload is not even base64: refused after decoding it would get the content error, so the
     * size error code shows the order. The course keeps its image. Control in the same method: the image
     * under the limit replaces it and the course update is logged.
     */
    public function test_an_oversized_payload_is_refused_before_it_is_decoded(): void {
        $course = $this->create_course();
        $this->store($course, 'old.png', base64_decode(self::PNG));
        set_config('maxbytes', 1024);
        $this->assertFalse(has_capability('moodle/course:ignorefilesizelimits', \context_course::instance($course->id)));

        $sink = $this->redirectEvents();
        $response = $this->call((int) $course->id, 'cover.png', str_repeat('!', 2000));
        $this->assertTrue($response['error']);
        $this->assertSame('maxbytesfile', $response['exception']->errorcode);
        $this->assertSame(['old.png'], $this->area_names($course));
        $this->assertSame([], $sink->get_events());

        $response = $this->call((int) $course->id, 'cover.png', self::PNG);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertSame(['cover.png'], $this->area_names($course));
        $events = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof \core\event\course_updated));
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertSame((int) $course->id, (int) $events[0]->objectid);
        $this->assertSame((int) $course->id, (int) $events[0]->courseid);
    }

    /**
     * An image a byte over the limit is refused after decoding, where the encoded bound still lets it through.
     *
     * 1025 bytes encode to the same length as 1024. Control in the same method: the image of 1024 bytes is
     * stored.
     */
    public function test_an_image_a_byte_over_the_limit_is_refused(): void {
        $course = $this->create_course();
        set_config('maxbytes', 1024);
        $png = base64_decode(self::PNG);

        $response = $this->call((int) $course->id, 'cover.png', base64_encode(str_pad($png, 1025, "\0")));

        $this->assertTrue($response['error']);
        $this->assertSame('maxbytesfile', $response['exception']->errorcode);
        $this->assertSame([], $this->area_names($course));

        $response = $this->call((int) $course->id, 'cover.png', base64_encode(str_pad($png, 1024, "\0")));
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertSame(['cover.png'], $this->area_names($course));
    }

    /**
     * An image the site's antivirus finds infected is not stored, and the course keeps its image.
     *
     * The infected image is a valid PNG, so only the scan refuses it. Control in the same method: the clean
     * image, scanned by the same scanner, replaces the old one.
     */
    public function test_an_infected_image_is_refused_and_the_old_one_stays(): void {
        global $CFG;
        require_once(__DIR__ . '/fixtures/antivirus_scanner.php');
        require_once($CFG->dirroot . '/course/format/mtubebs/lib.php');
        $CFG->antiviruses = 'mtubebstest';
        $course = $this->create_course();
        $this->store($course, 'old.png', base64_decode(self::PNG));
        $infected = base64_decode(self::PNG) . \antivirus_mtubebstest\scanner::MARKER;
        $this->assertTrue(format_mtubebs_course_image_content_matches('cover.png', $infected));
        $messages = $this->redirectMessages();

        $response = $this->call((int) $course->id, 'cover.png', base64_encode($infected));

        $this->assertTrue($response['error']);
        $this->assertSame('virusfound', $response['exception']->errorcode);
        $this->assertSame(['old.png'], $this->area_names($course));

        $response = $this->call((int) $course->id, 'cover.png', self::PNG);
        $messages->close();
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertSame(['cover.png'], $this->area_names($course));
    }

    /**
     * A new image replaces the course's images only: another overview file of the area stays.
     *
     * Also with the same name as the image it replaces, and the URL it returns is not escaped for HTML.
     */
    public function test_only_the_old_images_are_replaced(): void {
        set_config('courseoverviewfileslimit', 3);
        $course = $this->create_course();
        $this->store($course, 'syllabus.pdf', '%PDF-1.4');
        $this->store($course, 'old.png', base64_decode(self::PNG));

        $response = $this->call((int) $course->id, 'cover.png', self::PNG);

        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertSame(['cover.png', 'syllabus.pdf'], $this->area_names($course));
        $this->assertStringEndsWith('/course/overviewfiles/cover.png', $response['data']['imageurl']);
        $this->assertStringNotContainsString('&amp;', $response['data']['imageurl']);

        $response = $this->call((int) $course->id, 'cover.png', self::PNG);

        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertSame(['cover.png', 'syllabus.pdf'], $this->area_names($course));
    }

    /**
     * An image that would take the area past the site's file limit is refused, and the area stays as it was.
     *
     * Control in the same method: with room for one more file, the image is added beside the other file.
     */
    public function test_the_overview_files_limit_holds(): void {
        set_config('courseoverviewfileslimit', 1);
        $course = $this->create_course();
        $this->store($course, 'syllabus.pdf', '%PDF-1.4');

        $response = $this->call((int) $course->id, 'cover.png', self::PNG);

        $this->assertTrue($response['error']);
        $this->assertSame('maxfilesreached', $response['exception']->errorcode);
        $this->assertSame(['syllabus.pdf'], $this->area_names($course));

        set_config('courseoverviewfileslimit', 2);
        $response = $this->call((int) $course->id, 'cover.png', self::PNG);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertSame(['cover.png', 'syllabus.pdf'], $this->area_names($course));
    }

    /**
     * The service sets the image of a course in this format only, the format whose page offers it.
     *
     * The teacher holds both capabilities in the other course too; control: the course in this format.
     */
    public function test_a_course_of_another_format_is_refused(): void {
        $course = $this->create_course();
        $other = $this->getDataGenerator()->create_course(['format' => 'topics']);
        $this->getDataGenerator()->enrol_user($this->get_user_id(), $other->id, 'editingteacher');
        $this->assertTrue(has_all_capabilities(
            ['moodle/course:update', 'moodle/course:changesummary'],
            \context_course::instance($other->id)
        ));

        $response = $this->call((int) $other->id, 'cover.png', self::PNG);

        $this->assertTrue($response['error']);
        $this->assertSame('courseimageuploaderror', $response['exception']->errorcode);
        $this->assertSame([], $this->area_names($other));

        $response = $this->call((int) $course->id, 'cover.png', self::PNG);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertSame(['cover.png'], $this->area_names($course));
    }

    /**
     * The id of the current user.
     *
     * @return int
     */
    protected function get_user_id(): int {
        global $USER;
        return (int) $USER->id;
    }
}
