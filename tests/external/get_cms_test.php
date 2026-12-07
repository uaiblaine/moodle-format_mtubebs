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

use format_mtubebs\local\activity_links;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The course search lists what core's course page lists, and links only what the viewer may open.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(get_cms::class)]
#[CoversClass(activity_links::class)]
final class get_cms_test extends \advanced_testcase {
    /** @var \stdClass */
    private \stdClass $course;

    /** @var \stdClass A page every participant opens. */
    private \stdClass $open;

    /** @var \stdClass A page available by link only (stealth). */
    private \stdClass $stealth;

    /** @var \stdClass A page shown on the course page behind a date restriction. */
    private \stdClass $restricted;

    /** @var \stdClass */
    private \stdClass $student;

    /** @var \stdClass */
    private \stdClass $teacher;

    /**
     * A course with an open, a stealth and a restricted page, each tagged and linked to a competency.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('allowstealth', 1);
        set_config('enableavailability', 1);
        set_config('enabled', 1, 'core_competency');

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['format' => 'mtubebs', 'numsections' => 1]);
        $this->open = $generator->create_module('page', ['course' => $this->course->id, 'section' => 1, 'name' => 'Open']);
        $this->stealth = $generator->create_module('page', [
            'course' => $this->course->id,
            'section' => 1,
            'name' => 'Stealth',
            'visibleoncoursepage' => 0,
        ]);
        $availability = \core_availability\tree::get_root_json(
            [\availability_date\condition::get_json('>=', time() + DAYSECS)],
            \core_availability\tree::OP_AND,
            true
        );
        $this->restricted = $generator->create_module('page', [
            'course' => $this->course->id,
            'section' => 1,
            'name' => 'Restricted',
            'availability' => json_encode($availability),
        ]);

        $competencies = $generator->get_plugin_generator('core_competency');
        $framework = $competencies->create_framework();
        $competency = $competencies->create_competency(['competencyframeworkid' => $framework->get('id')]);
        $competencies->create_course_competency(['courseid' => $this->course->id, 'competencyid' => $competency->get('id')]);
        foreach ([$this->open, $this->stealth, $this->restricted] as $page) {
            \core_tag_tag::set_item_tags('core', 'course_modules', $page->cmid, \context_module::instance($page->cmid), ['Red']);
            $competencies->create_course_module_competency([
                'cmid' => $page->cmid,
                'competencyid' => $competency->get('id'),
            ]);
        }
        rebuild_course_cache($this->course->id, true);

        $this->student = $generator->create_and_enrol($this->course, 'student');
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
    }

    /**
     * The rows the service returns to the current user, keyed by cmid.
     *
     * @return array
     */
    private function rows(): array {
        $_POST['sesskey'] = sesskey();
        $response = \core_external\external_api::call_external_function('format_mtubebs_get_cms', [
            'courseid' => $this->course->id,
        ]);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $rows = [];
        foreach (json_decode($response['data']['data'], true) as $row) {
            $rows[(int) $row['id']] = $row;
        }
        return $rows;
    }

    /**
     * A stealth activity is not listed for a learner, as core's course page does not list it.
     *
     * The learner can open it by its link (uservisible), the convenient fact; the control is the
     * teacher, who sees it on the course page and in the search.
     */
    public function test_a_stealth_activity_is_not_listed_for_a_learner(): void {
        $this->setUser($this->student);
        $cm = get_fast_modinfo($this->course)->get_cm($this->stealth->cmid);
        $this->assertTrue($cm->uservisible);
        $this->assertFalse($cm->is_visible_on_course_page());

        $rows = $this->rows();

        $this->assertArrayNotHasKey((int) $this->stealth->cmid, $rows);
        $this->assertArrayHasKey((int) $this->open->cmid, $rows);

        $this->setUser($this->teacher);
        $this->assertArrayHasKey((int) $this->stealth->cmid, $this->rows());
    }

    /**
     * A restricted activity is listed, as the course page shows it, without its tags and competencies.
     *
     * The open activity beside it (control) keeps both.
     */
    public function test_a_restricted_row_carries_no_links(): void {
        $this->setUser($this->student);

        $rows = $this->rows();

        $restricted = $rows[(int) $this->restricted->cmid];
        $this->assertFalse($restricted['visible']);
        $this->assertSame([], $restricted['tags']);
        $this->assertSame('', $restricted['tagids']);
        $this->assertSame([], $restricted['competencies']);
        $this->assertSame('', $restricted['competencyids']);
        $this->assertSame([], $restricted['outcomes']);

        $open = $rows[(int) $this->open->cmid];
        $this->assertTrue($open['visible']);
        $this->assertCount(1, $open['tags']);
        $this->assertCount(1, $open['competencies']);
    }

    /**
     * Competencies are attached only for a viewer who may see the course's competencies.
     *
     * The learner holds moodle/competency:coursecompetencyview through the authenticated user role
     * (control: the competency is attached); prohibited in the course, it is not, and the tag stays.
     */
    public function test_competencies_need_the_course_competency_capability(): void {
        global $DB;
        $this->setUser($this->student);
        $context = \context_course::instance($this->course->id);
        $this->assertCount(1, $this->rows()[(int) $this->open->cmid]['competencies']);

        $userrole = (int) $DB->get_field('role', 'id', ['shortname' => 'user']);
        assign_capability('moodle/competency:coursecompetencyview', CAP_PROHIBIT, $userrole, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertFalse(has_any_capability([
            'moodle/competency:coursecompetencyview',
            'moodle/competency:coursecompetencymanage',
        ], $context));

        $open = $this->rows()[(int) $this->open->cmid];

        $this->assertSame([], $open['competencies']);
        $this->assertSame('', $open['competencyids']);
        $this->assertCount(1, $open['tags']);
    }

    /**
     * A name with quotes and markup reaches the search result's data-name as plain text.
     *
     * The search's template double-stashes nameattr, so the browser reads it back unchanged.
     */
    public function test_the_attribute_name_is_plain_text(): void {
        global $DB;
        $DB->set_field('page', 'name', 'Say "hi" & <b>bye</b>', ['id' => $this->open->id]);
        rebuild_course_cache($this->course->id, true);
        $this->setUser($this->student);

        $open = $this->rows()[(int) $this->open->cmid];

        $this->assertSame('Say "hi" & bye', $open['nameattr']);
        $this->assertStringNotContainsString('&amp;', $open['url']);
    }
}
