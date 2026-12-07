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

/**
 * The plain spelling of a name already formatted for HTML, for attributes written with double stashes.
 *
 * format_string() escapes `&`, `<` and `>` but not quotes, so its output printed through a triple stash
 * inside an attribute lets a quote in the name end the attribute. Printed through a double stash it is
 * escaped twice and a title reads `R&amp;D`. The plain spelling through a double stash is right in both.
 * The same helper is in format_mtube, the vendor's sibling format.
 *
 * @package    format_mtubebs
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class plain_text {
    /**
     * The text of formatted HTML: tags a filter added removed, entities decoded.
     *
     * @param string $formatted Output of format_string(), fullname() through s(), or get_section_name().
     * @return string Plain text, for a double stash or textContent.
     */
    public static function from_formatted(string $formatted): string {
        return html_entity_decode(strip_tags($formatted), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
