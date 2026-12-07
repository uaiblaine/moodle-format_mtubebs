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

namespace format_mtubebs\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use format_mtubebs\local\resume;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The resume preference is found per course, so the per-user deletes reach it.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(provider::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass */
    private \stdClass $course1;

    /** @var \stdClass */
    private \stdClass $course2;

    /**
     * Two courses of the format.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course1 = $this->getDataGenerator()->create_course(['format' => 'mtubebs']);
        $this->course2 = $this->getDataGenerator()->create_course(['format' => 'mtubebs']);
    }

    /**
     * A user with the resume preference of the given courses.
     *
     * @param \stdClass ...$courses
     * @return \stdClass
     */
    private function user_with_preferences(\stdClass ...$courses): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        foreach ($courses as $course) {
            set_user_preference(resume::PREFIX . $course->id, '1', $user);
        }
        return $user;
    }

    /**
     * The names of this plugin's preferences a user holds, sorted.
     *
     * @param \stdClass $user
     * @return string[]
     */
    private function preference_names(\stdClass $user): array {
        global $DB;
        $names = $DB->get_fieldset_select(
            'user_preferences',
            'name',
            'userid = :userid AND ' . $DB->sql_like('name', ':prefix'),
            ['userid' => $user->id, 'prefix' => $DB->sql_like_escape(resume::PREFIX) . '%']
        );
        sort($names);
        return $names;
    }

    /**
     * The user ids the provider finds in a course, as integers.
     *
     * @param \stdClass $course
     * @return int[]
     */
    private function users_in(\stdClass $course): array {
        $userlist = new userlist(\context_course::instance($course->id), 'format_mtubebs');
        provider::get_users_in_context($userlist);
        return array_map('intval', $userlist->get_userids());
    }

    /**
     * Core's compliance check, which plugin CI never runs on its own.
     */
    public function test_the_component_is_compliant(): void {
        $this->assertTrue((new \core_privacy\manager())->component_is_compliant('format_mtubebs'));
    }

    /**
     * A user is found in each course they hold the preference of, and nowhere else.
     *
     * The control is a user without the preference, found nowhere; an orphaned preference (its course
     * deleted) names no context.
     */
    public function test_a_user_is_found_in_the_courses_of_their_preferences(): void {
        global $DB;
        $user = $this->user_with_preferences($this->course1);
        $none = $this->getDataGenerator()->create_user();
        $context1 = \context_course::instance($this->course1->id);

        $this->assertSame(
            [(int) $context1->id],
            array_map('intval', provider::get_contexts_for_userid((int) $user->id)->get_contextids())
        );
        $this->assertSame([], provider::get_contexts_for_userid((int) $none->id)->get_contextids());

        $this->assertContains((int) $user->id, $this->users_in($this->course1));
        $this->assertNotContains((int) $none->id, $this->users_in($this->course1));
        $this->assertNotContains((int) $user->id, $this->users_in($this->course2));

        $orphan = $this->getDataGenerator()->create_user();
        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {course}') + 100;
        set_user_preference(resume::PREFIX . $missing, '1', $orphan);
        set_user_preference(resume::PREFIX . 'x' . $this->course1->id, '1', $orphan);
        $this->assertSame([], provider::get_contexts_for_userid((int) $orphan->id)->get_contextids());
        $this->assertNotContains((int) $orphan->id, $this->users_in($this->course1));
    }

    /**
     * The contexts the finder returns drive the per-user delete: course 1's preference goes, course 2's stays.
     */
    public function test_delete_for_user_removes_the_found_courses_preference_only(): void {
        $user = $this->user_with_preferences($this->course1, $this->course2);
        $other = $this->user_with_preferences($this->course1);
        $context1 = \context_course::instance($this->course1->id);

        $found = provider::get_contexts_for_userid((int) $user->id)->get_contextids();
        $this->assertContains((int) $context1->id, array_map('intval', $found));

        provider::delete_data_for_user(new approved_contextlist($user, 'format_mtubebs', [$context1->id]));

        $this->assertSame([resume::PREFIX . $this->course2->id], $this->preference_names($user));
        $this->assertSame([resume::PREFIX . $this->course1->id], $this->preference_names($other));
    }

    /**
     * The users the finder returns drive the delete for a list of users, and the course-wide delete takes all.
     */
    public function test_delete_for_users_and_for_the_context(): void {
        $user = $this->user_with_preferences($this->course1, $this->course2);
        $other = $this->user_with_preferences($this->course1);
        $context1 = \context_course::instance($this->course1->id);

        $this->assertContains((int) $user->id, $this->users_in($this->course1));
        provider::delete_data_for_users(new approved_userlist($context1, 'format_mtubebs', [(int) $user->id]));

        $this->assertSame([resume::PREFIX . $this->course2->id], $this->preference_names($user));
        $this->assertSame([resume::PREFIX . $this->course1->id], $this->preference_names($other));

        provider::delete_data_for_all_users_in_context($context1);

        $this->assertSame([], $this->preference_names($other));
        $this->assertSame([resume::PREFIX . $this->course2->id], $this->preference_names($user));
    }

    /**
     * The preference is exported with the course it belongs to.
     */
    public function test_the_preference_is_exported(): void {
        $user = $this->user_with_preferences($this->course1);

        provider::export_user_preferences((int) $user->id);

        $exported = writer::with_context(\context_system::instance())->get_user_preferences('format_mtubebs');
        $name = resume::PREFIX . $this->course1->id;
        $this->assertSame('1', $exported->$name->value);
    }
}
