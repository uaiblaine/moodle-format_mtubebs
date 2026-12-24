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
 * A section view is logged only for a section of the course the page shows.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(get_section_html::class)]
final class get_section_html_test extends \advanced_testcase {
    /**
     * Call the service as the page does and collect the section view events it triggers.
     *
     * @param int $courseid
     * @param int $sectionid
     * @param bool $listonly Whether to ask for the section list alone.
     * @return array [decoded response data, events of the section-view kinds]
     */
    private function call(int $courseid, int $sectionid, bool $listonly = false): array {
        $_POST['sesskey'] = sesskey();
        $sink = $this->redirectEvents();
        $response = \core_external\external_api::call_external_function('format_mtubebs_get_section_html', [
            'courseid' => $courseid,
            'sectionid' => $sectionid,
        ] + ($listonly ? ['listonly' => true] : []));
        $events = array_values(array_filter(
            $sink->get_events(),
            fn($event) => $event instanceof \core\event\section_viewed || $event instanceof \core\event\restricted_section_viewed
        ));
        $sink->close();
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        return [json_decode($response['data']['data']), $events];
    }

    /**
     * A section id of another course renders nothing and logs nothing; the course's own section logs one view.
     */
    public function test_a_section_of_another_course_is_not_logged(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'mtubebs', 'numsections' => 2]);
        $other = $generator->create_course(['format' => 'mtubebs', 'numsections' => 2]);
        $this->setUser($generator->create_and_enrol($course, 'student'));
        $foreign = get_fast_modinfo($other)->get_section_info(1);
        $own = get_fast_modinfo($course)->get_section_info(1);

        [$data, $events] = $this->call((int) $course->id, (int) $foreign->id);

        $this->assertSame(get_string('sectionnotavailable', 'format_mtubebs'), $data->html);
        $this->assertSame([], $events);

        [$data, $events] = $this->call((int) $course->id, (int) $own->id);

        $this->assertSame((int) $own->id, $data->sectionid);
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\core\event\section_viewed::class, $events[0]);
        $this->assertSame((int) $own->id, (int) $events[0]->objectid);
        $this->assertSame((int) $course->id, (int) $events[0]->courseid);
    }

    /**
     * A section shown restricted is logged as core's restricted section page logs it.
     *
     * The open section beside it (control) is logged as an ordinary view.
     */
    public function test_a_restricted_section_is_logged_as_restricted(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('enableavailability', 1);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'mtubebs', 'numsections' => 2]);
        $restricted = get_fast_modinfo($course)->get_section_info(2);
        $availability = \core_availability\tree::get_root_json(
            [\availability_date\condition::get_json('>=', time() + DAYSECS)],
            \core_availability\tree::OP_AND,
            true
        );
        $DB->set_field('course_sections', 'availability', json_encode($availability), ['id' => $restricted->id]);
        rebuild_course_cache($course->id, true);
        $this->setUser($generator->create_and_enrol($course, 'student'));
        $this->assertFalse(get_fast_modinfo($course)->get_section_info(2)->uservisible);

        [, $events] = $this->call((int) $course->id, (int) $restricted->id);

        $this->assertCount(1, $events);
        $this->assertInstanceOf(\core\event\restricted_section_viewed::class, $events[0]);

        $open = get_fast_modinfo($course)->get_section_info(1);
        [, $events] = $this->call((int) $course->id, (int) $open->id);

        $this->assertCount(1, $events);
        $this->assertInstanceOf(\core\event\section_viewed::class, $events[0]);
    }

    /**
     * A subsection shown inside a hidden section is neither listed for a learner nor opened by its id.
     *
     * Core's rule passes it alone (asserted first). The control in the same method: an editing teacher, who
     * sees hidden sections, gets both.
     */
    public function test_a_subsection_shown_inside_a_hidden_section_is_refused(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'mtubebs', 'numsections' => 2]);
        $module = $generator->create_module('subsection', ['course' => $course->id, 'section' => 2]);
        $open = $generator->create_module('subsection', ['course' => $course->id, 'section' => 1]);
        \core_courseformat\formatactions::section($course->id)->set_visibility(
            get_fast_modinfo($course->id)->get_section_info(2),
            false
        );
        \core_courseformat\formatactions::cm($course->id)->set_visibility((int) $module->cmid, 1);
        $delegated = fn(\stdClass $module): int =>
            (int) get_fast_modinfo($course->id)->get_cm($module->cmid)->get_delegated_section_info()->id;

        $this->setUser($generator->create_and_enrol($course, 'student'));
        $sectionid = $delegated($module);
        $format = course_get_format($course->id);
        $this->assertTrue($format->is_section_visible(get_fast_modinfo($course->id)->get_section_info_by_id($sectionid)));
        [$data, $events] = $this->call((int) $course->id, $sectionid);
        $this->assertSame(get_string('sectionnotavailable', 'format_mtubebs'), $data->html);
        $this->assertSame([], $events);
        $ids = array_map('intval', array_column($data->sections, 'id'));
        $this->assertNotContains($sectionid, $ids);
        $this->assertContains($delegated($open), $ids);

        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));
        [$data, $events] = $this->call((int) $course->id, $sectionid);
        $this->assertSame($sectionid, $data->sectionid);
        $this->assertCount(1, $events);
        $this->assertContains($sectionid, array_map('intval', array_column($data->sections, 'id')));
    }

    /**
     * The section list alone carries the completion of now, and opening nothing it logs and remembers nothing.
     */
    public function test_the_list_alone_is_current_and_shows_no_section(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course([
            'format' => 'mtubebs',
            'numsections' => 2,
            'enablecompletion' => 1,
            'formatoptionstext' => json_encode(['resumesection' => 1]),
        ]);
        \format_mtubebs\local\resume::reset_cache();
        $page = $generator->create_module('page', [
            'course' => $course->id,
            'section' => 1,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $this->setUser($generator->create_and_enrol($course, 'student'));
        $list = function (int $sectionid) use ($course): array {
            [$data, $events] = $this->call((int) $course->id, $sectionid, true);
            $this->assertSame([], $events);
            $this->assertSame(['sections'], array_keys((array) $data));
            return array_column($data->sections, 'completed', 'section');
        };
        $second = (int) get_fast_modinfo($course)->get_section_info(2)->id;

        $this->assertFalse($list($second)[1]);
        (new \completion_info($course))->update_state(get_fast_modinfo($course)->get_cm($page->cmid), COMPLETION_COMPLETE);
        $this->assertTrue($list($second)[1]);
        (new \completion_info($course))->update_state(get_fast_modinfo($course)->get_cm($page->cmid), COMPLETION_INCOMPLETE);
        $this->assertFalse($list($second)[1]);
        $this->assertNull(\format_mtubebs\local\resume::recall((int) $course->id));

        // Showing the section is what logs it and remembers it.
        [, $events] = $this->call((int) $course->id, $second);
        $this->assertCount(1, $events);
        $this->assertSame($second, \format_mtubebs\local\resume::recall((int) $course->id));
    }
}
