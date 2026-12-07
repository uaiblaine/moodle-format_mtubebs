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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace format_mtubebs\external;

use context_course;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use core_form\filetypes_util;
use moodle_exception;
use moodle_url;

/**
 * Replace the course overview image from an uploaded file.
 *
 * @package    format_mtubebs
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_course_image extends external_api {
    /**
     * Webservice parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'filename' => new external_value(PARAM_FILE, 'File name'),
            'filecontent' => new external_value(PARAM_RAW, 'Base64 encoded file content'),
        ]);
    }

    /**
     * Save a new course overview image.
     *
     * @param int $courseid Course id.
     * @param string $filename Uploaded file name.
     * @param string $filecontent Base64 encoded file content.
     * @return array
     * @throws moodle_exception When the course, file or size is refused.
     * @throws \core\antivirus\scanner_exception When the site's antivirus finds the file infected.
     */
    public static function execute(int $courseid, string $filename, string $filecontent): array {
        global $CFG;

        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/course/format/mtubebs/lib.php');

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'filename' => $filename,
            'filecontent' => $filecontent,
        ]);

        $context = context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('moodle/course:update', $context);
        require_capability('moodle/course:changesummary', $context);

        // Only this format's page offers the upload; other formats keep core's course edit form.
        $course = get_course($params['courseid']);
        if ($course->format !== 'mtubebs') {
            throw new moodle_exception('courseimageuploaderror', 'format_mtubebs');
        }

        $overviewfilesoptions = course_overviewfiles_options($params['courseid']);
        if ($overviewfilesoptions === null) {
            throw new moodle_exception('courseimageuploaderror', 'format_mtubebs');
        }

        $filename = clean_param($params['filename'], PARAM_FILE);
        if ($filename === '') {
            throw new moodle_exception('courseimageuploaderror', 'format_mtubebs');
        }

        // Only the image types that the site accepts for course overview files, with content of the type named.
        $accepted = format_mtubebs_course_image_accepted_extensions($params['courseid']);
        $util = new filetypes_util();
        if (!$accepted || !$util->is_allowed_file_type($filename, $accepted)) {
            throw new moodle_exception('courseimageuploaderror', 'format_mtubebs');
        }

        // The limit a file picker upload to this area would meet; bounded on the encoded text first, so an
        // oversized payload is never decoded or inspected.
        $maxbytes = get_user_max_upload_file_size(
            $context,
            $CFG->maxbytes,
            $course->maxbytes,
            $overviewfilesoptions['maxbytes']
        );
        $limited = $maxbytes != USER_CAN_IGNORE_FILE_SIZE_LIMITS;
        if ($limited && strlen($params['filecontent']) > 4 * ceil($maxbytes / 3)) {
            throw self::too_large($filename, $maxbytes);
        }

        $content = base64_decode($params['filecontent'], true);
        if ($content === false || $content === '' || !format_mtubebs_course_image_content_matches($filename, $content)) {
            throw new moodle_exception('courseimageuploaderror', 'format_mtubebs');
        }
        if ($limited && strlen($content) > $maxbytes) {
            throw self::too_large($filename, $maxbytes);
        }

        // The course image is the area's web images; other overview files stay, and the area keeps to the
        // site's file limit as core's course edit form does.
        $fs = get_file_storage();
        $oldimages = [];
        $others = 0;
        foreach ($fs->get_area_files($context->id, 'course', 'overviewfiles', 0, 'id', false) as $file) {
            if (file_mimetype_in_typegroup($file->get_mimetype(), 'web_image')) {
                $oldimages[] = $file;
            } else {
                $others++;
            }
        }
        $maxfiles = (int) $overviewfilesoptions['maxfiles'];
        if ($maxfiles > 0 && $others + 1 > $maxfiles) {
            throw new moodle_exception('maxfilesreached', 'moodle', '', $maxfiles);
        }

        // Scanned as core scans a file picker upload, before anything is stored.
        $temppath = make_request_directory() . '/courseimage';
        file_put_contents($temppath, $content);
        \core\antivirus\manager::scan_file($temppath, $filename, true);

        // The new image is stored before the old ones go, so a failure leaves the course its image; under a
        // free name while an old image holds the one asked for.
        $file = $fs->create_file_from_pathname([
            'contextid' => $context->id,
            'component' => 'course',
            'filearea' => 'overviewfiles',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $fs->get_unused_filename($context->id, 'course', 'overviewfiles', 0, '/', $filename),
        ], $temppath);
        foreach ($oldimages as $oldimage) {
            $oldimage->delete();
        }
        if ($file->get_filename() !== $filename) {
            $file->rename('/', $filename);
        }

        // What core's course edit does after it saves the overview files: overview files are not in the
        // course modinfo, so the course image cache is the only one to drop.
        \cache::make('core', 'course_image')->delete($course->id);
        \core\event\course_updated::create([
            'objectid' => $course->id,
            'context' => $context,
            'other' => [
                'shortname' => $course->shortname,
                'fullname' => $course->fullname,
                'updatedfields' => ['overviewfiles' => '(updated)'],
            ],
        ])->trigger();

        $imageurl = moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            null,
            $file->get_filepath(),
            $file->get_filename()
        )->out(false);

        return [
            'success' => true,
            'imageurl' => $imageurl,
        ];
    }

    /**
     * The refusal of a file over the upload limit, in core's words.
     *
     * @param string $filename
     * @param int $maxbytes
     * @return moodle_exception
     */
    private static function too_large(string $filename, int $maxbytes): moodle_exception {
        return new moodle_exception('maxbytesfile', 'error', '', (object) [
            'file' => $filename,
            'size' => display_size($maxbytes),
        ]);
    }

    /**
     * Webservice return shape.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the image was saved'),
            'imageurl' => new external_value(PARAM_URL, 'URL of the saved course image'),
        ]);
    }
}
