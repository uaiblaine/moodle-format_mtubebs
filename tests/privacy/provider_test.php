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

    /**
     * The metadata declares the course contacts the course options keep, beside the preference.
     *
     * A course's options name the teachers shown as its contacts by user id
     * (format_mtubebs_normalize_coursecontacts()).
     */
    public function test_metadata_declares_the_course_contacts(): void {
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('format_mtubebs'));

        $tables = [];
        $preferences = [];
        foreach ($collection->get_collection() as $item) {
            if ($item instanceof \core_privacy\local\metadata\types\database_table) {
                $tables[$item->get_name()] = $item->get_privacy_fields();
            } else if ($item instanceof \core_privacy\local\metadata\types\user_preference) {
                $preferences[] = $item->get_name();
            }
        }
        $this->assertArrayHasKey('course_format_options', $tables);
        $this->assertArrayHasKey('value', $tables['course_format_options']);
        $this->assertContains(provider::SECTION_PREFERENCES_RESUME, $preferences);
        foreach ($tables['course_format_options'] + ['' => 'privacy:metadata:course_format_options'] as $string) {
            $this->assertTrue(get_string_manager()->string_exists($string, 'format_mtubebs'), $string);
        }
    }

    /**
     * Store contacts in a course's options the way the options form saves them.
     *
     * @param \stdClass $course
     * @param \stdClass[] $users Contacts, each described by its own username.
     * @param string $format Format row to write: the plugin's own unless a test needs another.
     */
    private function store_contacts(\stdClass $course, array $users, string $format = 'mtubebs'): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/format/lib.php');
        $list = [];
        foreach ($users as $user) {
            $list[] = ['userid' => (int) $user->id, 'description' => 'About ' . $user->username];
        }
        $value = json_encode(['showcoursecontacts' => 1, 'coursecontacts' => json_encode($list)]);
        $DB->delete_records('course_format_options', [
            'courseid' => $course->id,
            'format' => $format,
            'name' => 'formatoptionstext',
        ]);
        $DB->insert_record('course_format_options', (object) [
            'courseid' => $course->id,
            'format' => $format,
            'sectionid' => 0,
            'name' => 'formatoptionstext',
            'value' => $value,
        ]);
        \core_courseformat\base::reset_course_cache($course->id);
    }

    /**
     * The contact user ids a course keeps, as the format reads them.
     *
     * @param \stdClass $course
     * @return int[]
     */
    private function stored_contact_ids(\stdClass $course): array {
        $options = course_get_format($course->id)->get_format_options();
        return array_map(
            static fn($c) => (int) $c['userid'],
            format_mtubebs_normalize_coursecontacts($options['coursecontacts'])
        );
    }

    /**
     * Contacts are found by the format's own options row only.
     *
     * The control is a course of another format whose options row holds the same key naming the same
     * user: it is not found. An unlisted user is found nowhere in the same fixture.
     */
    public function test_a_listed_contact_is_found_in_the_courses_of_the_format_only(): void {
        $listed = $this->getDataGenerator()->create_user();
        $unlisted = $this->getDataGenerator()->create_user();
        $topics = $this->getDataGenerator()->create_course(['format' => 'topics']);
        $this->store_contacts($this->course1, [$listed]);
        $this->store_contacts($topics, [$listed], 'topics');

        $contextids = array_map('intval', provider::get_contexts_for_userid((int) $listed->id)->get_contextids());
        $this->assertSame([(int) \context_course::instance($this->course1->id)->id], $contextids);
        $this->assertSame([], provider::get_contexts_for_userid((int) $unlisted->id)->get_contextids());

        $this->assertSame([(int) $listed->id], $this->users_in($this->course1));
        $this->assertSame([], $this->users_in($this->course2));
        $this->assertSame([], $this->users_in($topics));
    }

    /**
     * The export says the user is a contact and gives the description, from a context of the user's list.
     */
    public function test_the_contact_listing_is_exported(): void {
        $listed = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->store_contacts($this->course1, [$other, $listed]);
        $context1 = \context_course::instance($this->course1->id);

        // The privacy manager runs as somebody else than the subject.
        $this->setAdminUser();
        provider::export_user_data(new approved_contextlist($listed, 'format_mtubebs', [$context1->id]));

        $data = writer::with_context($context1)->get_data([get_string('privacy:path:coursecontacts', 'format_mtubebs')]);
        $this->assertSame(get_string('yes'), $data->iscontact);
        $this->assertSame('About ' . $listed->username, $data->description);
    }

    /**
     * Store a contacts list as raw entries, as a restore or a raw post could write it.
     *
     * @param \stdClass $course
     * @param array $entries Entries exactly as stored.
     */
    private function store_raw_contacts(\stdClass $course, array $entries): void {
        global $DB;
        $DB->delete_records('course_format_options', ['courseid' => $course->id, 'name' => 'formatoptionstext']);
        $DB->insert_record('course_format_options', (object) [
            'courseid' => $course->id,
            'format' => 'mtubebs',
            'sectionid' => 0,
            'name' => 'formatoptionstext',
            'value' => json_encode(['showcoursecontacts' => 1, 'coursecontacts' => json_encode($entries)]),
        ]);
        \core_courseformat\base::reset_course_cache($course->id);
    }

    /**
     * A stored description that is not a string exports as empty, and a negative id names nobody.
     *
     * The control in the same method: a real user in the same list is found and exported.
     */
    public function test_malformed_stored_contacts_are_tolerated(): void {
        $real = $this->getDataGenerator()->create_user();
        $this->store_raw_contacts($this->course1, [
            ['userid' => (int) $real->id, 'description' => ['x']],
            ['userid' => -5, 'description' => 'Negative'],
            -5,
        ]);
        $context1 = \context_course::instance($this->course1->id);

        $this->assertSame([(int) $real->id], $this->users_in($this->course1));
        $this->assertSame([], provider::get_contexts_for_userid(5)->get_contextids());
        $this->assertSame([], provider::get_contexts_for_userid(-5)->get_contextids());
        $this->assertSame(
            [(int) $context1->id],
            array_map('intval', provider::get_contexts_for_userid((int) $real->id)->get_contextids())
        );

        $this->setAdminUser();
        provider::export_user_data(new approved_contextlist($real, 'format_mtubebs', [$context1->id]));
        $data = writer::with_context($context1)->get_data([get_string('privacy:path:coursecontacts', 'format_mtubebs')]);
        $this->assertSame(get_string('yes'), $data->iscontact);
        $this->assertSame('', $data->description);
    }

    /**
     * Deleting one user keeps the other contact, in the course asked and no other.
     */
    public function test_delete_for_user_and_users_keeps_the_other_contacts(): void {
        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();
        $third = $this->getDataGenerator()->create_user();
        $this->store_contacts($this->course1, [$first, $second, $third]);
        $this->store_contacts($this->course2, [$first, $second]);
        $context1 = \context_course::instance($this->course1->id);

        $this->setAdminUser();
        provider::delete_data_for_user(new approved_contextlist($first, 'format_mtubebs', [$context1->id]));
        $this->assertSame([(int) $second->id, (int) $third->id], $this->stored_contact_ids($this->course1));
        $this->assertSame([(int) $first->id, (int) $second->id], $this->stored_contact_ids($this->course2));

        provider::delete_data_for_users(new approved_userlist($context1, 'format_mtubebs', [(int) $second->id]));
        $this->assertSame([(int) $third->id], $this->stored_contact_ids($this->course1));
        $this->assertSame([(int) $first->id, (int) $second->id], $this->stored_contact_ids($this->course2));
    }

    /**
     * Deleting a context empties that course's list and no other, and leaves its other options.
     */
    public function test_delete_for_all_users_in_context_empties_the_list(): void {
        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();
        $this->store_contacts($this->course1, [$first, $second]);
        $this->store_contacts($this->course2, [$first]);

        $this->setAdminUser();
        provider::delete_data_for_all_users_in_context(\context_course::instance($this->course1->id));

        $this->assertSame([], $this->stored_contact_ids($this->course1));
        $this->assertSame([(int) $first->id], $this->stored_contact_ids($this->course2));
        $this->assertSame([], $this->users_in($this->course1));
        $this->assertSame(1, (int) course_get_format($this->course1->id)->get_format_options()['showcoursecontacts']);
    }

    /**
     * A list stored raw, past the form's cap, is read and erased by user id and nothing else changes.
     *
     * Core's course form and a restore store the options without the save filter: 25 entries, the subject
     * at position 23, a dirty description on another one. The control is the other 24 entries, which must
     * come back byte for byte.
     */
    public function test_a_subject_past_the_cap_is_found_exported_and_erased_leaving_the_rest_as_stored(): void {
        global $DB;
        $subject = $this->getDataGenerator()->create_user();
        $list = [];
        for ($i = 1; $i <= 25; $i++) {
            $list[] = ['userid' => $i === 23 ? (int) $subject->id : 900000 + $i, 'description' => 'Entry ' . $i];
        }
        $list[4]['description'] = '<b>Dirty</b> & <i>text</i>';
        $list[22]['description'] = '<b>Mine</b>';
        $raw = json_encode(['coursecontacts' => json_encode($list)]);
        $where = ['courseid' => $this->course1->id, 'name' => 'formatoptionstext'];
        $DB->delete_records('course_format_options', $where);
        $DB->insert_record('course_format_options', (object) [
            'courseid' => $this->course1->id,
            'format' => 'mtubebs',
            'sectionid' => 0,
            'name' => 'formatoptionstext',
            'value' => $raw,
        ]);
        $context1 = \context_course::instance($this->course1->id);

        $this->assertSame([(int) $context1->id], array_map(
            'intval',
            provider::get_contexts_for_userid((int) $subject->id)->get_contextids()
        ));
        $this->assertContains((int) $subject->id, $this->users_in($this->course1));

        $this->setAdminUser();
        provider::export_user_data(new approved_contextlist($subject, 'format_mtubebs', [$context1->id]));
        $data = writer::with_context($context1)->get_data([get_string('privacy:path:coursecontacts', 'format_mtubebs')]);
        $this->assertSame('Mine', $data->description);

        provider::delete_data_for_user(new approved_contextlist($subject, 'format_mtubebs', [$context1->id]));

        $stored = json_decode(
            $DB->get_field('course_format_options', 'value', ['courseid' => $this->course1->id, 'name' => 'formatoptionstext']),
            true
        );
        $expected = $list;
        unset($expected[22]);
        $this->assertSame(json_encode(array_values($expected)), $stored['coursecontacts']);
        $this->assertNotContains((int) $subject->id, $this->users_in($this->course1));
    }
}
