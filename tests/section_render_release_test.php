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

/**
 * Tests that a section render releases what the previous one left.
 *
 * @package    format_mtubebs
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_mtubebs;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * A section render releases the previous render's course content components and Bootstrap instances.
 *
 * Every section switch renders the content again and calls core_courseformat/local/content init on
 * #page. Core unregisters a component only when asked, and Bootstrap keeps an instance until it is
 * disposed, so each switch left the replaced list reachable. This test reads the module's source
 * (amd/src/ui.js) and pins the calls; the build is made from it by grunt.
 *
 * Changes that must make it fail: the release before the content root's init removed, its rule
 * narrowed to roots or to detached components only, a dispose before a replaced container removed,
 * or a tooltip made through the jQuery plugin again.
 */
#[CoversNothing]
final class section_render_release_test extends \basic_testcase {
    /**
     * The ui module's source.
     *
     * @return string
     */
    private function source(): string {
        return (string) file_get_contents(dirname(__DIR__) . '/amd/src/ui.js');
    }

    /**
     * The content root is made only after the previous ones and the detached components are unregistered.
     *
     * @return void
     */
    public function test_content_root_init_follows_the_release(): void {
        $source = $this->source();

        $this->assertSame(1, preg_match_all("/component\\.init\\('#page'/", $source), 'one content root init');
        $this->assertMatchesRegularExpression(
            "/releaseCourseContent\\(document\\.querySelector\\('#page'\\)\\);\\s*component\\.init\\('#page'/",
            $source,
            'the content root is made without releasing the previous render'
        );

        $this->assertSame(1, preg_match('/const releaseCourseContent = .*?\n};/s', $source, $release));
        // Both halves are load-bearing: the old roots sit on #page, which stays in the document.
        $this->assertStringContainsString(
            "const oldroot = component.name === 'course_format' && component.element === page;",
            $release[0]
        );
        $this->assertMatchesRegularExpression(
            '/if \(oldroot \|\| \(component\.element && !component\.element\.isConnected\)\) \{\s*component\.unregister\(\);/',
            $release[0]
        );
    }

    /**
     * Each container the render replaces has its Bootstrap instances disposed first.
     *
     * @return void
     */
    public function test_replaced_containers_dispose_bootstrap_first(): void {
        $source = $this->source();
        // Each replacement, and the dispose that must come on the line before it.
        $replacements = [
            'the section dropdown' => '$menu.html($newMenu.html());',
            'the section list' => 'elems.header.html(sectionmenu);',
            'a section' => "\$('.sectionheader-card').remove();\n        elems.sectioncontent.before(",
        ];
        foreach ($replacements as $name => $replacement) {
            $at = strpos($source, $replacement);
            $this->assertNotFalse($at, "{$name}: replacement not found; update this test with the render code");
            $before = substr($source, 0, $at);
            $line = substr($before, strrpos(rtrim($before), "\n") + 1);
            $this->assertStringContainsString('disposeBootstrapIn(', $line, "{$name}: replaced without disposing its tooltips");
        }

        $this->assertSame(1, preg_match('/const disposeBootstrapIn = .*?\n};/s', $source, $dispose));
        $this->assertStringContainsString('Tooltip.getInstance(this)?.dispose();', $dispose[0]);
        $this->assertStringContainsString('[data-bs-original-title]', $dispose[0]);
    }

    /**
     * No module calls the jQuery interface of Bootstrap's tooltip or popover.
     *
     * Moodle 5.3 loads Bootstrap as an ES module, which registers $.fn.tooltip only when window.jQuery
     * exists as it evaluates: undefined on about half the page loads.
     *
     * @return void
     */
    public function test_no_module_uses_the_jquery_tooltip_plugin(): void {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__) . '/amd/src'));
        $seen = 0;
        foreach ($files as $file) {
            if ($file->getExtension() !== 'js') {
                continue;
            }
            $seen++;
            $this->assertDoesNotMatchRegularExpression(
                '/\)\s*\.(tooltip|popover)\(/',
                (string) file_get_contents($file->getPathname()),
                $file->getFilename() . ' calls the jQuery tooltip or popover plugin'
            );
        }
        $this->assertGreaterThan(5, $seen);
    }

    /**
     * The secondary navigation's link text is set as text, never parsed as markup.
     *
     * @return void
     */
    public function test_secondary_nav_text_is_not_parsed_as_markup(): void {
        $source = (string) file_get_contents(dirname(__DIR__) . '/amd/src/secondary_nav.js');
        $this->assertStringContainsString('anchor.textContent = link.name;', $source);
        $this->assertStringNotContainsString('${link.name}', $source);
    }
}
