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

namespace mod_pdfworkspace\local;

/**
 * Per-account display preferences for the full viewer. Never applied to exports.
 *
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page_turns {
    /** Reject writes from an old tab without exposing the original PDF content hash. */
    public static function token(\stdClass $document): string {
        return hash_hmac('sha256', $document->id . ':' . $document->contenthash, get_site_identifier() . sesskey());
    }

    /** Fetch only the signed-in viewer's nonzero angles. */
    public static function load(int $documentid): array {
        global $DB, $USER;
        if (!isloggedin() || isguestuser()) {
            return [];
        }
        return $DB->get_records_menu('pdfworkspace_page_turns',
            ['documentid' => $documentid, 'userid' => $USER->id], 'pagenum', 'pagenum, angle');
    }

    /** Called with an authorised document under the activity document lock. */
    public static function save(\stdClass $document, string $token, int $page, int $angle): void {
        global $DB, $USER;
        if (!isloggedin() || isguestuser() || !hash_equals(self::token($document), $token) ||
                $page < 1 || $page > 100000 || !in_array($angle, [0, 90, 180, 270], true)) {
            throw new \moodle_exception('invalidaccessparameter');
        }
        if ($document->restrictedid && !$DB->record_exists_select('pdfworkspace_restricted',
                'id = ? AND pdfworkspaceid = ? AND pagecount >= ?', [$document->restrictedid, $document->pdfworkspaceid, $page])) {
            throw new \moodle_exception('invalidaccessparameter');
        }
        $key = ['documentid' => $document->id, 'userid' => $USER->id, 'pagenum' => $page];
        if (!$angle) {
            $DB->delete_records('pdfworkspace_page_turns', $key);
        } else if ($DB->record_exists('pdfworkspace_page_turns', $key)) {
            $DB->set_field('pdfworkspace_page_turns', 'angle', $angle, $key);
        } else {
            $DB->insert_record('pdfworkspace_page_turns', $key + ['angle' => $angle]);
        }
    }

    /** Remove preferences before deleting an activity or processing a privacy request. */
    public static function delete_for_activity(int $activityid, ?array $userids = null): void {
        global $DB;
        if ($userids === []) {
            return;
        }
        $where = 'documentid IN (SELECT id FROM {pdfworkspace_documents} WHERE pdfworkspaceid = ?)';
        $params = [$activityid];
        if ($userids !== null) {
            [$sql, $ids] = $DB->get_in_or_equal($userids);
            $where .= " AND userid $sql";
            $params = array_merge($params, $ids);
        }
        $DB->delete_records_select('pdfworkspace_page_turns', $where, $params);
    }
}
