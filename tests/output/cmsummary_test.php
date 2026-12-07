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

use format_mtubebs\output\courseformat\content\section\cmsummary;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The section menu's empty mark counts only what core's course page lists to the viewer.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(cmsummary::class)]
final class cmsummary_test extends \advanced_testcase {
    /**
     * The sections the section menu lists for the current user, keyed by section number.
     *
     * @param int $courseid
     * @return array
     */
    private function menu_sections(int $courseid): array {
        // One request serves one user; the format instance keeps the modinfo of the user it was built for.
        \core_courseformat\base::reset_course_cache($courseid);
        $_POST['sesskey'] = sesskey();
        $response = \core_external\external_api::call_external_function('format_mtubebs_get_section_html', [
            'courseid' => $courseid,
            'sectionnum' => 1,
        ]);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $sections = [];
        foreach (json_decode($response['data']['data'], true)['sections'] as $section) {
            $sections[(int) $section['section']] = $section;
        }
        return $sections;
    }

    /**
     * A section whose only activity is hidden is empty for a learner, who sees nothing in it.
     *
     * Controls in the same method: the teacher, who sees the hidden activity, gets a section that is not
     * empty, and so does the learner once the activity is shown; a stealth activity counts for the
     * teacher only, as core's course page lists it to the teacher only.
     */
    public function test_a_section_of_hidden_activities_is_empty_for_a_learner(): void {
        $this->resetAfterTest();
        set_config('allowstealth', 1);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'mtubebs', 'numsections' => 2]);
        $hidden = $generator->create_module('page', ['course' => $course->id, 'section' => 1, 'visible' => 0]);
        $generator->create_module('page', ['course' => $course->id, 'section' => 2, 'visibleoncoursepage' => 0]);
        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        $this->setUser($student);
        $sections = $this->menu_sections((int) $course->id);
        $this->assertTrue($sections[1]['isempty']);
        $this->assertTrue($sections[2]['isempty']);

        $this->setUser($teacher);
        $sections = $this->menu_sections((int) $course->id);
        $this->assertFalse($sections[1]['isempty']);
        $this->assertFalse($sections[2]['isempty']);

        set_coursemodule_visible($hidden->cmid, 1);
        $this->setUser($student);
        $this->assertFalse($this->menu_sections((int) $course->id)[1]['isempty']);
    }
}
