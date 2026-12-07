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

namespace format_mtubebs\output\courseformat;

/**
 * Class content
 *
 * @package    format_mtubebs
 * @copyright  2025 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class content extends \format_topics\output\courseformat\content {
    /**
     * Returns the output class template path.
     *
     * This method redirects the default template when the course content is rendered.
     * @param \renderer_base $renderer the renderer
     * @return string
     */
    public function get_template_name(\renderer_base $renderer): string {
        global $PAGE;
        if ($PAGE->user_is_editing()) {
            return 'core_courseformat/local/content';
        }
        return 'format_mtubebs/local/content';
    }

    /**
     * Exports the data the template needs.
     *
     * Outside edit mode the template (format_mtubebs/local/content) reads only sectionreturn: the
     * sections are rendered by the client through format_mtubebs_get_section_html. Core's export
     * builds every section and activity first (with no section in the URL, the whole course), so
     * it is skipped there. format_topics' export registers its two modules before delegating to
     * core, and the page keeps them. The same override is in format_mtube.
     *
     * @param \renderer_base $output the renderer
     * @return \stdClass
     */
    public function export_for_template(\renderer_base $output) {
        global $PAGE;
        if ($PAGE->user_is_editing()) {
            return parent::export_for_template($output);
        }
        $PAGE->requires->js_call_amd('format_topics/mutations', 'init');
        $PAGE->requires->js_call_amd('format_topics/section', 'init');
        // The value core's export gives: the section number on a single-section page, else the string 'null'.
        return (object) [
            'sectionreturn' => $this->format->get_sectionid() ? $this->format->get_sectionnum() : 'null',
        ];
    }
}
