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

use mod_pdfworkspace\local\accessibility_api;
use mod_pdfworkspace\local\lecturer_access;
use mod_pdfworkspace\local\pdf_check;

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

    /** Only document maintainers may read current technical findings. */
    public function test_pdf_check_policy_and_version(): void {
        global $DB;
        [$a, $ctx, $owner, , $other, $student, $course] = $this->fixture();
        $doc = $this->saved_pdf($a, $ctx, 'internal.pdf');
        $DB->set_field('pdfworkspace', 'otherlectureraccess', lecturer_access::DOCUMENTS, ['id' => $a->id]);
        lecturer_access::invalidate();
        $this->setUser($owner);
        $summary = accessibility_api::read_v1($a->cmid, $doc->id);
        $this->assertSame('unavailable', $summary['status']);
        $this->assertStringNotContainsString($doc->contenthash, json_encode($summary));
        $this->assertNull(accessibility_api::read_v1($a->cmid, $doc->id, 'stale'));
        set_config('autocheckpdf', 0, 'mod_pdfworkspace');
        $this->assertSame('disabled', accessibility_api::read_v1($a->cmid, $doc->id)['status']);
        $this->setAdminUser();
        $foreign = $this->getDataGenerator()->create_module('pdfworkspace', ['course' => $course->id]);
        $this->assertNull(accessibility_api::read_v1($foreign->cmid, $doc->id));
        $this->assertNull(accessibility_api::read_v1($a->cmid, $doc->id + 1));
        foreach ([$other, $student] as $user) {
            $this->setUser($user);
            $this->assertTrue(lecturer_access::can_open($ctx));
            $this->assertNull(accessibility_api::read_v1($a->cmid, $doc->id));
        }
        $this->setUser($owner);
        $DB->set_field('pdfworkspace_documents', 'contenthash', str_repeat('0', 40), ['id' => $doc->id]);
        $this->assertNull(accessibility_api::read_v1($a->cmid, $doc->id, $summary['version']));
    }

    /** Discovery is a bounded, read-only view of the same document identities as read_v1. */
    public function test_pdf_check_document_listing(): void {
        global $DB;
        [$a, $ctx, $owner, , $other, $student, $course] = $this->fixture();
        $first = $this->saved_pdf($a, $ctx, 'internal.pdf');
        $stale = $this->saved_pdf($a, $ctx, 'stale.pdf', 1);
        $last = $this->saved_pdf($a, $ctx, 'private.pdf', 2, true);
        $foreign = $this->getDataGenerator()->create_module('pdfworkspace', ['course' => $course->id]);
        $this->saved_pdf($foreign, \context_module::instance($foreign->cmid), 'other.pdf');
        $DB->set_field('pdfworkspace_documents', 'contenthash', str_repeat('0', 40), ['id' => $stale->id]);
        $DB->set_field('pdfworkspace', 'otherlectureraccess', lecturer_access::DOCUMENTS, ['id' => $a->id]);
        lecturer_access::invalidate();
        $cmid = (int)$a->cmid;
        $this->setUser($owner);
        $jobs = $DB->count_records('task_adhoc', ['classname' => '\\' . task\check_pdf::class]);
        $documents = [];
        foreach ([$first, $last] as $doc) {
            $documents[] = ['documentid' => $doc->id, 'version' => accessibility_api::read_v1($cmid, $doc->id)['version']];
        }
        $this->assertSame(['schema' => 1, 'cmid' => $cmid, 'activityid' => (int)$a->id,
            'documents' => $documents, 'nextafter' => null], accessibility_api::list_v1($cmid));
        $page = accessibility_api::list_v1($cmid, 1);
        $this->assertSame([$documents[0]], $page['documents']);
        $this->assertSame($first->id, $page['nextafter']);
        $page = accessibility_api::list_v1($cmid, 1, $page['nextafter']);
        $this->assertSame([], $page['documents']);
        $this->assertSame($stale->id, $page['nextafter']);
        set_config('autocheckpdf', 0, 'mod_pdfworkspace');
        $page = accessibility_api::list_v1($cmid, 1, $page['nextafter']);
        $this->assertSame([$documents[1]], $page['documents']);
        $this->assertNull($page['nextafter']);
        $this->assertSame([], accessibility_api::list_v1($cmid, 50, $last->id)['documents']);
        $this->assertSame($jobs, $DB->count_records('task_adhoc', ['classname' => '\\' . task\check_pdf::class]));
        $this->assertNull(accessibility_api::list_v1($cmid, 0));
        $this->assertNull(accessibility_api::list_v1($cmid, 51));
        $this->assertNull(accessibility_api::list_v1($cmid, 1, -1));
        $this->assertNull(accessibility_api::list_v1(0));
        foreach ([$other, $student] as $user) {
            $this->setUser($user);
            $this->assertNull(accessibility_api::list_v1($cmid));
        }
        $this->setGuestUser();
        $this->assertNull(accessibility_api::list_v1($cmid));
    }

    /** Exercise both ingestion paths and the actual worker with the same synthetic source. */
    public function test_pdf_check_upload_import_and_reading(): void {
        global $DB;
        [$a, $ctx, $owner, , $other, $student, $course] = $this->fixture();
        $python = getenv('PDFWORKSPACE_QA_PYTHON');
        if (!$python) {
            $this->markTestSkipped('Requires PDFWORKSPACE_QA_PYTHON');
        }
        set_config('exportpython', $python, 'mod_pdfworkspace');
        $folder = $this->getDataGenerator()->create_module('folder', ['course' => $course->id]);
        $fs = get_file_storage();
        $file = $fs->create_file_from_pathname([
            'contextid' => \context_module::instance($folder->cmid)->id, 'component' => 'mod_folder',
            'filearea' => 'content', 'itemid' => 0, 'filepath' => '/', 'filename' => 'import.pdf',
        ], __DIR__ . '/fixtures/reading-pages.pdf');
        $this->setUser($owner);
        $draft = file_get_unused_draft_itemid();
        $fs->create_file_from_storedfile(['contextid' => \context_user::instance($owner->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $draft, 'filename' => 'upload.pdf'], $file);
        local\document_management::save($ctx, (object)['files' => $draft, 'courseimportfiles' => [$file->get_id()]]);
        $docs = pdfworkspace_get_view_documents($a->id, $ctx->id);
        $this->assertCount(2, $docs);
        foreach ($docs as $doc) {
            $summary = accessibility_api::read_v1($a->cmid, $doc->id);
            $this->assertSame('queued', $summary['status']);
            $queued = $DB->get_records('task_adhoc', ['classname' => '\\' . task\check_pdf::class]);
            $jobs = array_filter($queued, static fn($job) => json_decode($job->customdata)->documentid == $doc->id);
            $this->assertCount(1, $jobs);
            \core\task\manager::adhoc_task_from_record(reset($jobs))->execute();
            $report = accessibility_api::read_v1($a->cmid, $doc->id);
            $this->assertSame('complete', $report['status']);
            $this->assertTrue($report['findings']['structure']);
            $this->assertSame(['title', 'language', 'structure', 'marked', 'pages', 'checked', 'empty'],
                array_keys($report['findings']));
            $this->assertStringNotContainsString('Private fixture', json_encode($report));
            $this->assertSame('', pdf_check::reading_html($a->cmid, $doc->id));
            $this->assertNull(pdf_check::reading_page($a->cmid, $doc->id, $summary['version'], 1));
        }
        $this->setAdminUser();
        $draft = file_get_unused_draft_itemid();
        $upload = $fs->create_file_from_storedfile(['contextid' => \context_user::instance($GLOBALS['USER']->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $draft], $file);
        $this->assertFalse(pdf_check::readings_allowed());
        try {
            pdfworkspace_protected_uploads('2', [$upload], $ctx);
            $this->fail('A disabled reading version was accepted.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('restricteduploadselectionchanged', $exception->errorcode);
        }
        set_config('allowpdfreading', 1, 'mod_pdfworkspace');
        $legacy = $this->saved_pdf($a, $ctx, 'legacy.pdf', 2, true);
        $this->assertSame('', pdf_check::reading_html($a->cmid, $legacy->id));
        local\restricted_documents::queue($ctx, 'Private', $upload, true);
        $pending = local\restricted_documents::pending($a->id);
        $protected = reset($pending);
        $original = $fs->get_file($ctx->id, 'mod_pdfworkspace', 'restrictedoriginal', $protected->id, '/', 'import.pdf');
        $image = $GLOBALS['CFG']->dirroot . '/pix/i/info.svg';
        $this->assertTrue(local\restricted_documents::publish($ctx, $protected, $original, [1 => $image, 2 => $image]));
        $docs = pdfworkspace_get_view_documents($a->id, $ctx->id);
        $doc = end($docs);
        $summary = accessibility_api::read_v1($a->cmid, $doc->id);
        $this->assertTrue($summary['protected']);
        $version = $summary['version'];
        $fs->create_file_from_string(['contextid' => $ctx->id, 'component' => 'mod_pdfworkspace',
            'filearea' => pdf_check::READING, 'itemid' => $protected->id, 'filepath' => '/',
            'filename' => $version . '.json'], '{"blocks":[["P","Old complete reading"]]}');
        $this->assertNull(pdf_check::reading_page($a->cmid, $doc->id, $version, 1));
        $this->assertStringNotContainsString('Old complete reading', pdf_check::reading_html($a->cmid, $doc->id));
        pdf_check::process($a->cmid, $doc->id, $version);
        $this->assertFalse($fs->file_exists($ctx->id, 'mod_pdfworkspace', pdf_check::READING, $protected->id,
            '/', $version . '.json'));
        $this->assertStringNotContainsString('handbook', json_encode(accessibility_api::read_v1($a->cmid, $doc->id)));
        $DB->set_field('pdfworkspace', 'otherlectureraccess', lecturer_access::DOCUMENTS, ['id' => $a->id]);
        lecturer_access::invalidate();
        $this->setUser($other);
        $this->assertTrue(lecturer_access::documents_only($ctx));
        $html = pdf_check::reading_html($a->cmid, $doc->id);
        $this->assertStringContainsString('pdfworkspace-reading', $html);
        $this->assertStringNotContainsString('handbook', $html);
        $this->assertStringNotContainsString('Next chapter', $html);
        $this->assertSame(['page' => 1, 'lang' => 'en-GB',
            'blocks' => [['H1', 'Accessible handbook'], ['P', 'First paragraph <example>']]],
            pdf_check::reading_page($a->cmid, $doc->id, $version, 1));
        $this->assertSame(['page' => 2, 'lang' => 'en-GB',
            'blocks' => [['H1', 'Next chapter'], ['P', 'Second page only']]],
            pdf_check::reading_page($a->cmid, $doc->id, $version, 2));
        $this->assertNull(pdf_check::reading_page($a->cmid, $doc->id, 'obsolete', 1));
        $this->assertNull(pdf_check::reading_page($a->cmid, $doc->id, $version, 0));
        $this->assertNull(pdf_check::reading_page($a->cmid, $doc->id, $version, 3));
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertNull(pdf_check::reading_page($a->cmid, $doc->id, $version, 1));
        $this->setUser($other);
        $this->assertNull(accessibility_api::read_v1($a->cmid, $doc->id));
        set_config('allowpdfreading', 0, 'mod_pdfworkspace');
        $this->assertSame('', pdf_check::reading_html($a->cmid, $doc->id));
        $this->assertNull(pdf_check::reading_page($a->cmid, $doc->id, $version, 1));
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
    public function test_management_explicit_checks_are_version_bound_and_reading_is_passive(): void {
        global $DB;
        [$a, $ctx, $owner, , $other, $student] = $this->fixture();
        $this->setUser($owner);
        set_config('exportpython', getenv('PDFWORKSPACE_QA_PYTHON'), 'mod_pdfworkspace');
        $doc = $this->saved_pdf($a, $ctx, 'check.pdf');
        $this->assertSame(0, $DB->count_records('task_adhoc', ['component' => 'mod_pdfworkspace']));
        $snapshot = local\management_ui::snapshot($ctx);
        $this->assertSame(1, $snapshot['counts']['unchecked']);
        $this->assertSame(0, $DB->count_records('task_adhoc', ['component' => 'mod_pdfworkspace']));
        $version = $snapshot['documents'][0]['version'];
        $this->assertFalse(pdf_check::request($a->cmid, $doc->id, 'obsolete'));
        $this->assertTrue(pdf_check::request($a->cmid, $doc->id, $version));
        $this->assertTrue(pdf_check::request($a->cmid, $doc->id, $version));
        $this->assertSame(1, $DB->count_records('task_adhoc', ['component' => 'mod_pdfworkspace']));
        $this->assertSame(1, local\management_ui::snapshot($ctx)['counts']['queued']);
        foreach ([$other, $student] as $user) {
            $this->setUser($user);
            $this->assertFalse(pdf_check::request($a->cmid, $doc->id, $version));
        }
        $this->setUser($owner);
        set_config('autocheckpdf', 0, 'mod_pdfworkspace');
        $this->assertFalse(pdf_check::request($a->cmid, $doc->id, $version));
    }

    public function test_management_findings_count_documents_and_keep_unchecked_separate(): void {
        [$a, $ctx, $owner] = $this->fixture();
        $this->setUser($owner);
        set_config('exportpython', getenv('PDFWORKSPACE_QA_PYTHON'), 'mod_pdfworkspace');
        $doc = $this->saved_pdf($a, $ctx, 'findings.pdf');
        $this->saved_pdf($a, $ctx, 'unchecked.pdf', 2);
        $version = accessibility_api::read_v1($a->cmid, $doc->id)['version'];
        get_file_storage()->create_file_from_string(['contextid' => $ctx->id, 'component' => 'mod_pdfworkspace',
            'filearea' => pdf_check::REPORT, 'itemid' => $doc->id, 'filepath' => '/', 'filename' => 'v1-' . $version . '.json'],
            json_encode(['status' => 'complete', 'findings' => ['title' => false, 'language' => false,
                'structure' => false, 'marked' => false, 'empty' => [2], 'checked' => 3, 'pages' => 3]]));
        $snapshot = local\management_ui::snapshot($ctx);
        $this->assertSame(1, $snapshot['counts']['issues']);
        $this->assertSame(1, $snapshot['counts']['unchecked']);
        $this->assertCount(5, $snapshot['documents'][0]['issues']);
        $this->assertSame(['structure', 'empty', 'language', 'marked', 'title'], array_column($snapshot['documents'][0]['issues'], 'kind'));
        $this->assertSame(['high', 'high', 'medium', 'medium', 'low'], array_column($snapshot['documents'][0]['issues'], 'priority'));
        $this->assertArrayNotHasKey('priority', accessibility_api::read_v1($a->cmid, $doc->id));
        $this->assertSame('review', $snapshot['documents'][0]['status']);
        $this->assertSame(1, $snapshot['counts']['checked']);
        $batch = local\management_ui::snapshot($ctx, [$doc->id]);
        $this->assertSame(1, $batch['counts']['issues']);
        $this->assertSame(0, $batch['counts']['unchecked']);
        $this->assertSame([], local\management_ui::snapshot($ctx, [99999999])['documents']);
        $this->assertStringNotContainsString('Save to queue', $snapshot['documents'][1]['statuslabel']);
    }

    public function test_management_activity_settings_do_not_queue_existing_pdfs(): void {
        global $DB;
        [$a, $ctx] = $this->fixture();
        $this->setAdminUser();
        set_config('exportpython', getenv('PDFWORKSPACE_QA_PYTHON'), 'mod_pdfworkspace');
        $doc = $this->saved_pdf($a, $ctx, 'existing.pdf');
        $data = $DB->get_record('pdfworkspace', ['id' => $a->id]);
        $data->instance = $a->id;
        $data->coursemodule = $a->cmid;
        $data->revision = 1;
        $data->name = 'Settings changed only';
        $this->assertTrue(pdfworkspace_update_instance($data, null));
        local\document_management::save($ctx, (object)[]);
        $this->assertSame(0, $DB->count_records('task_adhoc', ['component' => 'mod_pdfworkspace']));
        $this->assertSame($doc->contenthash, $DB->get_field('pdfworkspace_documents', 'contenthash', ['id' => $doc->id]));
    }

    public function test_management_size_limit_is_enforced_at_save_and_boundary(): void {
        global $DB, $USER;
        [$a, $ctx, $owner] = $this->fixture();
        $this->setUser($owner);
        set_config('maxbytes', 128, 'mod_pdfworkspace');
        $this->assertSame(128, local\document_management::maxbytes($ctx));
        $draft = file_get_unused_draft_itemid();
        $fs = get_file_storage();
        $file = $fs->create_file_from_string(['contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $draft, 'filepath' => '/', 'filename' => 'limit.pdf'],
            str_pad('%PDF-1.4', 129, ' '));
        try {
            local\document_management::save($ctx, (object)['files' => $draft]);
            $this->fail('Oversize upload accepted');
        } catch (\moodle_exception $exception) {
            $this->assertSame('uploadtoolarge', $exception->errorcode);
        }
        $this->assertSame(0, $DB->count_records('pdfworkspace_documents', ['pdfworkspaceid' => $a->id]));
        $file->delete();
        $fs->create_file_from_string(['contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $draft, 'filepath' => '/', 'filename' => 'limit.pdf'],
            str_pad('%PDF-1.4', 128, ' '));
        local\document_management::save($ctx, (object)['files' => $draft]);
        $this->assertSame(1, $DB->count_records('pdfworkspace_documents', ['pdfworkspaceid' => $a->id]));
        $this->assertSame(2, $DB->count_records('pdfworkspace_lecturers', ['pdfworkspaceid' => $a->id]));
    }

    public function test_management_administration_reuses_protected_removal_without_changing_assignments(): void {
        global $DB;
        [$a, $ctx] = $this->fixture();
        $this->setAdminUser();
        $protected = $this->saved_pdf($a, $ctx, 'protected.pdf', 0, true);
        $this->saved_pdf($a, $ctx, 'ordinary.pdf', 1);
        local\document_management::save($ctx, (object)['removedocument_' . $protected->id => 1]);
        $this->assertFalse($DB->record_exists('pdfworkspace_documents', ['id' => $protected->id]));
        $this->assertFalse($DB->record_exists('pdfworkspace_restricted', ['id' => $protected->restrictedid]));
        $this->assertSame(2, $DB->count_records('pdfworkspace_lecturers', ['pdfworkspaceid' => $a->id]));
        $this->assertSame(1, $DB->count_records('pdfworkspace_documents', ['pdfworkspaceid' => $a->id]));
    }

}
