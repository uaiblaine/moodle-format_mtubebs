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

namespace format_mtubebs;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Keeps the labels with dark text on a light fill readable in dark mode.
 *
 * Core leaves .bg-secondary and .bg-warning light in dark mode and pairs them with .text-dark, so a rule that lightens
 * .text-dark for the dark page has to leave out the elements that carry one of those fills.
 *
 * @package    format_mtubebs
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class dark_label_test extends \advanced_testcase {
    /**
     * The rules of the plugin's stylesheets that apply in dark mode only and name .text-dark.
     *
     * @return array Each rule as [selector list, declarations], whitespace collapsed.
     */
    private function dark_text_rules(): array {
        $rules = [];
        foreach (glob(dirname(__DIR__) . '/styles*.css') as $sheet) {
            $css = preg_replace('~/\*.*?\*/~s', '', file_get_contents($sheet));
            preg_match_all('~([^{}]+)\{([^{}]*)\}~', $css, $matches, PREG_SET_ORDER);
            foreach ($matches as [, $selectors, $declarations]) {
                if (str_contains($selectors, '[data-bs-theme="dark"]') && str_contains($selectors, '.text-dark')) {
                    $rules[] = [
                        trim(preg_replace('/\s+/', ' ', $selectors)),
                        trim(preg_replace('/\s+/', ' ', $declarations)),
                    ];
                }
            }
        }
        return $rules;
    }

    /**
     * Dark text is lightened on a dark page, and never on an element whose own fill stays light.
     *
     * @return void
     */
    public function test_dark_text_on_a_light_fill_is_not_lightened(): void {
        $lightened = array_filter($this->dark_text_rules(), static function (array $rule): bool {
            return (bool) preg_match('~(^|[;\s])color:~', $rule[1]);
        });
        $this->assertNotEmpty($lightened, 'control: dark text follows the mode on the surfaces that go dark');
        foreach ($lightened as [$selectors]) {
            foreach (preg_split('~,(?![^(]*\))~', $selectors) as $selector) {
                $this->assertMatchesRegularExpression('~\.text-dark:not\([^{]*\.bg-secondary\b~', $selector);
                $this->assertMatchesRegularExpression('~\.text-dark:not\([^{]*\.bg-warning\b~', $selector);
            }
        }
    }

    /**
     * On the course page, where .bg-secondary is half transparent, a label's fill is whole in dark mode.
     *
     * Half of it over a dark page is a middle grey that no ink reads on once a hidden activity is dimmed.
     *
     * @return void
     */
    public function test_the_course_page_gives_a_label_its_whole_fill_in_dark_mode(): void {
        $fills = array_filter($this->dark_text_rules(), static function (array $rule): bool {
            return str_contains($rule[0], '#page-course-view-mtubebs') && str_contains($rule[0], '.bg-secondary.text-dark');
        });
        $this->assertCount(1, $fills);
        $this->assertStringContainsString('background-color: rgb(var(--bs-secondary-rgb)) !important', reset($fills)[1]);
    }
}
