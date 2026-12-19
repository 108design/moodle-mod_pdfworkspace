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
 * Test native course role names in workspace responsibility labels.
 *
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_pdfworkspace;

use mod_pdfworkspace\local\role_labels;

defined('MOODLE_INTERNAL') || die();

/** Course aliases must affect display only, including custom roles and escaping. */
final class role_labels_test extends \advanced_testcase {
    /** A role with a marker capability need not have an enrolled user to appear. */
    public function test_course_aliases_and_administrative_exception(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $teacher = $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        $editing = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        $DB->insert_record('role_names', ['roleid' => $teacher, 'contextid' => $context->id, 'name' => 'Fachbegleitung']);
        $DB->insert_record('role_names', ['roleid' => $editing, 'contextid' => $context->id, 'name' => 'Kursleitung']);
        $activity = $this->getDataGenerator()->create_module('pdfworkspace', ['course' => $course->id]);
        $module = \context_module::instance($activity->cmid);
        $this->assertSame('Fachbegleitung', role_labels::names($context, true));
        $this->assertSame('Fachbegleitung', role_labels::names($module, true));
        $this->assertStringContainsString('Kursleitung', role_labels::names($module));
        $this->assertStringContainsString('Fachbegleitung', role_labels::names($module));
        $this->assertSame(0, $DB->count_records('role_assignments', ['contextid' => $context->id]));
    }

    /** Course A labels must not leak into course B or the system-level help. */
    public function test_course_isolation_and_native_global_fallback(): void {
        global $DB;
        $this->resetAfterTest();
        $a = $this->getDataGenerator()->create_course();
        $b = $this->getDataGenerator()->create_course();
        $ca = \context_course::instance($a->id);
        $cb = \context_course::instance($b->id);
        $id = $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        $DB->set_field('role', 'name', 'Global responsibility', ['id' => $id]);
        $DB->insert_record('role_names', ['roleid' => $id, 'contextid' => $ca->id, 'name' => 'Course A role']);
        $this->assertSame('Course A role', role_labels::names($ca, true));
        $this->assertSame('Global responsibility', role_labels::names($cb, true));
        $this->assertSame('Course A role', role_labels::names($ca, true));
        $DB->set_field('role', 'name', '', ['id' => $id]);
        $this->assertSame(s(role_get_name($DB->get_record('role', ['id' => $id]), $cb, ROLENAME_ALIAS)),
            role_labels::names($cb, true));
        $this->assertSame(get_string('responsibilityrolesfallback', 'pdfworkspace'),
            role_labels::names(\context_system::instance()));
    }

    /** Custom marker roles and module overrides use the same effective capability API. */
    public function test_custom_roles_prohibits_and_empty_fallback(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $custom = create_role('Reviewers', 'workspace_reviewer', '');
        assign_capability('mod/pdfworkspace:lecturer', CAP_ALLOW, $custom, $context->id);
        $DB->insert_record('role_names', ['roleid' => $custom, 'contextid' => $context->id, 'name' => 'Fachprüfung']);
        $this->assertStringContainsString('Fachprüfung', role_labels::names($context, true));
        $activity = $this->getDataGenerator()->create_module('pdfworkspace', ['course' => $course->id]);
        $module = \context_module::instance($activity->cmid);
        assign_capability('mod/pdfworkspace:lecturer', CAP_PROHIBIT, $custom, $module->id);
        $this->assertStringNotContainsString('Fachprüfung', role_labels::names($module, true));
        $teacher = $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        assign_capability('mod/pdfworkspace:lecturer', CAP_PROHIBIT, $teacher, $module->id);
        $this->assertSame(get_string('responsibilityrolesfallback', 'pdfworkspace'), role_labels::names($module, true));
    }

    /** A role alias must remain text in form labels and in the extended HTML article. */
    public function test_alias_markup_and_special_characters_are_escaped(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $teacher = $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        $DB->insert_record('role_names', ['roleid' => $teacher, 'contextid' => $context->id,
            'name' => 'R & D <img src=x onerror=alert(1)>']);
        $name = role_labels::names($context, true);
        $this->assertSame('R &amp; D', $name);
        $label = get_string('assignedlecturers_roles', 'pdfworkspace', $name);
        $article = get_string('adminhelp_lecturers_article', 'pdfworkspace', $name);
        $this->assertStringContainsString('R &amp; D', $label);
        $this->assertStringContainsString('R &amp; D', $article);
        $this->assertStringNotContainsString('<img', $article);
        $this->assertStringNotContainsString('onerror', $label);
    }

    /** Native help.php runs without course arguments; no unresolved placeholders are allowed. */
    public function test_context_free_help_and_capability_descriptions_are_neutral(): void {
        $this->resetAfterTest();
        foreach (['lecturerenabled', 'assignedlecturers', 'otherlectureraccess', 'adminhelp_lecturers'] as $key) {
            $help = get_formatted_help_string($key, 'pdfworkspace', false);
            $this->assertNotEmpty($help->text);
            $this->assertStringNotContainsString('{$a}', $help->text);
            $this->assertStringNotContainsString('lecturer', $help->text);
        }
        foreach (['pdfworkspace:lecturer', 'pdfworkspace:managelecturers', 'privacy:metadata:lecturers'] as $key) {
            $this->assertStringNotContainsString('lecturer', get_string($key, 'pdfworkspace'));
        }
    }
}
