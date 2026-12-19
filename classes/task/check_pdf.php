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
 * Process one current PDF version outside the upload request.
 *
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_pdfworkspace\task;

defined('MOODLE_INTERNAL') || die();

/** Bounded, site-serialised PDF inspection. */
final class check_pdf extends \core\task\adhoc_task {
    public function get_name(): string {
        return get_string('pdfchecktask', 'pdfworkspace');
    }

    protected function get_default_concurrency_limit(): int {
        return 1;
    }

    public function execute(): void {
        $lock = \core\lock\lock_config::get_lock_factory('mod_pdfworkspace')->get_lock('pdfcheck', 0);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $data = $this->get_custom_data();
            \mod_pdfworkspace\local\pdf_check::process($data->cmid, $data->documentid, $data->version);
        } finally {
            $lock->release();
        }
    }
}
