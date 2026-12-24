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
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/course/format/mtubebs/lib.php');
        require_once($CFG->dirroot . '/mod/interactivevideo/lib.php');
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
     * Render the course page as course/view.php does outside edit mode.
     *
     * @param \stdClass|null $user Who views the page: the course's learner when null.
     * @return \DOMXPath
     */
    private function render_page(?\stdClass $user = null): \DOMXPath {
        global $CFG, $PAGE, $OUTPUT, $USER, $DB, $SITE;

        $this->setUser($user ?? $this->student);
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
     * The menu at the side and the bar of a narrow screen lead to the same core pages.
     *
     * The editing teacher's completion report is read by course (core's page has no other parameter for
     * it); a learner gets the address of their own completion details instead.
     */
    public function test_both_menus_lead_to_the_same_core_pages(): void {
        global $CFG;
        $editor = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->set_options(['showgradenav' => 1, 'showbadge' => 1, 'showcompletion' => 1]);
        $courseid = $this->course->id;
        $badges = "{$CFG->wwwroot}/badges/index.php?id=$courseid&type=2";
        $expected = [
            (int) $editor->id => [
                "{$CFG->wwwroot}/grade/report/grader/index.php?id=$courseid",
                $badges,
                "{$CFG->wwwroot}/report/completion/index.php?course=$courseid",
            ],
            (int) $this->student->id => [
                "{$CFG->wwwroot}/grade/report/user/index.php?id=$courseid",
                $badges,
                "{$CFG->wwwroot}/blocks/completionstatus/details.php?course=$courseid&user={$this->student->id}",
            ],
        ];

        foreach ([$editor, $this->student] as $viewer) {
            $xpath = $this->render_page($viewer);
            foreach (['sidebar-wrapper', 'bottombar-wrapper'] as $menu) {
                $addresses = array_merge(
                    $this->attributes($xpath, "//*[@id='$menu']//*[@href]", 'href'),
                    $this->attributes($xpath, "//*[@id='$menu']//*[@data-url]", 'data-url')
                );
                $core = preg_grep('~/(?:grade|badges|report|blocks)/~', $addresses);
                $this->assertEqualsCanonicalizing($expected[(int) $viewer->id], array_values($core), $menu);
            }
        }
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
     * The JSON of one of the page script's textareas, as the script reads it.
     *
     * @param \DOMXPath $xpath
     * @param string $id The textarea's id: formatoptions or subsections.
     * @return array
     */
    private function textarea_json(\DOMXPath $xpath, string $id): array {
        $textarea = $xpath->query('//textarea[@id="' . $id . '"]')->item(0);
        $this->assertNotNull($textarea);
        $decoded = json_decode($textarea->textContent, true);
        $this->assertIsArray($decoded);
        return $decoded;
    }

    /**
     * The options handed to the page script decode to the JSON the server encoded.
     *
     * An entity a teacher typed survives format_string(); unescaped in a textarea it was decoded
     * into a bare quote and JSON.parse() threw. The textarea's text (what jQuery's val() returns)
     * must parse, and give back the stored spelling. Read as the course's editor, who receives
     * the announcement title.
     */
    public function test_the_options_textarea_holds_exact_json(): void {
        $editor = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->set_options([
            'announcementdesc' => 'News',
            'announcementtitle' => 'Say &quot;hi&quot; </textarea><b>',
            'sectionlabel' => 'no-such-label',
        ]);

        $xpath = $this->render_page($editor);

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

    /**
     * A viewer who cannot edit the course settings gets only the options the page script reads.
     *
     * A learner and a non-editing teacher (who holds moodle/course:viewhiddensections, not
     * moodle/course:update) get neither the stored options text, nor the contacts, nor the
     * links, nor the announcement title. The control in the same method: the course's editing
     * teacher, whose settings dialogue reads all of them from the page.
     */
    public function test_a_viewer_who_cannot_edit_gets_only_the_scripts_options(): void {
        $generator = $this->getDataGenerator();
        $editor = $generator->create_and_enrol($this->course, 'editingteacher');
        $nonediting = $generator->create_and_enrol($this->course, 'teacher');
        $this->set_options([
            'links' => 'Docs|fa fa-book|https://example.com/doc?token=secret',
            'showcoursecontacts' => 1,
            'coursecontacts' => [['userid' => (int) $editor->id, 'description' => 'Office hours']],
            'announcementdesc' => 'News',
            'announcementtitle' => 'Title',
            'sectionlabel' => 'chapter',
        ]);
        $context = \context_course::instance($this->course->id);
        $this->assertFalse(has_capability('moodle/course:update', $context, $nonediting));
        $allowed = format_mtubebs_viewer_option_keys();

        foreach ([$this->student, $nonediting] as $viewer) {
            $options = $this->textarea_json($this->render_page($viewer), 'formatoptions');
            $this->assertSame([], array_diff(array_keys($options), $allowed));
            $this->assertArrayNotHasKey('formatoptionstext', $options);
            $this->assertArrayNotHasKey('coursecontacts', $options);
            $this->assertArrayNotHasKey('links', $options);
            $this->assertArrayNotHasKey('announcementtitle', $options);
            $this->assertSame('chapter', $options['sectionlabel']);
            $this->assertSame('News', $options['announcementdesc']);
        }

        $options = $this->textarea_json($this->render_page($editor), 'formatoptions');
        $this->assertArrayHasKey('formatoptionstext', $options);
        $this->assertStringContainsString('token=secret', $options['formatoptionstext']);
        $this->assertSame('https://example.com/doc?token=secret', $options['links'][0]['url']);
        $this->assertSame('Title', $options['announcementtitle']);
    }

    /**
     * An announcement past its show-until time leaves its title and link out of the page too.
     *
     * Read as the editor, who receives every option, so only the expiry can clear them. The
     * control in the same method: the same announcement showing until tomorrow keeps both.
     */
    public function test_an_expired_announcement_leaves_no_title_or_link(): void {
        $editor = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $announcement = [
            'announcementdesc' => 'News',
            'announcementtitle' => 'Title',
            'announcementlink' => 'https://example.com/news',
        ];

        $this->set_options($announcement + ['announcementshowuntil' => time() - HOURSECS]);
        $xpath = $this->render_page($editor);
        $options = $this->textarea_json($xpath, 'formatoptions');
        $this->assertSame('', $options['announcementdesc']);
        $this->assertSame('', $options['announcementtitle']);
        $this->assertSame('', $options['announcementlink']);
        $this->assertCount(0, $xpath->query('//div[@id="announcement-wrapper"]'));

        $this->set_options($announcement + ['announcementshowuntil' => time() + DAYSECS]);
        $options = $this->textarea_json($this->render_page($editor), 'formatoptions');
        $this->assertSame('News', $options['announcementdesc']);
        $this->assertSame('Title', $options['announcementtitle']);
        $this->assertSame('https://example.com/news', $options['announcementlink']);
    }

    /**
     * The subsections listed for the page script are those the viewer may see.
     *
     * A subsection under a hidden section, a hidden subsection and one whose module is being
     * deleted are left out for a learner; the subsection of a visible section is listed
     * (control), and the editing teacher, who sees hidden sections, gets the two hidden ones.
     */
    public function test_subsections_list_only_what_the_viewer_may_see(): void {
        $generator = $this->getDataGenerator();
        $editor = $generator->create_and_enrol($this->course, 'editingteacher');
        course_create_sections_if_missing($this->course, [1, 2]);
        $visible = $generator->create_module('subsection', ['course' => $this->course->id, 'section' => 1]);
        $deleting = $generator->create_module('subsection', ['course' => $this->course->id, 'section' => 1]);
        $hidden = $generator->create_module('subsection', ['course' => $this->course->id, 'section' => 2]);
        $hiddensub = $generator->create_module('subsection', ['course' => $this->course->id, 'section' => 1, 'visible' => 0]);
        \core_courseformat\formatactions::section($this->course->id)->set_visibility(
            get_fast_modinfo($this->course->id)->get_section_info(2),
            false
        );
        $this->set_deletion_in_progress((int) $deleting->cmid);
        $delegated = function (\stdClass $module): int {
            $cm = get_fast_modinfo($this->course->id)->get_cm($module->cmid);
            return (int) $cm->get_delegated_section_info()->id;
        };

        $ids = array_map('intval', array_column($this->textarea_json($this->render_page(), 'subsections'), 'id'));
        $this->assertContains($delegated($visible), $ids);
        $this->assertNotContains($delegated($hidden), $ids);
        $this->assertNotContains($delegated($hiddensub), $ids);
        $this->assertNotContains($delegated($deleting), $ids);

        $ids = array_map('intval', array_column($this->textarea_json($this->render_page($editor), 'subsections'), 'id'));
        $this->assertContains($delegated($hidden), $ids);
        $this->assertContains($delegated($hiddensub), $ids);
        $this->assertContains($delegated($visible), $ids);
        $this->assertNotContains($delegated($deleting), $ids);
    }

    /**
     * A subsection shown inside a hidden section is not listed for a learner.
     *
     * Core's activity actions show a module whatever its section says, and the delegated section
     * follows it: visible and available, so is_section_visible() passes it alone (asserted first),
     * and only the parent section's check refuses it. The control in the same method: the
     * editing teacher, who sees hidden sections, gets it.
     */
    public function test_a_subsection_shown_inside_a_hidden_section_is_not_listed(): void {
        $generator = $this->getDataGenerator();
        $editor = $generator->create_and_enrol($this->course, 'editingteacher');
        course_create_sections_if_missing($this->course, [1, 2]);
        $module = $generator->create_module('subsection', ['course' => $this->course->id, 'section' => 2]);
        \core_courseformat\formatactions::section($this->course->id)->set_visibility(
            get_fast_modinfo($this->course->id)->get_section_info(2),
            false
        );
        \core_courseformat\formatactions::cm($this->course->id)->set_visibility((int) $module->cmid, 1);

        $this->setUser($this->student);
        $format = course_get_format($this->course->id);
        $modinfo = get_fast_modinfo($this->course->id);
        $cm = $modinfo->get_cm($module->cmid);
        $delegated = $cm->get_delegated_section_info();
        $this->assertSame(1, (int) $cm->visible);
        $this->assertTrue($format->is_section_visible($delegated));
        $this->assertFalse($format->is_section_visible($cm->get_section_info()));

        $ids = array_map('intval', array_column($this->textarea_json($this->render_page(), 'subsections'), 'id'));
        $this->assertNotContains((int) $delegated->id, $ids);

        $ids = array_map('intval', array_column($this->textarea_json($this->render_page($editor), 'subsections'), 'id'));
        $this->assertContains((int) $delegated->id, $ids);
    }

    /**
     * Mark a course module as being deleted, as the recycle bin's asynchronous deletion does.
     *
     * @param int $cmid
     */
    private function set_deletion_in_progress(int $cmid): void {
        global $DB;
        $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $cmid]);
        rebuild_course_cache($this->course->id, true);
    }

    /**
     * The student view link switches to the first gradebook role, whatever its number of digits.
     *
     * The setting is a comma-separated list of role ids; reading its first character turned role
     * 12 into role 1. The control in the same method: a one-digit first role.
     */
    public function test_the_student_view_switches_to_the_first_gradebook_role(): void {
        $editor = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $roleid = 0;
        while ($roleid < 10) {
            $roleid = (int) create_role('Role ' . random_string(), 'role' . random_string(), '', 'student');
        }
        $studentroleid = (int) get_config('core', 'gradebookroles');
        $switchrole = function () use ($editor): array {
            $hrefs = $this->attributes($this->render_page($editor), '//a[@id="switchrole-toggle"]', 'href');
            $this->assertNotEmpty($hrefs);
            return array_unique(array_map(function (string $href): string {
                parse_str((string) parse_url($href, PHP_URL_QUERY), $query);
                return (string) $query['switchrole'];
            }, $hrefs));
        };

        set_config('gradebookroles', $roleid . ',' . $studentroleid);
        $this->assertSame([(string) $roleid], array_values($switchrole()));

        set_config('gradebookroles', $studentroleid . ',' . $roleid);
        $this->assertSame([(string) $studentroleid], array_values($switchrole()));
    }

    /**
     * A stored course video is used only when it is a web address.
     *
     * A script address that names a video site matches the video type lookup; it is dropped
     * before the lookup. The control in the same method: a YouTube address is shown.
     */
    public function test_a_course_video_must_be_a_web_address(): void {
        $this->set_options(['showcourseimage' => 1, 'coursevideo' => 'javascript://www.youtube.com/%0Aalert(1)']);
        $this->assertSame('yt', interactivevideo_get_type_from_url('javascript://www.youtube.com/%0Aalert(1)'));

        $xpath = $this->render_page();
        $this->assertCount(0, $xpath->query('//button[contains(@class, "video-wrapper")]'));

        $this->set_options(['showcourseimage' => 1, 'coursevideo' => 'https://www.youtube.com/watch?v=abc']);

        $xpath = $this->render_page();
        $this->assertContains(
            'https://www.youtube.com/watch?v=abc',
            $this->attributes($xpath, '//button[contains(@class, "video-wrapper")]', 'data-url')
        );
    }

    /**
     * A stored course video needs an http or https scheme, whatever else the value parses as.
     *
     * A course edit form or a restore writes the option without the options form's check. The video site's name
     * matches the type lookup in every refused value (asserted first); the last one has a web scheme and is refused
     * only by the URL cleaning. The control in the same method: a well-formed https address.
     */
    public function test_a_course_video_without_a_web_scheme_is_dropped(): void {
        $refused = [
            'ftp://www.youtube.com/watch?v=x',
            'www.youtube.com/watch?v=x',
            'https://www.youtube.com/watch?v=x" onmouseover="alert(1)',
        ];
        foreach ($refused as $value) {
            $this->assertSame('yt', interactivevideo_get_type_from_url($value));
            $this->set_options(['showcourseimage' => 1, 'coursevideo' => $value]);
            $this->assertCount(0, $this->render_page()->query('//button[contains(@class, "video-wrapper")]'), $value);
        }

        $this->set_options(['showcourseimage' => 1, 'coursevideo' => 'https://www.youtube.com/watch?v=x']);
        $this->assertContains(
            'https://www.youtube.com/watch?v=x',
            $this->attributes($this->render_page(), '//button[contains(@class, "video-wrapper")]', 'data-url')
        );
    }

    /**
     * A custom link's icon is a list of class names, or the link has no icon.
     *
     * The control in the same method: a Font Awesome class list is printed.
     */
    public function test_a_link_icon_is_a_class_list(): void {
        $this->set_options([
            'links' => implode("\n", [
                'Bad|fa fa-x" style="x|https://example.com/bad',
                'Good|fa fa-book|https://example.com/good',
            ]),
        ]);

        $xpath = $this->render_page();

        $classes = $this->attributes($xpath, '//aside[@id="sidebar-wrapper"]//a[@target="_blank"]//i', 'class');
        $this->assertSame(['fa fa-book'], $classes);
        $hrefs = $this->attributes($xpath, '//aside[@id="sidebar-wrapper"]//a[@target="_blank"]', 'href');
        $this->assertContains('https://example.com/bad', $hrefs);
    }

    /**
     * The course video opens from a button with a name, in both places of the course information.
     */
    public function test_the_course_video_opens_from_a_named_button(): void {
        $this->set_options(['showcourseimage' => 1, 'coursevideo' => 'https://www.youtube.com/watch?v=x']);

        $xpath = $this->render_page();

        $triggers = $xpath->query('//*[contains(concat(" ", @class, " "), " video-wrapper ")]');
        $this->assertGreaterThan(0, $triggers->length);
        foreach ($triggers as $trigger) {
            $this->assertSame('button', $trigger->nodeName);
            $this->assertSame('Play the course intro video', $trigger->getAttribute('aria-label'));
        }
    }

    /**
     * A section that is hidden, or restricted, says so in the section menu.
     */
    public function test_the_section_menu_names_hidden_and_restricted_sections(): void {
        global $OUTPUT;
        $section = ['id' => 1, 'section' => 1, 'name' => 'One', 'visible' => true, 'restricted' => false];
        $hiddentexts = function (array $changes) use ($OUTPUT, $section): array {
            $html = $OUTPUT->render_from_template('format_mtubebs/sectionmenu-dropdown', [
                'sections' => [$changes + $section],
                'options' => [],
            ]);
            preg_match('~data-section="1">(.*?)</button>~s', $html, $button);
            preg_match_all('~<span class="visually-hidden">([^<]*)</span>~', $button[1], $texts);
            return $texts[1];
        };

        $this->assertSame([], $hiddentexts([]));
        $this->assertSame(['Hidden from students'], $hiddentexts(['visible' => false]));
        $this->assertSame(['Restricted'], $hiddentexts(['restricted' => true]));
    }

    /**
     * The contacts label reaches the page escaped once.
     */
    public function test_the_contacts_label_is_escaped_once(): void {
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->set_options([
            'showcoursecontacts' => 1,
            'coursecontactlabel' => 'Tutors & mentors',
            'currentsectionlabel' => 'Now & here',
            'coursecontacts' => [['userid' => (int) $teacher->id, 'description' => '']],
        ]);

        $xpath = $this->render_page();

        $this->assertGreaterThan(0, $xpath->query('//span[normalize-space()="Tutors & mentors"]')->length);
        // The section menu's template prints this one, through a double stash, from the page's options.
        $this->assertSame('Now & here', $this->textarea_json($xpath, 'formatoptions')['currentsectionlabel']);
    }
}
