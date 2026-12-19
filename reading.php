<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle. If not, see <https://www.gnu.org/licenses/>.

/**
 * Serve one page of an approved reading version to a current document reader.
 *
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);
require('../../config.php');

$cmid = required_param('id', PARAM_INT);
$docid = required_param('doc', PARAM_INT);
$version = required_param('version', PARAM_ALPHANUM);
$page = required_param('page', PARAM_INT);
$cm = get_coursemodule_from_id('pdfworkspace', $cmid, 0, false, MUST_EXIST);
require_login($cm->course, false, $cm, false, true);
\core\session\manager::write_close();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
$result = \mod_pdfworkspace\local\pdf_check::reading_page($cmid, $docid, $version, $page);
if ($result === null) {
    http_response_code(404);
}
echo json_encode($result, JSON_THROW_ON_ERROR | JSON_HEX_TAG);
