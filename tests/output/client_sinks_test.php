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
 * Values from outside reach the toast only escaped.
 *
 * core/toast prints its message with a triple stash and getString() puts {$a} into the string as
 * given, so a value read from the page's address, or a server's or a transport's error message,
 * is escaped before it becomes a placeholder or a toast. Core 5.3's jest reads only js/esm/tests,
 * so the sources are scanned here.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class client_sinks_test extends \advanced_testcase {
    /**
     * Read one module's source.
     *
     * @param string $module Path under amd/src, without the extension.
     * @return string
     */
    private function source(string $module): string {
        global $CFG;
        $path = $CFG->dirroot . '/course/format/mtubebs/amd/src/' . $module . '.js';
        $this->assertFileExists($path);
        return (string) file_get_contents($path);
    }

    /**
     * The modal parameter of the address is refused unless it reads as a registry key.
     */
    public function test_the_modal_parameter_is_allowlisted_before_it_is_returned(): void {
        $source = $this->source('modal_launcher');
        $start = strpos($source, 'export const parseLaunchParams');
        $this->assertNotFalse($start, 'parseLaunchParams() is gone.');
        $end = strpos($source, "\n};", $start);
        $body = substr($source, $start, $end - $start);

        $guard = strpos($body, '/^[a-z0-9_-]{1,32}$/i.test(modal)');
        $refusal = strpos($body, 'return null;');
        $answer = strpos($body, 'return {');
        $this->assertNotFalse($answer, 'parseLaunchParams() no longer returns the parameters.');
        $this->assertNotFalse($guard, 'The modal parameter is returned without the allowlist.');
        $this->assertNotFalse($refusal, 'A modal parameter outside the allowlist is not refused.');
        $this->assertLessThan($answer, $guard);
        $this->assertLessThan($answer, $refusal);
    }

    /**
     * Every placeholder of a string the scripts fill is escaped or another language string.
     */
    public function test_string_placeholders_are_escaped_or_language_strings(): void {
        global $CFG;
        $root = $CFG->dirroot . '/course/format/mtubebs/amd/src';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $calls = 0;
        $offenders = [];
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'js') {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            preg_match_all(
                "~getString\(\s*(?:'[^']*'|[\w.]+)\s*,\s*'[^']*'\s*,\s*(.{0,40})~s",
                $source,
                $matches,
            );
            foreach ($matches[1] as $placeholder) {
                $calls++;
                if (!preg_match('~^(?:escapeHtml\(|await getString\(|getString\()~', $placeholder)) {
                    $offenders[] = substr($file->getPathname(), strlen($root) + 1) . ': ' . trim($placeholder);
                }
            }
        }
        // The modal launcher fills one, so a scan that finds nothing has lost its pattern.
        $this->assertGreaterThan(0, $calls);
        $this->assertSame([], $offenders, 'Placeholders filled with an unescaped value.');
    }

    /**
     * The toast never shows a server's or a transport's message as given.
     */
    public function test_error_messages_are_escaped_before_the_toast(): void {
        $source = $this->source('error_toast');
        $this->assertStringContainsString('return escapeHtml(first.exception.message);', $source);
        $this->assertStringContainsString('await addToast(escapeHtml(message), {type});', $source);
        $this->assertDoesNotMatchRegularExpression('~return\s+first\.exception\.message~', $source);
        $this->assertDoesNotMatchRegularExpression('~addToast\(\s*message\b~', $source);
        $this->assertDoesNotMatchRegularExpression('~addToast\([^)]*\.message\b~', $source);
    }
}
