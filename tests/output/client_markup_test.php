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
 * What the page scripts build, read from their sources: core 5.3's jest reads only js/esm/tests.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class client_markup_test extends \advanced_testcase {
    /**
     * The plugin's files of one kind.
     *
     * @param string $dir Directory under the plugin's root.
     * @param string $extension The extension.
     * @return array File contents keyed by path relative to the plugin's root.
     */
    private function files(string $dir, string $extension): array {
        global $CFG;
        $root = $CFG->dirroot . '/course/format/mtubebs/';
        $files = [];
        $iterator = new \RecursiveDirectoryIterator($root . $dir, \FilesystemIterator::SKIP_DOTS);
        foreach (new \RecursiveIteratorIterator($iterator) as $file) {
            if ($file->getExtension() === $extension) {
                $files[substr($file->getPathname(), strlen($root))] = (string) file_get_contents($file->getPathname());
            }
        }
        $this->assertNotEmpty($files);
        return $files;
    }

    /**
     * A button that shows only an icon has a name: an aria-label, a title or a visually hidden text. One kept
     * from assistive technology needs none.
     */
    public function test_icon_buttons_are_named(): void {
        $icons = 0;
        $unnamed = [];
        foreach ($this->files('amd/src', 'js') + $this->files('templates', 'mustache') as $path => $source) {
            preg_match_all('~<button\b((?:[^>"]|"[^"]*")*)>(.*?)</button>~s', $source, $buttons, PREG_SET_ORDER);
            foreach ($buttons as [, $attributes, $content]) {
                // Sections of a template that only choose the icon hold no text.
                $text = preg_replace('~\{\{[#^/!][^}]*\}\}~', '', $content);
                if (!str_contains($content, '<i ') || trim(strip_tags($text)) !== '') {
                    continue;
                }
                $icons++;
                if (!preg_match('~\b(?:aria-label|title)=|\baria-hidden="true"~', $attributes)) {
                    $unnamed[] = $path . ': ' . trim(preg_replace('~\s+~', ' ', $attributes));
                }
            }
        }
        $this->assertGreaterThan(20, $icons);
        $this->assertSame([], $unnamed);
    }

    /**
     * Each filter of the search panel has a label of its own.
     */
    public function test_search_filters_are_labelled(): void {
        $source = $this->files('amd/src/features', 'js')['amd/src/features/search.js'];
        $this->assertStringContainsString('for="${controlid}"', $source);
        foreach (['competency', 'outcome', 'tag'] as $filter) {
            $control = "~data-field=\"search-{$filter}\"\s+id=\"mtubebs-search-{$filter}\"~";
            $this->assertMatchesRegularExpression($control, $source);
            $this->assertMatchesRegularExpression("~,\s*'mtubebs-search-{$filter}'\)~", $source);
        }
    }

    /**
     * Every toggle that prints aria-expanded="false" is kept up to date by the page script.
     */
    public function test_every_expanded_state_is_updated(): void {
        $ids = [];
        foreach (['sidebar', 'bottombar'] as $template) {
            $source = $this->files('templates', 'mustache')["templates/$template.mustache"];
            preg_match_all('~<button\b(?:[^>"]|"[^"]*")*>~s', $source, $buttons);
            foreach (preg_grep('~aria-expanded=~', $buttons[0]) as $button) {
                $this->assertSame(1, preg_match('~\bid="([^"]+)"~', $button, $id));
                $ids[$id[1]] = true;
            }
        }
        $this->assertEqualsCanonicalizing(['secondarymenu-toggle', 'sideinfo-toggle', 'more-toggle'], array_keys($ids));
        $script = $this->files('amd/src', 'js')['amd/src/ui.js'];
        foreach (array_keys($ids) as $id) {
            $this->assertStringContainsString("setExpanded('$id'", $script);
        }
    }

    /**
     * The deadlines are grouped by the day core computed in the user's time zone, never by the UTC date.
     */
    public function test_deadlines_are_grouped_by_the_users_day(): void {
        $source = $this->files('amd/src/features', 'js')['amd/src/features/timeline.js'];
        $this->assertStringContainsString('x.duedate = x.timeusermidnight;', $source);
        $this->assertSame(2, substr_count($source, 'dayTimestamp: duedate,'));
        $this->assertStringNotContainsString('new Date(', $source);
    }

    /**
     * The buttons of the section header get a new title with every list of sections: the tooltips are renewed
     * after each, and show the title written last, not the one Bootstrap puts back when it disposes a tooltip.
     */
    public function test_tooltips_follow_the_section_list(): void {
        $source = $this->files('amd/src', 'js')['amd/src/ui.js'];
        $body = function (string $name) use ($source): string {
            $this->assertSame(1, preg_match("~^(?:export )?const $name = [^\n]*\{\n(.*?)^\};$~ms", $source, $match), $name);
            return $match[1];
        };

        $this->assertMatchesRegularExpression(
            '~await renderSectionNav\([^;]*\);\s*activateTooltips\(elems\.headerwrapper\);~',
            $body('refreshSectionList')
        );
        $this->assertMatchesRegularExpression(
            '~const title = this\.getAttribute\(\'title\'\);\s*disposeTooltip\(\$\(this\)\);'
                . '\s*if \(title\) \{\s*this\.setAttribute\(\'title\', title\);~',
            $body('activateTooltips')
        );
    }

    /**
     * Removing a side link always rewrites the posted links, the only row's too, which is emptied and not removed.
     *
     * Setting an input's value from a script raises no event: a branch that leaves before the rewrite keeps the
     * link in the save, and one that does not raise the icon's change keeps the removed link's icon on screen.
     */
    public function test_removing_a_side_link_rewrites_the_posted_links(): void {
        $source = $this->files('amd/src', 'js')['amd/src/edit_form_helper.js'];
        $handler = '~\$\(document\)\.on\(\'click\', \'\.remove-node\', async function\(\) \{\n(.*?)\n            \}\);~s';
        $this->assertSame(1, preg_match($handler, $source, $match), 'The remove handler is gone.');

        $this->assertStringNotContainsString('return', $match[1]);
        $this->assertMatchesRegularExpression('~\} else \{\s*\$current\.remove\(\);\s*\}\s*updateLinks\(\);$~', $match[1]);
        $this->assertStringContainsString(
            '$current.find(\'input\').val(\'\').filter(\'[name="node-icon"]\').trigger(\'change\');',
            $match[1]
        );
    }
}
