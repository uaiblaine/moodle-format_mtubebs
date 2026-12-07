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
 * No template prints a triple stash inside an HTML attribute value.
 *
 * format_string() and fullname() leave quotes alone, so a name printed unescaped inside an
 * attribute ends it and writes markup. A value printed into an attribute is double-stashed (its
 * plain spelling); the few triple stashes allowed here are values only code or a language pack
 * writes, each with the reason.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class template_attribute_stash_test extends \advanced_testcase {
    /**
     * Triple stashes allowed in an attribute: "template:attribute:variable" => reason.
     */
    private const ALLOWED = [
        'local/content/cm/cmicon.mustache:title:pluginname' =>
            'The module type name from the language pack, as core_courseformat/local/content/cm/cmicon prints it.',
        'local/content/cm/cmicon.mustache:src:icon' =>
            'The activity icon URL core\'s cmicon exporter builds, as core\'s cmicon template prints it.',
        'event-list-item.mustache:src:iconurl' =>
            'The event icon URL core\'s calendar event exporter builds.',
    ];

    /**
     * Find the triple stashes inside attribute values of one template.
     *
     * Comments and {{#js}} blocks are left out; a {{#cleanstr}} block escapes its own output, so it
     * counts as a double stash. Every replacement keeps the line count, so the lines reported are the
     * file's.
     *
     * @param string $source Template source.
     * @return array Entries "line:attribute:variable".
     */
    private static function triple_stashes_in_attributes(string $source): array {
        $blank = fn(array $match): string => str_repeat("\n", substr_count($match[0], "\n"));
        $source = preg_replace_callback('/\{\{!.*?\}\}/s', $blank, $source);
        $source = preg_replace_callback('/\{\{#js\}\}.*?\{\{\/js\}\}/s', $blank, $source);
        $source = preg_replace_callback(
            '/\{\{#cleanstr\}\}.*?\{\{\/cleanstr\}\}/s',
            fn(array $match): string => "\x02" . $blank($match),
            $source
        );
        $source = preg_replace_callback('/\{\{\{\s*([^}]*?)\s*\}\}\}/', fn(array $match): string => "\x01{$match[1]}\x01", $source);
        $source = preg_replace_callback('/\{\{[^}]*\}\}/s', fn(array $match): string => "\x02" . $blank($match), $source);

        $found = [];
        preg_match_all('/<[a-zA-Z\x02][^<>]*>/', $source, $tags, PREG_OFFSET_CAPTURE);
        foreach ($tags[0] as [$tag, $offset]) {
            $pattern = '/([\w:.-]+)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>"\']+)/';
            preg_match_all($pattern, $tag, $attributes, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($attributes as $attribute) {
                if (!preg_match_all("/\x01([^\x01]*)\x01/", $attribute[2][0], $variables)) {
                    continue;
                }
                $line = substr_count(substr($source, 0, $offset + $attribute[0][1]), "\n") + 1;
                foreach ($variables[1] as $variable) {
                    $found[] = "{$line}:{$attribute[1][0]}:{$variable}";
                }
            }
        }
        return $found;
    }

    /**
     * The scanner finds a triple stash in every kind of attribute value, and nothing else.
     *
     * Without this, a scanner that matched nothing would pass the sweep below.
     */
    public function test_the_scanner_sees_what_it_must(): void {
        $bad = "<div>\n<a href=\"{{{url}}}\"\n title='{{{name}}}' data-x={{{raw}}}>{{{content}}}</a>\n"
            . "<span title=\"{{#str}}move, moodle, {{{name}}}{{/str}}\"></span></div>";
        $this->assertSame(
            ['2:href:url', '3:title:name', '3:data-x:raw', '4:title:name'],
            self::triple_stashes_in_attributes($bad)
        );

        $good = "{{! <a href=\"x\" title='{commented}'> }}\n<a href=\"{{url}}\" alt=\"{{#cleanstr}}x, y, {{{name}}}{{/cleanstr}}\">"
            . "{{{content}}}</a>\n{{#js}} var a = '<b title=\"{{{x}}}\">'; {{/js}}";
        $this->assertSame([], self::triple_stashes_in_attributes($good));
    }

    /**
     * Every template of the plugin, read from the tree.
     */
    public function test_no_template_triple_stashes_an_attribute(): void {
        global $CFG;
        $root = $CFG->dirroot . '/course/format/mtubebs/templates/';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        $found = [];
        $scanned = 0;
        foreach ($files as $file) {
            if ($file->getExtension() !== 'mustache') {
                continue;
            }
            $scanned++;
            $name = str_replace('\\', '/', substr($file->getPathname(), strlen($root)));
            foreach (self::triple_stashes_in_attributes(file_get_contents($file->getPathname())) as $entry) {
                [$line, $attribute, $variable] = explode(':', $entry, 3);
                if (!isset(self::ALLOWED["{$name}:{$attribute}:{$variable}"])) {
                    $found[] = "{$name}:{$line} {$attribute}=\"{{{{$variable}}}}\"";
                }
            }
        }

        $this->assertGreaterThan(20, $scanned);
        $this->assertSame([], $found, 'Double-stash the plain spelling instead.');
    }
}
