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
 * Store restricted PDF originals separately from their viewable pages.
 *
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_pdfworkspace;

use mod_pdfworkspace\local\lecturer_access;

defined('MOODLE_INTERNAL') || die();
require_once($GLOBALS['CFG']->dirroot . '/mod/pdfworkspace/locallib.php');

/** Regression tests for workspace responsibility without course editing rights. */
final class lecturer_access_test extends \advanced_testcase {
    private function fixture(): array {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $g = $this->getDataGenerator();
        $course = $g->create_course();
        $activity = $g->create_module('pdfworkspace', ['course' => $course->id]);
        $context = \context_module::instance($activity->cmid);
        $owner = $g->create_user();
        $second = $g->create_user();
        $colleague = $g->create_user();
        $student = $g->create_user();
        $g->enrol_user($owner->id, $course->id, 'teacher');
        $g->enrol_user($second->id, $course->id, 'teacher');
        $g->enrol_user($colleague->id, $course->id, 'teacher');
        $g->enrol_user($student->id, $course->id, 'student');
        $DB->set_field('pdfworkspace', 'lecturerenabled', 1, ['id' => $activity->id]);
        foreach ([$owner, $second] as $user) {
            $DB->insert_record('pdfworkspace_lecturers', (object)['pdfworkspaceid' => $activity->id, 'userid' => $user->id]);
        }
        return [$activity, $context, $owner, $second, $colleague, $student, $course];
    }

    public function test_multiple_lecturers_manage_only_their_workspace(): void {
        [$a, $ctx, $owner, $second, $colleague] = $this->fixture();
        foreach ([$owner, $second] as $user) {
            $this->setUser($user);
            $this->assertFalse(has_capability('moodle/course:manageactivities', $ctx));
            $this->assertFalse(lecturer_access::administer($ctx));
            $this->assertTrue(lecturer_access::can_open($ctx));
            $this->assertTrue(lecturer_access::can_manage_documents($ctx));
            $this->assertTrue(visibility::is_staff($ctx, $user->id));
        }
        $this->setUser($colleague);
        $this->assertFalse(lecturer_access::can_open($ctx));
        $this->assertFalse(lecturer_access::can_manage_documents($ctx));
        $this->assertFalse(visibility::is_staff($ctx, $colleague->id));
    }

    public function test_document_readers_cannot_read_any_audience_even_their_old_private_notes(): void {
        global $DB;
        [$a, $ctx, $owner, $second, $colleague] = $this->fixture();
        $DB->set_field('pdfworkspace', 'otherlectureraccess', lecturer_access::DOCUMENTS, ['id' => $a->id]);
        lecturer_access::invalidate();
        $this->setUser($colleague);
        $this->assertTrue(lecturer_access::can_open($ctx));
        $this->assertTrue(lecturer_access::documents_only($ctx));
        $this->assertFalse(lecturer_access::can_discuss($ctx));
        foreach (['public', 'private', 'protected', 'targeted'] as $audience) {
            $annotation = (object)['audience' => $audience, 'userid' => $colleague->id, 'recipientid' => $colleague->id];
            $this->assertFalse(visibility::can_view_audience($annotation, $ctx, $colleague->id));
        }
        require_once($GLOBALS['CFG']->dirroot . '/mod/pdfworkspace/locallib.php');
        $this->assertFalse(pdfworkspace_can_download_combined($a, $ctx));
        $this->assertFalse(pdfworkspace_can_download_workspace($a, $ctx, true));
    }

    public function test_participant_rules_and_personal_private_notes_remain(): void {
        [$a, $ctx, $owner, $second, $colleague, $student] = $this->fixture();
        $this->setUser($student);
        $this->assertTrue(lecturer_access::can_discuss($ctx));
        $this->assertFalse(lecturer_access::can_manage_documents($ctx));
        $note = (object)['audience' => 'private', 'userid' => $student->id];
        $this->assertTrue(visibility::can_view_audience($note, $ctx, $student->id));
        $this->assertFalse(visibility::can_view_audience($note, $ctx, $owner->id));
        $note->audience = 'protected';
        $this->assertTrue(visibility::can_view_audience($note, $ctx, $owner->id));
        $this->assertTrue(visibility::can_view_audience($note, $ctx, $second->id));
        $this->assertFalse(visibility::can_view_audience($note, $ctx, $colleague->id));
    }

    public function test_lecturer_cannot_change_assignment(): void {
        [$a, $ctx, $owner] = $this->fixture();
        $this->setUser($owner);
        $this->expectException(\required_capability_exception::class);
        lecturer_access::save_settings((object)['id' => $a->id, 'lecturerenabled' => 1,
            'otherlectureraccess' => 1, 'lecturers' => [$owner->id]], $ctx);
    }

    public function test_administrator_assigns_active_lecturers_but_not_participants(): void {
        global $DB;
        [$a, $ctx, $owner, $second, $colleague, $student] = $this->fixture();
        $this->setAdminUser();
        lecturer_access::save_settings((object)['id' => $a->id, 'lecturerenabled' => 1,
            'otherlectureraccess' => 0, 'lecturers' => [$owner->id, $colleague->id, $colleague->id]], $ctx);
        $this->assertEqualsCanonicalizing([$owner->id, $colleague->id],
            $DB->get_fieldset_select('pdfworkspace_lecturers', 'userid', 'pdfworkspaceid = ?', [$a->id]));
        $this->expectException(\invalid_parameter_exception::class);
        lecturer_access::save_settings((object)['id' => $a->id, 'lecturerenabled' => 1,
            'lecturers' => [$student->id]], $ctx);
    }

    public function test_admin_access_and_disabled_legacy_mode(): void {
        global $DB;
        [$a, $ctx, $owner, $second, $colleague] = $this->fixture();
        $this->setAdminUser();
        $this->assertTrue(lecturer_access::can_manage_documents($ctx));
        $this->assertFalse(lecturer_access::documents_only($ctx));
        $DB->set_field('pdfworkspace', 'lecturerenabled', 0, ['id' => $a->id]);
        lecturer_access::invalidate();
        $this->setUser($colleague);
        $this->assertTrue(lecturer_access::can_discuss($ctx));
        $this->assertTrue(visibility::is_staff($ctx, $colleague->id));
        $this->assertFalse(lecturer_access::can_manage_documents($ctx));
    }

    public function test_assignment_does_not_override_explicit_prohibition(): void {
        global $DB;
        [$a, $ctx, $owner] = $this->fixture();
        $role = $DB->get_record('role', ['shortname' => 'teacher'], '*', MUST_EXIST);
        assign_capability('mod/pdfworkspace:view', CAP_PROHIBIT, $role->id, $ctx->id);
        $this->setUser($owner);
        $this->assertFalse(lecturer_access::can_open($ctx));
        $this->assertFalse(lecturer_access::can_manage_documents($ctx));
    }

    public function test_removing_last_assignment_does_not_reopen_workspace(): void {
        global $DB;
        [$a, $ctx, $owner, $second, $colleague] = $this->fixture();
        $DB->delete_records('pdfworkspace_lecturers', ['pdfworkspaceid' => $a->id]);
        $this->setUser($owner);
        $this->assertFalse(lecturer_access::can_open($ctx));
    }

    public function test_empty_assignment_can_exclude_all_restricted_roles(): void {
        global $DB;
        [$a, $ctx, $owner, $second, $colleague, $student, $course] = $this->fixture();
        $this->setAdminUser();
        $data = (object)['id' => $a->id, 'lecturerenabled' => 1, 'lecturers' => [],
            'otherlectureraccess' => lecturer_access::NONE];
        lecturer_access::validate_settings($data, $ctx);
        lecturer_access::save_settings($data, $ctx);
        $this->assertSame(0, $DB->count_records('pdfworkspace_lecturers', ['pdfworkspaceid' => $a->id]));
        foreach ([$owner, $second, $colleague] as $user) {
            $this->setUser($user);
            $this->assertFalse(lecturer_access::can_open($ctx));
            $this->assertFalse(lecturer_access::can_discuss($ctx));
            $this->assertFalse(lecturer_access::can_manage_documents($ctx));
        }
        $this->setUser($student);
        $this->assertTrue(lecturer_access::can_open($ctx));
        $this->assertTrue(lecturer_access::can_discuss($ctx));
        $coordinator = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($coordinator->id, $course->id, 'editingteacher');
        $this->setUser($coordinator);
        $this->assertTrue(lecturer_access::administer($ctx));
        $this->assertTrue(lecturer_access::can_open($ctx));
        $this->assertTrue(lecturer_access::can_manage_documents($ctx));
        $this->setAdminUser();
        $this->assertTrue(lecturer_access::can_open($ctx));
        $this->assertTrue(lecturer_access::can_manage_documents($ctx));
    }

    public function test_empty_assignment_can_limit_everyone_to_documents(): void {
        global $DB;
        [$a, $ctx, $owner, $second, $colleague, $student] = $this->fixture();
        $this->setAdminUser();
        $data = (object)['id' => $a->id, 'lecturerenabled' => 1, 'lecturers' => [],
            'otherlectureraccess' => lecturer_access::DOCUMENTS];
        lecturer_access::validate_settings($data, $ctx);
        $DB->update_record('pdfworkspace', $data);
        lecturer_access::save_settings($data, $ctx);
        foreach ([$owner, $second, $colleague] as $user) {
            $this->setUser($user);
            $this->assertTrue(lecturer_access::can_open($ctx));
            $this->assertTrue(lecturer_access::documents_only($ctx));
            $this->assertFalse(lecturer_access::can_discuss($ctx));
            $this->assertFalse(lecturer_access::can_manage_documents($ctx));
            $note = (object)['audience' => 'private', 'userid' => $user->id];
            $this->assertFalse(visibility::can_view_audience($note, $ctx, $user->id));
        }
        $this->setUser($student);
        $this->assertTrue(lecturer_access::can_discuss($ctx));
        $this->setAdminUser();
        $this->assertTrue(lecturer_access::can_manage_documents($ctx));
        // Turning the feature off restores the previous course-role access rules.
        $DB->set_field('pdfworkspace', 'lecturerenabled', 0, ['id' => $a->id]);
        lecturer_access::invalidate();
        $this->setUser($owner);
        $this->assertTrue(lecturer_access::can_open($ctx));
        $this->assertTrue(lecturer_access::can_discuss($ctx));
        $this->assertFalse(lecturer_access::documents_only($ctx));
    }

    public function test_documents_can_be_added_without_course_editing_rights(): void {
        global $DB;
        [$a, $ctx, $owner] = $this->fixture();
        $this->setUser($owner);
        require_once($GLOBALS['CFG']->dirroot . '/mod/pdfworkspace/locallib.php');
        $draft = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(['contextid' => \context_user::instance($owner->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $draft, 'filepath' => '/',
            'filename' => 'lecturer.pdf'], "%PDF-1.4\n%%EOF");
        $this->assertTrue(lecturer_access::can_manage_documents($ctx));
        \mod_pdfworkspace\local\document_management::save($ctx, (object)[
            'files' => $draft, 'lecturers' => [$owner->id], 'lecturerenabled' => 0, 'otherlectureraccess' => 1,
        ]);
        $this->assertEquals(1, $DB->get_field('pdfworkspace', 'lecturerenabled', ['id' => $a->id]));
        $this->assertEquals(0, $DB->get_field('pdfworkspace', 'otherlectureraccess', ['id' => $a->id]));
        $document = $DB->get_record('pdfworkspace_documents', ['pdfworkspaceid' => $a->id,
            'filename' => 'lecturer.pdf'], '*', MUST_EXIST);
        \mod_pdfworkspace\local\document_management::save($ctx, (object)[
            'files' => 0, 'title_' . $document->id => 'Revised label',
        ]);
        $this->assertSame('Revised label', $DB->get_field('pdfworkspace_documents', 'displayname', ['id' => $document->id]));
        $this->assertTrue($DB->record_exists('pdfworkspace_documents', ['pdfworkspaceid' => $a->id,
            'filename' => 'lecturer.pdf']));
        $this->assertFalse(has_capability('moodle/course:manageactivities', $ctx));
    }

    public function test_foreign_workspace_assignment_is_rejected(): void {
        [$a, $ctx, $owner] = $this->fixture();
        $this->setAdminUser();
        $this->expectException(\invalid_parameter_exception::class);
        lecturer_access::save_settings((object)['id' => $a->id + 1, 'lecturerenabled' => 1,
            'lecturers' => [$owner->id]], $ctx);
    }

    public function test_assignment_is_discovered_and_erased_as_personal_data(): void {
        global $DB;
        [$a, $ctx, $owner, $second] = $this->fixture();
        $contexts = \mod_pdfworkspace\privacy\provider::get_contexts_for_userid($owner->id);
        $this->assertContains((int)$ctx->id, array_map('intval', $contexts->get_contextids()));
        $users = new \core_privacy\local\request\userlist($ctx, 'mod_pdfworkspace');
        \mod_pdfworkspace\privacy\provider::get_users_in_context($users);
        $this->assertContains((int)$owner->id, array_map('intval', $users->get_userids()));
        $approved = new \core_privacy\local\request\approved_contextlist($owner, 'mod_pdfworkspace', [$ctx->id]);
        \mod_pdfworkspace\privacy\provider::delete_data_for_user($approved);
        $this->assertFalse($DB->record_exists('pdfworkspace_lecturers', ['pdfworkspaceid' => $a->id, 'userid' => $owner->id]));
        $this->assertTrue($DB->record_exists('pdfworkspace_lecturers', ['pdfworkspaceid' => $a->id, 'userid' => $second->id]));
        $this->assertEquals(1, $DB->get_field('pdfworkspace', 'lecturerenabled', ['id' => $a->id]));
    }

    public function test_learner_role_does_not_bypass_colleague_restrictions(): void {
        [$a, $ctx, $owner, $second, $colleague, $student, $course] = $this->fixture();
        $this->getDataGenerator()->enrol_user($colleague->id, $course->id, 'student');
        $this->setUser($colleague);
        $this->assertFalse(lecturer_access::can_open($ctx));
    }

    public function test_document_reader_cannot_mutate_documents(): void {
        global $DB;
        [$a, $ctx, $owner, $second, $colleague] = $this->fixture();
        $DB->set_field('pdfworkspace', 'otherlectureraccess', lecturer_access::DOCUMENTS, ['id' => $a->id]);
        lecturer_access::invalidate();
        $this->setUser($colleague);
        $this->expectException(\required_capability_exception::class);
        \mod_pdfworkspace\local\document_management::save($ctx, (object)['files' => 0]);
    }
    /** Create an ordinary or protected stored PDF without depending on external conversion. */
    private function saved_pdf($activity, $context, string $filename, int $position = 0, bool $protected = false): \stdClass {
        global $DB;
        $restrictedid = $protected ? $DB->insert_record('pdfworkspace_restricted', (object)[
            'pdfworkspaceid' => $activity->id, 'title' => $filename, 'pagecount' => 1,
        ]) : null;
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_pdfworkspace',
            'filearea' => $protected ? 'restrictedoriginal' : 'content', 'itemid' => $restrictedid ?? 0,
            'filepath' => '/', 'filename' => $filename, 'mimetype' => 'application/pdf',
        ], "%PDF-1.4\n%%EOF");
        $id = $DB->insert_record('pdfworkspace_documents', (object)[
            'pdfworkspaceid' => $activity->id, 'restrictedid' => $restrictedid,
            'filepath' => '/', 'filename' => $filename, 'contenthash' => $file->get_contenthash(),
            'sortorder' => $position, 'exportorder' => $position, 'exportincluded' => (int)!$protected,
        ]);
        $document = $DB->get_record('pdfworkspace_documents', ['id' => $id], '*', MUST_EXIST);
        $document->id = (int)$id;
        return $document;
    }

    public function test_assigned_staff_rename_tabs_without_receiving_protection_rights(): void {
        global $DB;
        [$a, $ctx, $owner] = $this->fixture();
        $ordinary = $this->saved_pdf($a, $ctx, 'ordinary.pdf');
        $protected = $this->saved_pdf($a, $ctx, 'protected.pdf', 1, true);
        $this->setUser($owner);
        foreach ([$ordinary, $protected] as $document) {
            $editable = \pdfworkspace_inplace_editable('documenttitle', $document->id, 'Updated ' . $document->filename);
            $this->assertInstanceOf(\core\output\inplace_editable::class, $editable);
            $this->assertSame('Updated ' . $document->filename,
                $DB->get_field('pdfworkspace_documents', 'displayname', ['id' => $document->id]));
        }
        $this->assertSame($protected->contenthash,
            $DB->get_field('pdfworkspace_documents', 'contenthash', ['id' => $protected->id]));
        foreach (['manage', 'download'] as $action) {
            try {
                if ($action === 'manage') {
                    lecturer_access::require_manage_protected($ctx);
                } else {
                    \mod_pdfworkspace\local\restricted_documents::original($ctx, $protected->restrictedid);
                }
                $this->fail('Assignment must not grant protection rights');
            } catch (\required_capability_exception $exception) {
                $this->assertTrue($DB->record_exists('pdfworkspace_restricted', ['id' => $protected->restrictedid]));
            }
        }
        $this->setAdminUser();
        lecturer_access::require_manage_protected($ctx);
        $this->assertSame($protected->contenthash,
            \mod_pdfworkspace\local\restricted_documents::original($ctx, $protected->restrictedid)->get_contenthash());
    }

    public function test_document_table_orders_tabs_and_downloads_without_changing_activity_policy(): void {
        global $DB;
        [$a, $ctx, $owner] = $this->fixture();
        $one = $this->saved_pdf($a, $ctx, 'one.pdf');
        $two = $this->saved_pdf($a, $ctx, 'two.pdf', 1);
        $protected = $this->saved_pdf($a, $ctx, 'protected.pdf', 2, true);
        $before = $DB->get_record('pdfworkspace', ['id' => $a->id], '*', MUST_EXIST);
        $this->setUser($owner);
        \mod_pdfworkspace\local\document_management::save($ctx, (object)[
            'exportorder_' . $one->id => 3, 'exportorder_' . $two->id => 1,
            'exportorder_' . $protected->id => 2, 'exportincluded_' . $protected->id => 1,
            'exportincluded_' . $one->id => 1, 'exportincluded_' . $two->id => 0,
            'useworkspacedownload' => !$before->useworkspacedownload,
            'useworkspacecomments' => !$before->useworkspacecomments, 'audience_student_public' => 1,
            'lecturers' => [$owner->id], 'lecturerenabled' => 0, 'courseimporthide' => 1,
        ]);
        $this->assertSame([$two->id, $protected->id, $one->id], array_keys(\pdfworkspace_get_view_documents($a->id, $ctx->id)));
        $this->assertSame([$one->id], array_keys(\pdfworkspace_workspace_documents($a->id)));
        $after = $DB->get_record('pdfworkspace', ['id' => $a->id], '*', MUST_EXIST);
        unset($before->timemodified, $after->timemodified);
        $this->assertEquals($before, $after);
        $this->assertEquals(2, $DB->count_records('pdfworkspace_lecturers', ['pdfworkspaceid' => $a->id]));
        $this->assertEquals(0, $DB->get_field('pdfworkspace_documents', 'exportincluded', ['id' => $protected->id]));
    }

    public function test_assigned_staff_cannot_remove_marked_or_protected_pdfs_even_with_removal_capability(): void {
        global $DB;
        [$a, $ctx, $owner] = $this->fixture();
        $marked = $this->saved_pdf($a, $ctx, 'marked.pdf');
        $protected = $this->saved_pdf($a, $ctx, 'protected.pdf', 1, true);
        $annotation = $DB->insert_record('pdfworkspace_annotations', (object)[
            'pdfworkspaceid' => $a->id, 'documentid' => $marked->id, 'page' => 1, 'userid' => $owner->id,
            'annotationtypeid' => $DB->get_field('pdfworkspace_annotationtypes', 'id', ['name' => 'pin'], MUST_EXIST),
            'data' => '{}', 'audience' => 'public', 'timecreated' => time(),
        ]);
        $role = $DB->get_record('role', ['shortname' => 'teacher'], '*', MUST_EXIST);
        assign_capability('mod/pdfworkspace:deleteannotateddocument', CAP_ALLOW, $role->id, $ctx->id);
        $this->setUser($owner);
        foreach ([$marked, $protected] as $document) {
            try {
                \mod_pdfworkspace\local\document_management::save($ctx, (object)['removedocument_' . $document->id => 1]);
                $this->fail('Locked PDF was removed');
            } catch (\moodle_exception $exception) {
                $this->assertEquals($document->id, $DB->get_field('pdfworkspace_documents', 'id', ['id' => $document->id]));
            }
        }
        $this->assertTrue($DB->record_exists('pdfworkspace_annotations', ['id' => $annotation]));
        foreach (['protectuploads', 'protecteduploads'] as $field) {
            try {
                \mod_pdfworkspace\local\document_management::save($ctx, (object)[$field => 1]);
                $this->fail('Protection settings were accepted by document maintenance');
            } catch (\moodle_exception $exception) {
                $this->assertSame('documentmanagement_protectedlocked', $exception->errorcode);
            }
        }
    }

    public function test_uploads_preserve_existing_order_and_ordinary_removal_keeps_other_documents(): void {
        global $DB;
        [$a, $ctx, $owner] = $this->fixture();
        $one = $this->saved_pdf($a, $ctx, 'one.pdf', 2);
        $two = $this->saved_pdf($a, $ctx, 'two.pdf', 0);
        $protected = $this->saved_pdf($a, $ctx, 'protected.pdf', 1, true);
        $this->setUser($owner);
        $draft = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(['contextid' => \context_user::instance($owner->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $draft, 'filepath' => '/',
            'filename' => 'new.pdf'], "%PDF-1.4\n%%EOF");
        \mod_pdfworkspace\local\document_management::save($ctx, (object)['files' => $draft]);
        $new = $DB->get_record('pdfworkspace_documents', ['pdfworkspaceid' => $a->id, 'filename' => 'new.pdf'], '*', MUST_EXIST);
        $new->id = (int)$new->id;
        $this->assertSame([$two->id, $protected->id, $one->id, $new->id],
            array_keys(\pdfworkspace_get_view_documents($a->id, $ctx->id)));
        $this->assertEquals(0, $new->exportincluded);
        \mod_pdfworkspace\local\document_management::save($ctx, (object)['removedocument_' . $one->id => 1]);
        $this->assertFalse($DB->record_exists('pdfworkspace_documents', ['id' => $one->id]));
        $this->assertSame([$two->id, $protected->id, $new->id], array_keys(\pdfworkspace_get_view_documents($a->id, $ctx->id)));
    }

    public function test_assignment_cannot_apply_selection_to_another_workspace(): void {
        [$a, $ctx, $owner, $second, $colleague, $student, $course] = $this->fixture();
        $other = $this->getDataGenerator()->create_module('pdfworkspace', ['course' => $course->id]);
        $this->setUser($owner);
        $this->expectException(\invalid_parameter_exception::class);
        \pdfworkspace_save_workspace_selection((object)['id' => $other->id, 'coursemodule' => $a->cmid]);
    }

    public function test_assigned_staff_import_only_currently_available_course_pdfs(): void {
        global $DB;
        [$a, $ctx, $owner, $second, $colleague, $student, $course] = $this->fixture();
        $folder = $this->getDataGenerator()->create_module('folder', ['course' => $course->id]);
        $file = get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($folder->cmid)->id, 'component' => 'mod_folder',
            'filearea' => 'content', 'itemid' => 0, 'filepath' => '/', 'filename' => 'import.pdf',
            'mimetype' => 'application/pdf',
        ], "%PDF-1.4\n%%EOF");
        $this->setUser($owner);
        \mod_pdfworkspace\local\document_management::save($ctx, (object)['courseimportfiles' => [$file->get_id()]]);
        $this->assertTrue($DB->record_exists('pdfworkspace_documents', ['pdfworkspaceid' => $a->id, 'filename' => 'import.pdf']));
        set_coursemodule_visible($folder->cmid, 0);
        $this->expectException(\moodle_exception::class);
        \mod_pdfworkspace\local\document_management::save($ctx, (object)['courseimportfiles' => [$file->get_id()]]);
    }

    public function test_invalid_upload_rolls_back_without_changing_assignments(): void {
        global $DB;
        [$a, $ctx, $owner] = $this->fixture();
        $this->setUser($owner);
        require_once($GLOBALS['CFG']->dirroot . '/mod/pdfworkspace/locallib.php');
        $draft = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(['contextid' => \context_user::instance($owner->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $draft, 'filepath' => '/',
            'filename' => 'invalid.txt'], 'This is not a PDF');
        try {
            \mod_pdfworkspace\local\document_management::save($ctx, (object)['files' => $draft]);
            $this->fail('A non-PDF upload was accepted');
        } catch (\moodle_exception $exception) {
            $this->assertEquals(0, $DB->count_records('pdfworkspace_documents', ['pdfworkspaceid' => $a->id]));
            $this->assertEquals(2, $DB->count_records('pdfworkspace_lecturers', ['pdfworkspaceid' => $a->id]));
            $this->assertTrue(\mod_pdfworkspace\local\lecturer_access::can_manage_documents($ctx));
        }
    }
}
