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

namespace format_mtubebs\form;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Who may save the format options dialogue, and where the save goes.
 *
 * Every test goes through core_form_dynamic_form, the web service the dialogue calls, so the
 * context, the access check and the write are the ones a browser reaches.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(formatoptions_form::class)]
final class formatoptions_form_test extends \advanced_testcase {
    /** @var \stdClass The teacher's course. */
    private \stdClass $course;

    /** @var \stdClass A course of the same format the teacher does not teach. */
    private \stdClass $othercourse;

    /** @var \stdClass Editing teacher of $course only. */
    private \stdClass $teacher;

    /**
     * Two courses of the format and a teacher of the first.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['format' => 'mtubebs']);
        $this->othercourse = $generator->create_course(['format' => 'mtubebs']);
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
    }

    /**
     * Submit the dialogue through the web service it calls.
     *
     * @param array $posted Values the client posts besides the form's own fields.
     * @return array The web service response: 'error' and 'exception', or 'data'.
     */
    private function submit(array $posted): array {
        global $PAGE, $OUTPUT;
        // A request renders on a page of its own, as core's web service expects of the first call:
        // a requirements manager in place and the theme set up by the bootstrap renderer's header().
        $PAGE = new \moodle_page();
        $PAGE->requires->is_head_done();
        $OUTPUT = new \bootstrap_renderer();
        $_POST['sesskey'] = sesskey();
        $formdata = http_build_query($posted + [
            'sesskey' => sesskey(),
            '_qf__format_mtubebs_form_formatoptions_form' => 1,
            'showcoursecontacts' => 0,
            'sectionlabel' => 'chapter',
            'gradetablestyle' => 'core',
            'announcementtitle' => 'Marker',
        ], '', '&');
        ob_start();
        try {
            return \core_external\external_api::call_external_function('core_form_dynamic_form', [
                'form' => formatoptions_form::class,
                'formdata' => $formdata,
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The announcement title a course's options hold now.
     *
     * @param \stdClass $course
     * @return string
     */
    private function stored_marker(\stdClass $course): string {
        return (string) (course_get_format($course->id)->get_format_options()['announcementtitle'] ?? '');
    }

    /**
     * The error code of a refused call, failing the test when the call was accepted.
     *
     * @param array $response
     * @return string
     */
    private function errorcode(array $response): string {
        $this->assertTrue($response['error'], 'the call was accepted');
        return (string) $response['exception']->errorcode;
    }

    /**
     * A teacher posting their own course's context with another course's id writes nowhere.
     *
     * The control in the same method: the same teacher with their own id saves their course.
     */
    public function test_a_posted_id_of_another_course_is_refused(): void {
        $this->setUser($this->teacher);
        $context = \context_course::instance($this->course->id);

        $response = $this->submit([
            'origin' => 'coursepage',
            'contextid' => $context->id,
            'id' => $this->othercourse->id,
        ]);

        $this->assertSame('invalidparameter', $this->errorcode($response));
        $this->assertSame('', $this->stored_marker($this->othercourse));
        $this->assertSame('', $this->stored_marker($this->course));

        $response = $this->submit([
            'origin' => 'coursepage',
            'contextid' => $context->id,
            'id' => $this->course->id,
        ]);

        $this->assertFalse($response['error']);
        $this->assertTrue($response['data']['submitted']);
        $this->assertSame('Marker', $this->stored_marker($this->course));
        $this->assertSame('', $this->stored_marker($this->othercourse));
    }

    /**
     * The options of another course are not read into the form for a teacher of this one.
     *
     * The form is loaded (not submitted) the way the dialogue opens it; the control is the
     * teacher's own course, whose stored title the form shows.
     */
    public function test_the_form_never_shows_another_courses_options(): void {
        course_get_format($this->othercourse->id)->update_course_format_options([
            'formatoptionstext' => json_encode(['announcementtitle' => 'Secret of the other course']),
        ]);
        course_get_format($this->course->id)->update_course_format_options([
            'formatoptionstext' => json_encode(['announcementtitle' => 'Own title']),
        ]);
        $this->setUser($this->teacher);
        $context = \context_course::instance($this->course->id);

        $load = function (int $id) use ($context): array {
            $_POST['sesskey'] = sesskey();
            ob_start();
            try {
                return \core_external\external_api::call_external_function('core_form_dynamic_form', [
                    'form' => formatoptions_form::class,
                    'formdata' => http_build_query(['origin' => 'coursepage', 'contextid' => $context->id, 'id' => $id], '', '&'),
                ]);
            } finally {
                ob_end_clean();
            }
        };

        $response = $load((int) $this->othercourse->id);
        $this->assertSame('invalidparameter', $this->errorcode($response));

        $response = $load((int) $this->course->id);
        $this->assertFalse($response['error']);
        $this->assertStringContainsString('Own title', $response['data']['html']);
        $this->assertStringNotContainsString('Secret of the other course', $response['data']['html']);
    }

    /**
     * The site-wide default is written only by a holder of moodle/site:config.
     *
     * A teacher posts the settings page's origin with their own course context: refused, the
     * setting unchanged. A site manager holds moodle/course:update in the system context but not
     * moodle/site:config: refused too. The administrator posting what the admin page posts (the
     * front page course and its context) writes it.
     */
    public function test_the_site_default_needs_site_config(): void {
        global $DB;
        set_config('formatoptions', '', 'format_mtubebs');
        $this->setUser($this->teacher);

        $response = $this->submit([
            'origin' => 'settingspage',
            'contextid' => \context_course::instance($this->course->id)->id,
            'id' => $this->course->id,
        ]);

        $this->assertSame('nopermissions', $this->errorcode($response));
        $this->assertSame('', (string) get_config('format_mtubebs', 'formatoptions'));
        $this->assertSame('', $this->stored_marker($this->course));

        $manager = $this->getDataGenerator()->create_user();
        $managerrole = (int) $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($managerrole, $manager->id, \context_system::instance()->id);
        $this->setUser($manager);
        $this->assertTrue(has_capability('moodle/course:update', \context_system::instance()));
        $this->assertFalse(has_capability('moodle/site:config', \context_system::instance()));
        $response = $this->submit([
            'origin' => 'settingspage',
            'contextid' => \context_course::instance(SITEID)->id,
            'id' => SITEID,
        ]);

        $this->assertSame('nopermissions', $this->errorcode($response));
        $this->assertSame('', (string) get_config('format_mtubebs', 'formatoptions'));

        $this->setAdminUser();
        $response = $this->submit([
            'origin' => 'settingspage',
            'contextid' => \context_course::instance(SITEID)->id,
            'id' => SITEID,
        ]);

        $this->assertFalse($response['error']);
        $this->assertTrue($response['data']['submitted']);
        $saved = json_decode((string) get_config('format_mtubebs', 'formatoptions'), true);
        $this->assertSame('Marker', $saved['announcementtitle']);
        $this->assertSame('', $this->stored_marker($this->course));
    }

    /**
     * A context that is not a course decides nothing, even for a holder of course:update there.
     *
     * A manager of the category holds moodle/course:update in the category context and in the
     * course below it: the category context is refused, the course context (control) saves. The
     * course settings origin is posted because the course page's format check would refuse the
     * category in the context check's place.
     */
    public function test_a_context_that_is_not_a_course_is_refused(): void {
        global $DB;
        $manager = $this->getDataGenerator()->create_user();
        $categorycontext = \context_coursecat::instance((int) $this->course->category);
        $managerrole = (int) $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($managerrole, $manager->id, $categorycontext->id);
        $this->setUser($manager);
        $this->assertTrue(has_capability('moodle/course:update', $categorycontext));

        $response = $this->submit([
            'origin' => 'courseedit',
            'contextid' => $categorycontext->id,
            'id' => $this->course->id,
        ]);

        $this->assertSame('invalidparameter', $this->errorcode($response));
        $this->assertSame('', $this->stored_marker($this->course));

        $response = $this->submit([
            'origin' => 'coursepage',
            'contextid' => \context_course::instance($this->course->id)->id,
            'id' => $this->course->id,
        ]);

        $this->assertFalse($response['error']);
        $this->assertSame('Marker', $this->stored_marker($this->course));
    }

    /**
     * An origin outside the dialogue's three is refused; the course settings page's own is not.
     *
     * The course settings page's button has no data-origin, so the client posts "undefined":
     * the dialogue then returns the options to that page's form and writes nothing itself.
     */
    public function test_an_unknown_origin_is_refused_and_the_course_settings_page_writes_nothing(): void {
        $this->setUser($this->teacher);
        $context = \context_course::instance($this->course->id);

        $response = $this->submit(['origin' => 'elsewhere', 'contextid' => $context->id, 'id' => $this->course->id]);

        $this->assertSame('invalidparameter', $this->errorcode($response));
        $this->assertSame('', $this->stored_marker($this->course));

        $response = $this->submit(['origin' => 'undefined', 'contextid' => $context->id, 'id' => $this->course->id]);

        $this->assertFalse($response['error']);
        $this->assertTrue($response['data']['submitted']);
        $this->assertSame('Marker', json_decode($response['data']['data'], true)['announcementtitle']);
        $this->assertSame('', $this->stored_marker($this->course));
    }

    /**
     * The announcement link is checked on the server: a script URL is refused, a web address saved.
     *
     * The field's regex rule (also run on the server) refuses the script URL by itself; the quoted
     * address passes that regex and only validation()'s PARAM_URL comparison refuses it.
     */
    public function test_the_announcement_link_is_validated_on_the_server(): void {
        $this->setUser($this->teacher);
        $posted = [
            'origin' => 'coursepage',
            'contextid' => \context_course::instance($this->course->id)->id,
            'id' => $this->course->id,
        ];

        $response = $this->submit($posted + ['announcementlink' => 'javascript:alert(1)']);

        $this->assertFalse($response['error']);
        $this->assertFalse($response['data']['submitted']);
        $this->assertSame('', $this->stored_marker($this->course));

        $response = $this->submit($posted + ['announcementlink' => 'https://example.com/"onmouseover="alert(1)']);

        $this->assertFalse($response['data']['submitted']);
        $this->assertSame('', $this->stored_marker($this->course));

        $response = $this->submit($posted + ['announcementlink' => 'https://example.com/news?a=1&b=2']);

        $this->assertTrue($response['data']['submitted']);
        $options = course_get_format($this->course->id)->get_format_options();
        $this->assertSame('https://example.com/news?a=1&b=2', $options['announcementlink']);
    }

    /**
     * The course page origin writes only a course in this format.
     *
     * The teacher holds moodle/course:update in a topics course and posts its own context; the
     * control is the same post for the teacher's course in this format.
     */
    public function test_the_course_page_origin_needs_a_course_in_this_format(): void {
        $topics = $this->getDataGenerator()->create_course(['format' => 'topics']);
        $this->getDataGenerator()->enrol_user($this->teacher->id, $topics->id, 'editingteacher');
        $this->setUser($this->teacher);

        $context = \context_course::instance($topics->id);
        $response = $this->submit(['origin' => 'coursepage', 'contextid' => $context->id, 'id' => $topics->id]);
        $this->assertSame('invalidparameter', $this->errorcode($response));

        $context = \context_course::instance($this->course->id);
        $response = $this->submit(['origin' => 'coursepage', 'contextid' => $context->id, 'id' => $this->course->id]);
        $this->assertFalse($response['error']);
        $this->assertSame('Marker', $this->stored_marker($this->course));
    }

    /**
     * A participant without moodle/course:update in the course writes nothing there.
     *
     * A student posts the course's own context and id. The control is the course's teacher.
     */
    public function test_a_course_needs_course_update(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $context = \context_course::instance($this->course->id);
        $posted = ['origin' => 'coursepage', 'contextid' => $context->id, 'id' => $this->course->id];

        $this->setUser($student);
        $this->assertSame('nopermissions', $this->errorcode($this->submit($posted)));
        $this->assertSame('', $this->stored_marker($this->course));

        $this->setUser($this->teacher);
        $this->assertFalse($this->submit($posted)['error']);
        $this->assertSame('Marker', $this->stored_marker($this->course));
    }

    /**
     * A saved contact is someone the contacts editor offers: an active editor of the course.
     *
     * The teacher posts their own id and a learner's; the learner is dropped, the teacher kept
     * (control). A description is kept as plain text.
     */
    public function test_a_contact_must_be_offered_by_the_editor(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($this->teacher);
        $posted = [
            'origin' => 'coursepage',
            'contextid' => \context_course::instance($this->course->id)->id,
            'id' => $this->course->id,
            'showcoursecontacts' => 1,
        ];

        $response = $this->submit($posted + ['coursecontacts' => json_encode([
            ['userid' => (int) $student->id, 'description' => 'Learner'],
            ['userid' => (int) $this->teacher->id, 'description' => '<b>Office</b> hours'],
        ])]);

        $this->assertTrue($response['data']['submitted']);
        $contacts = format_mtubebs_normalize_coursecontacts(
            course_get_format($this->course->id)->get_format_options()['coursecontacts']
        );
        $this->assertSame([['userid' => (int) $this->teacher->id, 'description' => 'Office hours']], $contacts);
    }

    /**
     * Only a learner named as the only contact leaves the dialogue with no contact: refused.
     *
     * The control in the same method: the same post naming the teacher is saved.
     */
    public function test_contacts_naming_only_learners_are_refused(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($this->teacher);
        $posted = [
            'origin' => 'coursepage',
            'contextid' => \context_course::instance($this->course->id)->id,
            'id' => $this->course->id,
            'showcoursecontacts' => 1,
        ];

        $response = $this->submit($posted + ['coursecontacts' => json_encode([['userid' => (int) $student->id]])]);

        $this->assertFalse($response['data']['submitted']);
        $this->assertSame('', $this->stored_marker($this->course));

        $response = $this->submit($posted + ['coursecontacts' => json_encode([['userid' => (int) $this->teacher->id]])]);

        $this->assertTrue($response['data']['submitted']);
        $this->assertSame('Marker', $this->stored_marker($this->course));
    }

    /**
     * The course video is a web address of a type the interactive video player plays.
     *
     * A script address and a phrase are refused; the control in the same method, a YouTube
     * address, is saved.
     */
    public function test_the_course_video_must_be_a_supported_web_address(): void {
        $this->setUser($this->teacher);
        $posted = [
            'origin' => 'coursepage',
            'contextid' => \context_course::instance($this->course->id)->id,
            'id' => $this->course->id,
        ];

        $refused = [
            'javascript:alert(1)',
            'javascript://www.youtube.com/%0Aalert(1)',
            'not a video',
            'https://example.com/page',
        ];
        foreach ($refused as $video) {
            $response = $this->submit($posted + ['coursevideo' => $video]);
            $this->assertFalse($response['data']['submitted'], $video);
            $this->assertSame('', $this->stored_marker($this->course), $video);
        }

        $response = $this->submit($posted + ['coursevideo' => 'https://www.youtube.com/watch?v=abc']);

        $this->assertTrue($response['data']['submitted']);
        $options = course_get_format($this->course->id)->get_format_options();
        $this->assertSame('https://www.youtube.com/watch?v=abc', $options['coursevideo']);
    }

    /**
     * An editing teacher whose enrolment is suspended is no contact to save, as the page shows none.
     *
     * The suspended teacher still holds moodle/course:manageactivities in the course (the
     * convenient fact); the active teacher posted beside them is kept (control).
     */
    public function test_a_suspended_editor_is_not_offered_as_a_contact(): void {
        $suspended = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user(
            $suspended->id,
            $this->course->id,
            'editingteacher',
            'manual',
            0,
            0,
            ENROL_USER_SUSPENDED
        );
        $context = \context_course::instance($this->course->id);
        $this->assertTrue(has_capability('moodle/course:manageactivities', $context, $suspended));
        $this->assertFalse(is_enrolled($context, $suspended, '', true));
        $this->setUser($this->teacher);

        $response = $this->submit([
            'origin' => 'coursepage',
            'contextid' => $context->id,
            'id' => $this->course->id,
            'showcoursecontacts' => 1,
            'coursecontacts' => json_encode([
                ['userid' => (int) $suspended->id, 'description' => 'Away'],
                ['userid' => (int) $this->teacher->id, 'description' => 'Here'],
            ]),
        ]);

        $this->assertTrue($response['data']['submitted']);
        $contacts = format_mtubebs_normalize_coursecontacts(
            course_get_format($this->course->id)->get_format_options()['coursecontacts']
        );
        $this->assertSame([['userid' => (int) $this->teacher->id, 'description' => 'Here']], $contacts);
    }

    /**
     * Opening the dialogue and saving it unchanged keeps the stored labels: it shows them as they are stored.
     */
    public function test_the_dialogue_shows_the_labels_as_stored(): void {
        $labels = ['coursecontactlabel' => 'Tutors & mentors', 'currentsectionlabel' => 'Now & here'];
        course_get_format($this->course->id)->update_course_format_options(['formatoptionstext' => json_encode($labels)]);
        $this->setUser($this->teacher);
        $form = new formatoptions_form(null, null, 'post', '', [], true, [
            'contextid' => \context_course::instance($this->course->id)->id,
            'id' => $this->course->id,
            'origin' => 'coursepage',
        ], false);
        $form->set_data_for_dynamic_submission();
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $form->render());
        libxml_clear_errors();
        $xpath = new \DOMXPath($document);

        foreach ($labels as $name => $stored) {
            $this->assertSame($stored, $xpath->query('//input[@name="' . $name . '"]')->item(0)->getAttribute('value'));
        }
    }
}
