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
 * Internal read-only PDF findings API.
 *
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_pdfworkspace\local;

defined('MOODLE_INTERNAL') || die();

/** Read only the current authorised document. Never accept a caller-provided identity. */
final class accessibility_api {
    /** List current document identities. Continue with nextafter even if stale entries left a page empty. */
    public static function list_v1(int $cmid, int $limit = 20, int $after = 0): ?array {
        return pdf_check::document_versions($cmid, $limit, $after);
    }

    /** Null denotes missing, superseded or inaccessible content without distinguishing the reason. */
    public static function read_v1(int $cmid, int $documentid, ?string $version = null): ?array {
        return pdf_check::summary($cmid, $documentid, $version);
    }
}
