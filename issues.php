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

/**
 * GitHub issues list and comment posting.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');

$cmid = required_param('cmid', PARAM_INT);
$sid = required_param('sid', PARAM_INT);
$sync = optional_param('sync', 0, PARAM_BOOL);
$action = optional_param('action', '', PARAM_ALPHA);

$cm = get_coursemodule_from_id('assign', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$context = context_module::instance($cm->id);

require_login($course, false, $cm);
require_capability('assignsubmission/gitrepo:viewcommits', $context);

$repo = $DB->get_record('assignsubmission_gitrepo', ['submission' => $sid], '*', MUST_EXIST);
if ($repo->platform !== 'github') {
    throw new moodle_exception('issuesgithubonly', 'assignsubmission_gitrepo');
}

$submission = $DB->get_record('assign_submission', ['id' => $sid], '*', MUST_EXIST);

if ((int) $submission->userid !== (int) $USER->id) {
    require_capability('assignsubmission/gitrepo:viewall', $context);
}

// Optional: sync issues from GitHub.
if ($sync) {
    require_capability('assignsubmission/gitrepo:sync', $context);
    $manager = new \assignsubmission_gitrepo\repository_manager();
    $syncresult = $manager->sync_github_issues($repo);
    if (!empty($syncresult['success'])) {
        redirect(
            new moodle_url('/mod/assign/submission/gitrepo/issues.php', ['cmid' => $cmid, 'sid' => $sid]),
            get_string('issuessyncedmsg', 'assignsubmission_gitrepo', $syncresult['issues_synced'] ?? 0),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    redirect(
        new moodle_url('/mod/assign/submission/gitrepo/issues.php', ['cmid' => $cmid, 'sid' => $sid]),
        get_string('syncerror', 'assignsubmission_gitrepo', $syncresult['error'] ?? ''),
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

// Post comment to GitHub issue.
if ($action === 'comment' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    require_capability('assignsubmission/gitrepo:commentissue', $context);

    $issueid = required_param('issueid', PARAM_INT);
    $body = required_param('body', PARAM_RAW);
    $body = trim($body);
    if ($body === '') {
        throw new moodle_exception('emptycomment', 'assignsubmission_gitrepo');
    }

    $issue = $DB->get_record('assignsubmission_gitrepo_issues', [
        'id' => $issueid,
        'repoid' => $repo->id,
    ], '*', MUST_EXIST);

    $manager = new \assignsubmission_gitrepo\repository_manager();
    $token = $manager->get_decrypted_access_token((int) $USER->id, 'github');
    if (!$token) {
        $token = $manager->get_decrypted_access_token((int) $repo->userid, 'github');
    }
    if (!$token) {
        throw new moodle_exception('oauthrequired', 'assignsubmission_gitrepo', '', 'GitHub');
    }

    $service = new \assignsubmission_gitrepo\service\github_service();
    $result = $service->create_issue_comment(
        $token,
        $repo->repo_owner,
        $repo->repo_name,
        (int) $issue->issue_number,
        $body
    );

    $rec = new stdClass();
    $rec->issueid = $issue->id;
    $rec->userid = $USER->id;
    $rec->body = $body;
    $rec->github_comment_id = (string) ($result['id'] ?? '');
    $rec->timecreated = time();
    $DB->insert_record('assignsubmission_gitrepo_issue_comments', $rec);

    redirect(
        new moodle_url('/mod/assign/submission/gitrepo/issues.php', ['cmid' => $cmid, 'sid' => $sid]),
        get_string('issuecommentposted', 'assignsubmission_gitrepo'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$PAGE->set_url('/mod/assign/submission/gitrepo/issues.php', ['cmid' => $cmid, 'sid' => $sid]);
$PAGE->set_context($context);
$PAGE->set_title(get_string('githubissues', 'assignsubmission_gitrepo'));
$PAGE->set_heading($course->fullname);
$PAGE->set_pagelayout('standard');
$PAGE->navbar->add(get_string('githubissues', 'assignsubmission_gitrepo'));

$issues = $DB->get_records('assignsubmission_gitrepo_issues', ['repoid' => $repo->id], 'github_updated_at DESC');

$canSync = has_capability('assignsubmission/gitrepo:sync', $context);
$canComment = has_capability('assignsubmission/gitrepo:commentissue', $context);

$formAction = (new moodle_url('/mod/assign/submission/gitrepo/issues.php', [
    'cmid' => $cmid,
    'sid' => $sid,
]))->out(false);

$formatted = [];
foreach ($issues as $issue) {
    $row = clone $issue;
    $row->can_comment = $canComment;
    $row->form_action = $formAction;
    $row->sesskey = sesskey();
    $row->platform_name = 'GitHub';
    $row->title = format_string($issue->title);
    $bodytext = $issue->body ?? '';
    $row->body_short = $bodytext !== ''
        ? shorten_text(format_text($bodytext, FORMAT_MOODLE), 400)
        : '';
    $row->state_label = $issue->state === 'closed'
        ? get_string('issuestate_closed', 'assignsubmission_gitrepo')
        : get_string('issuestate_open', 'assignsubmission_gitrepo');
    $row->updated = $issue->github_updated_at
        ? userdate($issue->github_updated_at, get_string('strftimedatetime', 'langconfig'))
        : '';
    $formatted[] = $row;
}

$syncUrl = new moodle_url('/mod/assign/submission/gitrepo/issues.php', [
    'cmid' => $cmid,
    'sid' => $sid,
    'sync' => 1,
    'sesskey' => sesskey(),
]);

$data = [
    'repo' => $repo,
    'issues' => array_values($formatted),
    'has_issues' => !empty($formatted),
    'can_sync' => $canSync,
    'sync_url' => $syncUrl->out(false),
];

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('githubissues', 'assignsubmission_gitrepo'));
echo $OUTPUT->render_from_template('assignsubmission_gitrepo/github_issues', $data);
echo $OUTPUT->footer();
