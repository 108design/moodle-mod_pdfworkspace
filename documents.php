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
 * Manage documents without granting course editing rights.
 *
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');
require_once(__DIR__ . '/locallib.php');

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'pdfworkspace');
require_course_login($course, true, $cm);
$context = context_module::instance($id);
\mod_pdfworkspace\local\management_ui::require_access($context);
$activity = $DB->get_record('pdfworkspace', ['id' => $cm->instance], '*', MUST_EXIST);
$returnurl = new moodle_url('/mod/pdfworkspace/view.php', ['id' => $id]);
$PAGE->set_url('/mod/pdfworkspace/documents.php', ['id' => $id]);
$PAGE->set_context($context);
$PAGE->set_cm($cm, $course);
$PAGE->set_title(get_string('filestab', 'pdfworkspace'));
$PAGE->set_heading($course->fullname);
$PAGE->requires->css(new moodle_url('/mod/pdfworkspace/shared/form.css', ['v' => get_config('mod_pdfworkspace', 'version')]));
$form = new \mod_pdfworkspace\form\lecturer_documents(null,
    ['activityid' => $activity->id, 'context' => $context, 'cmid' => $id]);
if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    require_sesskey();
    // A one-shot receipt belongs to this user/session and the successfully saved document batch.
    $hasuploads = !empty($data->courseimportsections) || !empty($data->courseimportfiles);
    if (!empty($data->files)) {
        $hasuploads = $hasuploads || (bool)get_file_storage()->get_area_files(context_user::instance($USER->id)->id,
            'user', 'draft', $data->files, 'id', false);
    }
    $beforeids = $DB->get_fieldset_select('pdfworkspace_documents', 'id', 'pdfworkspaceid = ?', [$activity->id]);
    $beforeprotected = array_keys(\mod_pdfworkspace\local\restricted_documents::pending($activity->id));
    \mod_pdfworkspace\local\document_management::save($context, $data);
    if ($hasuploads) {
        $afterids = $DB->get_fieldset_select('pdfworkspace_documents', 'id', 'pdfworkspaceid = ?', [$activity->id]);
        $SESSION->pdfworkspace_upload_receipt[$id] = [
            'documents' => array_values(array_map('intval', array_diff($afterids, $beforeids))),
            'protected' => array_values(array_map('intval', array_diff(
                array_keys(\mod_pdfworkspace\local\restricted_documents::pending($activity->id)), $beforeprotected))),
        ];
    }
    redirect($PAGE->url, get_string('documentssaved', 'pdfworkspace'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$receipt = $SESSION->pdfworkspace_upload_receipt[$id] ?? null;
unset($SESSION->pdfworkspace_upload_receipt[$id]);
$PAGE->requires->js_call_amd('mod_pdfworkspace/management', 'init', [[
    'cmid' => $id, 'receipt' => (bool)$receipt, 'documents' => $receipt['documents'] ?? [],
    'protected' => $receipt['protected'] ?? [],
    'title' => get_string('pdfuploadsaved', 'pdfworkspace'),
    'body' => get_string('pdfuploadreceipt', 'pdfworkspace'),
    'results' => get_string('pdfviewresults', 'pdfworkspace'),
    'close' => get_string('closebuttontitle'),
    'url' => (new moodle_url('/mod/pdfworkspace/accessibility.php', ['id' => $id]))->out(false),
    'error' => get_string('pdfrefreshfailed', 'pdfworkspace'),
]]);
echo $OUTPUT->header();
echo \mod_pdfworkspace\local\management_ui::tabs($context, 'files');
echo $OUTPUT->heading(get_string('filestab', 'pdfworkspace') . \mod_pdfworkspace\local\admin_help::icon('documentmanagement'));
if ($receipt) {
    echo html_writer::div(get_string('pdfuploadreceipt', 'pdfworkspace') . ' ' .
        html_writer::link(new moodle_url('/mod/pdfworkspace/accessibility.php', ['id' => $id]),
            get_string('pdfviewresults', 'pdfworkspace'), ['data-pdfworkspace-upload-results' => '']), 'alert alert-info', ['role' => 'status']);
}
$form->display();
echo $OUTPUT->footer();
