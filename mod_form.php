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
 * Defining elements of the creation form for plugin
 * @package   mod_pdfworkspace
 * @copyright 2018 RWTH Aachen (see README.md)
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 */
if (!defined('MOODLE_INTERNAL')) {
    die('Direct access to this script is forbidden.');    // It must be included from a Moodle page.
}

require_once($CFG->dirroot . '/course/moodleform_mod.php');
require_once($CFG->dirroot . '/mod/pdfworkspace/lib.php');
require_once($CFG->libdir . '/filelib.php');

class mod_pdfworkspace_mod_form extends moodleform_mod {

    public function definition() {
        global $PAGE;
        $PAGE->requires->js_call_amd('mod_pdfworkspace/autocomplete_guard', 'init');

        global $CFG, $USER, $COURSE, $DB, $PAGE, $OUTPUT;
        \mod_pdfworkspace\local\admin_help::register_activity_settings();
        $mform =& $this->_form;
        $config = get_config('mod_pdfworkspace');
        $PAGE->requires->css(new moodle_url('/mod/pdfworkspace/shared/form.css', ['v' => '2026112500']));
        $PAGE->requires->js_call_amd('mod_pdfworkspace/tooltips', 'init');

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->setType('general', PARAM_TEXT);
        $mform->addElement('text', 'name', get_string('setting_alternative_name', 'pdfworkspace'), array('size' => '48'));
        $mform->addHelpButton('name', 'setting_alternative_name', 'pdfworkspace');
        if (!empty($CFG->formatstringstriptags)) {
            $mform->setType('name', PARAM_TEXT);
        } else {
            $mform->setType('name', PARAM_CLEANHTML);
        }
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        if (\mod_pdfworkspace\local\lecturer_access::administer($this->context)) {
            $roles = \mod_pdfworkspace\local\role_labels::names($this->context);
            $otherroles = \mod_pdfworkspace\local\role_labels::names($this->context, true);
            $mform->addElement('advcheckbox', 'lecturerenabled', get_string('lecturerenabled_roles', 'pdfworkspace', $roles));
            $mform->addHelpButton('lecturerenabled', 'lecturerenabled', 'pdfworkspace');
            $mform->addElement('static', 'lecturerhelp', '', \mod_pdfworkspace\local\admin_help::field_icon('lecturerenabled', 'lecturers'));
            $mform->addElement('autocomplete', 'lecturers', get_string('assignedlecturers_roles', 'pdfworkspace', $roles),
                \mod_pdfworkspace\local\lecturer_access::candidates($this->context), ['multiple' => true]);
            $mform->addHelpButton('lecturers', 'assignedlecturers', 'pdfworkspace');
            $mform->addElement('select', 'otherlectureraccess', get_string('otherlectureraccess_roles', 'pdfworkspace', $otherroles), [
                0 => get_string('lecturernoaccess', 'pdfworkspace'),
                1 => get_string('lecturerdocuments', 'pdfworkspace'),
            ]);
            $mform->addHelpButton('otherlectureraccess', 'otherlectureraccess', 'pdfworkspace');
            $mform->setDefault('otherlectureraccess', 0);
            $mform->disabledIf('lecturers', 'lecturerenabled', 'notchecked');
            $mform->disabledIf('otherlectureraccess', 'lecturerenabled', 'notchecked');
        }

        // Description.
        $this->standard_intro_elements();

        $element = $mform->getElement('introeditor');
        $attributes = $element->getAttributes();
        $attributes['rows'] = 5;
        $element->setAttributes($attributes);

        $management = get_string('filesaftercreate', 'pdfworkspace');
        if ($this->current->instance) {
            $management = html_writer::link(new moodle_url('/mod/pdfworkspace/documents.php',
                ['id' => $this->context->instanceid]), get_string('filestab', 'pdfworkspace'), ['class' => 'btn btn-secondary']);
            $management .= ' ' . html_writer::link(new moodle_url('/mod/pdfworkspace/accessibility.php',
                ['id' => $this->context->instanceid]), get_string('accessibilitytab', 'pdfworkspace'),
                ['class' => 'btn btn-link']);
        }
        $mform->addElement('static', 'documentmanagementlink', get_string('documentsupload', 'pdfworkspace'), $management);

        $mform->addElement('header', 'audiencepermissionheader',
            get_string('audiencepermissions', 'pdfworkspace'));
        $mform->addElement('static', 'audienceexplanation', '',
            get_string('audiencepermissions_help', 'pdfworkspace'));
        $audienceoptions = [
            'audience_student_private' => 1,
            'audience_student_protected' => 1,
            'audience_student_public' => 0,
            'audience_staff_private' => 1,
            'audience_staff_targeted' => 1,
            'audience_staff_public' => 1,
        ];
        foreach ($audienceoptions as $name => $default) {
            $mform->addElement('advcheckbox', $name, get_string($name, 'pdfworkspace'), null, null, [0, 1]);
            $mform->addHelpButton($name, 'audiencepermissions', 'pdfworkspace');
            $mform->setType($name, PARAM_BOOL);
            $mform->setDefault($name, $default);
        }
        $mform->addElement('select', 'studentdefaultaudience',
            get_string('audiencedefault_student', 'pdfworkspace'), [
                'private' => get_string('audience_student_private', 'pdfworkspace'),
                'protected' => get_string('audience_student_protected', 'pdfworkspace'),
                'public' => get_string('audience_student_public', 'pdfworkspace'),
            ]);
        $mform->addHelpButton('studentdefaultaudience', 'audiencedefault_student', 'pdfworkspace');
        $mform->setType('studentdefaultaudience', PARAM_ALPHA);
        $mform->setDefault('studentdefaultaudience', 'protected');
        $mform->addElement('select', 'staffdefaultaudience',
            get_string('audiencedefault_staff', 'pdfworkspace'), [
                'private' => get_string('audience_staff_private', 'pdfworkspace'),
                'targeted' => get_string('audience_staff_targeted', 'pdfworkspace'),
                'public' => get_string('audience_staff_public', 'pdfworkspace'),
            ]);
        $mform->addHelpButton('staffdefaultaudience', 'audiencedefault_staff', 'pdfworkspace');
        $mform->setType('staffdefaultaudience', PARAM_ALPHA);
        $mform->setDefault('staffdefaultaudience', 'private');

        $mform->addElement('header', 'featureheader', get_string('annotationfeatures', 'pdfworkspace'));

        $mform->addElement('advcheckbox', 'usevotes', get_string('setting_usevotes', 'pdfworkspace'),
            get_string('usevotes', 'pdfworkspace'), null, array(0, 1));
        $mform->setType('usevotes', PARAM_BOOL);
        $mform->setDefault('usevotes', $config->usevotes);
        $mform->addHelpButton('usevotes', 'setting_usevotes', 'pdfworkspace');

        $mform->addElement('advcheckbox', 'use_studenttextbox', get_string('setting_use_studenttextbox', 'pdfworkspace'),
                get_string('use_studenttextbox', 'pdfworkspace'), null, array(0, 1));
        $mform->setType('use_studenttextbox', PARAM_BOOL);
        $mform->setDefault('use_studenttextbox', $config->use_studenttextbox);
        $mform->addHelpButton('use_studenttextbox', 'setting_use_studenttextbox', 'pdfworkspace');

        $mform->addElement('advcheckbox', 'use_studentdrawing', get_string('setting_use_studentdrawing', 'pdfworkspace'),
                get_string('use_studentdrawing', 'pdfworkspace'), null, array(0, 1));
        $mform->setType('use_studentdrawing', PARAM_BOOL);
        $mform->setDefault('use_studentdrawing', $config->use_studentdrawing);
        $mform->addHelpButton('use_studentdrawing', 'setting_use_studentdrawing', 'pdfworkspace');

        // XXX second checkbox or change to select.
        $mform->addElement('advcheckbox', 'useprint', get_string('setting_useprint_document', 'pdfworkspace'),
            get_string('useprint', 'pdfworkspace'), null, array(0, 1));
        $mform->setType('useprint', PARAM_BOOL);
        $mform->setDefault('useprint', $config->useprint);
        $mform->addHelpButton('useprint', 'setting_useprint_document', 'pdfworkspace');

        $mform->addElement('advcheckbox', 'useprintcomments', get_string('setting_useprint_comments', 'pdfworkspace'),
            get_string('useprint_comments', 'pdfworkspace'), null, array(0, 1));
        $mform->setType('useprintcomments', PARAM_BOOL);
        $mform->setDefault('useprintcomments', $config->useprintcomments);
        $mform->addHelpButton('useprintcomments', 'setting_useprint_comments', 'pdfworkspace');

        $mform->addElement('advcheckbox', 'usecombineddownload',
            get_string('setting_usecombineddownload', 'pdfworkspace'),
            get_string('usecombineddownload', 'pdfworkspace'), null, [0, 1]);
        $mform->setType('usecombineddownload', PARAM_BOOL);
        $mform->setDefault('usecombineddownload', $config->usecombineddownload ?? 1);
        $mform->addHelpButton('usecombineddownload', 'setting_usecombineddownload', 'pdfworkspace');

        foreach (['useworkspacedownload', 'useworkspacecomments'] as $setting) {
            $mform->addElement('advcheckbox', $setting, get_string('setting_' . $setting, 'pdfworkspace'),
                get_string($setting, 'pdfworkspace'), null, [0, 1]);
            $mform->setType($setting, PARAM_BOOL);
            $mform->setDefault($setting, 0);
            $mform->addHelpButton($setting, 'setting_' . $setting, 'pdfworkspace');
        }

        foreach (['files' => 'activitysettings', 'studentdefaultaudience' => 'discussion',
                'staffdefaultaudience' => 'discussion', 'usecombineddownload' => 'downloads',
                'useworkspacedownload' => 'downloads', 'useworkspacecomments' => 'downloads'] as $field => $topic) {
            $mform->addElement('static', 'help_' . $field, '',
                \mod_pdfworkspace\local\admin_help::field_icon($field, $topic));
        }

        // Add legacy files flag only if used.
        if (isset($this->current->legacyfiles) && $this->current->legacyfiles != RESOURCELIB_LEGACYFILES_NO) {
            $options = array(RESOURCELIB_LEGACYFILES_DONE => get_string('legacyfilesdone', 'pdfworkspace'),
                RESOURCELIB_LEGACYFILES_ACTIVE => get_string('legacyfilesactive', 'pdfworkspace'));
            $mform->addElement('select', 'legacyfiles', get_string('legacyfiles', 'pdfworkspace'), $options);
        }
        if ($this->current->instance) {
            \mod_pdfworkspace\local\question_settings::activity_form($mform, $this->context, (int)$this->current->instance);
        }
        $this->standard_coursemodule_elements();

        $this->add_action_buttons();
        // -------------------------------------------------------
        $mform->addElement('hidden', 'revision'); // Hard-coded as 1; should be changed if version becomes important.
        $mform->setType('revision', PARAM_INT);
        $mform->setDefault('revision', 1);
    }

    // Load the saved activity audience and responsibility settings.
    public function data_preprocessing(&$defaultvalues) {
        global $DB;
        if ($this->current->instance) {
            $defaultvalues['lecturers'] = $DB->get_fieldset_select('pdfworkspace_lecturers', 'userid',
                'pdfworkspaceid = ?', [$this->current->instance]);
        }
        if ($this->current->instance) {
            $studentmask = isset($defaultvalues['studentaudiences']) ? (int)$defaultvalues['studentaudiences'] : 3;
            $staffmask = isset($defaultvalues['staffaudiences']) ? (int)$defaultvalues['staffaudiences'] : 3;
            foreach (['private' => 1, 'protected' => 2, 'public' => 4] as $name => $bit) {
                $defaultvalues['audience_student_' . $name] = (int)(bool)($studentmask & $bit);
            }
            foreach (['private' => 1, 'targeted' => 2, 'public' => 4] as $name => $bit) {
                $defaultvalues['audience_staff_' . $name] = (int)(bool)($staffmask & $bit);
            }
        }

    }

    public function validation($data, $files) {
        global $USER, $DB;

        $errors = parent::validation($data, $files);
        try {
            \mod_pdfworkspace\local\lecturer_access::validate_settings((object)$data, $this->context);
        } catch (\moodle_exception $exception) {
            $errors['lecturers'] = $exception->getMessage();
        }

        foreach (['student' => ['private', 'protected', 'public'],
            'staff' => ['private', 'targeted', 'public']] as $role => $audiences) {
            $enabled = false;
            foreach ($audiences as $audience) {
                $enabled = $enabled || !empty($data['audience_' . $role . '_' . $audience]);
            }
            if (!$enabled) {
                $errors['audience_' . $role . '_' . $audiences[0]] =
                    get_string('error:audiencenone', 'pdfworkspace');
            }
            if (empty($data['audience_' . $role . '_' . ($data[$role . 'defaultaudience'] ?? '')])) {
                $errors[$role . 'defaultaudience'] = get_string('error:audiencedefault', 'pdfworkspace');
            }
        }

        return $errors;
    }

}
