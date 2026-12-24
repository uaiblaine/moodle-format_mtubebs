<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace format_mtubebs;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for format options nobody saved and options of other formats.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\format_mtubebs::class)]
final class format_options_test extends \advanced_testcase {
    /**
     * The format options fall back to the defaults when what is saved is not a list of options.
     */
    public function test_options_never_saved(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['format' => 'mtubebs']);
        $conditions = ['courseid' => $course->id, 'format' => 'mtubebs', 'sectionid' => 0, 'name' => 'formatoptionstext'];
        $DB->delete_records('course_format_options', $conditions);
        $DB->insert_record('course_format_options', $conditions + ['value' => '0']);
        \core_courseformat\base::reset_course_cache($course->id);

        $options = course_get_format($course->id)->get_format_options();

        foreach (array_keys(format_mtubebs_get_default_format_options()) as $name) {
            $this->assertArrayHasKey($name, $options);
        }
    }

    /**
     * Options that the format does not have, such as those of an export of another format, are left out.
     */
    public function test_unknown_options_are_left_out(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course([
            'format' => 'mtubebs',
            'formatoptionstext' => json_encode(['sectionnav' => 'card', 'primarycolor' => '#ff0000', 'showsearch' => 0]),
        ]);

        $options = course_get_format($course->id)->get_format_options();

        $this->assertArrayNotHasKey('sectionnav', $options);
        $this->assertArrayNotHasKey('primarycolor', $options);
        $this->assertEquals(0, $options['showsearch']);
    }

    /**
     * The options core's web services hand any participant are the ones the course page script reads.
     *
     * core_course_get_courses_by_field returns get_config_for_external() to whoever may access
     * the course: a learner gets neither the stored options text, nor the links, nor the
     * contacts, nor an expired announcement. The control in the same method: the course's
     * section label and a current announcement reach them.
     */
    public function test_external_config_carries_only_the_scripts_options(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/format/mtubebs/lib.php');
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'mtubebs']);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');
        $store = function (int $showuntil) use ($course, $teacher): void {
            course_get_format($course->id)->update_course_format_options(['formatoptionstext' => json_encode([
                'links' => 'Docs|fa fa-book|https://example.com/doc?token=secret',
                'coursecontacts' => [['userid' => (int) $teacher->id, 'description' => 'Office hours']],
                'sectionlabel' => 'chapter',
                'announcementdesc' => 'News',
                'announcementtitle' => 'Title',
                'announcementlink' => 'https://example.com/news',
                'announcementshowuntil' => $showuntil,
            ])]);
        };
        $fetch = function () use ($course): array {
            $_POST['sesskey'] = sesskey();
            $response = \core_external\external_api::call_external_function(
                'core_course_get_courses_by_field',
                ['field' => 'id', 'value' => $course->id]
            );
            $this->assertFalse($response['error']);
            return array_column($response['data']['courses'][0]['courseformatoptions'], 'value', 'name');
        };
        $this->setUser($student);

        $store(time() - HOURSECS);
        $options = $fetch();
        $this->assertSame([], array_diff(array_keys($options), format_mtubebs_viewer_option_keys()));
        $this->assertArrayNotHasKey('formatoptionstext', $options);
        $this->assertArrayNotHasKey('links', $options);
        $this->assertArrayNotHasKey('coursecontacts', $options);
        $this->assertSame('', (string) $options['announcementdesc']);
        $this->assertSame('chapter', $options['sectionlabel']);

        $store(time() + DAYSECS);
        $this->assertSame('News', $fetch()['announcementdesc']);
    }

    /**
     * The contacts list is capped at twenty, and each description is short plain text.
     *
     * Twenty-one contacts give the first twenty, in order (the control: those twenty are kept).
     */
    public function test_contacts_are_capped_and_cleaned(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/format/mtubebs/lib.php');
        $contacts = [];
        for ($userid = 1; $userid <= 21; $userid++) {
            $contacts[] = ['userid' => $userid, 'description' => '<b>Hours</b> ' . str_repeat('x', 300)];
        }

        $normalized = format_mtubebs_normalize_coursecontacts($contacts);

        $this->assertSame(range(1, 20), array_column($normalized, 'userid'));
        $this->assertSame(255, \core_text::strlen($normalized[0]['description']));
        $this->assertStringStartsWith('Hours x', $normalized[0]['description']);
    }

    /**
     * The two labels an editor writes are returned as stored, and formatted once where they are printed.
     */
    public function test_labels_are_stored_plain_and_printed_once_escaped(): void {
        global $PAGE;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course([
            'format' => 'mtubebs',
            'formatoptionstext' => json_encode(['coursecontactlabel' => 'Tutors & mentors', 'currentsectionlabel' => 'Now & here']),
        ]);
        $PAGE->set_course($course);
        course_set_marker($course->id, 1);
        $format = course_get_format($course->id);

        $options = $format->get_format_options();
        $this->assertSame('Tutors & mentors', $options['coursecontactlabel']);
        $this->assertSame('Now & here', $options['currentsectionlabel']);

        // Core prints this one through a double stash; the clients of its web service print the label as HTML.
        $this->assertSame('Now & here', $format->get_section_highlighted_name());
        $this->assertSame('Now &amp; here', $format->get_config_for_external()['currentsectionlabel']);

        $this->setUser($generator->create_and_enrol($course, 'student'));
        $_POST['sesskey'] = sesskey();
        $section = get_fast_modinfo($course)->get_section_info(1);
        $response = \core_external\external_api::call_external_function('format_mtubebs_get_section_html', [
            'courseid' => $course->id,
            'sectionid' => $section->id,
        ]);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $head = json_decode($response['data']['data'])->sectionhead;
        $this->assertStringContainsString('badge-current">Now &amp; here</span>', $head);
    }

    /**
     * Both labels go through the filters of headings where they are printed, and not where they are read.
     */
    public function test_labels_are_filtered_where_they_are_printed(): void {
        $this->resetAfterTest();
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);
        $label = '<span lang="en" class="multilang">Now</span><span lang="pt_br" class="multilang">Agora</span>';
        $course = $this->getDataGenerator()->create_course([
            'format' => 'mtubebs',
            'formatoptionstext' => json_encode(['currentsectionlabel' => $label]),
        ]);
        $format = course_get_format($course->id);

        $this->assertSame('Now', $format->get_section_highlighted_name());
        $this->assertSame('Now', $format->get_config_for_external()['currentsectionlabel']);
        $this->assertSame($label, $format->get_format_options()['currentsectionlabel']);
    }
}
