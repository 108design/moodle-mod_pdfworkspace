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

define('AJAX_SCRIPT', true);
require('../../config.php');

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'pdfworkspace');
require_course_login($course, true, $cm);
$context = context_module::instance($id);
\mod_pdfworkspace\local\management_ui::require_access($context);
require_sesskey();
$PAGE->set_context($context);
$PAGE->set_cm($cm, $course);
$PAGE->set_url('/mod/pdfworkspace/check_status.php', ['id' => $id]);
$snapshot = \mod_pdfworkspace\local\management_ui::snapshot($context);
$result = ['summary' => $snapshot['summary'], 'badge' => $snapshot['badgelabel'], 'pending' => $snapshot['pending'],
    'documents' => $snapshot['documents']];
$receiptids = optional_param_array('receiptids', [], PARAM_INT);
$protectedids = optional_param_array('protectedids', [], PARAM_INT);
if ($receiptids || $protectedids) {
    $batch = \mod_pdfworkspace\local\management_ui::snapshot($context, array_values($receiptids), array_values($protectedids));
    $result['receipt'] = $batch['summary'];
}
\core\session\manager::write_close();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode($result, JSON_THROW_ON_ERROR);
