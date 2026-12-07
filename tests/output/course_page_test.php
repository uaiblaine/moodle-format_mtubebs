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

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * What the course page (format.php) prints from the course options a teacher writes.
 *
 * Each test renders format.php as course/view.php includes it, for a learner, and reads the
 * result the way a browser does (DOMDocument decodes attributes and textarea content).
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class course_page_test extends \advanced_testcase {
    /** @var \stdClass */
    private \stdClass $course;

    /** @var \stdClass */
    private \stdClass $student;

    /**
     * A course of the format, with a learner.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course([
            'format' => 'mtubebs',
            'numsections' => 1,
            'fullname' => 'Course "quoted" & R&D',
        ]);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * Store course options on top of the defaults.
     *
     * @param array $options
     */
    private function set_options(array $options): void {
        course_get_format($this->course->id)->update_course_format_options([
            'formatoptionstext' => json_encode($options),
        ]);
        rebuild_course_cache($this->course->id, true);
    }

    /**
     * Render the course page for the learner as course/view.php does outside edit mode.
     *
     * @return \DOMXPath
     */
    private function render_page(): \DOMXPath {
        global $CFG, $PAGE, $OUTPUT, $USER, $DB, $SITE;

        $this->setUser($this->student);
        $PAGE = new \moodle_page();
        $OUTPUT = new \bootstrap_renderer();
        $course = get_course($this->course->id);
        $PAGE->set_url('/course/view.php', ['id' => $course->id]);
        $PAGE->set_course($course);
        $PAGE->set_pagelayout('course');
        $PAGE->set_pagetype('course-view-mtubebs');
        $displaysection = 0;

        ob_start();
        try {
            include($CFG->dirroot . '/course/format/mtubebs/format.php');
        } finally {
            $html = ob_get_clean();
        }

        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        return new \DOMXPath($document);
    }

    /**
     * The values of one attribute on the elements an XPath query finds.
     *
     * @param \DOMXPath $xpath
     * @param string $query
     * @param string $attribute
     * @return string[]
     */
    private function attributes(\DOMXPath $xpath, string $query, string $attribute): array {
        $values = [];
        foreach ($xpath->query($query) as $node) {
            $values[] = $node->getAttribute($attribute);
        }
        return $values;
    }

    /**
     * Custom links: placeholders filled, a script URL and a short line dropped, a quote kept in its attribute.
     */
    public function test_custom_links_are_cleaned_urls_with_plain_labels(): void {
        $this->set_options([
            'links' => implode("\n", [
                'Docs|fa fa-book|https://example.com/doc?u={{userid}}&c={{courseid}}',
                'Bad|fa fa-bug|javascript:alert(1)',
                'Short|fa fa-x',
                'Say "hi"|fa fa-q|https://example.com/q',
            ]),
        ]);

        $xpath = $this->render_page();

        $hrefs = $this->attributes($xpath, '//aside[@id="sidebar-wrapper"]//a[@target="_blank"]', 'href');
        $titles = $this->attributes($xpath, '//aside[@id="sidebar-wrapper"]//a[@target="_blank"]', 'title');
        $this->assertContains("https://example.com/doc?u={$this->student->id}&c={$this->course->id}", $hrefs);
        $this->assertContains('https://example.com/q', $hrefs);
        $this->assertContains('Say "hi"', $titles);
        $this->assertNotContains('Bad', $titles);
        $this->assertNotContains('Short', $titles);
        $this->assertSame([], array_filter($hrefs, fn($href) => stripos($href, 'javascript:') !== false));
    }

    /**
     * The announcement link is printed only when it is a web address.
     *
     * A stored script URL (written before the form checked it, or by a restore) leaves the
     * announcement without a link; a web address (control) is linked.
     */
    public function test_the_announcement_links_only_a_web_address(): void {
        $this->set_options(['announcementdesc' => 'News', 'announcementlink' => 'javascript:alert(2)']);

        $xpath = $this->render_page();

        $this->assertCount(1, $xpath->query('//div[@id="announcement-wrapper"]'));
        $this->assertCount(0, $xpath->query('//div[@id="announcement-wrapper"]//a[@href]'));

        $this->set_options(['announcementdesc' => 'News', 'announcementlink' => 'https://example.com/news']);

        $xpath = $this->render_page();

        $this->assertContains(
            'https://example.com/news',
            $this->attributes($xpath, '//div[@id="announcement-wrapper"]//a', 'href')
        );
    }

    /**
     * Contacts: a suspended teacher is not shown, and no contact's e-mail is printed.
     *
     * A learner named by a raw post of the options is not shown either: the contacts are the
     * people the editor offers, holders of moodle/course:manageactivities.
     */
    public function test_contacts_are_active_participants_without_their_email(): void {
        $generator = $this->getDataGenerator();
        $active = $generator->create_user(['firstname' => 'Active', 'lastname' => 'Teacher', 'email' => 'active@example.com']);
        $suspended = $generator->create_user(['firstname' => 'Suspended', 'lastname' => 'Teacher']);
        $generator->enrol_user($active->id, $this->course->id, 'editingteacher');
        $generator->enrol_user($suspended->id, $this->course->id, 'editingteacher', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $learner = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Named', 'lastname' => 'Learner']);
        $context = \context_course::instance($this->course->id);
        $this->assertTrue(is_enrolled($context, $suspended));
        $this->set_options([
            'showcoursecontacts' => 1,
            'coursecontacts' => [
                ['userid' => (int) $active->id, 'description' => ''],
                ['userid' => (int) $suspended->id, 'description' => ''],
                ['userid' => (int) $learner->id, 'description' => ''],
            ],
        ]);

        $xpath = $this->render_page();

        $names = [];
        foreach ($xpath->query('//div[contains(@class, "coursecontact-item")]//a[contains(@href, "/user/view.php")]') as $node) {
            $names[] = trim($node->textContent);
        }
        $this->assertContains(fullname($active), $names);
        $this->assertNotContains(fullname($suspended), $names);
        $this->assertNotContains(fullname($learner), $names);
        $this->assertCount(0, $xpath->query('//a[starts-with(@href, "mailto:")]'));
    }

    /**
     * The course title keeps its quotes and ampersands in the image alt text.
     */
    public function test_the_course_title_attribute_is_plain_text(): void {
        $xpath = $this->render_page();

        $alts = $this->attributes($xpath, '//img[contains(@class, "course-image") or @alt]', 'alt');
        $this->assertContains('Course "quoted" & R&D', $alts);
    }

    /**
     * The options handed to the page script decode to the JSON the server encoded.
     *
     * An entity a teacher typed survives format_string(); unescaped in a textarea it was decoded
     * into a bare quote and JSON.parse() threw. The textarea's text (what jQuery's val() returns)
     * must parse, and give back the stored spelling.
     */
    public function test_the_options_textarea_holds_exact_json(): void {
        $this->set_options([
            'announcementdesc' => 'News',
            'announcementtitle' => 'Say &quot;hi&quot; </textarea><b>',
            'sectionlabel' => 'no-such-label',
        ]);

        $xpath = $this->render_page();

        $textarea = $xpath->query('//textarea[@id="formatoptions"]')->item(0);
        $this->assertNotNull($textarea);
        $options = json_decode($textarea->textContent, true);
        $this->assertIsArray($options);
        $this->assertSame(
            format_string('Say &quot;hi&quot; </textarea><b>', true, ['context' => \context_course::instance($this->course->id)]),
            $options['announcementtitle']
        );
        // A label outside the vocabulary falls back to the section label, for the plural too.
        $this->assertSame('section', $options['sectionlabel']);
        $this->assertSame(get_string('section-plural', 'format_mtubebs'), $options['sectionlabelplural']);
        $this->assertIsArray(json_decode($xpath->query('//textarea[@id="subsections"]')->item(0)->textContent, true));
    }
}
