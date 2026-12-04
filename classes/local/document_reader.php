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
 * Render documents without loading conversation or annotation interfaces.
 *
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_pdfworkspace\local;

defined('MOODLE_INTERNAL') || die();

/** Document-only rendering deliberately loads no discussion controller or annotation store. */
final class document_reader {
    public static function render(\stdClass $activity, \context_module $context, array $documents, int $selected): string {
        global $OUTPUT;
        lecturer_access::require_open($context);
        $html = $OUTPUT->notification(get_string('lecturerdocumentsonly', 'pdfworkspace'), 'info');
        $navigation = document_navigation::export($documents, $selected, $context);
        if ($navigation) {
            $html .= $OUTPUT->render_from_template('mod_pdfworkspace/document_navigation', $navigation);
        }
        $document = $documents[$selected];
        if (!empty($document->restrictedid)) {
            $urls = restricted_documents::page_urls($context, $activity->id, $document->restrictedid);
            if (!$urls) {
                return $html;
            }
            $page = min(count($urls), max(1, optional_param('page', 1, PARAM_INT)));
            $choices = array_combine(range(1, count($urls)), range(1, count($urls)));
            $html .= $OUTPUT->single_select(new \moodle_url('/mod/pdfworkspace/view.php',
                ['id' => $context->instanceid, 'doc' => $selected]), 'page', $choices, $page, null,
                'pdfworkspace-document-page', ['label' => get_string('page')]);
            $html .= \html_writer::empty_tag('img', ['src' => $urls[$page - 1],
                'alt' => get_string('page') . ' ' . $page, 'class' => 'img-fluid d-block mx-auto mt-3']);
        } else {
            $url = \moodle_url::make_pluginfile_url($context->id, 'mod_pdfworkspace', 'content', 1,
                $document->filepath, $document->filename);
            $controls = \html_writer::label(get_string('page'), 'pdfworkspace-read-page', false, ['class' => 'mr-2']);
            $controls .= \html_writer::tag('select', '', ['id' => 'pdfworkspace-read-page',
                'class' => 'custom-select form-select w-auto', 'disabled' => 'disabled']);
            $controls .= \html_writer::span(get_string('loading'), 'ml-2', ['role' => 'status']);
            $content = \html_writer::div($controls, 'd-flex align-items-center mb-3');
            $content .= \html_writer::div('', 'position-relative', ['data-reader-page' => '']);
            $html .= \html_writer::div($content, '', ['id' => 'pdfworkspace_index',
                'data-pdfworkspace-reader' => $url->out(false),
                'data-error' => get_string('error:openingPDF', 'pdfworkspace')]);
            $html .= \html_writer::tag('script', '', ['type' => 'module',
                'src' => (new \moodle_url('/mod/pdfworkspace/shared/document-reader.mjs', ['v' => '20261204-password-prompt']))->out(false)]);
        }
        return $html;
    }
}
