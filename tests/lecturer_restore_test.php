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

defined('MOODLE_INTERNAL') || die();

/** Restore user remapping and the additive legacy-schema upgrade. */
final class lecturer_restore_test extends \advanced_testcase {
    public function test_restore_maps_array_input_and_skips_missing_users(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        require_once($CFG->dirroot . '/mod/pdfworkspace/backup/moodle2/restore_pdfworkspace_stepslib.php');
        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module('pdfworkspace', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();
        // The real restore callback is exercised with Moodle's array-shaped parser input.
        $step = new class extends \restore_pdfworkspace_activity_structure_step {
            public $destination;
            public $mappeduser;
            public function __construct() {
            }
            public function get_mappingid($itemname, $oldid, $ifnotfound = false) {
                return $oldid === 123 ? $this->mappeduser : false;
            }
            public function get_new_parentid($itemname) {
                return $this->destination;
            }
            public function restore_lecturer($data): void {
                $this->process_pdfworkspace_lecturer($data);
            }
        };
        $step->destination = $activity->id;
        $step->mappeduser = $user->id;
        $step->restore_lecturer(['userid' => 123]);
        $step->restore_lecturer(['userid' => 123]);
        $step->restore_lecturer(['userid' => 999]);
        $this->assertEquals(1, $DB->count_records('pdfworkspace_lecturers', ['pdfworkspaceid' => $activity->id]));
        $this->assertTrue($DB->record_exists('pdfworkspace_lecturers',
            ['pdfworkspaceid' => $activity->id, 'userid' => $user->id]));
    }

    public function test_upgrade_preserves_legacy_workspace_and_disables_new_restrictions(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        require_once($CFG->libdir . '/db/upgradelib.php');
        require_once($CFG->dirroot . '/mod/pdfworkspace/db/upgrade.php');
        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module('pdfworkspace', ['course' => $course->id, 'name' => 'Legacy PDF']);
        $manager = $DB->get_manager();
        $table = new \xmldb_table('pdfworkspace');
        $manager->drop_field($table, new \xmldb_field('lecturerenabled'));
        $manager->drop_field($table, new \xmldb_field('otherlectureraccess'));
        $manager->drop_table(new \xmldb_table('pdfworkspace_lecturers'));
        set_config('version', 2026112501, 'mod_pdfworkspace');
        $this->assertTrue(xmldb_pdfworkspace_upgrade(2026112501));
        $record = $DB->get_record('pdfworkspace', ['id' => $activity->id], '*', MUST_EXIST);
        $this->assertSame('Legacy PDF', $record->name);
        $this->assertEquals(0, $record->lecturerenabled);
        $this->assertEquals(0, $record->otherlectureraccess);
        $this->assertEquals(0, $DB->count_records('pdfworkspace_lecturers'));
        $this->assertTrue($manager->table_exists(new \xmldb_table('pdfworkspace_page_turns')));
        $this->assertTrue($manager->field_exists(new \xmldb_table('pdfworkspace_comments'), new \xmldb_field('askquestion')));
        $this->assertEquals(2026123006, get_config('mod_pdfworkspace', 'version'));
    }
}
