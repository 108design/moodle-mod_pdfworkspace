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
 * Defining class for comments
 * @package   mod_pdfworkspace
 * @copyright 2018 RWTH Aachen (see README.md)
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @author    Rabea de Groot, Anna Heynkes and Friederike Schwager
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 */
defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot . '/mod/pdfworkspace/lib.php');
require_once($CFG->dirroot . '/mod/pdfworkspace/locallib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/mod/pdfworkspace/model/annotation.class.php');
require_once($CFG->dirroot . '/mod/pdfworkspace/model/pdfworkspace.php');


class pdfworkspace_comment {

    /**
     * This method inserts a new record into mdl_pdfworkspace_comments and returns its id
     *
     * @param type $documentid specifies the pdf
     * @param type $annotationid specifies the annotation (usually a highlight) to be commented
     * @param String $content the text or comment itself
     */
    public static function create($documentid, $annotationid, $content, $visibility, $isquestion, $cm, $context, bool $askquestion = false) {
        global $DB, $USER, $CFG;

        $annotation = $DB->get_record('pdfworkspace_annotations',
            ['id' => $annotationid, 'pdfworkspaceid' => $documentid]);
        if (!$annotation || !\mod_pdfworkspace\visibility::can_view_annotation($annotation, $context, $USER->id)) {
            return false;
        }

        if ($isquestion) {
            if ($DB->record_exists('pdfworkspace_comments', ['annotationid' => $annotationid, 'isquestion' => 1])) {
                return false;
            }
        } else {
            $question = $DB->get_record('pdfworkspace_comments', ['annotationid' => $annotationid, 'isquestion' => 1]);
            if (!$question || !\mod_pdfworkspace\visibility::can_view_comment($question, $context, $USER->id)) {
                return false;
            }
        }

        // Keep the first comment's audience throughout the conversation. This
        // also preserves older private questions on otherwise public marks.
        $visibility = $isquestion
            ? \mod_pdfworkspace\visibility::thread_visibility($annotation->audience)
            : $question->visibility;

        $course = $DB->get_record('course', array('id' => $cm->course), '*', MUST_EXIST);

        // Create a new record in 'pdfworkspace_comments'.
        $datarecord = new stdClass();
        $datarecord->pdfworkspaceid = $documentid;
        $datarecord->annotationid = $annotationid;
        $datarecord->userid = $USER->id;
        $content = \mod_pdfworkspace\local\comment_content::clean($content);
        $datarecord->content = $content;
        $datarecord->timecreated = time(); // Moodle method: DateTime::getTimestamp();.
        $datarecord->timemodified = $datarecord->timecreated;
        $datarecord->visibility = $visibility;
        $datarecord->isquestion = $isquestion;
        $datarecord->askquestion = (int)($askquestion && $isquestion && $visibility !== 'private');

        // Create a new record in the table named 'comments' and return its id, which is created by autoincrement.
        $commentuuid = $DB->insert_record('pdfworkspace_comments', $datarecord, true);
        $datarecord->id = $commentuuid;
        
        // Get the draftitemid and prepare the draft area.
        $draftitemid = required_param('pdfworkspace_addcomment_editoritemid', PARAM_INT);
        $options = pdfworkspace_get_editor_options($context);

        $text = file_save_draft_area_files($draftitemid, $context->id, "mod_pdfworkspace", "post",  $commentuuid, $options, $datarecord->content, true);

        $datarecord->content = \mod_pdfworkspace\local\comment_content::clean($text);
        $DB->update_record('pdfworkspace_comments', $datarecord);

        $datarecord->uuid = $commentuuid;
        self::set_username($datarecord);
        
        $datarecord->displaycontent = \mod_pdfworkspace\local\comment_content::format(
            $datarecord->content, (int)$datarecord->id, $context);
        $datarecord->timecreated = pdfworkspace_optional_timeago($datarecord->timecreated);
        $datarecord->timemodified = pdfworkspace_optional_timeago($datarecord->timemodified);
        $datarecord->usevotes = pdfworkspace_instance::use_votes($documentid);
        $datarecord->votes = 0;
        $datarecord->ishidden = false;
        $datarecord->isdeleted = false;
        $datarecord->solved = false;

        $anonymous = $visibility == 'anonymous' ? true : false;
        $modulename = format_string($cm->name, true);
        if ($isquestion == 0) {
            // Notify subscribed users.
            $comment = new stdClass();
            $comment->answeruser = $visibility == 'anonymous' ? get_string('anonymous', 'pdfworkspace') : fullname($USER);
            $comment->content = $content;
            $comment->question = pdfworkspace_annotation::get_question($annotationid);
            $page = pdfworkspace_annotation::get_pageid($annotationid);
            $comment->urltoanswer = $CFG->wwwroot . '/mod/pdfworkspace/view.php?id=' .
                    $cm->id . '&page=' . $page . '&annoid=' . $annotationid . '&commid=' . $commentuuid;

            $messagetext = new stdClass();
            $module = get_string('modulename', 'pdfworkspace');
            $messagetext->text = pdfworkspace_format_notification_message_text($course, $cm, $context, $module, $modulename,
                $comment, 'newanswer');
            $messagetext->url = $comment->urltoanswer;
            $recipients = self::get_subscribed_users($annotationid);
            foreach ($recipients as $recipient) {
                if ($recipient != $USER->id &&
                        \mod_pdfworkspace\visibility::can_view_comment($datarecord, $context, $recipient)) {
                    $messagetext->html = pdfworkspace_format_notification_message_html($course, $cm, $context, $module,
                        $modulename, $comment, 'newanswer', $recipient);
                    pdfworkspace_notify_manager($recipient, $course, $cm, 'newanswer', $messagetext, $anonymous);
                }
            }
        } else if ($visibility != 'private') {
            self::insert_subscription($annotationid, $context);

            if (!$datarecord->askquestion) {
                return $datarecord;
            }
            // Only explicit questions trigger new-question notifications.
            $recipients = get_enrolled_users($context, 'mod/pdfworkspace:recievenewquestionnotifications');

            $question = new stdClass();
            $question->answeruser = $visibility == 'anonymous' ? get_string('anonymous', 'pdfworkspace') : fullname($USER);
            $question->content = $content;

            $page = $DB->get_field('pdfworkspace_annotations', 'page', array('id' => $annotationid), MUST_EXIST);
            $question->urltoanswer = $CFG->wwwroot . '/mod/pdfworkspace/view.php?id=' . $cm->id . '&page=' . $page .
                '&annoid=' . $annotationid . '&commid=' . $commentuuid;

            $messagetext = new stdClass();
            $messagetext->text = pdfworkspace_format_notification_message_text($course, $cm, $context,
                get_string('modulename', 'pdfworkspace'), $modulename, $question, 'newquestion');
            $messagetext->url = $question->urltoanswer;
            foreach ($recipients as $recipient) {
                if (!\mod_pdfworkspace\visibility::can_view_comment($datarecord, $context, $recipient->id)) {
                    continue;
                }
                if ($recipient->id == $USER->id) {
                    continue;
                }
                $messagetext->html = pdfworkspace_format_notification_message_html($course, $cm, $context,
                    get_string('modulename', 'pdfworkspace'), $modulename, $question, 'newquestion',
                    $recipient->id);
                pdfworkspace_notify_manager($recipient, $course, $cm, 'newquestion', $messagetext, $anonymous);
            }
        }
        return $datarecord;
    }

    /**
     * This method returns an array of all comment objects belonging to the specified annotation.
     *
     * @param type $documentid
     * @param type $highlightid
     * @param $context
     * @return \stdClass
     */
    public static function read($documentid, $annotationid, $context) {

        global $DB, $USER;

        // Get the ids and text content of all comments attached to this annotation/highlight.
        $sql = "SELECT c.id, c.content, c.userid, c.visibility, c.isquestion, c.askquestion, c.isdeleted, c.ishidden, c.timecreated, "
                . "c.timemodified, c.modifiedby, c.solved, c.annotationid, SUM(vote) AS votes "
                . "FROM {pdfworkspace_comments} c LEFT JOIN {pdfworkspace_votes} v"
                . " ON c.id=v.commentid WHERE annotationid = ?"
                . " GROUP BY c.id, c.content, c.userid, c.visibility, c.isquestion, c.askquestion, c.isdeleted, c.ishidden, c.timecreated, "
                . "c.timemodified, c.modifiedby, c.solved, c.annotationid"
                . " ORDER BY c.isquestion DESC, c.timecreated, c.id";
        $a = array();
        $a[] = $annotationid;
        $comments = $DB->get_records_sql($sql, $a); // Records taken from table 'comments' as an array of objects.
        $usevotes = pdfworkspace_instance::use_votes($documentid);

        $annotation = $DB->get_record('pdfworkspace_annotations', ['id' => $annotationid],
            $fields = 'timecreated, timemodified, modifiedby', $strictness = MUST_EXIST);

        $result = array();
        foreach ($comments as $data) {
            $comment = new stdClass();

            $comment->userid = $data->userid; // Author of comment.
            $comment->visibility = $data->visibility;
            $comment->isquestion = $data->isquestion;
            // A moderation placeholder must not reveal a solution or become a jump target.
            $showstatus = !$data->isdeleted && (!$data->ishidden || has_capability('mod/pdfworkspace:seehiddencomments', $context));
            $comment->askquestion = $showstatus && $data->askquestion;
            $comment->annotationid = $annotationid;
            $comment->annotation = $annotationid;
            if ( !pdfworkspace_can_see_comment($comment, $context)) {
                continue;
            }

            $comment->clock = userdate($data->timecreated, '%H:%M');
            $comment->when = userdate($data->timecreated);
            $comment->timecreated = pdfworkspace_optional_timeago($data->timecreated);
            // If the comment was edited.
            if ($data->timecreated != $data->timemodified) {
                $comment->edited = true;
                $comment->timemodified = pdfworkspace_optional_timeago($data->timemodified);
                $comment->modifiedby = $data->modifiedby;
            }
            // If the annotation was moved (after the last edit).
            if ($comment->isquestion && !empty($annotation->timemodified) && ($annotation->timemodified > $data->timemodified)) {
                $comment->edited = true;
                $comment->timemodified = pdfworkspace_optional_timeago($annotation->timemodified);
                $comment->modifiedby = $annotation->modifiedby;
            }

            $comment->isdeleted = $data->isdeleted;
            $comment->uuid = $data->id;
            $comment->ishidden = $data->ishidden ? 1 : 0;
            $comment->content = \mod_pdfworkspace\local\comment_content::question($data, $context);
            $comment->displaycontent = $comment->content;

            self::set_username($comment);
            $comment->solved = $showstatus ? $data->solved : 0;
            $comment->votes = $data->votes;
            $comment->isvoted = self::is_voted($data->id);
            $comment->usevotes = $usevotes;
            $comment->issubscribed = self::is_subscribed($annotationid);
            // Add the comment to the list.
            $result[] = $comment;
        }
        return $result;
    }

    /**
     * Function sets the username to be passed to JavaScript according to comment visibility
     *
     * @param type $comment
     */
    public static function set_username($comment) {
        global $USER;
        switch ($comment->visibility) {
            case 'public':
            case 'private':
            case 'protected':
                if ($comment->userid === $USER->id) {
                    $comment->username = get_string('me', 'pdfworkspace');
                } else {
                    $comment->username = pdfworkspace_get_username($comment->userid);
                }
                break;
            case 'anonymous':
                $comment->username = get_string('anonymous', 'pdfworkspace');
                break;
            case 'deleted':
                $comment->username = '';
                break;
            default:
                $comment->username = '';
        }
    }

    /**
     * Function serves to hide a comment from participants' view while keeping it visibile for managers/teachers/etc.
     *
     * @return type
     */
    public static function hide_comment($commentid, $cmid) {

        global $DB, $USER;
        $success = 0;

        // 1. Is there a comment to hide? Retrieve comment from db (return false if it doesn't exist).
        $comment = $DB->get_record('pdfworkspace_comments', array('id' => $commentid), '*', $strictness = IGNORE_MISSING);
        if (!$comment) {
            echo json_encode(['status' => 'error']);
            return;
        }
        // 2. If so, is the user allowed to hide comments?
        $context = context_module::instance($cmid);
        if (!has_capability('mod/pdfworkspace:hidecomments', $context)) {
            echo json_encode(['status' => 'error']);
            return;
        }

        // To delete or not to delete, that is the question.
        $annotationid = $comment->annotationid;

        $select = "annotationid = ? AND timecreated > ? AND isdeleted = ?";
        $wasanswered = $DB->record_exists_select('pdfworkspace_comments', $select, [$annotationid, $comment->timecreated, 0]);

        $tobedeletedaswell = [];
        $hideannotation = 0;

        if (!$wasanswered) {
            // But first: Check if the predecessor was already marked as deleted, too and if so, delete it completely.
            $sql = "SELECT id, isdeleted, isquestion from {pdfworkspace_comments} "
                    . "WHERE annotationid = ? AND timecreated < ? ORDER BY id DESC";
            $params = array($annotationid, $comment->timecreated);
            $predecessors = $DB->get_records_sql($sql, $params);

            foreach ($predecessors as $predecessor) {
                if ($predecessor->isdeleted != 0) {
                    $workingfine = $DB->delete_records('pdfworkspace_comments', array("id" => $predecessor->id));
                    if ($workingfine != 0) {
                        $tobedeletedaswell[] = $predecessor->id;
                        if ($predecessor->isquestion) {
                                $hideannotation = 1; // ... $annotationid;
                        }
                    }
                } else {
                    break;
                }
            }

        }

        $success = $DB->update_record('pdfworkspace_comments', array("id" => $commentid, "ishidden" => 1), $bulk = false);

        if ($success == 1) {
            return ['status' => 'success', 'hideannotation' => $hideannotation, 'wasanswered' => $wasanswered,
                'followups' => $tobedeletedaswell];
        } else {
            return ['status' => 'error'];
        }

    }
    /**
     * Function serves to redisplay a comment that had been hidden from normal participants' view.
     *
     * @param int $commentid
     * @param int $cmid
     * @return array
     */
    public static function redisplay_comment($commentid, $cmid) {

        global $DB;

        $success = $DB->update_record('pdfworkspace_comments', array("id" => $commentid, "ishidden" => 0), $bulk = false);

        if ($success == 1) {
            return ['status' => 'success'];
        } else {
            return ['status' => 'error'];
        }

    }
    /**
     * Deletes a comment.
     * If the comment is answered, it will be displayed as deleted comment.
     */
    public static function delete_comment($commentid, $cmid) {
        global $DB, $USER;
        $success = 0;
        // Retrieve comment from db (return false if it doesn't exist).
        $comment = $DB->get_record('pdfworkspace_comments', array('id' => $commentid), '*', $strictness = IGNORE_MISSING);

        if (!$comment) {
            echo json_encode(['status' => 'error']);
            return;
        }
        $context = context_module::instance($cmid);
        // Check capabilities.
        if (!has_capability('mod/pdfworkspace:deleteany', $context) &&
                !(has_capability('mod/pdfworkspace:deleteown', $context) &&($comment->userid == $USER->id))) {
            echo json_encode(['status' => 'error']);
            return;
        }

        // To delete or not to delete, that is the question.
        $annotationid = $comment->annotationid;

        $select = "annotationid = ? AND timecreated > ? AND isdeleted = ?";
        $wasanswered = $DB->record_exists_select('pdfworkspace_comments', $select, [$annotationid, $comment->timecreated, 0]);

        $tobedeletedaswell = [];
        $deleteannotation = 0;

        if ($wasanswered) { // If the comment was answered, mark it as deleted for a special display.
            $params = array("id" => $commentid, "isdeleted" => 1);
            $success = $DB->update_record('pdfworkspace_comments', $params, $bulk = false);
        } else { // If not, just delete it.
            // But first: Check if the predecessor was already marked as deleted, too and if so, delete it completely.
            $sql = "SELECT id, isdeleted, isquestion from {pdfworkspace_comments} "
                    . "WHERE annotationid = ? AND timecreated < ? ORDER BY id DESC";
            $params = array($annotationid, $comment->timecreated);
            $predecessors = $DB->get_records_sql($sql, $params);

            foreach ($predecessors as $predecessor) {
                if ($predecessor->isdeleted != 0) {
                    $workingfine = $DB->delete_records('pdfworkspace_comments', array("id" => $predecessor->id));
                    if ($workingfine != 0) {
                        $tobedeletedaswell[] = $predecessor->id;
                        if ($predecessor->isquestion) {
                            pdfworkspace_annotation::delete($annotationid, $cmid, true);
                            $deleteannotation = $annotationid;
                        }
                    }
                } else {
                    break;
                }
            }

            // If the comment is a question and has no answers, delete the annotion.
            if ($comment->isquestion) {
                pdfworkspace_annotation::delete($annotationid, $cmid, true);
                $deleteannotation = $annotationid;
            }

            $success = $DB->delete_records('pdfworkspace_comments', array("id" => $commentid));
        }
        // Delete votes to the comment.
        $DB->delete_records('pdfworkspace_votes', array("commentid" => $commentid));

        if ($success == 1) {
            return ['status' => 'success', 'wasanswered' => $wasanswered, 'followups' => $tobedeletedaswell,
                'deleteannotation' => $deleteannotation, 'isquestion' => $comment->isquestion];
        } else {
            return ['status' => 'error'];
        }
    }

    public static function update($commentid, $content, $editanypost, $context) {
        global $DB, $USER;
        $content = \mod_pdfworkspace\local\comment_content::clean($content);
        $comment = $DB->get_record('pdfworkspace_comments', ['id' => $commentid]);
        if ($comment && ( $comment->userid == $USER->id || $editanypost) && $comment->isdeleted == 0) {
            $comment->content = $content;
            $comment->timemodified = time();
            $comment->modifiedby = $USER->id;
            $time = pdfworkspace_optional_timeago($comment->timemodified);

            // Get the draftitemid and prepare the draft area.
            $draftitemid = required_param('pdfworkspace_editcomment_editoritemid', PARAM_INT);
            $options = pdfworkspace_get_editor_options($context);

            $text = file_save_draft_area_files($draftitemid, $context->id, "mod_pdfworkspace", "post",  $commentid, $options, $content, true);

            $comment->content = \mod_pdfworkspace\local\comment_content::clean($text);
            $success = $DB->update_record('pdfworkspace_comments', $comment);
        } else {
            $success = false;
        }

        if ($success) {
            $content = \mod_pdfworkspace\local\comment_content::format(
                $comment->content, (int)$comment->id, $context);
            $result = array('status' => 'success', 'timemodified' => $time, 'newContent' => $content);
            if ($comment->userid != $USER->id) {
                $result['modifiedby'] = pdfworkspace_get_username($USER->id);
            }
            return $result;
        } else {
            return ['status' => 'error'];
        }
    }

    /**
     * Inserts a vote into the db.
     * @param type $commentid
     * @return boolean
     */
    public static function insert_vote($documentid, $commentid) {

        global $DB;
        global $USER;

        // Check if voting is allowed in this pdfworkspace and if comment was already voted.
        if (!(pdfworkspace_instance::use_votes($documentid)) || (self::is_voted($commentid))) {
            return false;
        }

        // Check comment's existence.
        if (!$DB->record_exists('pdfworkspace_comments', array('id' => $commentid))) {
            return false;
        }

        // Create a new record, insert it in the table named 'votes' and return its id, which is created by autoincrement.
        $datarecord = new stdClass();
        $datarecord->commentid = $commentid;
        $datarecord->userid = $USER->id;

        $DB->insert_record('pdfworkspace_votes', $datarecord, $returnid = true);
        $countvotes = self::get_number_of_votes($commentid);
        return $countvotes;
    }

    /**
     * Inserts a subscription into the DB.
     * @param type $annotationid
     * @return boolean
     */
    public static function insert_subscription($annotationid, $context) {
        global $DB, $USER;

        // Check if subscription already exists.
        if ($DB->record_exists('pdfworkspace_subscriptions', array('annotationid' => $annotationid, 'userid' => $USER->id))) {
            return false;
        }

        $comment = $DB->get_record('pdfworkspace_comments', array('annotationid' => $annotationid, 'isquestion' => '1'));
        if (!pdfworkspace_can_see_comment($comment, $context)) {
            return false;
        }

        $datarecord = new stdClass();
        $datarecord->annotationid = $annotationid;
        $datarecord->userid = $USER->id;

        $subscriptionid = $DB->insert_record('pdfworkspace_subscriptions', $datarecord, $returnid = true);
        return $subscriptionid;
    }

    /**
     * Deletes a subscription.
     * @param type $annotationid
     * @return string
     */
    public static function delete_subscription($annotationid) {
        global $DB, $USER;
        $count = $DB->count_records('pdfworkspace_comments', array('annotationid' => $annotationid, 'isquestion' => 0));
        $success = $DB->delete_records('pdfworkspace_subscriptions', array('annotationid' => $annotationid, 'userid' => $USER->id));
        if (!empty($success)) {
            return $count;
        }
        return false;
    }

    /**
     * Marks a comment as solved. A question will be closed (or opened) and a answer will be marked as correct.
     * @param type $commentid
     * @return boolean
     */
    public static function mark_solved($commentid, $context) {
        global $DB, $USER;
        $comment = $DB->get_record('pdfworkspace_comments', ['id' => $commentid]);
        if (!$comment || $comment->isdeleted || $comment->visibility === 'private' ||
                (!empty($comment->ishidden) && !has_capability('mod/pdfworkspace:seehiddencomments', $context)) ||
                !pdfworkspace_can_see_comment($comment, $context) ||
                !$DB->record_exists('pdfworkspace_comments', ['annotationid' => $comment->annotationid,
                    'isquestion' => 1, 'askquestion' => 1, 'isdeleted' => 0])) {
            return false;
        }
        if ($comment->isquestion) {
            // If comment is question, check if the user is allowed to close all questions or if he is the questions author.
            $closeanyquestion = has_capability('mod/pdfworkspace:closeanyquestion', $context);
            $closeownquestion = has_capability('mod/pdfworkspace:closequestion', $context);
            if (!$closeanyquestion && !($closeownquestion && ($comment->userid === $USER->id ))) {
                return false;
            }
        } else {
            // If the comment is an answer.
            if (!has_capability('mod/pdfworkspace:markcorrectanswer', $context)) {
                return false;
            }
        }
        if ($comment->solved != 0) {
            $comment->solved = 0;
        } else {
            $comment->solved = $USER->id;
        }
        $success = $DB->set_field('pdfworkspace_comments', 'solved', $comment->solved, ['id' => $comment->id]);
        return $success;
    }

    public static function is_solved($commentid) {
        global $DB;
        return $DB->record_exists('pdfworkspace_comments', ['commentid' => $commentid, 'solved' => 1]);
    }

    /** The editable root controls the question flag. Removing it never erases earlier decisions. */
    public static function can_classify($comment, $context): bool {
        global $USER;
        return !empty($comment->isquestion) && empty($comment->isdeleted) && $comment->visibility !== 'private' &&
            (empty($comment->ishidden) || has_capability('mod/pdfworkspace:seehiddencomments', $context)) &&
            ((int)$comment->userid === (int)$USER->id || has_capability('mod/pdfworkspace:editanypost', $context));
    }

    /** Called under the activity write lock after document and audience checks. */
    public static function classify($comment, $context, bool $enabled): bool {
        global $DB;
        if (!self::can_classify($comment, $context) || !pdfworkspace_can_see_comment($comment, $context) ||
                $DB->record_exists('pdfworkspace_annotations', ['id' => $comment->annotationid, 'audience' => 'private'])) {
            return false;
        }
        return $DB->set_field('pdfworkspace_comments', 'askquestion', (int)$enabled, ['id' => $comment->id]);
    }

    /**
     * Returns if the user already voted a comment.
     * @param type $commentid
     * @return type
     */
    public static function is_voted($commentid) {
        global $DB, $USER;
        return $DB->record_exists('pdfworkspace_votes', array('commentid' => $commentid, 'userid' => $USER->id));
    }

    /**
     * Returns the number of votes a comment got.
     * @param type $commentid
     * @return type
     */
    public static function get_number_of_votes($commentid) {
        global $DB;
        return $DB->count_records('pdfworkspace_votes', array('commentid' => $commentid));
    }

    /**
     * Returns if the user is subscribed to a question.
     * @param type $annotationid
     * @return type
     */
    public static function is_subscribed($annotationid) {
        global $DB, $USER;
        return $DB->record_exists('pdfworkspace_subscriptions', array('annotationid' => $annotationid, 'userid' => $USER->id));
    }

    /**
     * Returns all subscribed users to a question.
     * @param type $annotationid
     * @return arry of userids as strings
     */
    public static function get_subscribed_users($annotationid) {
        global $DB;
        $select = 'annotationid = ?';
        $test = $DB->get_fieldset_select('pdfworkspace_subscriptions', 'userid', $select, array($annotationid));
        return $test;
    }

    public static function get_questions($documentid, $pagenumber, $context, $pdfdocid) {
        global $DB, $USER;
        // Keep the annotation audience separate from legacy comment visibility for the sidebar filter.
        $sql = "SELECT c.*, a.audience AS annotationaudience FROM {pdfworkspace_comments} c "
                . "JOIN {pdfworkspace_annotations} a ON a.id = c.annotationid "
                  . "WHERE c.isquestion = 1 AND a.page = :page AND a.pdfworkspaceid = :docid "
                  . "AND a.documentid = :pdfdocid";
          $questions = $DB->get_records_sql($sql,
              ['page' => $pagenumber, 'docid' => $documentid, 'pdfdocid' => $pdfdocid]);
        $ret = [];
        foreach ($questions as $question) {
            // Private Comments are only displayed for the author.

            if ( !pdfworkspace_can_see_comment($question, $context) ) {
                continue;
            }

            self::set_username($question);
            $question->clock = userdate($question->timecreated, '%H:%M');
            $question->when = userdate($question->timecreated);
            $question->answercount = pdfworkspace_count_answers($question->annotationid, $context, $hascorrect);
            if ($question->isdeleted || ($question->ishidden && !has_capability('mod/pdfworkspace:seehiddencomments', $context))) {
                $question->askquestion = $question->solved = 0;
            }
            $question->hascorrect = $hascorrect && $question->askquestion && $question->solved;
            $question->page = $pagenumber;

            $question->content = \mod_pdfworkspace\local\comment_content::question($question, $context);
            $ret[] = $question;
        }

        return $ret;
    }

    public static function get_all_questions($documentid, $context, $pdfdocid) {
        global $DB;
        // Get all questions of a page with a subselect, where all ids of annotations of one page are selected.
        $sql = "SELECT c.*, a.page, a.audience AS annotationaudience FROM {pdfworkspace_comments} c "
                  . "JOIN (SELECT * FROM {pdfworkspace_annotations} WHERE pdfworkspaceid = :docid "
                  . "AND documentid = :pdfdocid) a "
                . "ON a.id = c.annotationid WHERE isquestion = 1";
          $questions = $DB->get_records_sql($sql, ['docid' => $documentid, 'pdfdocid' => $pdfdocid]);

        $ret = [];
        foreach ($questions as $question) {
            if ( !pdfworkspace_can_see_comment($question, $context) ) {
                continue;
            }
            $question->content = \mod_pdfworkspace\local\comment_content::question($question, $context);
            $ret[$question->page][] = $question;
        }
        return $ret;
    }

    /**
     * Get all questions in an annotator where a comment contains the pattern
     * @param type $documentid
     * @param type $pattern
     */
    public static function get_questions_search($documentid, $pattern, $context, $pdfdocid) {
        global $DB;
        $ret = [];
        $i = 0;
        $sql = "SELECT c.*, a.page, a.audience AS annotationaudience FROM {pdfworkspace_comments} c "
                . "JOIN {pdfworkspace_annotations} a ON a.id = c.annotationid "
                  . "WHERE isquestion = 1 AND c.pdfworkspaceid = :docid AND a.documentid = :pdfdocid AND "
                . "annotationid IN "
               . "(SELECT annotationid FROM {pdfworkspace_comments} "
                     . "WHERE " . $DB->sql_like('content', ':pattern', false) . " AND isdeleted = 0) "
                . "ORDER BY a.page, c.id";

          $params = ['docid' => $documentid, 'pdfdocid' => $pdfdocid, 'pattern' => '%' . $pattern . '%'];
        $questions = $DB->get_records_sql($sql, $params);

        foreach ($questions as $question) {
            if (!pdfworkspace_can_see_comment($question, $context)) {
                continue;
            }

            self::set_username($question);
            $question->clock = userdate($question->timecreated, '%H:%M');
            $question->when = userdate($question->timecreated);
            $question->answercount = pdfworkspace_count_answers($question->annotationid, $context, $hascorrect);
            if ($question->isdeleted || ($question->ishidden && !has_capability('mod/pdfworkspace:seehiddencomments', $context))) {
                $question->askquestion = $question->solved = 0;
            }
            $question->hascorrect = $hascorrect && $question->askquestion && $question->solved;
            $question->content = \mod_pdfworkspace\local\comment_content::question($question, $context);
            $ret[$i] = $question;   // Without this array the order by page would get lost, because js sorts by id.
            $i++;
        }
        return $ret;
    }

}
