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
 * Dedicated document form for assigned lecturers.
 *
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_pdfworkspace\form;

defined('MOODLE_INTERNAL') || die();
require_once($GLOBALS['CFG']->libdir . '/formslib.php');

/** Dedicated document form: no activity, access, audience or lecturer settings. */
final class lecturer_documents extends \moodleform {
    public function definition() {
        global $PAGE;
        $PAGE->requires->js_call_amd('mod_pdfworkspace/autocomplete_guard', 'init');
        $mform = $this->_form;
        $mform->addElement('hidden', 'id', $this->_customdata['cmid']);
        $mform->setType('id', PARAM_INT);

        $context = $this->_customdata['context'];
        $administrative = has_capability('moodle/course:manageactivities', $context);
        $canprotect = $administrative && has_capability(\mod_pdfworkspace\local\restricted_documents::MANAGE, $context);
        $mform->addElement('static', 'guidance', '', get_string($administrative ?
            'administrativedocumentmanagement' : 'lecturerdocumentmanagement_help', 'pdfworkspace'));
        $mform->addElement('header', 'newdocuments', get_string('documentsadd', 'pdfworkspace'));
        $mform->addElement('filemanager', 'files', get_string('documentsupload', 'pdfworkspace'), null,
            ['accepted_types' => ['.pdf'], 'subdirs' => 0, 'maxfiles' => -1, 'maxbytes' => \mod_pdfworkspace\local\document_management::maxbytes($context)]);
        $mform->addHelpButton('files', 'documentsupload', 'pdfworkspace');
        // Retain submitted intent if the user's capability changed while the form was open.
        $mform->addElement('hidden', 'protecteduploads', '');
        $mform->setType('protecteduploads', PARAM_RAW);
        if ($canprotect) {
            $ready = \mod_pdfworkspace\local\restricted_renderer::executable() !== '';
            $modes = ['' => get_string('pdfstandard', 'pdfworkspace'), 1 => get_string('pdfprotected', 'pdfworkspace')];
            $allowreading = \mod_pdfworkspace\local\pdf_check::readings_allowed();
            if ($allowreading) {
                $modes[2] = get_string('pdfprotectedreading', 'pdfworkspace');
            }
            $select = \html_writer::select($modes, 'pdfworkspaceuploadmode', '', false, [
                'id' => 'pdfworkspace-protect-upload', 'disabled' => 'disabled',
                'aria-label' => get_string('restricteduploadlabel', 'pdfworkspace'),
                'aria-describedby' => !$ready ? 'pdfworkspace-protect-unavailable' :
                    ($allowreading ? 'pdfworkspace-reading-warning' : null),
            ]);
            $protection = \html_writer::div(
                $select . \mod_pdfworkspace\local\admin_help::icon('restrictedupload'),
                'pdfworkspace-protected-upload', ['data-pdfworkspace-protected-uploads' => (int)$ready]);
            if ($allowreading) {
                $protection .= \html_writer::div(get_string('pdfreadingwarning', 'pdfworkspace'), 'form-text',
                    ['id' => 'pdfworkspace-reading-warning']);
            }
            if (!$ready) {
                $protection .= \html_writer::div(get_string('restrictedrenderersetup', 'pdfworkspace'), 'form-text',
                    ['id' => 'pdfworkspace-protect-unavailable']);
            }
            $mform->addElement('static', 'documentprotection', get_string('restricteduploadlabel', 'pdfworkspace'),
                $protection);
            $mform->addHelpButton('documentprotection', 'restricteduploadlabel', 'pdfworkspace');
            $PAGE->requires->js_call_amd('mod_pdfworkspace/document_settings', 'initProtectedUploads');
        }
        global $PAGE, $OUTPUT;
        $catalogue = new \mod_pdfworkspace\local\course_documents(
            $context->get_course_context()->instanceid, $context->instanceid);
        [$sections, $documents, $groups] = $catalogue->options();
        if ($documents) {
            $mform->addElement('autocomplete', 'courseimportsections', get_string('courseimportsections', 'pdfworkspace'),
                $sections, ['multiple' => true]);
            $mform->setType('courseimportsections', PARAM_INT);
            $mform->addHelpButton('courseimportsections', 'courseimportsections', 'pdfworkspace');
            $individual = $mform->addElement('select', 'courseimportfiles', get_string('courseimportfiles', 'pdfworkspace'),
                $documents, ['size' => 5]);
            $individual->setMultiple(true);
            $mform->setType('courseimportfiles', PARAM_INT);
            $mform->addHelpButton('courseimportfiles', 'courseimportfiles', 'pdfworkspace');
            $mform->addElement('static', 'courseimportpicker', '',
                $OUTPUT->render_from_template('mod_pdfworkspace/course_document_picker', ['sections' => $groups]));
            $PAGE->requires->js_call_amd('mod_pdfworkspace/course_document_picker', 'init',
                [get_string('courseimportcount', 'pdfworkspace')]);
        }
        if ($documents && $administrative) {
            $mform->addElement('advcheckbox', 'courseimporthide', '', get_string('courseimporthide', 'pdfworkspace'), null, [0, 1]);
            $mform->addElement('static', 'courseimporthideinfo', '',
                \mod_pdfworkspace\local\admin_help::field_icon('courseimporthide', 'courseimport'));
        }
        \mod_pdfworkspace\local\document_settings::add($mform, (int)$this->_customdata['activityid'], $context, !$administrative);
        $this->add_action_buttons(true, get_string('savedocuments', 'pdfworkspace'));
    }
    public function validation($data, $files) {
        global $USER, $DB;
        $errors = parent::validation($data, $files);
        $context = $this->_customdata['context'];
        $catalogue = new \mod_pdfworkspace\local\course_documents($context->get_course_context()->instanceid, $context->instanceid);
        $usercontext = \context_user::instance($USER->id);
        $fs = get_file_storage();
        $draftfiles = $fs->get_area_files($usercontext->id, 'user', 'draft', (int)($data['files'] ?? 0), 'sortorder, id', false);
        $coursefiles = [];
        try {
            $coursefiles = $catalogue->select($data['courseimportsections'] ?? [], $data['courseimportfiles'] ?? []);
        } catch (\moodle_exception $exception) {
            $errors['files'] = $exception->getMessage();
        }
        $files = $draftfiles ?: [];
        $protectuploads = false;
        try {
            $protectuploads = pdfworkspace_protected_uploads((string)($data['protecteduploads'] ?? ''), $files, $this->_customdata['context']);
        } catch (\moodle_exception $exception) {
            $field = $this->_form->elementExists('documentprotection') ? 'documentprotection' : 'files';
            $errors[$field] = $exception->getMessage();
        }
        if ((int)$this->_customdata['activityid']) {
            require_once(__DIR__ . '/../../locallib.php');
            $documents = pdfworkspace_get_view_documents((int)$this->_customdata['activityid'], $this->_customdata['context']->id);
            $pending = \mod_pdfworkspace\local\restricted_documents::pending((int)$this->_customdata['activityid']);
            $removepending = array_filter((array)($data['removepending'] ?? []));
            $pendingkept = count(array_diff_key($pending, $removepending));
            $readykept = 0;
            $names = [];
            foreach (array_diff_key($pending, $removepending) as $document) {
                $originals = $fs->get_area_files($this->_customdata['context']->id, 'mod_pdfworkspace',
                    \mod_pdfworkspace\local\restricted_documents::ORIGINAL, $document->id, 'id', false);
                foreach ($originals as $original) {
                    $names['/' . $original->get_filename()] = true;
                }
            }
            foreach ($documents as $document) {
                $order = $data['exportorder_' . $document->id] ?? 0;
                if (empty($document->restrictedid) && ($order < 1 || $order > count($documents))) {
                    $errors['documentrow_' . $document->id] = get_string('error:workspaceorder', 'pdfworkspace');
                }
                $remove = !empty($data['removedocument_' . $document->id]);
                if ($remove && !empty($document->restrictedid) && !has_capability(\mod_pdfworkspace\local\restricted_documents::MANAGE, $this->_customdata['context'])) {
                    $errors['documentrow_' . $document->id] = get_string('nopermissions', 'error',
                        get_string('restricteduploadlabel', 'pdfworkspace'));
                }
                if ($remove && $DB->record_exists('pdfworkspace_annotations', ['documentid' => $document->id])) {
                    try {
                        \mod_pdfworkspace\local\document_removal::require_confirmation($this->_customdata['context'], $document->id,
                            $data['confirmremovedocument_' . $document->id] ?? '');
                    } catch (\moodle_exception $exception) {
                        $errors['documentrow_' . $document->id] = $exception->getMessage();
                    }
                }
                if (!$remove) {
                    $readykept++;
                    $names[$document->filepath . $document->filename] = true;
                }
            }
            foreach ($files as $file) {
                if (isset($names[$file->get_filepath() . $file->get_filename()])) {
                    $errors['files'] = get_string('documentalreadyexists', 'pdfworkspace', $file->get_filename());
                }
            }
            if ($documents && !$readykept && !$coursefiles && ($protectuploads || !$files)
                    && ($protectuploads || $pendingkept)) {
                $errors['files'] ??= get_string('restrictedkeeplastready', 'pdfworkspace');
            }
            if (!$readykept && !$pendingkept && !$files && !$coursefiles) {
                $errors['files'] ??= get_string('required');
            }
        } else if (!$files && !$coursefiles) {
            $errors['files'] ??= get_string('required');
            return $errors;
        }
        if (count($files) == 1) {
            // No need to select main file if only one picked.
            return $errors;
        } else if (count($files) > 1) {
            $mainfile = false;
            foreach ($files as $file) {
                if ($file->get_sortorder() == 1) {
                    $mainfile = true;
                    break;
                }
            }
            // Set a default main file.
            if (!$mainfile) {
                $file = reset($files);
                file_set_sortorder($file->get_contextid(), $file->get_component(), $file->get_filearea(), $file->get_itemid(),
                                   $file->get_filepath(), $file->get_filename(), 1);
            }
        }
        return $errors;
    }

}
