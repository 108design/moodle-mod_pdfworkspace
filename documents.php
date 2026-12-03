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
if (!\mod_pdfworkspace\local\lecturer_access::can_manage_documents($context)) {
    throw new required_capability_exception($context, 'moodle/course:manageactivities', 'nopermissions', '');
}
$activity = $DB->get_record('pdfworkspace', ['id' => $cm->instance], '*', MUST_EXIST);
$returnurl = new moodle_url('/mod/pdfworkspace/view.php', ['id' => $id]);
$PAGE->set_url('/mod/pdfworkspace/documents.php', ['id' => $id]);
$PAGE->set_context($context);
$PAGE->set_cm($cm, $course);
$PAGE->set_title(get_string('managedocuments', 'pdfworkspace'));
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add(get_string('managedocuments', 'pdfworkspace'));
$PAGE->requires->css(new moodle_url('/mod/pdfworkspace/shared/form.css', ['v' => '2026112500']));
$form = new \mod_pdfworkspace\form\lecturer_documents(null,
    ['activityid' => $activity->id, 'context' => $context, 'cmid' => $id]);
if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    require_sesskey();
    \mod_pdfworkspace\local\document_management::save($context, $data);
    redirect($returnurl);
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managedocuments', 'pdfworkspace') .
    \mod_pdfworkspace\local\admin_help::icon('documentmanagement'));
$form->display();
echo $OUTPUT->footer();
