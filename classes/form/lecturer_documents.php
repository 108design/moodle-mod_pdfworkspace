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
        $mform->addElement('static', 'guidance', '', get_string('lecturerdocumentmanagement_help', 'pdfworkspace'));
        $context = $this->_customdata['context'];
        \mod_pdfworkspace\local\document_settings::add($mform, (int)$this->_customdata['activityid'], $context, true);
        $mform->addElement('filemanager', 'files', get_string('documentsadd', 'pdfworkspace'), null,
            ['accepted_types' => ['.pdf'], 'subdirs' => 0, 'maxfiles' => -1, 'maxbytes' => 0]);
        $mform->addHelpButton('files', 'documentsupload', 'pdfworkspace');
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
        $this->add_action_buttons(true, get_string('savechanges'));
    }
}
