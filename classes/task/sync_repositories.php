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

namespace assignsubmission_gitrepo\task;

defined('MOODLE_INTERNAL') || die();

use assignsubmission_gitrepo\repository_manager;

/**
 * Scheduled task to sync Git repositories.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_repositories extends \core\task\scheduled_task {

    /**
     * Get the name of this task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_sync_repositories', 'assignsubmission_gitrepo');
    }

    /**
     * Execute the task.
     *
     * @return void
     */
    public function execute(): void {
        global $DB;

        $startTime = time();
        mtrace('Starting Git repository synchronization...');

        // Get sync configuration.
        $syncInterval = get_config('assignsubmission_gitrepo', 'sync_interval') ?: 1800;
        $maxCommits = get_config('assignsubmission_gitrepo', 'max_commits') ?: 100;
        $syncTimeout = get_config('assignsubmission_gitrepo', 'sync_timeout') ?: 60;

        // Get repositories that need syncing.
        $cutoffTime = $startTime - $syncInterval;

        // Use COALESCE for cross-database compatibility (MySQL doesn't support NULLS FIRST).
        $sql = "SELECT gr.*, c.shortname as coursename, a.name as assignmentname, a.duedate
                FROM {assignsubmission_gitrepo} gr
                JOIN {assign} a ON a.id = gr.assignment
                JOIN {course} c ON c.id = a.course
                JOIN {assignsubmission_gitrepo_config} gc ON gc.assignment = gr.assignment
                WHERE gc.auto_sync = 1
                  AND (gr.last_synced IS NULL OR gr.last_synced < ?)
                  AND gr.sync_status != 'syncing'
                ORDER BY COALESCE(gr.last_synced, 0) ASC";

        $repositories = $DB->get_records_sql($sql, [$cutoffTime]);

        $total = count($repositories);
        mtrace("Found {$total} repositories to sync.");

        $manager = new repository_manager();
        $synced = 0;
        $failed = 0;

        foreach ($repositories as $repo) {
            // Check if we've exceeded the overall task timeout (10 minutes).
            if ((time() - $startTime) > 600) {
                mtrace('Task timeout reached, stopping...');
                break;
            }

            mtrace("Syncing: {$repo->coursename} / {$repo->assignmentname} - {$repo->repo_owner}/{$repo->repo_name}");

            try {
                // Mark as syncing.
                $DB->set_field('assignsubmission_gitrepo', 'sync_status', 'syncing', ['id' => $repo->id]);

                // Perform sync.
                $result = $manager->sync_repository($repo, [
                    'max_commits' => $maxCommits,
                    'timeout' => $syncTimeout,
                ]);

                if ($result['success']) {
                    // Update sync status.
                    $DB->update_record('assignsubmission_gitrepo', (object) [
                        'id' => $repo->id,
                        'last_synced' => time(),
                        'last_commit_hash' => $result['last_commit'] ?? $repo->last_commit_hash,
                        'sync_status' => 'success',
                        'sync_error' => null,
                        'timemodified' => time(),
                    ]);

                    $synced++;
                    $commitCount = $result['commits_synced'] ?? 0;
                    mtrace("  Success: {$commitCount} new commits synced.");
                    if ($repo->platform === 'github') {
                        $issuesResult = $manager->sync_github_issues($repo);
                        if (!empty($issuesResult['success'])) {
                            $ic = (int) ($issuesResult['issues_synced'] ?? 0);
                            mtrace("  GitHub issues synced: {$ic} rows.");
                        }
                    }
                } else {
                    throw new \Exception($result['error'] ?? 'Unknown error');
                }

            } catch (\Throwable $e) {
                // Mark as failed.
                $DB->update_record('assignsubmission_gitrepo', (object) [
                    'id' => $repo->id,
                    'sync_status' => 'failed',
                    'sync_error' => substr($e->getMessage(), 0, 1000),
                    'timemodified' => time(),
                ]);

                $failed++;
                mtrace("  Failed: " . $e->getMessage());
            }
        }

        $duration = time() - $startTime;
        mtrace("Synchronization complete: {$synced} synced, {$failed} failed, {$duration}s elapsed.");
    }
}
