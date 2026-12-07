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
     * @param int|null $courseid The course asked for; the fixture's course by default.
     * @return array
     */
    private function rows(?int $courseid = null): array {
        $_POST['sesskey'] = sesskey();
        $response = \core_external\external_api::call_external_function('format_mtubebs_get_cms', [
            'courseid' => $courseid ?? $this->course->id,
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

    /**
     * An activity in a section the learner may not open is not listed, though it is shown restricted on its own.
     *
     * cm_info marks an activity with its own shown restriction as visible on the course page whatever its
     * section says (the convenient fact, asserted first); core's course page renders no activity list in a
     * section the learner cannot open, hidden entirely or shown restricted. Controls in the same method: the
     * same kind of activity in an open section is listed, shown restricted and without a link, and the
     * teacher gets all three.
     */
    public function test_an_activity_in_a_restricted_section_is_not_listed(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'mtubebs', 'numsections' => 3]);
        $future = [\availability_date\condition::get_json('>=', time() + DAYSECS)];
        $ownrestriction = json_encode(\core_availability\tree::get_root_json($future, \core_availability\tree::OP_AND, true));
        $pages = [];
        foreach ([1, 2, 3] as $sectionnum) {
            $pages[$sectionnum] = $generator->create_module('page', [
                'course' => $course->id,
                'section' => $sectionnum,
                'availability' => $ownrestriction,
            ]);
        }
        // Section 2 is hidden entirely from the learner, section 3 shown restricted.
        foreach ([2 => false, 3 => true] as $sectionnum => $showc) {
            $DB->set_field(
                'course_sections',
                'availability',
                json_encode(\core_availability\tree::get_root_json($future, \core_availability\tree::OP_AND, $showc)),
                ['course' => $course->id, 'section' => $sectionnum]
            );
        }
        rebuild_course_cache($course->id, true);
        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        $this->setUser($student);
        $modinfo = get_fast_modinfo($course);
        foreach ([2, 3] as $sectionnum) {
            $this->assertFalse($modinfo->get_section_info($sectionnum)->uservisible);
            $this->assertTrue($modinfo->get_cm($pages[$sectionnum]->cmid)->is_visible_on_course_page());
        }

        $rows = $this->rows((int) $course->id);

        $this->assertArrayNotHasKey((int) $pages[2]->cmid, $rows);
        $this->assertArrayNotHasKey((int) $pages[3]->cmid, $rows);
        $open = $rows[(int) $pages[1]->cmid];
        $this->assertFalse($open['visible']);

        $this->setUser($teacher);
        $rows = $this->rows((int) $course->id);
        foreach ($pages as $page) {
            $this->assertTrue($rows[(int) $page->cmid]['visible']);
        }
    }

    /**
     * A course with a parent section holding a subsection module that has one page inside.
     *
     * @return array [the course, the learner, the page's cmid, the subsection module's cmid]
     */
    private function subsection_fixture(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'mtubebs', 'numsections' => 2]);
        $module = $generator->create_module('subsection', ['course' => $course->id, 'section' => 2, 'name' => 'Sub']);
        $delegated = get_fast_modinfo($course->id)->get_cm($module->cmid)->get_delegated_section_info();
        $page = $generator->create_module('page', ['course' => $course->id, 'section' => $delegated->section, 'name' => 'Inner']);
        $student = $generator->create_and_enrol($course, 'student');
        return [$course, $student, (int) $page->cmid, (int) $module->cmid];
    }

    /**
     * An activity in a subsection whose parent section is hidden is not listed, nor is the parent's name.
     *
     * The subsection module is shown again inside the hidden section. Core's section_info::uservisible of the
     * delegated section already follows its parent (section_info::check_delegated_uservisible()), so this pins
     * that core fact for the search. The control in the same method: with the parent shown the page is listed
     * under "Parent / Sub".
     */
    public function test_an_activity_in_a_subsection_of_a_hidden_section_is_not_listed(): void {
        global $DB;
        [$course, $student, $pageid, $moduleid] = $this->subsection_fixture();
        $DB->set_field('course_sections', 'name', 'Parent', ['course' => $course->id, 'section' => 2]);
        \core_courseformat\formatactions::section($course->id)->set_visibility(
            get_fast_modinfo($course->id)->get_section_info(2),
            false
        );
        \core_courseformat\formatactions::cm($course->id)->set_visibility($moduleid, 1);

        $this->setUser($student);
        $modinfo = get_fast_modinfo($course->id);
        $this->assertFalse($modinfo->get_section_info(2)->uservisible);
        $this->assertTrue($modinfo->get_cm($moduleid)->uservisible);
        $this->assertFalse($modinfo->get_cm($moduleid)->get_delegated_section_info()->uservisible);
        $this->assertArrayNotHasKey($pageid, $this->rows((int) $course->id));

        \core_courseformat\formatactions::section($course->id)->set_visibility(
            get_fast_modinfo($course->id)->get_section_info(2),
            true
        );
        $rows = $this->rows((int) $course->id);
        $this->assertArrayHasKey($pageid, $rows);
        $this->assertSame('Parent / Sub', $rows[$pageid]['sectionname']);
    }

    /**
     * An activity in a subsection whose parent section is restricted for the learner is not listed.
     *
     * The control in the same method: once the date condition is met the page is listed.
     */
    public function test_an_activity_in_a_subsection_of_a_restricted_section_is_not_listed(): void {
        global $DB;
        [$course, $student, $pageid, $moduleid] = $this->subsection_fixture();
        $restrict = function (int $time) use ($DB, $course): void {
            $DB->set_field(
                'course_sections',
                'availability',
                json_encode(\core_availability\tree::get_root_json(
                    [\availability_date\condition::get_json('>=', $time)],
                    \core_availability\tree::OP_AND,
                    true
                )),
                ['course' => $course->id, 'section' => 2]
            );
            rebuild_course_cache($course->id, true);
        };

        $restrict(time() + DAYSECS);
        $this->setUser($student);
        $modinfo = get_fast_modinfo($course->id);
        $this->assertFalse($modinfo->get_section_info(2)->uservisible);
        $this->assertFalse($modinfo->get_cm($moduleid)->get_delegated_section_info()->uservisible);
        $this->assertArrayNotHasKey($pageid, $this->rows((int) $course->id));

        $restrict(time() - DAYSECS);
        $this->assertArrayHasKey($pageid, $this->rows((int) $course->id));
    }

    /**
     * An activity in a subsection whose module is hidden from the learner, or being deleted, is not listed.
     *
     * The delegated section is made visible on its own; core follows the module's own state for it (pinned here).
     * The control in the same method: the module shown and kept makes the page listed.
     */
    public function test_an_activity_in_a_subsection_that_is_hidden_or_deleted_is_not_listed(): void {
        global $DB;
        [$course, $student, $pageid, $moduleid] = $this->subsection_fixture();
        $delegated = get_fast_modinfo($course->id)->get_cm($moduleid)->get_delegated_section_info();

        $DB->set_field('course_modules', 'visible', 0, ['id' => $moduleid]);
        $DB->set_field('course_sections', 'visible', 1, ['id' => $delegated->id]);
        rebuild_course_cache($course->id, true);
        $this->setUser($student);
        $modinfo = get_fast_modinfo($course->id);
        $this->assertFalse($modinfo->get_cm($moduleid)->uservisible);
        $this->assertFalse($modinfo->get_cm($moduleid)->get_delegated_section_info()->uservisible);
        $this->assertArrayNotHasKey($pageid, $this->rows((int) $course->id));

        $DB->set_field('course_modules', 'visible', 1, ['id' => $moduleid]);
        $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $moduleid]);
        rebuild_course_cache($course->id, true);
        $this->assertFalse(get_fast_modinfo($course->id)->get_cm($moduleid)->get_delegated_section_info()->uservisible);
        $this->assertArrayNotHasKey($pageid, $this->rows((int) $course->id));

        $DB->set_field('course_modules', 'deletioninprogress', 0, ['id' => $moduleid]);
        rebuild_course_cache($course->id, true);
        $this->assertArrayHasKey($pageid, $this->rows((int) $course->id));
    }

    /**
     * A row the learner cannot open carries no address; the open row beside it (control) keeps its own.
     */
    public function test_a_restricted_row_carries_no_url(): void {
        $this->setUser($this->student);

        $rows = $this->rows();

        $this->assertSame('', $rows[(int) $this->restricted->cmid]['url']);
        $this->assertStringContainsString(
            '/mod/page/view.php?id=' . $this->open->cmid,
            $rows[(int) $this->open->cmid]['url']
        );

        $this->setUser($this->teacher);
        $this->assertStringContainsString(
            '/mod/page/view.php?id=' . $this->restricted->cmid,
            $this->rows()[(int) $this->restricted->cmid]['url']
        );
    }

    /**
     * An outcome whose grade item is hidden is not attached for a learner, as core's grade item hides it.
     *
     * Controls in the same method: the teacher (moodle/grade:viewhidden) gets it while hidden; for the
     * learner it comes back when the item is shown again, and when a hidden-until date has passed, and stays
     * away while that date is still ahead.
     */
    public function test_a_hidden_outcome_is_not_attached_for_a_learner(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        set_config('enableoutcomes', 1);
        $generator = $this->getDataGenerator();
        $assign = $generator->create_module('assign', ['course' => $this->course->id, 'section' => 1, 'name' => 'Brief']);
        $scale = $generator->create_scale(['courseid' => $this->course->id]);
        $outcome = $generator->create_grade_outcome([
            'courseid' => $this->course->id,
            'shortname' => 'ux',
            'fullname' => 'Explain UX',
            'scaleid' => $scale->id,
        ]);
        $outcomeitem = $generator->create_grade_item([
            'courseid' => $this->course->id,
            'itemname' => 'Brief outcome',
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $assign->id,
            'itemnumber' => 1000,
            'outcomeid' => $outcome->id,
            'gradetype' => GRADE_TYPE_SCALE,
            'scaleid' => $scale->id,
        ]);
        $item = \grade_item::fetch(['id' => $outcomeitem->id]);
        $cmid = (int) $assign->cmid;

        $this->setUser($this->student);
        $this->assertSame([(int) $outcome->id], array_column($this->rows()[$cmid]['outcomes'], 'id'));

        $item->set_hidden(1);
        $this->assertTrue(\grade_item::fetch(['id' => $item->id])->is_hidden());
        $this->assertSame([], $this->rows()[$cmid]['outcomes']);
        $this->assertSame('', $this->rows()[$cmid]['outcomeids']);

        $this->setUser($this->teacher);
        $this->assertSame([(int) $outcome->id], array_column($this->rows()[$cmid]['outcomes'], 'id'));

        $this->setUser($this->student);
        $item->set_hidden(time() + DAYSECS);
        $this->assertSame([], $this->rows()[$cmid]['outcomes']);
        $item->set_hidden(time() - DAYSECS);
        $this->assertFalse(\grade_item::fetch(['id' => $item->id])->is_hidden());
        $this->assertSame([(int) $outcome->id], array_column($this->rows()[$cmid]['outcomes'], 'id'));
        $item->set_hidden(0);
        $this->assertSame([(int) $outcome->id], array_column($this->rows()[$cmid]['outcomes'], 'id'));
    }
}
