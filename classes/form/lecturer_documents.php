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
        $mform = $this->_form;
        $mform->addElement('hidden', 'id', $this->_customdata['cmid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('static', 'guidance', '', get_string('lecturerdocumenthelp', 'pdfworkspace'));
        foreach ($this->_customdata['documents'] as $document) {
            $name = $document->displayname ?: $document->filename;
            $mform->addElement('text', 'title_' . $document->id, get_string('documenttitle', 'pdfworkspace'), ['maxlength' => 80]);
            $mform->setType('title_' . $document->id, PARAM_TEXT);
            $mform->setDefault('title_' . $document->id, $name);
            $mform->addHelpButton('title_' . $document->id, 'documenttitle', 'pdfworkspace');
            $mform->addElement('advcheckbox', 'remove_' . $document->id, s($name),
                get_string('removedocument', 'pdfworkspace'));
            if ($GLOBALS['DB']->record_exists('pdfworkspace_annotations', ['documentid' => $document->id])) {
                $mform->freeze('remove_' . $document->id);
            }
        }
        $mform->addElement('filemanager', 'files', get_string('documentsadd', 'pdfworkspace'), null,
            ['accepted_types' => ['.pdf'], 'subdirs' => 0, 'maxfiles' => -1, 'maxbytes' => 0]);
        $mform->addHelpButton('files', 'documentsupload', 'pdfworkspace');
        $mform->addElement('advcheckbox', 'protectuploads', get_string('restricteduploadcheck', 'pdfworkspace'));
        $mform->addHelpButton('protectuploads', 'lecturerprotectuploads', 'pdfworkspace');
        $this->add_action_buttons(true, get_string('savechanges'));
    }
}
