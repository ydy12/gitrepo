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
 * Scheduled task to process due/cutoff repository snapshots.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class process_snapshots extends \core\task\scheduled_task {

    /**
     * Get the name of this task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_process_snapshots', 'assignsubmission_gitrepo');
    }

    /**
     * Execute snapshot processing task.
     *
     * @return void
     */
    public function execute(): void {
        global $DB;

        $starttime = time();
        mtrace('Checking pending repository source snapshots (due / cutoff)...');

        $sql = "SELECT gr.*, a.duedate, a.cutoffdate, gc.auto_sync
                FROM {assignsubmission_gitrepo} gr
                JOIN {assign} a ON a.id = gr.assignment
                LEFT JOIN {assignsubmission_gitrepo_config} gc ON gc.assignment = gr.assignment";

        $repos = $DB->get_records_sql($sql);
        $now = time();
        $manager = new repository_manager();

        foreach ($repos as $repo) {
            if ((time() - $starttime) > 600) {
                mtrace('Task timeout reached during snapshots, stopping...');
                break;
            }

            // Missing config row should behave like plugin default (auto sync enabled).
            if (isset($repo->auto_sync) && (int) $repo->auto_sync === 0) {
                continue;
            }

            $dued = (int) ($repo->duedate ?? 0);
            $cut = (int) ($repo->cutoffdate ?? 0);
            $duesnapshotstale = ((int) ($repo->snapshot_time ?? 0) < $dued);
            $cutoffsnapshotstale = ((int) ($repo->snapshot_cutoff_time ?? 0) < $cut);

            if ($dued > 0 && $now >= $dued &&
                    (empty($repo->snapshot_path) || !is_dir((string) $repo->snapshot_path) || $duesnapshotstale)) {
                mtrace("Snapshot (due): {$repo->repo_owner}/{$repo->repo_name}");
                $snapshot = $manager->create_repo_snapshot($repo, 'due');
                if (!empty($snapshot['success']) && empty($snapshot['skipped'])) {
                    mtrace("  Saved: {$snapshot['path']}");
                } else if (!empty($snapshot['skipped'])) {
                    mtrace('  Skipped (already exists).');
                } else {
                    mtrace('  Failed: ' . ($snapshot['error'] ?? 'Unknown error'));
                }
                $repo = $DB->get_record('assignsubmission_gitrepo', ['id' => $repo->id]);
            }

            if (!$repo) {
                continue;
            }

            if ($cut > 0 && $now >= $cut &&
                    (empty($repo->snapshot_cutoff_path) || !is_dir((string) $repo->snapshot_cutoff_path) || $cutoffsnapshotstale)) {
                if ($dued > 0 && $cut > 0 && $dued === $cut) {
                    continue;
                }
                mtrace("Snapshot (cutoff): {$repo->repo_owner}/{$repo->repo_name}");
                $snapshot = $manager->create_repo_snapshot($repo, 'cutoff');
                if (!empty($snapshot['success']) && empty($snapshot['skipped'])) {
                    mtrace("  Saved: {$snapshot['path']}");
                } else if (!empty($snapshot['skipped'])) {
                    mtrace('  Skipped (already exists or same as due date).');
                } else {
                    mtrace('  Failed: ' . ($snapshot['error'] ?? 'Unknown error'));
                }
            }
        }
    }
}
