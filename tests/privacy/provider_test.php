<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_pdfworkspace\privacy;

use mod_pdfworkspace\privacy\provider;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\tests\provider_testcase;
use stdClass;

/**
 * Unit tests for privacy.
 *
 * @package   mod_pdfworkspace
 * @copyright IT Center RWTH Aachen University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider_test extends provider_testcase {

    protected $course;
    protected $cmcontext;
    protected $user;
    protected $pdffile;
    protected $annotations;
    protected $questions;
    protected $answers;

    public function setUp(): void {
        global $DB;

        $this->resetAfterTest();

        // Create a course.
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();

        // Create a pdfworkspace module.
        $cm = $generator->create_module('pdfworkspace', ['course' => $this->course->id]);
        $this->cmcontext = \context_module::instance($cm->cmid);

        // Create a user.
        $this->user = $generator->create_user();

        // Create a pdf object.
        $pdfobject = new stdClass();
        $pdfobject->course = $this->course->id;
        $pdfobject->name = "PDF_Provider_Test";
        $pdfobject->intro = "";
        $pdfobject->introformat = 1;
        $pdfobject->usevotes = 1;
        $pdfobject->useprint = 1;
        $pdfobject->useprintcomments = 1;
        $pdfobject->use_studenttextbox = 0;
        $pdfobject->use_studentdrawing = 0;
        $pdfobject->useprivatecomments = 0;
        $pdfobject->useprotectedcomments = 0;
        $pdfobject->timecreated = time();
        $pdfobject->timemodified = time();
        $pdfobject->id = $DB->insert_record('pdfworkspace', $pdfobject);
        $this->pdffile = $pdfobject;

        // Create an (pin as a test) annotation to the test pdf.
        $annotationobj = new stdClass();
        $annotationobj->pdfworkspaceid = $this->pdffile->id;
        $annotationobj->page = 1;
        $annotationobj->userid = $this->user->id;
        $pinannotation = $DB->get_record('pdfworkspace_annotationtypes', ['name' => 'pin']);
        $annotationobj->annotationtypeid = $pinannotation->id;
        $annotationobj->data = json_encode(['x' => 365, 'y' => 166]);
        $annotationobj->timecreated = time();
        $annotationobj->timemodified = time();
        $annotationobj->id = $DB->insert_record('pdfworkspace_annotations', $annotationobj);
        $this->annotations[] = $annotationobj;

        // Create a question for the pin annotation.
        $question = new stdClass();
        $question->pdfworkspaceid = $this->pdffile->id;
        $question->annotationid = $this->annotations[0]->id;
        $question->userid = $this->user->id;
        $question->timecreated = time();
        $question->timemodified = time();
        $question->isquestion = 1;
        $question->isdeleted = 0;
        $question->ishidden = 0;
        $question->solved = 0;
        $question->id = $DB->insert_record('pdfworkspace_comments', $question);
        $this->questions[] = $question;

        // Create a comment for the question above.
        $answer = new stdClass();
        $answer->pdfworkspaceid = $this->pdffile->id;
        $answer->annotationid = $this->annotations[0]->id;
        $answer->userid = $this->user->id;
        $answer->timecreated = time();
        $answer->timemodified = time();
        $answer->isquestion = 0;
        $answer->isdeleted = 0;
        $answer->ishidden = 0;
        $answer->solved = 0;
        $answer->id = $DB->insert_record('pdfworkspace_comments', $answer);
        $this->answers[] = $answer;
    }

    /** Export the question flag and scope personal rotations to their owner. */
    public function test_question_and_turn_privacy(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/pdfworkspace/locallib.php');
        $context = $this->cmcontext;
        $activityid = get_coursemodule_from_id('pdfworkspace', $context->instanceid)->instance;
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_pdfworkspace', 'filearea' => 'content',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'test.pdf',
        ], '%PDF-1.4 test');
        $doc = array_key_first(pdfworkspace_get_documents($activityid, $context->id));
        $peer = $this->getDataGenerator()->create_user();
        foreach ([$this->user->id => 90, $peer->id => 180] as $userid => $angle) {
            $DB->insert_record('pdfworkspace_page_turns', [
                'documentid' => $doc, 'userid' => $userid, 'pagenum' => 1, 'angle' => $angle,
            ]);
        }
        $this->assertContains((int)$context->id, array_map('intval',
            provider::get_contexts_for_userid($peer->id)->get_contextids()));
        $annotation = clone $this->annotations[0];
        unset($annotation->id);
        $annotation->pdfworkspaceid = $activityid;
        $annotation->documentid = $doc;
        $question = clone $this->questions[0];
        unset($question->id);
        $question->annotationid = $DB->insert_record('pdfworkspace_annotations', $annotation);
        $question->pdfworkspaceid = $activityid;
        $question->askquestion = 1;
        $id = $DB->insert_record('pdfworkspace_comments', $question);
        $list = new \core_privacy\local\request\approved_contextlist($this->user, 'mod_pdfworkspace', [$context->id]);
        provider::export_user_data($list);
        $data = \core_privacy\local\request\writer::with_context($context)->get_data([]);
        $this->assertEquals(1, $data->myquestions[$id]->askquestion);
        $this->assertCount(1, $data->pageturns);
        $this->assertEquals(90, reset($data->pageturns)->angle);
        provider::delete_data_for_user($list);
        $this->assertFalse($DB->record_exists('pdfworkspace_page_turns', ['userid' => $this->user->id]));
        $this->assertTrue($DB->record_exists('pdfworkspace_page_turns', ['userid' => $peer->id]));
        provider::delete_data_for_all_users_in_context($context);
        $this->assertFalse($DB->record_exists('pdfworkspace_page_turns', ['documentid' => $doc]));
    }

    public function test_delete_data_for_users() {
        global $DB;

        $this->resetAfterTest();

        $component = 'mod_pdfworkspace';

        $userlist1 = new \core_privacy\local\request\userlist($this->cmcontext, $component);
        provider::get_users_in_context($userlist1);
        $this->assertCount(0, $userlist1->get_users());

        // Create a comment for the question above.
        $answer = new stdClass();
        $answer->pdfworkspaceid = $this->pdffile->id;
        $answer->annotationid = $this->annotations[0]->id;
        $answer->userid = $this->user->id;
        $answer->timecreated = time();
        $answer->timemodified = time();
        $answer->isquestion = 0;
        $answer->isdeleted = 0;
        $answer->ishidden = 0;
        $answer->solved = 0;
        $answer->id = $DB->insert_record('pdfworkspace_comments', $answer);
        $this->answers[] = $answer;

        // Report the first comment from the setUp().
        $reportobj = new stdClass();
        $reportobj->commentid = $this->answers[0]->id;
        $reportobj->courseid = $this->course->id;
        $reportobj->pdfworkspaceid = $this->pdffile->id;
        $reportobj->userid = $this->user->id;
        $reportobj->timecreated = time();
        $reportobj->seen = 0;
        $reportobj->id = $DB->insert_record('pdfworkspace_reports', $reportobj);

        // Vote the second comment in the quetions[0].
        $voteobj = new stdClass();
        $voteobj->commentid = $this->answers[1]->id;
        $voteobj->userid = $this->user->id;
        $voteobj->vote = 1;
        $voteobj->id = $DB->insert_record('pdfworkspace_votes', $voteobj);

        // Subscribe the questions[0].
        $subscriptionsobj = new stdClass();
        $subscriptionsobj->annotationid = $this->questions[0]->id;
        $subscriptionsobj->userid = $this->user->id;
        $subscriptionsobj->id = $DB->insert_record('pdfworkspace_subscriptions', $subscriptionsobj);

        // Perform delete_data_for_users.
        $systemcontext = \context_system::instance();
        $component = 'mod_pdfworkspace';
        $userlist = new approved_userlist($systemcontext, $component, [$this->user->id]);
        // Delete using delete_data_for_user.
        provider::delete_data_for_users($userlist);

        list($userinsql, $userinparams) = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);

        $annotatorid = $this->pdffile->id;

        // Combine instance + user sql.
        $params = array_merge(['pdfworkspaceid' => $annotatorid], $userinparams);
        $sql = "pdfworkspaceid = :pdfworkspaceid AND userid {$userinsql}";

        // Count subscriptions.
        $annotations = $DB->get_records('pdfworkspace_annotations', ['pdfworkspaceid' => $annotatorid]);
        $annotationids = array_column($annotations, 'id');
        list($subinsql, $subinparams) = $DB->get_in_or_equal($annotationids, SQL_PARAMS_NAMED);

        $countsubs = $DB->count_records_sql("SELECT COUNT(1)
                            FROM {pdfworkspace_subscriptions} sub
                            WHERE sub.userid {$userinsql}
                            AND sub.annotationid {$subinsql}",
                            array_merge($userinparams, $subinparams));
        $this->assertEquals(0,  $countsubs);

        // Count votes.
        $comments = $DB->get_records('pdfworkspace_comments', ['pdfworkspaceid' => $annotatorid]);
        $commentsids = array_column($comments, 'id');
        list($commentinsql, $commentinparams) = $DB->get_in_or_equal($commentsids, SQL_PARAMS_NAMED);

        $countvotes = $DB->count_records_sql("SELECT COUNT(1)
                        FROM {pdfworkspace_votes} vote
                        WHERE vote.userid {$userinsql}
                        AND vote.commentid {$commentinsql}",
                        array_merge($userinparams, $commentinparams));
        $this->assertEquals(1,  $countvotes);

        // Count annotations, reports, and comments.
        $countannotations = count($DB->get_records_select('pdfworkspace_annotations', $sql, $params));
        $this->assertEquals(1,  $countannotations);
        $countreports = count($DB->get_records_select('pdfworkspace_reports', $sql, $params));
        $this->assertEquals(1,  $countreports);
        $countcomments = count($DB->get_records_select('pdfworkspace_comments', $sql, $params));
        $this->assertEquals(3,  $countcomments);

        // Count pictures in comments.
        $countpics = $DB->count_records_sql("SELECT COUNT(1)
                        FROM {files} imgs
                        WHERE imgs.component = 'mod_pdfworkspace'
                        AND imgs.filearea = 'post'
                        AND imgs.userid {$userinsql}
                        AND imgs.itemid {$commentinsql}",
                        array_merge($userinparams, $commentinparams));
        $this->assertEquals(0,  $countpics);
    }
}
