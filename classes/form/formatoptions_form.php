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

use format_mtubebs\local\grade_report;

/**
 * Class formatoptions_form
 *
 * @package    format_mtubebs
 * @copyright  2025 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class formatoptions_form extends \core_form\dynamic_form {
    /** @var array|null What this request acts on: origin, courseid and context, decided once. */
    private ?array $target = null;

    /**
     * What this request acts on, decided from the checked context, never from a posted id.
     *
     * The dialogue posts its origin, a context id and a course id (amd/src/edit_form_helper.js).
     * The course page (coursepage) saves the options of the course whose context was posted and
     * checked; the admin settings page (settingspage) saves the site-wide default, decided on the
     * system context whatever context it posts; the course settings page posts no origin (the
     * word "undefined") and only gets the options back for its own form, which saves them.
     *
     * @return array Keys origin (coursepage, settingspage or courseedit), courseid and context.
     * @throws \invalid_parameter_exception For an unknown origin, a context that is not a course
     *     or a posted course id that is not the context's.
     */
    private function get_target(): array {
        global $CFG;
        if ($this->target !== null) {
            return $this->target;
        }
        // Loads course_get_format() and this format's functions, which definition() reads too.
        require_once($CFG->dirroot . '/course/format/mtubebs/lib.php');
        $origin = match ((string) $this->optional_param('origin', '', PARAM_ALPHANUMEXT)) {
            'coursepage' => 'coursepage',
            'settingspage' => 'settingspage',
            'courseedit', 'undefined', '' => 'courseedit',
            default => throw new \invalid_parameter_exception('origin'),
        };
        if ($origin === 'settingspage') {
            $this->target = ['origin' => $origin, 'courseid' => SITEID, 'context' => \context_system::instance()];
            return $this->target;
        }

        $context = \context::instance_by_id((int) $this->optional_param('contextid', 0, PARAM_INT), IGNORE_MISSING);
        if (!$context instanceof \context_course) {
            throw new \invalid_parameter_exception('contextid');
        }
        $courseid = (int) $context->instanceid;
        $postedid = $this->optional_param('id', null, PARAM_INT);
        if ($postedid !== null && (int) $postedid !== $courseid) {
            throw new \invalid_parameter_exception('id');
        }
        $this->target = ['origin' => $origin, 'courseid' => $courseid, 'context' => $context];
        return $this->target;
    }

    /**
     * Returns form context
     *
     * The course context the client posted for a course, the system context for the site default
     * ({@see self::get_target()}).
     *
     * @return \context
     */
    protected function get_context_for_dynamic_submission(): \context {
        return $this->get_target()['context'];
    }

    /**
     * Checks access for dynamic submission
     *
     * The site-wide default is the admin settings page's: moodle/site:config, as settings.php
     * declares it under $hassiteconfig. A course's options need moodle/course:update there.
     */
    protected function check_access_for_dynamic_submission(): void {
        $target = $this->get_target();
        if ($target['origin'] === 'settingspage') {
            require_capability('moodle/site:config', $target['context']);
        } else {
            require_capability('moodle/course:update', $target['context']);
            // After the capability, so the answer tells a caller nothing about another course's format.
            if ($target['origin'] === 'coursepage' && course_get_format($target['courseid'])->get_format() !== 'mtubebs') {
                throw new \invalid_parameter_exception('contextid');
            }
        }
    }

    /**
     * Sets data for dynamic submission
     */
    public function set_data_for_dynamic_submission(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/format/mtubebs/lib.php');
        $target = $this->get_target();
        $data = new \stdClass();
        $data->id = $target['courseid'];
        $data->contextid = $target['context']->id;
        $formatoptions = \format_mtubebs_get_default_options();
        if ($this->optional_param('import', 0, PARAM_INT) == 1 || $target['origin'] === 'settingspage') {
            // The site default is edited from the settings page's own field, which the client posts.
            $existingoptions = null;
        } else {
            $existingoptions = \course_get_format($target['courseid'])->get_format_options();
        }
        $boolfields = $formatoptions['boolean'];
        $intfields = $formatoptions['int'];
        $textfields = $formatoptions['text'];
        $rawfields = $formatoptions['raw'];
        foreach ($boolfields as $field => $default) {
            $data->$field = isset($existingoptions[$field])
                ? $existingoptions[$field] : $this->optional_param($field, $default, PARAM_BOOL);
        }
        foreach ($intfields as $field => $default) {
            $data->$field = isset($existingoptions[$field])
                ? $existingoptions[$field] : $this->optional_param($field, $default, PARAM_INT);
        }
        foreach ($textfields as $field => $default) {
            $data->$field = isset($existingoptions[$field])
                ? $existingoptions[$field] : $this->optional_param($field, $default, PARAM_TEXT);
        }
        foreach ($rawfields as $field => $default) {
            $data->$field = isset($existingoptions[$field])
                ? $existingoptions[$field] : $this->optional_param($field, $default, PARAM_RAW);
        }

        $data->origin = $target['origin'];

        if (property_exists($data, 'coursecontacts')) {
            $data->coursecontacts = json_encode(format_mtubebs_normalize_coursecontacts($data->coursecontacts));
        }
        // The date-time selector expects an int timestamp (0 = disabled). Format options are
        // stored as strings, so an empty value arrives as '' which breaks date conversion under PHP 8.
        $data->announcementshowuntil = (int) $data->announcementshowuntil;

        $this->set_data($data);
    }

    /**
     * Process dynamic submission
     *
     * @return \stdClass
     */
    public function process_dynamic_submission() {
        $fromform = $this->get_data();
        $target = $this->get_target();

        if (property_exists($fromform, 'coursecontacts')) {
            $fromform->coursecontacts = $this->offered_contacts((string) $fromform->coursecontacts);
        }
        foreach ($fromform as $key => $unused) {
            if (strpos((string) $key, 'mform_') === 0) {
                unset($fromform->$key);
            }
        }
        unset($fromform->id);
        unset($fromform->contextid);
        $fromform->origin = $target['origin'];
        if ($target['origin'] === 'coursepage') {
            // Update the format options.
            $format = course_get_format($target['courseid']);
            $format->update_course_format_options([
                'formatoptionstext' => json_encode($fromform),
            ]);
        } else if ($target['origin'] === 'settingspage') {
            // Update the format options.
            set_config('formatoptions', json_encode($fromform), 'format_mtubebs');
        }
        return $fromform;
    }

    /**
     * Defines form elements
     */
    public function definition() {
        global $CFG, $OUTPUT;
        $mform = &$this->_form;
        $mform->addElement('hidden', 'contextid', null);
        $mform->setType('contextid', PARAM_INT);

        $mform->addElement('hidden', 'id', 1);
        $mform->setType('id', PARAM_INT);

        $mform->addElement('hidden', 'origin', null);
        $mform->setType('origin', PARAM_TEXT);

        // Course info.
        $mform->addElement('header', 'courseinfoheader', get_string('courseinfo', 'format_mtubebs'));
        $this->add_section_description('courseinfoheader_desc');
        $group = [];
        $group[] = $mform->createElement(
            'advcheckbox',
            'collapsedonstart',
            '',
            get_string('collapsedonstart', 'format_mtubebs'),
            ['group' => 1],
            [0, 1]
        );
        $mform->addGroup($group, 'courseinfogroup0', '', '', false);

        $group = [];
        $groupkeys = [
            'showcourseimage' => 'courseimage',
            'showcoursecontacts' => 'coursecontacts',
        ];

        foreach ($groupkeys as $key => $label) {
            $group[] = $mform->createElement(
                'advcheckbox',
                $key,
                '',
                get_string($label, 'format_mtubebs'),
                ['group' => 1],
                [0, 1]
            );
        };

        $mform->addGroup(
            $group,
            'courseinfogroup',
            '<b>' . get_string('courseinfoelements', 'format_mtubebs') . '</b>',
            '&nbsp;',
            false
        );

        $target = $this->get_target();
        if ($target['origin'] !== 'settingspage' && $target['courseid'] != SITEID) {
            $mform->addElement(
                'static',
                'coursecontactseditor',
                '<b>' . get_string('coursecontacts', 'format_mtubebs') . '</b>',
                ''
            );
            $mform->hideIf('coursecontactseditor', 'showcoursecontacts', 'eq', 0);

            $mform->addElement('hidden', 'coursecontacts');
            $mform->setType('coursecontacts', PARAM_RAW);
            $mform->hideIf('coursecontacts', 'showcoursecontacts', 'eq', 0);
        }

        $mform->addElement('text', 'coursecontactlabel', '<b>' . get_string('coursecontactlabel', 'format_mtubebs') . '</b>');
        $mform->setType('coursecontactlabel', PARAM_TEXT);
        $mform->setDefault('coursecontactlabel', get_string('taughtby', 'format_mtubebs'));
        $mform->hideIf('coursecontactlabel', 'showcoursecontacts', 'eq', 0);

        if ($target['origin'] !== 'settingspage') {
            $mform->addElement('text', 'coursevideo', '<b>' . get_string('coursevideo', 'format_mtubebs') . '</b>');
            $mform->setType('coursevideo', PARAM_TEXT);
            $mform->hideIf('coursevideo', 'showcourseimage', 'eq', 0);
        }
        // Section navigation.
        $mform->addElement('header', 'sectionnavheader', get_string('sectionnav', 'format_mtubebs'));
        $this->add_section_description('sectionnavheader_desc');
        // Open by default.
        $mform->setExpanded('sectionnavheader', true);

        $group = [];
        $groupkeys = [
            'useshortname' => 'useshortname',
            'showsectionnumber' => 'showsectionnumber',
            'showsearch' => 'showsearch',
            'stickynav' => 'stickynav',
        ];

        foreach ($groupkeys as $key => $label) {
            $group[] = $mform->createElement(
                'advcheckbox',
                $key,
                '',
                get_string($label, 'format_mtubebs'),
                ['group' => 1],
                [0, 1]
            );
        };
        $group[] = $mform->createElement('html', '<div class="w-100 mt-3"></div>');
        $group[] = $mform->createElement('html', '<b class="w-25">' . get_string('sectionlabel', 'format_mtubebs') . '</b>');
        $sectionlabels = [];
        foreach (format_mtubebs_section_label_keys() as $key) {
            $sectionlabels[$key] = format_mtubebs_section_label($key);
        }
        // Sort the sectionlabels alphabetically.
        asort($sectionlabels);
        $group[] = $mform->createElement('select', 'sectionlabel', '', $sectionlabels);
        $mform->addGroup($group, 'sectionnavgroup', '', '&nbsp;', false);

        $mform->addElement(
            'advcheckbox',
            'resumesection',
            '<b>' . get_string('resumesection', 'format_mtubebs') . '</b>',
            get_string('yes'),
            ['group' => 1],
            [0, 1],
        );
        $mform->addHelpButton('resumesection', 'resumesection', 'format_mtubebs');

        // Current section.
        $mform->addElement('text', 'currentsectionlabel', '<b>' . get_string('currentsectionlabel', 'format_mtubebs') . '</b>');
        $mform->setType('currentsectionlabel', PARAM_TEXT);
        $mform->addElement(
            'advcheckbox',
            'pincurrentsection',
            '<b>' . get_string('currentsection', 'format_mtubebs') . '</b>',
            get_string('pintop', 'format_mtubebs'),
            ['group' => 1],
            [0, 1],
        );

        // Activity page.
        $mform->addElement('header', 'activitypageheader', get_string('activitypage', 'format_mtubebs'));
        $this->add_section_description('activitypageheader_desc');
        $group = [];
        $keys = ['showcourseindex', 'showactivitynav', 'showbacktosection'];
        if ($CFG->branch < 503) {
            // Core has no activity navigation in the sticky footer before Moodle 5.3.
            $keys = ['showcourseindex', 'showbacktosection'];
        }
        foreach ($keys as $key) {
            $group[] = $mform->createElement(
                'advcheckbox',
                $key,
                '',
                get_string($key, 'format_mtubebs'),
                ['group' => 1],
                [0, 1]
            );
        };
        $mform->addGroup($group, 'activitypagegroup', '', '&nbsp;', false);

        // Side navigation.
        $mform->addElement('header', 'sidenav', get_string('sidenav', 'format_mtubebs'));
        $this->add_section_description('sidenav_desc');
        $group = [];
        $groupkeys = [
            'shownews' => 'news',
            'showgradenav' => 'grade',
            'showtimeline' => 'timeline',
            'showbadge' => 'badge',
            'showcompletion' => 'completion',
        ];
        foreach ($groupkeys as $key => $label) {
            $group[] = $mform->createElement(
                'advcheckbox',
                $key,
                '',
                get_string($label, 'format_mtubebs'),
                ['group' => 1],
                [0, 1]
            );
        };

        $mform->addGroup($group, 'sidenavgroup', '<b>' . get_string('sidenavnode', 'format_mtubebs') . '</b>', '&nbsp;', false);

        $mform->addElement(
            'select',
            'gradetablestyle',
            '<b>' . get_string('gradetablestyle', 'format_mtubebs') . '</b>',
            [
                grade_report::STYLE_CORE => get_string('gradetablestylecore', 'format_mtubebs'),
                grade_report::STYLE_CUSTOM => get_string('gradetablestylecustom', 'format_mtubebs'),
            ],
        );
        $mform->setType('gradetablestyle', PARAM_ALPHA);
        $mform->setDefault('gradetablestyle', grade_report::STYLE_CORE);
        $mform->addHelpButton('gradetablestyle', 'gradetablestyle', 'format_mtubebs');
        $mform->hideIf('gradetablestyle', 'showgradenav', 'notchecked');

        $nodegroup = $OUTPUT->render_from_template('format_mtubebs/customnodegroup', []);
        $mform->addElement('html', $nodegroup);

        $mform->addElement('hidden', 'links');
        $mform->setType('links', PARAM_TEXT);
        $mform->addElement('advcheckbox', 'showlabels', '', get_string('showlabels', 'format_mtubebs'), ['group' => 1], [0, 1]);
        $mform->addElement('advcheckbox', 'hideresize', '', get_string('hideresize', 'format_mtubebs'), ['group' => 1], [0, 1]);
        $mform->addElement(
            'advcheckbox',
            'hidemenuforlearners',
            '',
            get_string('hidemenuforlearners', 'format_mtubebs'),
            ['group' => 1],
            [0, 1]
        );

        // Announcements section.
        $mform->addElement('header', 'announcementsheader', get_string('announcements', 'format_mtubebs'));
        $this->add_section_description('announcementsheader_desc');
        // Title, short description, link, show until.
        $mform->addElement('text', 'announcementtitle', '<b>' . get_string('title', 'format_mtubebs') . '</b>');
        $mform->setType('announcementtitle', PARAM_TEXT);
        $mform->addElement('text', 'announcementdesc', '<b>' . get_string('shortdescription', 'format_mtubebs') . '</b>');
        $mform->setType('announcementdesc', PARAM_TEXT);
        // Link.
        $mform->addElement('text', 'announcementlink', '<b>' . get_string('link', 'format_mtubebs') . '</b>');
        $mform->setType('announcementlink', PARAM_TEXT);
        $mform->addRule(
            'announcementlink',
            get_string('invalidurl', 'format_mtubebs'),
            'regex',
            '/^(https?:\/\/)?([a-z0-9-]+\.)+[a-z]{2,}(\/[^\s]*)?$/i',
            'client'
        );
        $mform->addElement(
            'date_time_selector',
            'announcementshowuntil',
            '<b>' . get_string('showuntil', 'format_mtubebs') . '</b>',
            ['optional' => true]
        );
        $mform->setType('announcementshowuntil', PARAM_RAW);

        // Close header.
        $mform->closeHeaderBefore('distractionfreemode');
        // Other settings.
        // Distraction free mode.
        $mform->addElement(
            'advcheckbox',
            'distractionfreemode',
            '<b>' . get_string('distractionfreemode', 'format_mtubebs') . '</b>',
            get_string('yes'),
            ['group' => 1],
            [0, 1]
        );

        $this->set_display_vertical();
    }

    /**
     * Called after data is set on the form.
     */
    public function definition_after_data() {
        global $CFG;
        require_once($CFG->dirroot . '/course/format/mtubebs/lib.php');

        $mform = $this->_form;
        parent::definition_after_data();

        $target = $this->get_target();
        if (
            $target['origin'] === 'settingspage'
            || $target['courseid'] == SITEID
            || !$mform->elementExists('coursecontactseditor')
        ) {
            return;
        }

        $contactsraw = $mform->getElementValue('coursecontacts');
        if (is_array($contactsraw)) {
            $contactsraw = reset($contactsraw);
        }

        $editorhtml = format_mtubebs_render_coursecontacts_editor(
            $this->get_context_for_dynamic_submission(),
            $contactsraw
        );
        $mform->getElement('coursecontactseditor')->setText($editorhtml);
    }

    /**
     * Validation
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        global $CFG;
        require_once($CFG->dirroot . '/course/format/mtubebs/lib.php');

        $errors = [];
        $target = $this->get_target();
        $contacts = [];
        if (!empty($data['coursecontacts']) && $target['origin'] !== 'settingspage') {
            $contacts = $this->offered_contacts((string) $data['coursecontacts']);
        }
        if (
            $data['showcoursecontacts'] == 1
            && empty($contacts) && $target['origin'] !== 'settingspage' && $target['courseid'] != SITEID
        ) {
            $message = get_string('youmustselectacontactoruncheck', 'format_mtubebs');
            $errors['coursecontacts'] = $message;
            $errors['coursecontactseditor'] = $message;
        }
        // The client-side rule never runs for a post made without the browser, and the link is printed as an href.
        $link = trim((string) ($data['announcementlink'] ?? ''));
        if ($link !== '' && clean_param($link, PARAM_URL) !== $link) {
            $errors['announcementlink'] = get_string('invalidurl', 'format_mtubebs');
        }
        // The course page hands the video to the interactive video player by the type its address names.
        $video = trim((string) ($data['coursevideo'] ?? ''));
        if ($video !== '' && !self::is_supported_video_url($video)) {
            $errors['coursevideo'] = get_string('invalidvideourl', 'format_mtubebs');
        }

        return $errors;
    }

    /**
     * Whether a course video address is a web address of a type the interactive video player plays.
     *
     * @param string $url The address as posted.
     * @return bool
     */
    private static function is_supported_video_url(string $url): bool {
        global $CFG;
        require_once($CFG->dirroot . '/mod/interactivevideo/lib.php');
        return clean_param($url, PARAM_URL) === $url
            && preg_match('~^https?://~i', $url) === 1
            && interactivevideo_get_type_from_url($url) !== '';
    }

    /**
     * The posted course contacts, kept only for the people the contacts editor offers in this course.
     *
     * The editor ({@see format_mtubebs_get_coursecontacts_editor_rows()}) lists the course's
     * enrolled holders of moodle/course:manageactivities; any other user id is a raw post.
     *
     * @param string $posted The contacts as JSON.
     * @return array List of ['userid' => int, 'description' => string].
     */
    private function offered_contacts(string $posted): array {
        $contacts = format_mtubebs_normalize_coursecontacts(json_decode($posted, true));
        $offered = array_map('intval', array_column(
            format_mtubebs_get_coursecontacts_editor_rows($this->get_target()['context'], []),
            'userid'
        ));
        return array_values(array_filter(
            $contacts,
            fn(array $contact): bool => in_array($contact['userid'], $offered, true)
        ));
    }

    /**
     * Get page url for dynamic submission
     *
     * @return \moodle_url
     */
    protected function get_page_url_for_dynamic_submission(): \moodle_url {
        $target = $this->get_target();
        if ($target['origin'] === 'settingspage') {
            return new \moodle_url('/admin/settings.php', ['section' => 'format_mtubebs']);
        }
        return new \moodle_url('/course/edit.php', ['id' => $target['courseid']]);
    }

    /**
     * Add a muted section description below a collapsible header.
     *
     * @param string $stringkey Lang string key for the description.
     */
    private function add_section_description(string $stringkey): void {
        $mform = $this->_form;
        $mform->addElement(
            'html',
            '<p class="mtubebs-format-section-description mb-2 mt-3"><i class="fa fa-lightbulb-o me-2 fa-lg"></i>'
             . get_string($stringkey, 'format_mtubebs') . '</p>'
        );
    }
}
