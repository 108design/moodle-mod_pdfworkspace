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
 * PDF file table for authorised document management.
 *
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_pdfworkspace\local;

use html_writer;

defined('MOODLE_INTERNAL') || die();

/** Saved-PDF table, independent of activity settings and technical findings. */
final class document_settings {
    /**
     * Add the native document rows, removal checks, selection and order controls.
     *
     * @param \MoodleQuickForm $mform Native form receiving the document controls
     * @param int $activityid Workspace instance
     * @param \context_module $context Workspace context
     * @param bool $documentonly Lock protected and annotated removal in the document-only form
     * @return void
     */
    public static function add(\MoodleQuickForm $mform, int $activityid, \context_module $context,
            bool $documentonly = false): void {
        global $DB, $PAGE;
        $canprotect = !$documentonly && has_capability(restricted_documents::MANAGE, $context);
        $documents = pdfworkspace_get_view_documents($activityid, $context->id);
        if (!$documents && (!$canprotect || !restricted_documents::pending($activityid))) {
            return;
        }
        $mform->addElement('header', 'existingdocuments', get_string('documentsupload', 'pdfworkspace'));
        $header = '';
        foreach (['document', 'workspaceinclude', 'fileactions'] as $key) {
            $header .= html_writer::div(get_string($key, 'pdfworkspace'));
        }
        $mform->addElement('static', 'documentcolumns', '',
            html_writer::div($header, 'pdfworkspace-document-columns', ['aria-hidden' => 'true']));
        $candeleteannotated = !$documentonly && has_capability('mod/pdfworkspace:deleteannotateddocument', $context);
        $position = 0;
        foreach ($documents as $document) {
            $restricted = !empty($document->restrictedid);
            $hasannotations = $DB->record_exists('pdfworkspace_annotations', ['documentid' => $document->id]);
            $title = $document->displayname ?: $document->filename;
            $action = get_string($hasannotations && !$candeleteannotated ? 'documentlockedshort' : 'removedocument',
                'pdfworkspace');
            $tooltip = $hasannotations ? get_string('documentannotatedtooltip', 'pdfworkspace') : $action;
            $attributes = ['title' => $tooltip, 'aria-label' => $action . ': ' . $title];
            $remove = 'removedocument_' . $document->id;
            $include = 'exportincluded_' . $document->id;
            $order = 'exportorder_' . $document->id;
            $label = html_writer::span($GLOBALS['OUTPUT']->render(
                \pdfworkspace_document_title_editable($document, $context->instanceid, true)), 'pdfworkspace-document-filename');
            if ($restricted) {
                $label = html_writer::span($label . ' ' .
                    html_writer::span(get_string('restrictedbadge', 'pdfworkspace'), 'badge pdfworkspace-protected-badge'),
                    'pdfworkspace-protected-name');
            }
            $label = html_writer::div($label, 'pdfworkspace-document-info text-break');
            if ($restricted && !$canprotect) {
                $attributes['disabled'] = 'disabled';
                $attributes['title'] = get_string('documentmanagement_protectedlocked', 'pdfworkspace');
            } else if ($hasannotations) {
                if ($candeleteannotated) {
                    $attributes['data-document-removal-id'] = $document->id;
                    $attributes['data-document-filename'] = $document->filename;
                    $confirmation = 'confirmremovedocument_' . $document->id;
                    $mform->addElement('hidden', $confirmation, '');
                    $mform->setType($confirmation, PARAM_ALPHANUM);
                } else {
                    $attributes['disabled'] = 'disabled';
                }
            }
            $elements = [
                $mform->createElement('advcheckbox', $remove, '', get_string('removedocument', 'pdfworkspace'), $attributes, [0, 1]),
                $mform->createElement('static', 'documentname_' . $document->id, '', $label),
            ];
            if ($restricted) {
                $elements[] = $mform->createElement('static', $include, '', '&nbsp;');
            } else {
                $elements[] = $mform->createElement('advcheckbox', $include, '', '',
                    ['title' => get_string('workspaceinclude', 'pdfworkspace'),
                        'aria-label' => get_string('workspaceinclude', 'pdfworkspace') . ': ' . $title], [0, 1]);
            }
            $elements[] = $mform->createElement('text', $order, '', ['type' => 'number', 'min' => 1,
                'max' => count($documents), 'size' => 3,
                'aria-label' => get_string('documentorder', 'pdfworkspace') . ': ' . $title]);
            $mform->addGroup($elements, 'documentrow_' . $document->id, '', '', false);
            $mform->setType($remove, PARAM_BOOL);
            $mform->setType($order, PARAM_INT);
            $mform->setDefault($order, ++$position);
            if (!$restricted) {
                $mform->setType($include, PARAM_BOOL);
                $mform->setDefault($include, (int)$document->exportincluded);
            }
        }
        $mform->addElement('static', 'pendingfileremovals', '', html_writer::div(
            html_writer::tag('p', get_string('filedraftpending', 'pdfworkspace'), ['class' => 'mb-2']) .
            html_writer::tag('ul', '', ['class' => 'mb-0', 'data-pdfworkspace-removal-list' => '']),
            'alert alert-warning', ['hidden' => 'hidden', 'data-pdfworkspace-removals' => '', 'role' => 'status']));
        $mform->addElement('static', 'workspaceexplanation', '',
            get_string('documentorder_help', 'pdfworkspace') . admin_help::icon('documentmanagement'));
        $mform->addElement('static', 'workspaceorderlabels', '', html_writer::div('', 'pdfworkspace-order-labels', [
            'data-up' => get_string('moveup'), 'data-down' => get_string('movedown'),
            'data-drag' => get_string('movedocument', 'pdfworkspace'),
            'data-order' => get_string('documentorder', 'pdfworkspace'), 'aria-live' => 'polite',
        ]));
        $PAGE->requires->js_call_amd('mod_pdfworkspace/document_settings', 'init', [[
            'cmid' => $context->instanceid,
            'title' => get_string('documentdeleteaction', 'pdfworkspace'),
            'warning' => get_string('documentdeletewarning', 'pdfworkspace', '{filename}'),
            'confirm' => get_string('documentdeleteconfirm', 'pdfworkspace'),
            'remove' => get_string('fileremove', 'pdfworkspace'),
            'actions' => get_string('fileactions', 'pdfworkspace'),
            'undo' => get_string('fileremoveundo', 'pdfworkspace'),
        ]]);
        if ($canprotect) {
            foreach (\mod_pdfworkspace\local\restricted_documents::pending($activityid) as $document) {
                $element = 'removepending[' . $document->id . ']';
                $status = \mod_pdfworkspace\local\restricted_documents::pending_status($document);
                $label = html_writer::span(s($document->title), 'fw-semibold text-break');
                $label .= html_writer::span(s($status), 'd-block form-text');
                $remove = get_string('restrictedremovepending', 'pdfworkspace');
                $mform->addElement('advcheckbox', $element, $label, $remove, [
                    'class' => 'pdfworkspace-pending-removal', 'aria-label' => $remove . ' (' . $document->title . ')',
                ]);
                $mform->setType($element, PARAM_BOOL);
            }
        }
    }
}
