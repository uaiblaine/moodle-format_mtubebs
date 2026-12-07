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
 * Tests for the course content widget's export.
 *
 * @package    format_mtubebs
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_mtubebs\output;

use format_mtubebs\output\courseformat\content;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The course page exports only what the format's content template reads.
 *
 * format.php renders the content widget on every course page. Outside edit mode its template
 * reads sectionreturn alone, while core's export builds every section and activity first: on
 * the landing (no section in the URL) that was the whole course, all discarded. Ported from
 * format_mtube, which shares the widget.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(content::class)]
final class content_export_test extends \advanced_testcase {
    /**
     * Sets up a course in the format with activities in every section, and the page of it.
     *
     * @param int $activities Number of pages to spread over three sections.
     * @param string $role Role of the viewer the page is set up for.
     * @return array [course, format, viewer]
     */
    private function course_page(int $activities, string $role = 'student'): array {
        global $PAGE;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'mtubebs', 'numsections' => 3, 'enablecompletion' => 1]);
        for ($i = 0; $i < $activities; $i++) {
            $generator->create_module('page', ['course' => $course->id, 'section' => 1 + $i % 3,
                'completion' => COMPLETION_TRACKING_MANUAL]);
        }
        $viewer = $generator->create_and_enrol($course, $role);
        $this->setUser($viewer);
        $PAGE->set_url(new \moodle_url('/course/view.php', ['id' => $course->id]));
        $PAGE->set_course($course);
        $PAGE->set_context(\context_course::instance($course->id));
        $PAGE->set_pagelayout('course');
        $PAGE->set_pagetype('course-view-mtubebs');
        return [$course, course_get_format($course), $viewer];
    }

    /**
     * Returns what format_topics' export (the vendor's, before the override) gives for the same format.
     *
     * @param \core_courseformat\base $format The course format.
     * @return \stdClass
     */
    private function topics_export(\core_courseformat\base $format): \stdClass {
        global $PAGE;
        $widget = new class ($format) extends \format_topics\output\courseformat\content {
        };
        return $widget->export_for_template($PAGE->get_renderer('format_mtubebs'));
    }

    /**
     * The landing exports no section and reads nothing, however many activities the course holds.
     *
     * @return void
     */
    public function test_landing_exports_only_sectionreturn(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        [$course, $format] = $this->course_page(12);
        $renderer = $PAGE->get_renderer('format_mtubebs');
        $widget = new content($format);
        // The modinfo the export would walk is built first, so only the export's own reads count.
        get_fast_modinfo($course);

        $reads = $DB->perf_get_reads();
        $data = $widget->export_for_template($renderer);

        $this->assertSame(0, $DB->perf_get_reads() - $reads);
        $this->assertEquals((object) ['sectionreturn' => 'null'], $data);
        // The control: the vendor's export of the same course walks its 12 activities.
        $this->assertCount(4, $this->topics_export($format)->sections);
    }

    /**
     * On a single-section page sectionreturn is the section number, as core's export gives it.
     *
     * @return void
     */
    public function test_single_section_keeps_cores_sectionreturn(): void {
        global $PAGE;
        $this->resetAfterTest();
        [, $format] = $this->course_page(3);
        $format->set_sectionnum(2);

        $data = (new content($format))->export_for_template($PAGE->get_renderer('format_mtubebs'));

        $this->assertSame(2, $data->sectionreturn);
        $this->assertSame($this->topics_export($format)->sectionreturn, $data->sectionreturn);
    }

    /**
     * The page still loads the two modules format_topics' export registers.
     *
     * @return void
     */
    public function test_page_keeps_format_topics_modules(): void {
        global $PAGE;
        $this->resetAfterTest();
        [, $format] = $this->course_page(1);

        (new content($format))->export_for_template($PAGE->get_renderer('format_mtubebs'));

        $property = new \ReflectionProperty($PAGE->requires, 'amdjscode');
        $code = implode("\n", $property->getValue($PAGE->requires));
        $this->assertStringContainsString('format_topics/mutations', $code);
        $this->assertStringContainsString('format_topics/section', $code);
    }

    /**
     * In edit mode core's course editor renders the sections, so the export is core's.
     *
     * @return void
     */
    public function test_edit_mode_keeps_cores_export(): void {
        global $PAGE, $USER;
        $this->resetAfterTest();
        [, $format] = $this->course_page(3, 'editingteacher');
        $USER->editing = 1;
        $this->assertTrue($PAGE->user_is_editing());

        $data = (new content($format))->export_for_template($PAGE->get_renderer('format_mtubebs'));

        $this->assertCount(4, $data->sections);
    }
}
