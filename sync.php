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
 * Manual sync handler for Git repositories.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');

// Get parameters.
$cmid = required_param('cmid', PARAM_INT);
$submissionid = required_param('sid', PARAM_INT);
$sesskey = required_param('sesskey', PARAM_RAW);
$returnurlparam = optional_param('returnurl', '', PARAM_LOCALURL);
$ajax = optional_param('ajax', 0, PARAM_BOOL);

// Validate sesskey.
require_sesskey();

// Get course module and context.
$cm = get_coursemodule_from_id('assign', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$context = context_module::instance($cm->id);

// Require login and capability.
require_login($course, false, $cm);
require_capability('assignsubmission/gitrepo:sync', $context);

// Get the assignment.
$assign = new assign($context, $cm, $course);

// Get the submission.
$submission = $DB->get_record('assign_submission', ['id' => $submissionid], '*', MUST_EXIST);

// Get the repository record.
$repo = $DB->get_record('assignsubmission_gitrepo', ['submission' => $submissionid]);

if (!$repo) {
    redirect(
        new moodle_url('/mod/assign/view.php', ['id' => $cmid, 'action' => 'grading']),
        get_string('reponotfound', 'assignsubmission_gitrepo'),
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

// Perform the sync.
$success = false;
$message = '';

try {
    $manager = new \assignsubmission_gitrepo\repository_manager();
    $result = $manager->sync_repository($repo, [
        'max_commits' => 100,
        'timeout' => get_config('assignsubmission_gitrepo', 'sync_timeout') ?: 60,
    ]);

    if (!$result['success']) {
        throw new moodle_exception('syncerror', 'assignsubmission_gitrepo', '', $result['error'] ?? '');
    }

    // Update repository record.
    $repo->sync_status = 'success';
    $repo->last_synced = time();
    $repo->sync_error = null;
    if (!empty($result['last_commit'])) {
        $repo->last_commit_hash = $result['last_commit'];
    }
    $repo->timemodified = time();
    $DB->update_record('assignsubmission_gitrepo', $repo);

    $success = true;
    $newCommits = (int) ($result['commits_synced'] ?? 0);
    $message = get_string('syncstatus_success', 'assignsubmission_gitrepo') .
               " ({$newCommits} " . get_string('commits', 'assignsubmission_gitrepo') . ")";

    if ($repo->platform === 'github') {
        $issuesResult = $manager->sync_github_issues($repo);
        if (!empty($issuesResult['success'])) {
            $icount = (int) ($issuesResult['issues_synced'] ?? 0);
            $message .= ' ' . get_string('issuessyncedmsg', 'assignsubmission_gitrepo', $icount);
        }
    }

    // After due / cutoff, clone remote source once per phase (same as scheduled task).
    $assignrec = $DB->get_record('assign', ['id' => $cm->instance], 'id,duedate,cutoffdate');
    $repo = $DB->get_record('assignsubmission_gitrepo', ['id' => $repo->id]);
    $now = time();
    if ($assignrec) {
        $dued = (int) ($assignrec->duedate ?? 0);
        $cut = (int) ($assignrec->cutoffdate ?? 0);
        $duesnapshotstale = ((int) ($repo->snapshot_time ?? 0) < $dued);
        $cutoffsnapshotstale = ((int) ($repo->snapshot_cutoff_time ?? 0) < $cut);
        if ($dued > 0 && $now >= $dued &&
                (empty($repo->snapshot_path) || !is_dir((string) $repo->snapshot_path) || $duesnapshotstale)) {
            $snapshot = $manager->create_repo_snapshot($repo, 'due');
            if (!empty($snapshot['success']) && empty($snapshot['skipped'])) {
                $message .= ' ' . get_string('snapshotsaveddue', 'assignsubmission_gitrepo');
            }
            $repo = $DB->get_record('assignsubmission_gitrepo', ['id' => $repo->id]);
        }
        if ($cut > 0 && $now >= $cut &&
                (empty($repo->snapshot_cutoff_path) || !is_dir((string) $repo->snapshot_cutoff_path) || $cutoffsnapshotstale)) {
            if (!($dued > 0 && $cut > 0 && $dued === $cut)) {
                $snapshot = $manager->create_repo_snapshot($repo, 'cutoff');
                if (!empty($snapshot['success']) && empty($snapshot['skipped'])) {
                    $message .= ' ' . get_string('snapshotsavedcutoff', 'assignsubmission_gitrepo');
                }
            }
        }
    }

} catch (Exception $e) {
    // Update repository with error status.
    $repo->sync_status = 'failed';
    $repo->sync_error = $e->getMessage();
    $repo->timemodified = time();
    $DB->update_record('assignsubmission_gitrepo', $repo);

    $message = get_string('syncerror', 'assignsubmission_gitrepo', $e->getMessage());
}

if ($ajax) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => $success,
        'message' => $message,
    ]);
    die();
}

// Determine return URL (prefer caller page).
if (!empty($returnurlparam)) {
    $returnUrl = new moodle_url($returnurlparam);
} else {
    $returnUrl = new moodle_url('/mod/assign/view.php', ['id' => $cmid]);
}

// Redirect with message.
redirect(
    $returnUrl,
    $message,
    null,
    $success ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_ERROR
);

