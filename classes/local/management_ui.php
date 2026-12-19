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

/** Native management pages and version-bound technical findings. */
final class management_ui {
    /** Enforce the same document access at page, polling and mutation entry points. */
    public static function require_access(\context_module $context): void {
        lecturer_access::require_open($context);
        if (!lecturer_access::can_manage_documents($context)) {
            throw new \required_capability_exception($context, 'moodle/course:manageactivities', 'nopermissions', '');
        }
    }

    private static function count_label(string $group, int $count): string {
        return get_string('pdfcount_' . $group . ($count === 1 ? '_single' : ''), 'pdfworkspace', $count);
    }

    /** Suggested review order, not a normative WCAG severity rating. */
    private static function finding(string $kind, string $text): array {
        $types = [
            'structure' => ['high', 0, 'danger', 'sitemap'],
            'empty' => ['high', 0, 'danger', 'search'],
            'language' => ['medium', 1, 'warning', 'language'],
            'marked' => ['medium', 1, 'warning', 'tags'],
            'title' => ['low', 2, 'info', 'file-text-o'],
        ];
        [$priority, $rank, $tone, $icon] = $types[$kind];
        return ['text' => $text, 'help' => get_string('pdfremedy_' . $kind, 'pdfworkspace'),
            'kind' => $kind, 'kindlabel' => get_string('pdffinding_' . $kind, 'pdfworkspace'),
            'priority' => $priority, 'prioritylabel' => get_string('pdfpriority_' . $priority, 'pdfworkspace'),
            'rank' => $rank, 'tone' => $tone, 'icon' => $icon,
            'nextlabel' => get_string('pdfrecommendedstep', 'pdfworkspace')];
    }

    /** Read current saved files only; opening this page never schedules analysis. */
    public static function snapshot(\context_module $context, ?array $only = null, array $protected = []): array {
        global $DB;
        self::require_access($context);
        $rows = $DB->get_records('pdfworkspace_documents', ['pdfworkspaceid' => lecturer_access::activity($context)->id],
            'exportorder ASC, id ASC');
        $counts = ['issues' => 0, 'unchecked' => 0, 'queued' => 0, 'attention' => 0, 'checked' => 0, 'preparing' => 0];
        $documents = [];
        foreach ($rows as $doc) {
            if ($only !== null && !in_array((int)$doc->id, $only, true) &&
                    !in_array((int)$doc->restrictedid, $protected, true)) {
                continue;
            }
            $check = accessibility_api::read_v1($context->instanceid, $doc->id);
            if (!$check) {
                continue;
            }
            $status = $check['status'];
            $facts = $check['findings'];
            $issues = [];
            if ($facts) {
                foreach (['title', 'language', 'structure', 'marked'] as $feature) {
                    if (empty($facts[$feature])) {
                        $issues[] = self::finding($feature, get_string('pdfmissing' . $feature, 'pdfworkspace'));
                    }
                }
                if (!empty($facts['empty'])) {
                    $issues[] = self::finding('empty', get_string('pdfempty', 'pdfworkspace', implode(', ', $facts['empty'])));
                }
            }
            usort($issues, static fn($a, $b) => $a['rank'] <=> $b['rank']);
            if ($issues) {
                $counts['issues']++;
            }
            $group = in_array($status, ['unchecked', 'queued'], true) ? $status :
                ($status === 'complete' ? 'checked' : 'attention');
            $counts[$group]++;
            if ($status === 'complete' && $issues) {
                $status = 'review';
            }
            $documents[] = ['id' => (int)$doc->id, 'title' => $doc->displayname ?: $doc->filename,
                'version' => $check['version'], 'status' => $status, 'group' => $issues ? 'issues' : $group,
                'statuslabel' => get_string('pdfcheck_' . $status, 'pdfworkspace'),
                'protected' => $check['protected'], 'issues' => $issues, 'hasissues' => (bool)$issues,
                'pages' => $facts ? get_string('pdfcheckedpages', 'pdfworkspace', (object)$facts) : '',
                'cancheck' => !in_array($status, ['disabled', 'unavailable', 'queued'], true),
                'actionlabel' => get_string($status === 'unchecked' ? 'pdfchecknow' : 'pdfcheckagain', 'pdfworkspace')];
        }
        if (has_capability('moodle/course:manageactivities', $context) && has_capability(restricted_documents::MANAGE, $context)) {
            $pending = restricted_documents::pending((int)lecturer_access::activity($context)->id);
            foreach ($pending as $pendingid => $entry) {
                if ($only === null || in_array((int)$pendingid, $protected, true)) {
                    $counts[empty($entry->rendererror) ? 'preparing' : 'attention']++;
                }
            }
        }
        $parts = [];
        foreach (['issues', 'unchecked', 'queued', 'attention', 'preparing'] as $group) {
            if ($counts[$group]) {
                $parts[] = self::count_label($group, $counts[$group]);
            }
        }
        $label = $parts ? implode(' · ', $parts) : get_string($documents ? 'pdfchecksfinished' : 'pdfchecksnone', 'pdfworkspace');
        $badge = $counts['issues'] ? self::count_label('issues', $counts['issues']) :
            ($counts['attention'] ? self::count_label('attention', $counts['attention']) :
            ($counts['queued'] ? self::count_label('queued', $counts['queued']) :
            ($counts['unchecked'] ? self::count_label('unchecked', $counts['unchecked']) : '')));
        return ['documents' => $documents, 'counts' => $counts, 'summary' => $label,
            'badgelabel' => $badge, 'pending' => $counts['queued'] > 0 || $counts['preparing'] > 0];
    }

    /** Build the replaceable findings region without touching its action forms or focus. */
    public static function results(\context_module $context): string {
        global $OUTPUT;
        $data = self::snapshot($context);
        $data['cmid'] = $context->instanceid;
        $data['sesskey'] = sesskey();
        $data['actionurl'] = (new \moodle_url('/mod/pdfworkspace/accessibility.php'))->out(false);
        return $OUTPUT->render_from_template('mod_pdfworkspace/accessibility_results', $data);
    }

    public static function tabs(\context_module $context, string $selected): string {
        global $PAGE;
        return $PAGE->get_renderer('mod_pdfworkspace')->pdfworkspace_render_tabs(
            new \moodle_url('/mod/pdfworkspace/view.php', ['id' => $context->instanceid]),
            lecturer_access::activity($context)->name, $context, $selected);
    }
}
