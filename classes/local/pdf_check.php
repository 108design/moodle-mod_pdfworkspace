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
 * Inspect stored PDFs without modifying the source or its discussions.
 *
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_pdfworkspace\local;

use mod_pdfworkspace\task\check_pdf;

defined('MOODLE_INTERNAL') || die();

/** Private, version-bound derivatives. No file area here is served by pluginfile. */
final class pdf_check {
    public const REPORT = 'pdfcheck';
    public const READING = 'pdfreading';
    private const REVISION = 'v1';

    /** No new settings on individual activities. */
    private static function enabled(): bool {
        return (string)get_config('mod_pdfworkspace', 'autocheckpdf') !== '0';
    }

    public static function readings_allowed(): bool {
        return (bool)get_config('mod_pdfworkspace', 'allowpdfreading');
    }

    /** Resolve immutable file identity and ownership without invoking legacy repair functions. */
    private static function resolve(int $cmid, int $id): ?array {
        global $DB;
        $cm = get_coursemodule_from_id('pdfworkspace', $cmid);
        if (!$cm || !empty($cm->deletioninprogress)) {
            return null;
        }
        $doc = $DB->get_record('pdfworkspace_documents', ['id' => $id, 'pdfworkspaceid' => $cm->instance]);
        if (!$doc) {
            return null;
        }
        return self::resolve_file(\context_module::instance($cmid), $doc);
    }

    /** Use one file identity check for individual reads and bounded activity listings. */
    private static function resolve_file(\context_module $context, \stdClass $doc): ?array {
        global $DB;
        $rid = (int)$doc->restrictedid;
        if ($rid && !$DB->record_exists_select(restricted_documents::TABLE,
                'id = ? AND pdfworkspaceid = ? AND pagecount > 0', [$rid, $doc->pdfworkspaceid])) {
            return null;
        }
        $file = get_file_storage()->get_file($context->id, 'mod_pdfworkspace',
            $rid ? restricted_documents::ORIGINAL : 'content', $rid, $doc->filepath, $doc->filename);
        if (!$file || $file->is_directory() || $file->is_external_file() || $file->get_contenthash() !== $doc->contenthash) {
            return null;
        }
        $version = hash('sha256', implode('/', [$context->instanceid, $doc->pdfworkspaceid, $doc->id, $rid,
            $file->get_id(), $doc->contenthash]));
        return [$context, $doc, $file, $version];
    }

    /** A separate private approval belongs only to a protected upload and its exact bytes. */
    private static function requested(\context_module $context, \stdClass $doc): bool {
        return $doc->restrictedid && self::readings_allowed() && get_file_storage()->file_exists(
            $context->id, 'mod_pdfworkspace', self::READING, $doc->restrictedid, '/', $doc->contenthash . '.approved');
    }

    private static function job(int $cmid, int $id, string $version): check_pdf {
        $task = new check_pdf();
        $task->set_component('mod_pdfworkspace');
        $task->set_custom_data(['cmid' => $cmid, 'documentid' => $id, 'version' => $version]);
        return $task;
    }

    private static function runtime(): string {
        $path = (string)get_config('mod_pdfworkspace', 'exportpython');
        return $path && function_exists('proc_open') && is_file($path) && is_executable($path) ? $path : '';
    }

    private static function report(\context_module $context, int $id, string $version): ?array {
        $file = get_file_storage()->get_file($context->id, 'mod_pdfworkspace', self::REPORT, $id,
            '/', self::REVISION . '-' . $version . '.json');
        return $file ? json_decode($file->get_content(), true) : null;
    }

    /** Called during ordinary save/import and after restricted page publication. */
    public static function enqueue(int $cmid, int $id): void {
        if (!self::runtime() || (!self::enabled() && !self::readings_allowed())) {
            return;
        }
        $source = self::resolve($cmid, $id);
        if (!$source) {
            return;
        }
        [$context, $doc, , $version] = $source;
        $reading = self::requested($context, $doc);
        if (!self::enabled() && !$reading) {
            return;
        }
        $report = self::report($context, $id, $version);
        if ($report && $report['status'] !== 'unavailable' && (!self::enabled() || $report['status'] !== 'disabled')
                && (!$reading || ($report['readingformat'] ?? 0) === 2)) {
            return;
        }
        \core\task\manager::queue_adhoc_task(self::job($cmid, $id, $version), true);
    }

    /** Explicit native UI action. The read-only Automation API remains unchanged. */
    public static function request(int $cmid, int $id, string $expected): bool {
        $check = self::summary($cmid, $id, $expected);
        if (!$check || !self::enabled() || !self::runtime()) {
            return false;
        }
        $source = self::resolve($cmid, $id);
        if (!$source) {
            return false;
        }
        [$context, $doc, , $version] = $source;
        $lock = document_removal::lock($doc->pdfworkspaceid);
        try {
            if ((self::resolve($cmid, $id)[3] ?? null) !== $expected) {
                return false;
            }
            if ($check['status'] !== 'queued') {
                get_file_storage()->delete_area_files($context->id, 'mod_pdfworkspace', self::REPORT, $id);
                \cache::make_from_params(\cache_store::MODE_APPLICATION, 'mod_pdfworkspace', 'pdffacts',
                    [], ['ttl' => 604800])->delete(self::REVISION . $doc->contenthash);
            }
            $job = self::job($cmid, $id, $version);
            $job->set_next_run_time(time());
            \core\task\manager::reschedule_or_queue_adhoc_task($job);
            return true;
        } finally {
            $lock->release();
        }
    }

    /** Apply course access and availability before any user-facing read, including direct PHP calls. */
    private static function visible(int $cmid): bool {
        global $USER;
        if ($cmid < 1 || !isloggedin() || isguestuser()) {
            return false;
        }
        $cm = get_coursemodule_from_id('pdfworkspace', $cmid);
        if (!$cm || !empty($cm->deletioninprogress) || !can_access_course(get_course($cm->course), $USER)) {
            return false;
        }
        $cms = get_fast_modinfo($cm->course)->get_cms();
        return isset($cms[$cmid]) && $cms[$cmid]->uservisible;
    }

    /** Scan at most one page of candidates. Never trigger a repair, job or findings lookup here. */
    public static function document_versions(int $cmid, int $limit, int $after): ?array {
        global $DB;
        if ($limit < 1 || $limit > 50 || $after < 0 || !self::visible($cmid)) {
            return null;
        }
        $context = \context_module::instance($cmid);
        if (!lecturer_access::can_manage_documents($context)) {
            return null;
        }
        $activityid = (int)lecturer_access::activity($context)->id;
        $rows = $DB->get_records_select('pdfworkspace_documents', 'pdfworkspaceid = ? AND id > ?',
            [$activityid, $after], 'id ASC', 'id, pdfworkspaceid, restrictedid, filepath, filename, contenthash',
            0, $limit + 1);
        $more = count($rows) > $limit;
        if ($more) {
            array_pop($rows);
        }
        $documents = [];
        foreach ($rows as $doc) {
            // Advance past stale rows too, so no page can stall the caller.
            $after = (int)$doc->id;
            $source = self::resolve_file($context, $doc);
            if ($source) {
                $documents[] = ['documentid' => $after, 'version' => $source[3]];
            }
        }
        return ['schema' => 1, 'cmid' => $cmid, 'activityid' => $activityid, 'documents' => $documents,
            'nextafter' => $more ? $after : null];
    }

    /** Called only by the internal read API, including the document table. */
    public static function summary(int $cmid, int $id, ?string $expected): ?array {
        $source = self::visible($cmid) ? self::resolve($cmid, $id) : null;
        if (!$source) {
            return null;
        }
        [$context, $doc, , $version] = $source;
        if (($expected !== null && !hash_equals($expected, $version)) || !lecturer_access::can_manage_documents($context)) {
            return null;
        }
        $report = self::report($context, $id, $version);
        if (!self::enabled()) {
            $report = ['status' => 'disabled'];
        } else if (!$report || $report['status'] === 'disabled') {
            // Moodle 4.5 keeps the queue lookup protected. Match the same task identity.
            global $DB;
            $jobdata = self::job($cmid, $id, $version)->get_custom_data_as_string();
            $job = $DB->get_record_select('task_adhoc', 'classname = ? AND component = ? AND ' .
                $DB->sql_compare_text('customdata', strlen($jobdata) + 1) . ' = ?',
                ['\\' . check_pdf::class, 'mod_pdfworkspace', $jobdata], 'id, faildelay, nextruntime', IGNORE_MULTIPLE);
            $status = $job ? ((empty($job->faildelay) || $job->nextruntime <= time()) ? 'queued' : 'failed') : 'unchecked';
            $report = ['status' => self::runtime() ? $status : 'unavailable'];
        }
        return ['schema' => 1, 'cmid' => $cmid, 'activityid' => (int)$doc->pdfworkspaceid, 'documentid' => $id,
            'version' => $version, 'protected' => (bool)$doc->restrictedid, 'status' => $report['status'],
            'findings' => $report['findings'] ?? []];
    }

    /** Process one file. Only technical facts may cross the activity boundary via Moodle's cache. */
    public static function process(int $cmid, int $id, string $version): void {
        $source = self::resolve($cmid, $id);
        if (!$source || $source[3] !== $version) {
            return;
        }
        [$context, $doc, $file] = $source;
        $reading = self::requested($context, $doc);
        if (!$reading && !self::enabled()) {
            return;
        }
        $cache = \cache::make_from_params(\cache_store::MODE_APPLICATION, 'mod_pdfworkspace', 'pdffacts',
            [], ['ttl' => 604800]);
        $key = self::REVISION . $file->get_contenthash();
        $result = $reading ? false : $cache->get($key);
        $text = null;
        if (!$result) {
            $result = self::inspect($file, $reading);
            $text = $result['reading'] ?? null;
            // Explicit field allowlist at the process boundary, before both cache and API.
            $result = self::technical_result($result);
            if (self::enabled() && $result['status'] === 'complete') {
                $cache->set($key, $result);
            }
        }
        $lock = document_removal::lock($doc->pdfworkspaceid);
        try {
            if ((self::resolve($cmid, $id)[3] ?? null) !== $version) {
                return;
            }
            $reading = $reading && self::requested($context, $doc);
            if (!self::enabled()) {
                $result = ['status' => 'disabled'];
            }
            $fs = get_file_storage();
            $record = ['contextid' => $context->id, 'component' => 'mod_pdfworkspace', 'filepath' => '/'];
            if ($reading) {
                // Earlier local builds stored a single unpaginated reading. Never serve it as page one.
                $legacy = $fs->get_file($context->id, 'mod_pdfworkspace', self::READING, $doc->restrictedid,
                    '/', $version . '.json');
                if ($legacy) {
                    $legacy->delete();
                }
            }
            if ($reading && !empty($text['pages']) && count($text['pages']) === self::page_count($doc)) {
                $name = 'pages-' . $version . '.json';
                if (!$fs->file_exists($context->id, 'mod_pdfworkspace', self::READING, $doc->restrictedid, '/', $name)) {
                    $fs->create_file_from_string($record + ['filearea' => self::READING, 'itemid' => $doc->restrictedid,
                        'filename' => $name], json_encode($text, JSON_THROW_ON_ERROR));
                }
            }
            $fs->delete_area_files($context->id, 'mod_pdfworkspace', self::REPORT, $id);
            $fs->create_file_from_string($record + ['filearea' => self::REPORT, 'itemid' => $id,
                'filename' => self::REVISION . '-' . $version . '.json'],
                json_encode($result + ['readingformat' => $reading ? 2 : 0], JSON_THROW_ON_ERROR));
        } finally {
            $lock->release();
        }
    }

    /** Never propagate metadata values or diagnostic output from a parser. */
    private static function technical_result(array $result): array {
        $status = $result['status'] ?? '';
        if (!in_array($status, ['complete', 'partial'], true)) {
            return ['status' => in_array($status, ['locked', 'unavailable', 'oversize'], true) ? $status : 'failed'];
        }
        $facts = $result['findings'] ?? [];
        $out = [];
        foreach (['title', 'language', 'structure', 'marked'] as $name) {
            $out[$name] = ($facts[$name] ?? null) === true;
        }
        $out['pages'] = (int)($facts['pages'] ?? 0);
        $out['checked'] = (int)($facts['checked'] ?? 0);
        $out['empty'] = array_map('intval', array_values((array)($facts['empty'] ?? [])));
        return ['status' => $status, 'findings' => $out];
    }

    /** Run only the configured interpreter, without a shell or PDF content in task logs. */
    private static function inspect(\stored_file $file, bool $reading): array {
        $python = self::runtime();
        if (!$python) {
            return ['status' => 'unavailable'];
        }
        if ($file->get_filesize() > restricted_renderer::MAX_BYTES) {
            return ['status' => 'oversize'];
        }
        $directory = make_request_directory();
        $input = $directory . '/document.pdf';
        $output = $directory . '/result.json';
        $failed = ['status' => 'failed'];
        try {
            if (!$file->copy_content_to($input)) {
                return $failed;
            }
            $command = [$python, '-IB', dirname(__DIR__, 2) . '/export/inspect_pdf.py', $input, $output,
                $reading ? 'reading' : 'check'];
            $process = proc_open($command, [['pipe', 'r'], ['null'], ['null']], $pipes, $directory, null,
                ['bypass_shell' => true]);
            if (!is_resource($process)) {
                return ['status' => 'unavailable'];
            }
            fclose($pipes[0]);
            $deadline = microtime(true) + 30;
            try {
                while (($state = proc_get_status($process))['running']) {
                    if (microtime(true) > $deadline) {
                        proc_terminate($process, 9);
                        return $failed;
                    }
                    usleep(100000);
                }
            } finally {
                proc_close($process);
            }
            if ($state['exitcode'] !== 0 || !is_file($output) || filesize($output) > 2097152) {
                return $failed;
            }
            return json_decode(file_get_contents($output), true) ?: $failed;
        } finally {
            remove_dir($directory);
        }
    }

    /** Use the protected page renderer as the authority for page boundaries. */
    private static function page_count(\stdClass $doc): int {
        global $DB;
        return (int)$DB->get_field(restricted_documents::TABLE, 'pagecount',
            ['id' => $doc->restrictedid, 'pdfworkspaceid' => $doc->pdfworkspaceid]);
    }

    /** Recheck activity, current bytes, reader rights and approval on every request. */
    private static function reading_source(int $cmid, int $id): ?array {
        $source = self::visible($cmid) ? self::resolve($cmid, $id) : null;
        if (!$source || !lecturer_access::can_open($source[0]) || !self::requested($source[0], $source[1])) {
            return null;
        }
        [$context, $doc, , $version] = $source;
        $file = get_file_storage()->get_file($context->id, 'mod_pdfworkspace', self::READING,
            $doc->restrictedid, '/', 'pages-' . $version . '.json');
        return [$context, $doc, $file, $version];
    }

    /** Return exactly one approved page. Never serialise the private file or any adjacent pages. */
    public static function reading_page(int $cmid, int $id, string $expected, int $page): ?array {
        $source = self::reading_source($cmid, $id);
        if (!$source || !$source[2] || $page < 1 || !hash_equals($source[3], $expected)) {
            return null;
        }
        [$context, $doc, $file] = $source;
        if (!restricted_documents::page_file($context, $doc->pdfworkspaceid, $doc->restrictedid, "page-$page.jpg")) {
            return null;
        }
        $data = json_decode($file->get_content(), true);
        if (empty($data['pages'][$page - 1]) || count($data['pages']) !== self::page_count($doc)) {
            return null;
        }
        return ['page' => $page, 'lang' => $data['lang'], 'blocks' => $data['pages'][$page - 1]];
    }

    /** The initial HTML contains controls only. Page text is requested when the disclosure opens. */
    public static function reading_html(int $cmid, int $id, int $page = 1): string {
        $source = self::reading_source($cmid, $id);
        if (!$source) {
            return '';
        }
        [$context, $doc, $file, $version] = $source;
        $missing = get_string('pdfreadingmissing', 'pdfworkspace');
        if (!$file) {
            if (get_file_storage()->file_exists($context->id, 'mod_pdfworkspace', self::READING,
                    $doc->restrictedid, '/', $version . '.json')) {
                self::enqueue($cmid, $id);
            }
            return \html_writer::div($missing, 'alert alert-info');
        }
        $url = new \moodle_url('/mod/pdfworkspace/reading.php', ['id' => $cmid, 'doc' => $id, 'version' => $version]);
        $only = lecturer_access::documents_only($context);
        $attributes = [
            'id' => 'pdfworkspace-reading', 'class' => 'mb-3', 'data-url' => $url->out(false),
            'data-page' => $only ? min(self::page_count($doc), max(1, $page)) : 0,
            'data-missing' => $missing, 'data-loading' => get_string('loading'),
            'data-label' => get_string('page'),
        ];
        if ($only && optional_param('reading', false, PARAM_BOOL)) {
            $attributes['open'] = 'open';
        }
        $html = \html_writer::tag('summary', get_string('pdfreading', 'pdfworkspace'));
        $html .= \html_writer::tag('p', get_string('pdfreadingnotice', 'pdfworkspace'));
        $html .= \html_writer::div('', 'fw-bold', ['role' => 'status']);
        $html .= \html_writer::div('', 'text-break', ['data-reading-text' => '']);
        return \html_writer::tag('details', $html, $attributes);
    }
}
