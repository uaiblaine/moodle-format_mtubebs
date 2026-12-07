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
     * @return array [decoded response data, events of the section-view kinds]
     */
    private function call(int $courseid, int $sectionid): array {
        $_POST['sesskey'] = sesskey();
        $sink = $this->redirectEvents();
        $response = \core_external\external_api::call_external_function('format_mtubebs_get_section_html', [
            'courseid' => $courseid,
            'sectionid' => $sectionid,
        ]);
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
}
