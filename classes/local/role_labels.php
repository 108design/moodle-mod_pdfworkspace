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
 * Resolve course-specific role labels for workspace responsibilities.
 *
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_pdfworkspace\local;

defined('MOODLE_INTERNAL') || die();

/** Display names only: this class never grants or changes permissions. */
final class role_labels {
    /**
     * Resolve eligible roles using Moodle's course aliases and native name fallback.
     *
     * Administrative roles are omitted only when describing restricted colleague access.
     * The result is escaped for use in form labels and HTML help content.
     *
     * @param \context $context Course or activity context
     * @param bool $restricted Whether to exclude roles with administrative bypass
     * @return string Safe display names, with a neutral fallback outside a course
     */
    public static function names(\context $context, bool $restricted = false): string {
        if (!$context->get_course_context(false)) {
            return get_string('responsibilityrolesfallback', 'mod_pdfworkspace');
        }
        $roles = get_role_names_with_caps_in_context($context, ['mod/pdfworkspace:lecturer']);
        if ($restricted) {
            $administrators = get_role_names_with_caps_in_context($context, ['mod/pdfworkspace:managelecturers']);
            $roles = array_diff_key($roles, $administrators);
        }
        $names = [];
        foreach ($roles as $name) {
            // Native role names may contain filtered HTML. Do not allow markup in a label.
            $plain = trim(html_entity_decode(strip_tags($name), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($plain !== '') {
                $names[] = $plain;
            }
        }
        return $names ? s(implode(', ', array_unique($names)))
            : get_string('responsibilityrolesfallback', 'mod_pdfworkspace');
    }
}
