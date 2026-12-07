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

namespace antivirus_mtubebstest;

/**
 * An antivirus scanner for the tests, enabled with $CFG->antiviruses = 'mtubebstest'.
 *
 * It finds a virus in any content that carries {@see self::MARKER}, so an image can be both a valid
 * image and infected, which core's own testable scanner (it answers by file name) cannot give.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scanner extends \core\antivirus\scanner {
    /** @var string The bytes this scanner reports as a virus. */
    public const MARKER = 'MTUBEBS-TEST-VIRUS-SIGNATURE';

    /**
     * The scanner needs no settings.
     *
     * @return bool
     */
    public function is_configured() {
        return true;
    }

    /**
     * Scan a file.
     *
     * @param string $file Full path to the file.
     * @param string $filename Name of the file.
     * @return int Scanning result constant.
     */
    public function scan_file($file, $filename) {
        return $this->scan_data((string) file_get_contents($file));
    }

    /**
     * Scan data.
     *
     * @param string $data The data to scan.
     * @return int Scanning result constant.
     */
    public function scan_data($data) {
        return str_contains((string) $data, self::MARKER) ? self::SCAN_RESULT_FOUND : self::SCAN_RESULT_OK;
    }
}
