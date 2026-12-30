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
 * PDF Workspace multi document test.
 *
 * @package   mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_pdfworkspace;

defined('MOODLE_INTERNAL') || die();
global $CFG;

require_once($CFG->dirroot . '/mod/pdfworkspace/locallib.php');
require_once($CFG->dirroot . '/mod/pdfworkspace/model/comment.class.php');

class multi_document_test extends \advanced_testcase {
    /** Dashboard and recent replies respect document, author, status and visibility boundaries. */
    public function test_overview_triage_and_recent_replies(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('pdfworkspace', ['course' => $course->id]);
        $context = \context_module::instance($activity->cmid);
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $learner = $generator->create_and_enrol($course, 'student');
        $peer = $generator->create_and_enrol($course, 'student');
        $documents = [];
        foreach (['first.pdf', 'second.pdf'] as $filename) {
            $file = get_file_storage()->create_file_from_string([
                'contextid' => $context->id, 'component' => 'mod_pdfworkspace', 'filearea' => 'content',
                'itemid' => 0, 'filepath' => '/', 'filename' => $filename,
            ], '%PDF-1.4 ' . $filename);
        }
        $documents = pdfworkspace_get_documents($activity->id, $context->id);
        [$first, $second] = array_keys($documents);
        $type = $DB->get_field('pdfworkspace_annotationtypes', 'id', ['name' => 'pin'], MUST_EXIST);
        $now = time();
        $thread = static function($document, $page, $author, $audience = 'public', $state = []) use ($DB, $activity, $type, $now) {
            $annotation = $DB->insert_record('pdfworkspace_annotations', [
                'pdfworkspaceid' => $activity->id, 'documentid' => $document, 'page' => $page,
                'userid' => $author, 'annotationtypeid' => $type, 'data' => '{}', 'audience' => $audience,
                'timecreated' => $now - WEEKSECS * 2,
            ]);
            $DB->insert_record('pdfworkspace_comments', $state + [
                'pdfworkspaceid' => $activity->id, 'annotationid' => $annotation, 'userid' => $author,
                'content' => 'Question', 'isquestion' => 1, 'askquestion' => (int)($audience !== 'private'), 'visibility' => $audience,
                'timecreated' => $now - WEEKSECS * 2, 'timemodified' => $now,
            ]);
            return $annotation;
        };
        $reply = static function($annotation, $author, $created, $state = []) use ($DB, $activity, $now) {
            return $DB->insert_record('pdfworkspace_comments', $state + [
                'pdfworkspaceid' => $activity->id, 'annotationid' => $annotation, 'userid' => $author,
                'content' => 'Reply', 'isquestion' => 0, 'visibility' => 'public',
                'timecreated' => $created, 'timemodified' => $now,
            ]);
        };

        $note = $thread($first, 6, $learner->id, 'public', ['askquestion' => 0]);
        $entry = $DB->get_record('pdfworkspace_comments', ['annotationid' => $note], '*', MUST_EXIST);
        $this->setUser($peer);
        $this->assertFalse(\pdfworkspace_comment::classify($entry, $context, true));
        $this->setUser($learner);
        $this->assertFalse(\pdfworkspace_comment::mark_solved($entry->id, $context));
        $this->assertTrue(\pdfworkspace_comment::classify($entry, $context, true));
        $this->assertArrayHasKey($note, pdfworkspace_load_overview_questions($activity->id, $context, 2));
        $this->assertTrue(\pdfworkspace_comment::classify($entry, $context, false));
        $this->assertArrayNotHasKey($note, pdfworkspace_load_overview_questions($activity->id, $context, 2));
        $this->assertCount(1, \pdfworkspace_comment::get_questions($activity->id, 6, $context, $first));
        $entry->visibility = 'private';
        $this->assertFalse(\pdfworkspace_comment::classify($entry, $context, true));

        $answered = $thread($first, 7, $learner->id, 'protected');
        $unanswered = $thread($first, 7, $peer->id);
        $otherpdf = $thread($second, 7, $learner->id);
        $thread($second, 7, $peer->id, 'private');
        $thread($second, 7, $peer->id, 'public', ['ishidden' => 1]);
        $thread($second, 7, $peer->id, 'public', ['isdeleted' => 1]);
        $closed = $thread($second, 9, $peer->id, 'public', ['solved' => $teacher->id]);
        $recent = $reply($answered, $teacher->id, $now - 10);
        $earlier = $reply($answered, $teacher->id, $now - 60);
        $reply($answered, $teacher->id, $now - WEEKSECS - 120);
        $reply($answered, $learner->id, $now - 5);
        $reply($answered, $teacher->id, $now - 4, ['ishidden' => 1, 'solved' => $teacher->id]);
        $reply($answered, $teacher->id, $now - 3, ['isdeleted' => 1]);
        $reply($unanswered, $teacher->id, $now - 2, ['visibility' => 'private', 'userid' => $peer->id]);
        $reply($otherpdf, $teacher->id, $now - 1, ['ishidden' => 1]);
        $reply($closed, $teacher->id, $now);

        $this->setUser($teacher);
        $questions = pdfworkspace_load_overview_questions($activity->id, $context, 2);
        $dashboard = pdfworkspace_question_dashboard($questions, $documents, $context, 5, 0, 0, 0);
        $this->assertSame(2, $dashboard['unanswered']);
        $this->assertTrue($questions[$unanswered]->dashboardunanswered);
        $this->assertTrue($questions[$otherpdf]->dashboardunanswered);
        $this->assertCount(1, $dashboard['pages']);
        $this->assertSame($documents[$first]->filename, $dashboard['pages'][0]['title']);
        $this->assertStringContainsString('pdfpagefilter=7', $dashboard['pages'][0]['url']);
        $this->assertStringContainsString('questionfilter=3', $dashboard['unansweredurl']);

        $this->setUser($learner);
        $threadrows = \pdfworkspace_comment::read($activity->id, $answered, $context);
        $this->assertNotEmpty($threadrows);
        $this->assertEmpty(array_filter(array_column($threadrows, 'solved')));
        $answers = pdfworkspace_get_answers_for_this_user($activity->id, $context, 2, $first);
        $this->assertEquals([$recent, $earlier], array_column($answers, 'answerid'));
        $this->assertSame([], pdfworkspace_get_answers_for_this_user($activity->id, $context, 2, $second));
    }

    public function test_annotations_and_questions_stay_on_their_pdf(): void {
        global $DB, $USER, $CFG, $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module('pdfworkspace', ['course' => $course->id]);
        $context = \context_module::instance($activity->cmid);
        $PAGE->set_course($course);
        $cm = get_coursemodule_from_id('pdfworkspace', $activity->cmid);
        $PAGE->set_cm($cm, $course);
        $PAGE->set_context($context);
        $PAGE->set_url(new \moodle_url('/mod/pdfworkspace/view.php', ['id' => $cm->id]));
        $storage = get_file_storage();
        foreach (['first.pdf', 'second.pdf'] as $name) {
            $storage->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'mod_pdfworkspace',
                'filearea' => 'content',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => $name,
            ], '%PDF-1.4 ' . $name);
        }
        $documents = array_values(pdfworkspace_get_documents($activity->id, $context->id));
        $this->assertCount(2, $documents);
        $typeid = $DB->get_field('pdfworkspace_annotationtypes', 'id', ['name' => 'pin'], MUST_EXIST);
        foreach ($documents as $document) {
            $annotationid = $DB->insert_record('pdfworkspace_annotations', (object)[
                'pdfworkspaceid' => $activity->id,
                'documentid' => $document->id,
                'page' => 1,
                'userid' => $USER->id,
                'annotationtypeid' => $typeid,
                'data' => '{}',
                'audience' => 'public',
                'timecreated' => time(),
            ]);
            $questionid = $DB->insert_record('pdfworkspace_comments', (object)[
                'pdfworkspaceid' => $activity->id,
                'annotationid' => $annotationid,
                'userid' => $USER->id,
                'content' => $document->filename,
                'timecreated' => time(),
                'timemodified' => time(),
                'visibility' => 'public',
                'isquestion' => 1, 'askquestion' => 1,
            ]);
            $answerid = $DB->insert_record('pdfworkspace_comments', (object)[
                'pdfworkspaceid' => $activity->id, 'annotationid' => $annotationid,
                'userid' => $USER->id, 'content' => 'Reply for ' . $document->filename,
                'timecreated' => time() + 1, 'timemodified' => time() + 1,
                'visibility' => 'public', 'isquestion' => 0,
            ]);
            $DB->insert_record('pdfworkspace_reports', (object)[
                'pdfworkspaceid' => $activity->id, 'courseid' => $course->id, 'commentid' => $answerid,
                'userid' => $USER->id, 'message' => 'Synthetic report', 'timecreated' => time(),
            ]);
        }
        foreach ($documents as $document) {
            $questions = \pdfworkspace_comment::get_questions($activity->id, 1, $context, $document->id);
            $this->assertCount(1, $questions);
            $this->assertSame($document->filename, reset($questions)->content);
        }
        $this->assertSame($documents[0]->filename,
            pdfworkspace_validate_draft_documents($activity->id, $context->id, []));

        // Render every populated overview; test actual href values, not just URL strings.
        require_once($CFG->dirroot . '/mod/pdfworkspace/model/overviewtable.php');
        $url = new \moodle_url('/mod/pdfworkspace/view.php', ['id' => $cm->id, 'action' => 'overview']);
        $questions = pdfworkspace_get_questions($activity->id, $context, 2);
        $answers = pdfworkspace_get_answers_for_this_user($activity->id, $context, 0);
        $posts = pdfworkspace_get_posts_by_this_user($activity->id, $context);
        $reports = pdfworkspace_get_reports($activity->id, $context, 2);
        $this->assertCount(2, $questions);
        $this->assertCount(2, $answers);
        $this->assertCount(4, $posts);
        $this->assertCount(2, $reports);
        $rows = [
            [new \questionstable($url, false, true), $questions,
                fn($table, $row) => pdfworkspace_questionstable_add_row($course->id, $table, $row, [], false)],
            [new \answerstable($url), $answers,
                fn($table, $row) => pdfworkspace_answerstable_add_row($course->id, $table, $row, $cm->id, 0, 5, 0, $context)],
            [new \userspoststable($url, true), $posts,
                fn($table, $row) => pdfworkspace_userspoststable_add_row($table, $row)],
            [new \reportstable($url), $reports,
                fn($table, $row) => pdfworkspace_reportstable_add_row($course->id, $table, $row, $cm->id, 5, 2, 0, $context)],
        ];
        foreach ($rows as [$table, $entries, $render]) {
            $table->setup();
            ob_start();
            foreach ($entries as $entry) {
                $render($table, $entry);
            }
            $table->finish_html();
            $html = ob_get_clean();
            $this->assertStringNotContainsString('&amp;amp;', $html);
            $dom = new \DOMDocument();
            $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($dom);
            $links = $xpath->query('//tbody//a[contains(@href, "annoid=")]');
            $this->assertGreaterThan(0, $links->length);
            $this->assertStringContainsString('pdfworkspace-col-document',
                $xpath->query('//thead//th')->item(0)->getAttribute('class'));
            foreach ($links as $link) {
                parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY), $params);
                $comment = $DB->get_record('pdfworkspace_comments', ['id' => $params['commid']], '*', MUST_EXIST);
                $annotation = $DB->get_record('pdfworkspace_annotations', ['id' => $params['annoid']], '*', MUST_EXIST);
                $this->assertEquals($annotation->id, $comment->annotationid);
                $this->assertEquals($annotation->documentid, $params['doc']);
                $this->assertEquals($annotation->page, $params['page']);
                $this->assertEquals($cm->id, $params['id']);
            }
        }
        $preview = pdfworkspace_overview_preview('<p>Quotes &quot; &amp; <strong>bold</strong></p>', $url);
        $this->assertStringNotContainsString('<strong>', $preview);
        $this->assertStringContainsString('title="Quotes &quot; &amp; BOLD"', $preview);
    }
}
