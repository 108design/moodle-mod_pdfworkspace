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
 * Shared document navigation for both workspace readers.
 *
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace mod_pdfworkspace\local;

defined('MOODLE_INTERNAL') || die();

/** Uses the caller's already authorised document collection. */
final class document_navigation {
    /** Build links in viewer order, retaining the existing inline editing boundary. */
    public static function export(array $documents, int $selected, \context_module $context,
            bool $allowediting = false): array {
        global $OUTPUT;
        if (count($documents) < 2 && empty($documents[$selected]->restrictedid)) {
            return [];
        }
        $items = [];
        foreach ($documents as $document) {
            $title = $document->displayname ?: $document->filename;
            $editable = $allowediting && has_capability('moodle/course:manageactivities', $context) &&
                (empty($document->restrictedid) || has_capability(restricted_documents::MANAGE, $context));
            $items[] = [
                'id' => $document->id,
                'title' => $title,
                'filename' => $document->filename,
                'url' => (new \moodle_url('/mod/pdfworkspace/view.php',
                    ['id' => $context->instanceid, 'doc' => $document->id]))->out(false),
                'editablehtml' => $OUTPUT->render(\pdfworkspace_document_title_editable(
                    $document, $context->instanceid, $editable)),
                'protected' => !empty($document->restrictedid),
                'active' => (int)$document->id === $selected,
            ];
        }
        return [
            'documents' => $items,
            'alllabel' => get_string('alldocuments', 'pdfworkspace', count($items)),
            'resultstemplate' => get_string('documentsearchresults', 'pdfworkspace', '{count}'),
            'navigationhelp' => admin_help::icon('documentnavigation'),
        ];
    }
}
