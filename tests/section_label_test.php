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
 * The section label a course stores is looked up only among the labels the format offers.
 *
 * Covers lib.php (format_mtubebs::get_default_section_name(), get_format_options() and
 * format_mtubebs_section_label()), which is not autoloaded, so the attribute names nothing.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class section_label_test extends \advanced_testcase {
    /**
     * Load the format's functions (format_mtubebs_section_label() and its keys).
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/course/format/mtubebs/lib.php');
    }

    /**
     * The default name of section 1 for a course storing this label.
     *
     * @param string $label Stored sectionlabel.
     * @return array [default section name, sectionlabel the options give]
     */
    private function name_for(string $label): array {
        $course = $this->getDataGenerator()->create_course(['format' => 'mtubebs', 'numsections' => 1]);
        $format = course_get_format($course->id);
        $format->update_course_format_options(['formatoptionstext' => json_encode(['sectionlabel' => $label])]);
        rebuild_course_cache($course->id, true);
        $format = course_get_format($course->id);
        return [$format->get_default_section_name(1), $format->get_format_options()['sectionlabel']];
    }

    /**
     * A stored label outside the vocabulary names sections with the section label.
     *
     * Before, the stored key went to get_string() as it was. The control is a label the form
     * offers, which names the section with its own word.
     */
    public function test_an_unknown_label_falls_back_to_section(): void {
        $this->resetAfterTest();

        [$name, $label] = $this->name_for('chapter');
        $this->assertStringContainsString(get_string('chapter', 'format_mtubebs'), $name);
        $this->assertSame('chapter', $label);

        [$name, $label] = $this->name_for('pluginname');
        $this->assertStringContainsString(get_string('section', 'format_mtubebs'), $name);
        $this->assertStringNotContainsString(get_string('pluginname', 'format_mtubebs'), $name);
        $this->assertSame('section', $label);
    }

    /**
     * Every label the form offers has its own singular and plural words.
     */
    public function test_every_offered_label_has_its_words(): void {
        $this->resetAfterTest();
        foreach (format_mtubebs_section_label_keys() as $key) {
            $this->assertSame(get_string($key, 'format_mtubebs'), format_mtubebs_section_label($key));
            $this->assertSame(get_string($key . '-plural', 'format_mtubebs'), format_mtubebs_section_label($key, true));
        }
    }

    /**
     * The word lookup itself answers an unknown key with the section label.
     *
     * get_format_options() normalises a stored key before it reaches the lookup; this holds the
     * lookup on its own, for a caller that passes a key from elsewhere. The control is a known key.
     */
    public function test_the_lookup_answers_an_unknown_key_with_the_section_label(): void {
        $this->assertSame(get_string('week', 'format_mtubebs'), format_mtubebs_section_label('week'));
        $this->assertSame(get_string('section', 'format_mtubebs'), format_mtubebs_section_label('pluginname'));
        $this->assertSame(get_string('section-plural', 'format_mtubebs'), format_mtubebs_section_label('pluginname', true));
    }
}
