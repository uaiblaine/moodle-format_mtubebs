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

namespace format_mtubebs\local;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Asking for another user's grades tells a caller who may not see them nothing about that user.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(grade_report::class)]
final class grade_report_access_test extends \advanced_testcase {
    /**
     * Call the grade report service as the grade modal does.
     *
     * @param int $courseid
     * @param int $userid
     * @return array The web service response.
     */
    private function call(int $courseid, int $userid): array {
        $_POST['sesskey'] = sesskey();
        return \core_external\external_api::call_external_function('format_mtubebs_get_user_grade_report', [
            'courseid' => $courseid,
            'userid' => $userid,
        ]);
    }

    /**
     * A learner gets one refusal for a missing, a suspended and an ordinary other user.
     *
     * Before, the three gave three different errors (invalid user, suspended, no permission), so the
     * answer told which ids exist. Controls in the same method: the learner's own report is served,
     * and a teacher still gets core's answers (the missing id is an invalid user, the classmate's
     * report is served).
     */
    public function test_a_learner_gets_one_refusal_for_any_other_user(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'mtubebs']);
        $student = $generator->create_and_enrol($course, 'student');
        $classmate = $generator->create_and_enrol($course, 'student');
        $suspended = $generator->create_and_enrol($course, 'student');
        $DB->set_field('user', 'suspended', 1, ['id' => $suspended->id]);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {user}') + 100;

        $this->setUser($student);
        $codes = [];
        foreach ([$missing, (int) $suspended->id, (int) $classmate->id] as $userid) {
            $response = $this->call((int) $course->id, $userid);
            $this->assertTrue($response['error']);
            $codes[] = $response['exception']->errorcode;
        }
        $this->assertSame(['nopermissiontoviewgrades', 'nopermissiontoviewgrades', 'nopermissiontoviewgrades'], $codes);

        $response = $this->call((int) $course->id, 0);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $response = $this->call((int) $course->id, (int) $student->id);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));

        $this->setUser($teacher);
        $response = $this->call((int) $course->id, $missing);
        $this->assertTrue($response['error']);
        $this->assertSame('invaliduser', $response['exception']->errorcode);
        $response = $this->call((int) $course->id, (int) $classmate->id);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
    }

    /**
     * With visible groups a learner in no group reads their own report; the active group limits only who views
     * the grades of others.
     *
     * The group core makes active for such a learner is the first of the course, which they are not in. The
     * control in the same method: a teacher asking for the same learner under that group gets the notice.
     */
    public function test_a_learner_in_no_group_reads_their_own_report(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'mtubebs', 'groupmode' => VISIBLEGROUPS]);
        $group = $generator->create_group(['courseid' => $course->id]);
        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $report = function (int $userid) use ($course): array {
            $response = $this->call((int) $course->id, $userid);
            $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
            return $response['data'];
        };
        $notice = get_string('groupusernotmember', 'error');

        $this->setUser($student);
        $this->assertSame((int) $group->id, (int) groups_get_course_group($course));
        foreach ([0, (int) $student->id] as $userid) {
            $data = $report($userid);
            $this->assertSame('user-report-' . $student->id, $data['reportcontainerid']);
            $this->assertStringNotContainsString($notice, $data['html']);
        }

        $this->setUser($teacher);
        $_GET['group'] = $group->id;
        $this->assertSame((int) $group->id, (int) groups_get_course_group($course, true));
        unset($_GET['group']);
        $data = $report((int) $student->id);
        $this->assertSame('', $data['reportcontainerid']);
        $this->assertStringContainsString($notice, $data['html']);
    }
}
