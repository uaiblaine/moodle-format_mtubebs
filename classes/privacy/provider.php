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

use context_course;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider implementation for format_mtubebs.
 *
 * @package    format_mtubebs
 * @copyright  2025 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * The user preference for the section to resume into on a return visit.
     *
     * Taken from the class that writes it, so the name has one definition.
     */
    public const SECTION_PREFERENCES_RESUME = \format_mtubebs\local\resume::PREFIX;

    /**
     * Returns meta data about this system.
     *
     * @param collection $collection The initialised collection to add items to.
     * @return collection A listing of user data stored through this system.
     */
    public static function get_metadata(collection $collection): collection {
        // Core's table: a course's options name its contacts by user id (format_mtubebs_normalize_coursecontacts()).
        $collection->add_database_table(
            'course_format_options',
            ['value' => 'privacy:metadata:course_format_options:value'],
            'privacy:metadata:course_format_options'
        );
        $collection->add_user_preference(
            self::SECTION_PREFERENCES_RESUME,
            'privacy:metadata:preference:mtubebslastsection'
        );

        return $collection;
    }

    /**
     * Export all user preferences for this plugin.
     *
     * @param int $userid The userid of the user whose data is to be exported.
     */
    public static function export_user_preferences(int $userid): void {
        // Read the stored preferences rather than walking the user's enrolments. These are
        // written for any course the user opens, which includes courses reached through a
        // capability instead of an enrolment - admins, managers, teachers - and courses the
        // user has since been unenrolled from. Enumerating enrolments missed all of those.
        foreach (self::get_stored_course_preferences($userid) as $preferencename => $entry) {
            writer::export_user_preference(
                'format_mtubebs',
                $preferencename,
                $entry->value,
                get_string('preference:mtubebslastsection', 'format_mtubebs', self::get_course_label($entry->courseid))
            );
        }
    }

    /**
     * Stored per-course preferences for a user, keyed by preference name.
     *
     * @param int $userid User id.
     * @return \stdClass[] Objects with prefix, courseid and value.
     */
    private static function get_stored_course_preferences(int $userid): array {
        global $DB;

        $found = [];
        $prefix = self::SECTION_PREFERENCES_RESUME;
        $like = $DB->sql_like('name', ':name');
        $records = $DB->get_records_select(
            'user_preferences',
            "userid = :userid AND {$like}",
            ['userid' => $userid, 'name' => $DB->sql_like_escape($prefix) . '%'],
            'name'
        );

        foreach ($records as $record) {
            $suffix = substr($record->name, strlen($prefix));
            // Only a bare course id belongs to this plugin.
            if ($suffix === '' || !ctype_digit($suffix)) {
                continue;
            }
            $found[$record->name] = (object) [
                'prefix' => $prefix,
                'courseid' => (int) $suffix,
                'value' => $record->value,
            ];
        }

        return $found;
    }

    /**
     * A human-readable label for a course that may no longer exist.
     *
     * @param int $courseid Course id.
     * @return string
     */
    private static function get_course_label(int $courseid): string {
        global $DB;

        $fullname = $DB->get_field('course', 'fullname', ['id' => $courseid]);
        if ($fullname === false) {
            // Orphaned preference: the course is gone, so name it by id.
            return get_string('course') . ' ' . $courseid;
        }

        return format_string($fullname, true, ['context' => context_course::instance($courseid)]);
    }

    /**
     * Get the list of contexts that contain user information for the specified user.
     *
     * @param int $userid The user to search.
     * @return contextlist The contextlist containing the list of contexts used in this plugin.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;

        // Two kinds of data name the user: a resume preference per course, which core exports with the
        // user's preferences but never deletes per course, and a listing among a course's contacts. The
        // preference's course id is read from the name in PHP (casting the suffix in SQL is
        // database-specific).
        $contextlist = new contextlist();
        $courseids = [];
        foreach (self::get_stored_course_preferences($userid) as $entry) {
            $courseids[$entry->courseid] = $entry->courseid;
        }
        foreach (self::get_course_contacts() as $courseid => $contacts) {
            if (isset(self::contact_userids($contacts)[$userid])) {
                $courseids[$courseid] = $courseid;
            }
        }
        if ($courseids === []) {
            return $contextlist;
        }

        // The context join keeps only courses that still exist.
        [$insql, $params] = $DB->get_in_or_equal(array_values($courseids), SQL_PARAMS_NAMED, 'course');
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
              WHERE ctx.contextlevel = :contextlevel AND ctx.instanceid {$insql}",
            ['contextlevel' => CONTEXT_COURSE] + $params
        );
        return $contextlist;
    }

    /**
     * Get the list of users who have data within a context.
     *
     * @param userlist $userlist The userlist containing users who have data in this context/plugin combination.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof context_course) {
            return;
        }

        // The exact name of this course's preference: a LIKE on the prefix would also match the
        // course ids that start with this one's digits.
        $userlist->add_from_sql(
            'userid',
            'SELECT up.userid FROM {user_preferences} up WHERE up.name = :name',
            ['name' => self::SECTION_PREFERENCES_RESUME . (int) $context->instanceid]
        );

        $contacts = self::get_course_contacts((int) $context->instanceid);
        if (isset($contacts[(int) $context->instanceid])) {
            $userlist->add_users(array_keys(self::contact_userids($contacts[(int) $context->instanceid])));
        }
    }

    /**
     * Export all user data for the specified user, in the specified contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts to export information for.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        $userid = (int) $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof context_course) {
                continue;
            }
            $contacts = self::get_course_contacts((int) $context->instanceid);
            foreach ($contacts[(int) $context->instanceid] ?? [] as $contact) {
                if (self::entry_userid($contact) !== $userid) {
                    continue;
                }
                $description = is_array($contact) && is_scalar($contact['description'] ?? null)
                    ? (string) $contact['description']
                    : '';
                writer::with_context($context)->export_data(
                    [get_string('privacy:path:coursecontacts', 'format_mtubebs')],
                    (object) [
                        'iscontact' => transform::yesno(true),
                        'description' => clean_param($description, PARAM_TEXT),
                    ]
                );
            }
        }
    }

    /**
     * Delete all data for all users in the specified context.
     *
     * @param \context $context The specific context to delete data for.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        if (!$context instanceof context_course) {
            return;
        }

        // Nothing else removes these. Core only wipes user_preferences in the CONTEXT_USER
        // branch of its own provider.
        self::delete_course_preferences($context->instanceid);
        self::remove_course_contacts((int) $context->instanceid, null);
    }

    /**
     * Delete all user data for the specified user, in the specified contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts and user information to delete information for.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        if ($contextlist->count() === 0) {
            return;
        }

        $user = $contextlist->get_user();
        $courseids = [];

        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof context_course) {
                $courseids[] = $context->instanceid;
            }
        }

        if ($courseids === []) {
            return;
        }

        self::delete_course_preferences($courseids, [$user->id]);
        foreach ($courseids as $courseid) {
            self::remove_course_contacts((int) $courseid, [(int) $user->id]);
        }
    }

    /**
     * Delete multiple users within a single context.
     *
     * @param approved_userlist $userlist The approved context and user information to delete information for.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();

        if ($context->contextlevel != CONTEXT_COURSE) {
            return;
        }

        $userids = $userlist->get_userids();

        if ($userids === []) {
            return;
        }

        self::delete_course_preferences($context->instanceid, $userids);
        self::remove_course_contacts((int) $context->instanceid, array_map('intval', $userids));
    }

    /**
     * The rows that hold this format's options, one per course, decoded.
     *
     * Only the format's own options row is read, and the LIKE only spares decoding every course's
     * options: the decision is made on the decoded key. The list is read raw, never through
     * format_mtubebs_normalize_coursecontacts(): core's course form and a restore store it without that
     * cap and cleaning, and a user past the cap would otherwise be neither found nor erased.
     *
     * @param int|null $courseid Restrict to one course; every course of the format when null.
     * @return array[] Course id => the stored entries, as stored, for each course that has a list.
     */
    private static function get_course_contacts(?int $courseid = null): array {
        $found = [];
        foreach (self::get_options_rows($courseid) as $row) {
            $contacts = self::decode_contacts($row['options']['coursecontacts'] ?? null);
            if ($contacts !== []) {
                $found[$row['courseid']] = $contacts;
            }
        }
        return $found;
    }

    /**
     * The decoded options of the courses that store contacts.
     *
     * @param int|null $courseid Restrict to one course.
     * @return array[] Each ['courseid' => int, 'options' => array].
     */
    private static function get_options_rows(?int $courseid): array {
        global $DB;

        $params = [
            'format' => 'mtubebs',
            'name' => 'formatoptionstext',
            'needle' => '%coursecontacts%',
        ];
        $where = 'cfo.format = :format AND cfo.name = :name AND cfo.sectionid = 0 AND ' .
            $DB->sql_like('cfo.value', ':needle');
        if ($courseid !== null) {
            $where .= ' AND cfo.courseid = :courseid';
            $params['courseid'] = $courseid;
        }

        $rows = [];
        $records = $DB->get_recordset_sql(
            "SELECT cfo.id, cfo.courseid, cfo.value
               FROM {course_format_options} cfo
               JOIN {course} c ON c.id = cfo.courseid
              WHERE {$where}",
            $params
        );
        foreach ($records as $record) {
            $options = json_decode((string) $record->value, true);
            if (is_array($options) && array_key_exists('coursecontacts', $options)) {
                $rows[] = ['courseid' => (int) $record->courseid, 'options' => $options];
            }
        }
        $records->close();
        return $rows;
    }

    /**
     * The stored contacts list as its entries, with the same tolerance as the format's reader.
     *
     * @param mixed $stored The stored value: a JSON string, a comma separated string or an array.
     * @return array The entries exactly as stored.
     */
    private static function decode_contacts($stored): array {
        if (is_string($stored)) {
            $decoded = json_decode($stored, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
            $stored = array_map('trim', explode(',', $stored));
        }
        return is_array($stored) ? $stored : [];
    }

    /**
     * The user id an entry of the stored list names.
     *
     * @param mixed $entry One stored entry.
     * @return int The user id, 0 when it names none or names a number that is no user id.
     */
    private static function entry_userid($entry): int {
        if (is_array($entry) && array_key_exists('userid', $entry)) {
            $userid = is_scalar($entry['userid']) ? (int) $entry['userid'] : 0;
        } else {
            $userid = is_numeric($entry) ? (int) $entry : 0;
        }
        return $userid > 0 ? $userid : 0;
    }

    /**
     * The user ids of a contacts list, as keys.
     *
     * @param array $contacts Stored entries.
     * @return bool[] User id => true.
     */
    private static function contact_userids(array $contacts): array {
        $ids = [];
        foreach ($contacts as $contact) {
            $ids[self::entry_userid($contact)] = true;
        }
        unset($ids[0]);
        return $ids;
    }

    /**
     * Take users out of a course's contacts, or empty the list.
     *
     * Only the entries naming the users go: every other entry is written back as stored, beyond the
     * form's cap and uncleaned, in the shape the list was stored in. The course format cache is reset
     * so every reader sees it.
     *
     * @param int $courseid Course id.
     * @param int[]|null $userids Users to remove; null empties the list.
     */
    private static function remove_course_contacts(int $courseid, ?array $userids): void {
        global $DB;

        foreach (self::get_options_rows($courseid) as $row) {
            $options = $row['options'];
            $stored = $options['coursecontacts'];
            $contacts = self::decode_contacts($stored);
            $kept = $userids === null ? [] : array_values(array_filter(
                $contacts,
                static fn($contact): bool => !in_array(self::entry_userid($contact), $userids, true)
            ));
            if ($kept === $contacts) {
                continue;
            }
            $options['coursecontacts'] = is_string($stored) ? json_encode($kept) : $kept;
            $DB->set_field(
                'course_format_options',
                'value',
                json_encode($options),
                ['courseid' => $courseid, 'format' => 'mtubebs', 'name' => 'formatoptionstext', 'sectionid' => 0]
            );
            \core_courseformat\base::reset_course_cache($courseid);
        }
    }

    /**
     * Remove this plugin's per-course preferences.
     *
     * @param int|int[] $courseids Course id or ids.
     * @param int[] $userids Restrict to these users; all users when empty.
     */
    private static function delete_course_preferences($courseids, array $userids = []): void {
        global $DB;

        $names = [];
        foreach ((array) $courseids as $courseid) {
            $names[] = self::SECTION_PREFERENCES_RESUME . (int) $courseid;
        }

        if ($names === []) {
            return;
        }

        [$namesql, $params] = $DB->get_in_or_equal($names, SQL_PARAMS_NAMED, 'pref');
        $select = "name {$namesql}";

        if ($userids !== []) {
            [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'usr');
            $select .= " AND userid {$usersql}";
            $params += $userparams;
        }

        $DB->delete_records_select('user_preferences', $select, $params);
    }
}
