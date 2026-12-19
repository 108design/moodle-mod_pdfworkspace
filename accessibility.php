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
$PAGE->set_url('/mod/pdfworkspace/accessibility.php', ['id' => $id]);
$PAGE->set_context($context);
$PAGE->set_cm($cm, $course);
$PAGE->set_title(get_string('accessibilitytab', 'pdfworkspace'));
$PAGE->set_heading($course->fullname);
if (data_submitted()) {
    require_sesskey();
    $documentid = optional_param('document', 0, PARAM_INT);
    $version = optional_param('version', '', PARAM_ALPHANUM);
    if ($documentid) {
        $accepted = \mod_pdfworkspace\local\pdf_check::request($id, $documentid, $version);
    } else {
        $accepted = false;
        foreach (\mod_pdfworkspace\local\management_ui::snapshot($context)['documents'] as $doc) {
            if ($doc['status'] === 'unchecked') {
                $accepted = \mod_pdfworkspace\local\pdf_check::request($id, $doc['id'], $doc['version']) || $accepted;
            }
        }
    }
    redirect($PAGE->url, get_string($accepted ? 'pdfcheckrequested' : 'pdfchecknotrequested', 'pdfworkspace'),
        null, $accepted ? \core\output\notification::NOTIFY_INFO : \core\output\notification::NOTIFY_WARNING);
}
$PAGE->requires->js_call_amd('mod_pdfworkspace/management', 'init', [[
    'cmid' => $id, 'receipt' => false, 'newdocuments' => get_string('pdfchecknewdocuments', 'pdfworkspace'), 'error' => get_string('pdfrefreshfailed', 'pdfworkspace'),
]]);
echo $OUTPUT->header();
echo \mod_pdfworkspace\local\management_ui::tabs($context, 'accessibility');
echo $OUTPUT->heading(get_string('accessibilitytab', 'pdfworkspace') . \mod_pdfworkspace\local\admin_help::icon('pdfchecks'));
echo html_writer::tag('p', get_string('pdfreviewintro', 'pdfworkspace'));
echo html_writer::div(
    html_writer::tag('h3', get_string('pdfreviewlimits', 'pdfworkspace'), ['class' => 'h5']) .
    html_writer::tag('p', get_string('pdfreviewlimitsbody', 'pdfworkspace'), ['class' => 'mb-0']),
    'alert alert-info mb-4', ['aria-label' => get_string('pdfreviewlimits', 'pdfworkspace')]);
echo html_writer::start_div('d-flex flex-wrap align-items-center mb-3');
if (\mod_pdfworkspace\local\management_ui::snapshot($context)['counts']['unchecked']) {
    echo html_writer::div($OUTPUT->single_button($PAGE->url, get_string('pdfcheckunchecked', 'pdfworkspace'), 'post'),
        'mr-3 me-3 mb-2');
}

$filters = [];
foreach (['all', 'issues', 'unchecked', 'queued', 'attention', 'checked'] as $group) {
    $filters[$group] = get_string('pdffilter_' . $group, 'pdfworkspace');
}
echo html_writer::start_div('d-flex flex-wrap align-items-center mb-2');
echo html_writer::label(get_string('pdfcheckfilter', 'pdfworkspace'), 'pdfworkspace-check-filter');
echo html_writer::select($filters, 'checkfilter', 'all', false,
    ['id' => 'pdfworkspace-check-filter', 'class' => 'custom-select form-select ml-2 ms-2 w-auto']);
echo html_writer::end_div(), html_writer::end_div();
echo html_writer::div(\mod_pdfworkspace\local\management_ui::results($context), '', ['data-pdfworkspace-check-results' => '']);
echo $OUTPUT->footer();
