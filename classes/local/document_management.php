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
 * Store restricted PDF originals separately from their viewable pages.
 *
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_pdfworkspace\local;

defined('MOODLE_INTERNAL') || die();

/** Document-only mutations; never accepts activity settings or assignment changes. */
final class document_management {
    /** Effective per-PDF limit, including the analysis/protected renderer bound. */
    public static function maxbytes(\context_module $context): int {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $course = get_course($context->get_course_context()->instanceid);
        return min(restricted_renderer::MAX_BYTES, get_max_upload_file_size((int)$CFG->maxbytes,
            (int)$course->maxbytes, (int)get_config('mod_pdfworkspace', 'maxbytes')));
    }

    public static function save(\context_module $context, \stdClass $data): void {
        global $DB;
        if (!lecturer_access::can_manage_documents($context)) {
            throw new \required_capability_exception($context, 'moodle/course:manageactivities', 'nopermissions', '');
        }
        $activity = lecturer_access::activity($context);
        $administrative = has_capability('moodle/course:manageactivities', $context);
        if (!$administrative && (!empty($data->protectuploads) || !empty($data->protecteduploads) || !empty($data->removepending))) {
            throw new \moodle_exception('documentmanagement_protectedlocked', 'pdfworkspace');
        }
        $lock = document_removal::lock($activity->id);
        try {
            $transaction = $DB->start_delegated_transaction();
            $documents = \pdfworkspace_get_view_documents($activity->id, $context->id);
            $remove = [];
            foreach ($documents as $document) {
                if (!empty($data->{'removedocument_' . $document->id}) || !empty($data->{'remove_' . $document->id})) {
                    if (!$administrative && !empty($document->restrictedid)) {
                        throw new \moodle_exception('documentmanagement_protectedlocked', 'pdfworkspace');
                    }
                    if (!$administrative && $DB->record_exists('pdfworkspace_annotations', ['documentid' => $document->id])) {
                        throw new \moodle_exception('documentlocked', 'pdfworkspace');
                    }
                    $remove[] = (int)$document->id;
                }
            }
            // Only document fields reach the shared services. Activity, audience and assignment fields are ignored.
            $safe = (object)[
                'id' => $activity->id, 'instance' => $activity->id, 'coursemodule' => $context->instanceid,
                'files' => (int)($data->files ?? 0),
                'protecteduploads' => $administrative ? (string)($data->protecteduploads ?? '') : '',
                'removepending' => $administrative ? (array)($data->removepending ?? []) : [],
                'courseimportsections' => array_map('intval', (array)($data->courseimportsections ?? [])),
                'courseimportfiles' => array_map('intval', (array)($data->courseimportfiles ?? [])),
            ];
            [$catalogue, $coursefiles] = \pdfworkspace_resolve_course_documents($safe);
            $confirmations = [];
            foreach ($remove as $documentid) {
                $confirmations[$documentid] = clean_param($data->{'confirmremovedocument_' . $documentid} ?? '', PARAM_ALPHANUM);
            }
            \pdfworkspace_set_mainfile($safe, $remove, $coursefiles, $confirmations);
            if ($administrative && $coursefiles && !empty($data->courseimporthide)) {
                $catalogue->hide_complete_sources($coursefiles);
            }
            foreach ($documents as $document) {
                foreach (['exportorder_', 'exportincluded_'] as $prefix) {
                    $field = $prefix . $document->id;
                    if (property_exists($data, $field)) {
                        $safe->$field = (int)$data->$field;
                    }
                }
            }
            \pdfworkspace_save_workspace_selection($safe);
            foreach ($documents as $document) {
                $title = trim(clean_param($data->{'title_' . $document->id} ?? '', PARAM_TEXT));
                if ($title !== '' && !in_array((int)$document->id, $remove, true)) {
                    $DB->set_field('pdfworkspace_documents', 'displayname', \core_text::substr($title, 0, 80),
                        ['id' => $document->id, 'pdfworkspaceid' => $activity->id]);
                }
            }
            $DB->set_field('pdfworkspace', 'timemodified', time(), ['id' => $activity->id]);
            $transaction->allow_commit();
        } catch (\Throwable $exception) {
            if (isset($transaction) && !$transaction->is_disposed()) {
                $transaction->rollback($exception);
            }
            throw $exception;
        } finally {
            $lock->release();
        }
    }
}
