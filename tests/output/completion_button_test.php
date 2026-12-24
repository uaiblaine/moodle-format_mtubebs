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

namespace format_mtubebs\output;

use format_mtubebs\output\courseformat\content\cm\completion;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The button of an activity completed automatically names the activity and its state.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(completion::class)]
final class completion_button_test extends \advanced_testcase {
    /**
     * The completion button of an activity, as the course page shows it to a user.
     *
     * @param \stdClass $course The course.
     * @param int $cmid The activity.
     * @param \stdClass $user The viewer.
     * @return array [accessible name, title of the icon, classes of the button]
     */
    private function button(\stdClass $course, int $cmid, \stdClass $user): array {
        global $PAGE;
        $this->setUser($user);
        $PAGE = new \moodle_page();
        $PAGE->set_url('/course/view.php', ['id' => $course->id]);
        $PAGE->set_course($course);
        $cm = get_fast_modinfo($course)->get_cm($cmid);
        $renderer = $PAGE->get_renderer('core');
        $data = (new completion(course_get_format($course), $cm->get_section_info(), $cm))->export_for_template($renderer);
        $html = $renderer->render_from_template('format_mtubebs/local/content/cm/completion', $data);
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        $xpath = new \DOMXPath($document);
        $button = $xpath->query('//button[@data-bs-toggle="popover"]')->item(0);
        return [
            $button->getAttribute('aria-label'),
            $xpath->query('.//i', $button)->item(0)->getAttribute('title'),
            $button->getAttribute('class'),
        ];
    }

    /**
     * Before and after completing, and for a teacher, whose completion is not tracked.
     */
    public function test_the_button_names_the_state(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/format/lib.php');
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course([
            'format' => 'mtubebs',
            'enablecompletion' => 1,
            'showcompletionconditions' => COMPLETION_SHOW_CONDITIONS,
        ]);
        $page = $generator->create_module('page', [
            'course' => $course->id,
            'name' => 'Q & A',
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionview' => COMPLETION_VIEW_REQUIRED,
        ]);
        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        [$name, $title, $classes] = $this->button($course, (int) $page->cmid, $student);
        $this->assertSame('To do: Q & A', $name);
        $this->assertSame('To do', $title);
        $this->assertStringNotContainsString('opacity-50', $classes);

        $this->setUser($student);
        (new \completion_info($course))->set_module_viewed(get_fast_modinfo($course)->get_cm($page->cmid));

        [$name, $title, $classes] = $this->button($course, (int) $page->cmid, $student);
        $this->assertSame('Done: Q & A', $name);
        $this->assertSame('Done', $title);
        $this->assertStringContainsString('text-success', $classes);
        $this->assertStringNotContainsString('opacity-50', $classes);

        [$name, $title] = $this->button($course, (int) $page->cmid, $teacher);
        $this->assertSame('Completion tracking: Q & A', $name);
        $this->assertSame('Completion tracking', $title);
    }
}
