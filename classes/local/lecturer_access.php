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

namespace mod_pdfworkspace\local;

defined('MOODLE_INTERNAL') || die();

/** Enforce assigned lecturer access independently of course editing rights. */
final class lecturer_access {
    public const NONE = 0;
    public const DOCUMENTS = 1;

    /** Request-local activity cache; normal saves invalidate it immediately. */
    private static function cache(): \cache {
        return \cache::make_from_params(\cache_store::MODE_REQUEST, 'mod_pdfworkspace', 'lecturer_access');
    }

    /** Invalidate after settings changes; tests may also change records directly. */
    public static function invalidate(): void {
        self::cache()->purge();
    }

    /** Resolve the authoritative activity from its module context, never from request data. */
    public static function activity(\context_module $context): \stdClass {
        global $DB;
        $cache = self::cache();
        if (($activity = $cache->get((string)$context->id)) !== false) {
            return clone $activity;
        }
        $cm = get_coursemodule_from_id('pdfworkspace', $context->instanceid, 0, false, MUST_EXIST);
        $activity = $DB->get_record('pdfworkspace', ['id' => $cm->instance], '*', MUST_EXIST);
        $cache->set((string)$context->id, $activity);
        return clone $activity;
    }

    /** Dedicated administration authority; assigned lecturers cannot assign themselves or others. */
    public static function administer(\context $context, int $userid = 0): bool {
        return has_capability('mod/pdfworkspace:managelecturers', $context, $userid ?: null);
    }

    /** A stable lecturer marker, independent of protected-conversation permissions. */
    public static function is_lecturer(\context_module $context, int $userid): bool {
        return has_capability('mod/pdfworkspace:lecturer', $context, $userid);
    }

    /** A stale assignment does not retain access after enrolment or lecturer rights end. */
    public static function assigned(\context_module $context, int $userid): bool {
        global $DB;
        $activity = self::activity($context);
        return !empty($activity->lecturerenabled) && self::is_lecturer($context, $userid)
            && is_enrolled($context->get_course_context(), $userid, '', true)
            && $DB->record_exists('pdfworkspace_lecturers', ['pdfworkspaceid' => $activity->id, 'userid' => $userid]);
    }

    /** True only for a colleague intentionally limited to fixed document contents. */
    public static function documents_only(\context_module $context, int $userid = 0): bool {
        global $USER;
        $userid = $userid ?: (int)$USER->id;
        $activity = self::activity($context);
        return !empty($activity->lecturerenabled) && !self::administer($context, $userid)
            && self::is_lecturer($context, $userid) && !self::assigned($context, $userid)
            && (int)$activity->otherlectureraccess === self::DOCUMENTS;
    }

    /** Existing participant rules and explicit view prohibitions remain in force. */
    public static function can_open(\context_module $context, int $userid = 0): bool {
        global $USER;
        $userid = $userid ?: (int)$USER->id;
        if (!has_capability('mod/pdfworkspace:view', $context, $userid)) {
            return false;
        }
        $activity = self::activity($context);
        return empty($activity->lecturerenabled) || self::administer($context, $userid)
            || !self::is_lecturer($context, $userid) || self::assigned($context, $userid)
            || (int)$activity->otherlectureraccess === self::DOCUMENTS;
    }

    /** Document readers cannot see, create or receive any discussion data, including their former posts. */
    public static function can_discuss(\context_module $context, int $userid = 0): bool {
        return self::can_open($context, $userid) && !self::documents_only($context, $userid);
    }

    /** Documents can be maintained without granting Moodle course/activity editing rights. */
    public static function can_manage_documents(\context_module $context, int $userid = 0): bool {
        global $USER;
        $userid = $userid ?: (int)$USER->id;
        return self::can_discuss($context, $userid)
            && (has_capability('moodle/course:manageactivities', $context, $userid) || self::assigned($context, $userid));
    }

    /** Reuse existing protected upload/removal services within this workspace only. */
    public static function require_manage_protected(\context_module $context): void {
        self::require_open($context);
        if (!self::can_discuss($context) || !has_capability(restricted_documents::MANAGE, $context)) {
            throw new \required_capability_exception($context, restricted_documents::MANAGE, 'nopermissions', '');
        }
    }

    /** Enforce the common boundary before standalone file, viewer or document operations. */
    public static function require_open(\context_module $context): void {
        if (!self::can_open($context)) {
            throw new \moodle_exception('lectureraccessdenied', 'pdfworkspace');
        }
    }

    /** Enforce the discussion boundary before AJAX, overview, exports and external calls. */
    public static function require_discussion(\context_module $context): void {
        if (!self::can_discuss($context)) {
            throw new \moodle_exception('lecturerdocumentsonly', 'pdfworkspace');
        }
    }

    /** Current active course lecturers available to the course administrator. */
    public static function candidates(\context $context): array {
        $result = [];
        foreach (get_enrolled_users($context->get_course_context(), 'mod/pdfworkspace:lecturer', 0,
                'u.*', 'u.lastname, u.firstname', 0, 0, true) as $user) {
            $result[$user->id] = fullname($user);
        }
        return $result;
    }

    /** Validate settings before any database update, including crafted requests. */
    public static function validate_settings(\stdClass $data, \context $context): void {
        if (!property_exists($data, 'lecturerenabled') && !property_exists($data, 'lecturers')
                && !property_exists($data, 'otherlectureraccess')) {
            return;
        }
        require_capability('mod/pdfworkspace:managelecturers', $context);
        if (!in_array((int)($data->otherlectureraccess ?? self::NONE), [self::NONE, self::DOCUMENTS], true)) {
            throw new \invalid_parameter_exception(get_string('lectureraccessinvalid', 'pdfworkspace'));
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($data->lecturers ?? [])))));
        // An empty assignment applies the selected access mode to every restricted course role.
        if (array_diff($ids, array_keys(self::candidates($context)))) {
            throw new \invalid_parameter_exception(get_string('lecturersinvalid', 'pdfworkspace'));
        }
    }

    /** Replace only this workspace's assignments, after authority and candidate validation. */
    public static function save_settings(\stdClass $data, \context $context): void {
        global $DB;
        self::invalidate();
        if (!property_exists($data, 'lecturers')) {
            return;
        }
        self::validate_settings($data, $context);
        if ($context instanceof \context_module && (int)self::activity($context)->id !== (int)$data->id) {
            throw new \invalid_parameter_exception(get_string('lectureraccessinvalid', 'pdfworkspace'));
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('pdfworkspace_lecturers', ['pdfworkspaceid' => $data->id]);
        foreach (array_unique(array_filter(array_map('intval', (array)$data->lecturers))) as $userid) {
            $DB->insert_record('pdfworkspace_lecturers', (object)['pdfworkspaceid' => $data->id, 'userid' => $userid]);
        }
        $transaction->allow_commit();
        self::invalidate();
    }
}
