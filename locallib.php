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
 * Git repository submission plugin.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/assign/submissionplugin.php');

/**
 * Git repository submission plugin class.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign_submission_gitrepo extends assign_submission_plugin {

    /** @var string Platform: GitHub */
    const PLATFORM_GITHUB = 'github';

    /** @var string Sync status: pending */
    const SYNC_STATUS_PENDING = 'pending';

    /** @var string Sync status: syncing */
    const SYNC_STATUS_SYNCING = 'syncing';

    /** @var string Sync status: success */
    const SYNC_STATUS_SUCCESS = 'success';

    /** @var string Sync status: failed */
    const SYNC_STATUS_FAILED = 'failed';

    /**
     * Get the name of this plugin.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('pluginname', 'assignsubmission_gitrepo');
    }

    /**
     * Get the settings for this plugin.
     *
     * @param MoodleQuickForm $mform The form to add elements to
     * @return void
     */
    public function get_settings(MoodleQuickForm $mform): void {
        // Allowed platforms setting.
        $platforms = [
            self::PLATFORM_GITHUB => get_string('platform_github', 'assignsubmission_gitrepo'),
        ];

        $mform->addElement(
            'select',
            'assignsubmission_gitrepo_platforms',
            get_string('allowedplatforms', 'assignsubmission_gitrepo'),
            $platforms,
            ['multiple' => true]
        );
        $mform->setDefault('assignsubmission_gitrepo_platforms', array_keys($platforms));
        $mform->hideIf('assignsubmission_gitrepo_platforms', 'assignsubmission_gitrepo_enabled', 'notchecked');

        // Required branch setting.
        $mform->addElement(
            'text',
            'assignsubmission_gitrepo_branch',
            get_string('requiredbranch', 'assignsubmission_gitrepo')
        );
        $mform->setType('assignsubmission_gitrepo_branch', PARAM_TEXT);
        $mform->setDefault('assignsubmission_gitrepo_branch', '');
        $mform->addHelpButton('assignsubmission_gitrepo_branch', 'requiredbranch', 'assignsubmission_gitrepo');
        $mform->hideIf('assignsubmission_gitrepo_branch', 'assignsubmission_gitrepo_enabled', 'notchecked');

        // Minimum commits requirement.
        $mform->addElement(
            'text',
            'assignsubmission_gitrepo_mincommits',
            get_string('mincommits', 'assignsubmission_gitrepo')
        );
        $mform->setType('assignsubmission_gitrepo_mincommits', PARAM_INT);
        $mform->setDefault('assignsubmission_gitrepo_mincommits', 0);
        $mform->addHelpButton('assignsubmission_gitrepo_mincommits', 'mincommits', 'assignsubmission_gitrepo');
        $mform->hideIf('assignsubmission_gitrepo_mincommits', 'assignsubmission_gitrepo_enabled', 'notchecked');

        // Check deadline commits.
        $mform->addElement(
            'advcheckbox',
            'assignsubmission_gitrepo_deadlinecheck',
            get_string('deadlinecheck', 'assignsubmission_gitrepo')
        );
        $mform->setDefault('assignsubmission_gitrepo_deadlinecheck', 1);
        $mform->addHelpButton('assignsubmission_gitrepo_deadlinecheck', 'deadlinecheck', 'assignsubmission_gitrepo');
        $mform->hideIf('assignsubmission_gitrepo_deadlinecheck', 'assignsubmission_gitrepo_enabled', 'notchecked');

        // Auto sync.
        $mform->addElement(
            'advcheckbox',
            'assignsubmission_gitrepo_autosync',
            get_string('autosync', 'assignsubmission_gitrepo')
        );
        $mform->setDefault('assignsubmission_gitrepo_autosync', 1);
        $mform->addHelpButton('assignsubmission_gitrepo_autosync', 'autosync', 'assignsubmission_gitrepo');
        $mform->hideIf('assignsubmission_gitrepo_autosync', 'assignsubmission_gitrepo_enabled', 'notchecked');
    }

    /**
     * Save the settings for this plugin.
     *
     * @param stdClass $data The form data
     * @return bool
     */
    public function save_settings(stdClass $data): bool {
        global $DB;

        $assignmentid = $this->assignment->get_instance()->id;

        // Prepare config record.
        $config = new stdClass();
        $config->assignment = $assignmentid;

        // Handle platforms array.
        if (!empty($data->assignsubmission_gitrepo_platforms)) {
            if (is_array($data->assignsubmission_gitrepo_platforms)) {
                $config->allowed_platforms = implode(',', $data->assignsubmission_gitrepo_platforms);
            } else {
                $config->allowed_platforms = $data->assignsubmission_gitrepo_platforms;
            }
        } else {
            $config->allowed_platforms = self::PLATFORM_GITHUB;
        }

        $config->required_branch = $data->assignsubmission_gitrepo_branch ?? '';
        $config->require_commits = (int) ($data->assignsubmission_gitrepo_mincommits ?? 0);
        $config->deadline_check = (int) ($data->assignsubmission_gitrepo_deadlinecheck ?? 1);
        $config->auto_sync = (int) ($data->assignsubmission_gitrepo_autosync ?? 1);

        // Check if config already exists.
        $existing = $DB->get_record('assignsubmission_gitrepo_config', ['assignment' => $assignmentid]);

        if ($existing) {
            $config->id = $existing->id;
            $DB->update_record('assignsubmission_gitrepo_config', $config);
        } else {
            $DB->insert_record('assignsubmission_gitrepo_config', $config);
        }

        return true;
    }

    /**
     * Get form elements for the submission form.
     *
     * @param mixed $submission The submission object
     * @param MoodleQuickForm $mform The form
     * @param stdClass $data The form data
     * @return bool
     */
    public function get_form_elements($submission, MoodleQuickForm $mform, stdClass $data): bool {
        global $USER, $OUTPUT;

        $assignmentid = $this->assignment->get_instance()->id;

        // Get allowed platforms.
        $config = $this->get_gitrepo_config();
        $allowedPlatforms = $this->get_allowed_platforms($config);

        // Platform selection header.
        $mform->addElement('header', 'gitrepoheader', get_string('gitreposubmission', 'assignsubmission_gitrepo'));

        // Show OAuth status for each platform.
        $oauthStatuses = $this->get_oauth_statuses($USER->id, $allowedPlatforms);

        // Platform selection.
        $platformOptions = [];
        foreach ($allowedPlatforms as $platform) {
            $platformOptions[$platform] = get_string('platform_' . $platform, 'assignsubmission_gitrepo');
        }

        $mform->addElement(
            'select',
            'gitrepo_platform',
            get_string('selectplatform', 'assignsubmission_gitrepo'),
            $platformOptions
        );
        $mform->addRule('gitrepo_platform', get_string('required'), 'required', null, 'client');

        // OAuth connect buttons.
        foreach ($allowedPlatforms as $platform) {
            $connected = !empty($oauthStatuses[$platform]);
            $statusHtml = $this->render_oauth_status($platform, $connected);
            $mform->addElement('html', $statusHtml);
        }

        // Repository URL input.
        $mform->addElement(
            'text',
            'gitrepo_url',
            get_string('repositoryurl', 'assignsubmission_gitrepo'),
            ['size' => 60]
        );
        // Keep raw text so common inputs like "github.com/owner/repo" are not
        // discarded by PARAM_URL before plugin-side normalization.
        $mform->setType('gitrepo_url', PARAM_RAW_TRIMMED);
        $mform->addRule('gitrepo_url', get_string('required'), 'required', null, 'client');
        $mform->addHelpButton('gitrepo_url', 'repositoryurl', 'assignsubmission_gitrepo');

        // Branch selection.
        $mform->addElement(
            'text',
            'gitrepo_branch',
            get_string('branch', 'assignsubmission_gitrepo')
        );
        $mform->setType('gitrepo_branch', PARAM_TEXT);
        $mform->setDefault('gitrepo_branch', 'main');
        $mform->addHelpButton('gitrepo_branch', 'branch', 'assignsubmission_gitrepo');

        // Required branch hint.
        if (!empty($config->required_branch)) {
            $mform->addElement(
                'static',
                'gitrepo_branch_hint',
                '',
                get_string('requiredbranch_hint', 'assignsubmission_gitrepo', $config->required_branch)
            );
            $mform->setDefault('gitrepo_branch', $config->required_branch);
        }

        // Load existing submission data.
        if ($submission) {
            $repo = $this->get_repository($submission);
            if ($repo) {
                $mform->setDefault('gitrepo_platform', $repo->platform);
                $mform->setDefault('gitrepo_url', $repo->repo_url);
                $mform->setDefault('gitrepo_branch', $repo->branch);
            }
        }

        $loadinghint = s(get_string('snapshotloadinghint', 'assignsubmission_gitrepo'));
        $loadingbutton = s(get_string('snapshotloadingbutton', 'assignsubmission_gitrepo'));
        $mform->addElement('html', '
            <div id="gitrepo-save-loading" class="alert alert-info mt-2" style="display:none;">
                <i class="fa fa-spinner fa-spin mr-1" aria-hidden="true"></i>
                ' . $loadinghint . '
            </div>
            <script>
            (function() {
                function initGitrepoSaveLoading() {
                    var repoInput = document.querySelector(\'input[name="gitrepo_url"]\');
                    if (!repoInput || !repoInput.form) {
                        return;
                    }
                    var form = repoInput.form;
                    if (form.dataset.gitrepoLoadingBound === "1") {
                        return;
                    }
                    form.dataset.gitrepoLoadingBound = "1";
                    form.addEventListener("submit", function() {
                        var loading = document.getElementById("gitrepo-save-loading");
                        if (loading) {
                            loading.style.display = "block";
                        }
                        var buttons = form.querySelectorAll(\'button[type="submit"], input[type="submit"]\');
                        for (var i = 0; i < buttons.length; i++) {
                            var btn = buttons[i];
                            btn.disabled = true;
                            if (btn.tagName.toLowerCase() === "button") {
                                btn.textContent = "' . $loadingbutton . '";
                            } else {
                                btn.value = "' . $loadingbutton . '";
                            }
                        }
                    });
                }
                if (document.readyState === "loading") {
                    document.addEventListener("DOMContentLoaded", initGitrepoSaveLoading);
                } else {
                    initGitrepoSaveLoading();
                }
            })();
            </script>
        ');

        return true;
    }

    /**
     * Save submission data.
     *
     * @param stdClass $submission The submission object
     * @param stdClass $data The form data
     * @return bool
     */
    public function save(stdClass $submission, stdClass $data): bool {
        global $DB, $USER;

        $platform = $data->gitrepo_platform ?? '';
        $repoUrl = $this->normalize_repository_url((string) ($data->gitrepo_url ?? ''), $platform);
        $branch = $data->gitrepo_branch ?? 'main';

        if (empty($platform) || empty($repoUrl)) {
            return false;
        }

        // Validate URL format.
        if (!$this->validate_repo_url($platform, $repoUrl)) {
            return false;
        }

        // Parse repository information.
        $repoInfo = $this->parse_repo_url($platform, $repoUrl);
        if (!$repoInfo) {
            return false;
        }

        // Check if repository record exists.
        $existingRepo = $this->get_repository($submission);

        $now = time();
        $record = new stdClass();
        $record->assignment = $this->assignment->get_instance()->id;
        $record->submission = $submission->id;
        $record->userid = $USER->id;
        $record->groupid = $submission->groupid ?? 0;
        $record->platform = $platform;
        $record->repo_url = $repoUrl;
        $record->repo_name = $repoInfo['repo'] ?? '';
        $record->repo_owner = $repoInfo['owner'] ?? '';
        $record->branch = $branch;
        $record->sync_status = self::SYNC_STATUS_PENDING;
        $record->timemodified = $now;

        $savedrepoid = 0;
        if ($existingRepo) {
            $repoChanged = (
                $existingRepo->platform !== $platform ||
                $existingRepo->repo_url !== $repoUrl ||
                $existingRepo->repo_owner !== ($repoInfo['owner'] ?? '') ||
                $existingRepo->repo_name !== ($repoInfo['repo'] ?? '') ||
                $existingRepo->branch !== $branch
            );

            // If repository target changed, remove old commit history so new repo fully replaces it.
            if ($repoChanged) {
                $DB->delete_records('assignsubmission_gitrepo_commits', ['repoid' => $existingRepo->id]);
                $issueids = $DB->get_fieldset_select(
                    'assignsubmission_gitrepo_issues',
                    'id',
                    'repoid = ?',
                    [$existingRepo->id]
                );
                if (!empty($issueids)) {
                    list($insql, $inparams) = $DB->get_in_or_equal($issueids);
                    $DB->delete_records_select('assignsubmission_gitrepo_issue_comments', "issueid $insql", $inparams);
                }
                $DB->delete_records('assignsubmission_gitrepo_issues', ['repoid' => $existingRepo->id]);
                $record->last_commit_hash = null;
                $record->last_synced = null;
                $record->sync_error = null;
                $record->snapshot_error = null;
            }

            $record->id = $existingRepo->id;
            $DB->update_record('assignsubmission_gitrepo', $record);
            $savedrepoid = (int) $existingRepo->id;
        } else {
            $record->timecreated = $now;
            $record->is_private = 0;
            $savedrepoid = (int) $DB->insert_record('assignsubmission_gitrepo', $record);
        }

        // After each submit/save, force-refresh local snapshot immediately.
        // Old snapshot cleanup is handled by repository_manager after successful refresh.
        // This does not block submission success if snapshot creation fails.
        if ($savedrepoid > 0) {
            try {
                $savedrepo = $DB->get_record('assignsubmission_gitrepo', ['id' => $savedrepoid], '*', MUST_EXIST);
                $manager = new \assignsubmission_gitrepo\repository_manager();
                $manager->create_repo_snapshot($savedrepo, 'due', true);
            } catch (\Throwable $e) {
                // Keep submission flow stable; snapshot errors are handled by snapshot_error fields/logs.
            }
        }

        return true;
    }

    /**
     * Display a summary of the submission.
     *
     * @param stdClass $submission The submission object
     * @param bool $showviewlink Whether to show the view link
     * @return string
     */
    public function view_summary(stdClass $submission, &$showviewlink): string {
        global $OUTPUT;

        $showviewlink = true;

        $repo = $this->get_repository($submission);
        if (!$repo) {
            return get_string('nosubmission', 'assignsubmission_gitrepo');
        }

        $platformName = get_string('platform_' . $repo->platform, 'assignsubmission_gitrepo');
        $summary = $platformName . ': ' . $repo->repo_owner . '/' . $repo->repo_name;

        if (!empty($repo->last_synced)) {
            $summary .= ' (' . get_string('lastsynced', 'assignsubmission_gitrepo') . ': ';
            $summary .= userdate($repo->last_synced, get_string('strftimedatetime', 'langconfig')) . ')';
        }

        return $summary;
    }

    /**
     * Display the full submission view.
     *
     * @param stdClass $submission The submission object
     * @return string
     */
    public function view(stdClass $submission): string {
        global $OUTPUT, $PAGE;

        $repo = $this->get_repository($submission);
        if (!$repo) {
            return get_string('nosubmission', 'assignsubmission_gitrepo');
        }

        // Get commits.
        $commits = $this->get_commits($repo->id, 20);
        $issues = $this->get_issues($repo->id, 20);

        // Get statistics.
        $stats = $this->get_statistics($repo->id);
        $heatmap = $this->get_commit_heatmap($repo->id);

        // Check if user can sync.
        $context = $this->assignment->get_context();
        $canSync = has_capability('assignsubmission/gitrepo:sync', $context);

        // Generate sync URL.
        $cm = $this->assignment->get_course_module();
        $returnUrl = $PAGE->url ? $PAGE->url->out_as_local_url(false) : '/mod/assign/view.php?id=' . $cm->id;
        $syncUrl = new \moodle_url('/mod/assign/submission/gitrepo/sync.php', [
            'cmid' => $cm->id,
            'sid' => $submission->id,
            'sesskey' => sesskey(),
            'returnurl' => $returnUrl,
        ]);
        $downloadUrl = new \moodle_url('/mod/assign/submission/gitrepo/download.php', [
            'cmid' => $cm->id,
            'sid' => $submission->id,
            'sesskey' => sesskey(),
            'returnurl' => $returnUrl,
        ]);

        $issuesUrl = null;
        if ($repo->platform === self::PLATFORM_GITHUB) {
            $issuesUrl = (new \moodle_url('/mod/assign/submission/gitrepo/issues.php', [
                'cmid' => $cm->id,
                'sid' => $submission->id,
            ]))->out(false);
        }

        // Format commits for display.
        $formattedCommits = [];
        $service = $this->get_platform_service($repo->platform);
        foreach ($commits as $commit) {
            $commit->short_hash = substr($commit->commit_hash, 0, 7);
            $commit->commit_date_formatted = userdate($commit->commit_date, get_string('strftimedatetime', 'langconfig'));

            // Generate internal diff URL.
            $diffUrl = new \moodle_url('/mod/assign/submission/gitrepo/diff.php', [
                'cmid' => $cm->id,
                'commit' => $commit->id,
            ]);
            $commit->diff_url = $diffUrl->out(false);

            // Generate commit URL on the platform.
            if ($service) {
                $commit->commit_url = $service->generate_commit_url($repo->repo_owner, $repo->repo_name, $commit->commit_hash);
            }
            $formattedCommits[] = $commit;
        }

        // Render using Mustache template.
        $data = [
            'repo' => $repo,
            'platform_name' => get_string('platform_' . $repo->platform, 'assignsubmission_gitrepo'),
            'commits' => $formattedCommits,
            'has_commits' => !empty($commits),
            'issues' => array_values($issues),
            'has_issues' => !empty($issues),
            'statistics' => $stats,
            'repo_url' => $repo->repo_url,
            'branch' => $repo->branch,
            'last_synced' => $repo->last_synced
                ? userdate($repo->last_synced, get_string('strftimedatetime', 'langconfig'))
                : get_string('neversynced', 'assignsubmission_gitrepo'),
            'sync_status' => get_string('syncstatus_' . ($repo->sync_status ?: 'pending'), 'assignsubmission_gitrepo'),
            'sync_status_class' => $this->get_sync_status_class($repo->sync_status),
            'can_sync' => $canSync,
            'sync_url' => $syncUrl->out(false),
            'download_url' => $downloadUrl->out(false),
            'heatmap_weeks' => $heatmap['weeks'],
            'heatmap_total' => $heatmap['total'],
            'heatmap_period' => $heatmap['period'],
            'issues_url' => $issuesUrl,
            'is_github' => $repo->platform === self::PLATFORM_GITHUB,
        ];

        return $OUTPUT->render_from_template('assignsubmission_gitrepo/repository_info', $data);
    }

    /**
     * Check if the submission is empty.
     *
     * @param stdClass $submission The submission object
     * @return bool
     */
    public function is_empty(stdClass $submission): bool {
        global $DB;

        // Check if we have a repository record for this submission.
        if (empty($submission->id)) {
            return true;
        }

        $repo = $DB->get_record('assignsubmission_gitrepo', ['submission' => $submission->id]);
        return empty($repo) || empty($repo->repo_url);
    }

    /**
     * Check if the submission data is empty.
     * This is called BEFORE save() to determine if there's any content to save.
     * We need to check the form data, not the database!
     *
     * @param stdClass $submission The submission object
     * @return bool
     */
    public function submission_is_empty(stdClass $submission): bool {
        // IMPORTANT: This method is called BEFORE save()!
        // We must check the form data (POST), not the database.

        // Check if form data has a repository URL.
        $repoUrl = optional_param('gitrepo_url', '', PARAM_RAW_TRIMMED);

        if (!empty($repoUrl)) {
            return false;
        }

        // Fall back to checking database for existing submissions.
        return $this->is_empty($submission);
    }

    /**
     * Normalize repository URL entered in form.
     * Accepts common forms:
     * - github.com/owner/repo
     * - https://github.com/owner/repo(.git)
     * - git@github.com:owner/repo(.git)
     *
     * @param string $repoUrl
     * @param string $platform
     * @return string
     */
    protected function normalize_repository_url(string $repoUrl, string $platform): string {
        $repoUrl = trim($repoUrl);
        if ($repoUrl === '') {
            return '';
        }

        // Convert host/path style to absolute HTTPS URL.
        if ($platform === self::PLATFORM_GITHUB && preg_match('#^github\.com/#i', $repoUrl)) {
            $repoUrl = 'https://' . $repoUrl;
        }

        // Normalize common copied clone URL format.
        return (string) preg_replace('#(\.git)?/?$#', '', $repoUrl);
    }

    /**
     * Get file areas used by this plugin.
     *
     * @return array
     */
    public function get_file_areas(): array {
        return [];
    }

    /**
     * Delete the plugin instance data.
     *
     * @return bool
     */
    public function delete_instance(): bool {
        global $DB;

        $assignmentid = $this->assignment->get_instance()->id;

        // Get all repository IDs for this assignment.
        $repos = $DB->get_records('assignsubmission_gitrepo', ['assignment' => $assignmentid], '', 'id');

        if ($repos) {
            $repoIds = array_keys($repos);

            list($insql, $params) = $DB->get_in_or_equal($repoIds);
            $issueids = $DB->get_fieldset_select(
                'assignsubmission_gitrepo_issues',
                'id',
                "repoid $insql",
                $params
            );
            if (!empty($issueids)) {
                list($insql2, $params2) = $DB->get_in_or_equal($issueids);
                $DB->delete_records_select('assignsubmission_gitrepo_issue_comments', "issueid $insql2", $params2);
            }
            $DB->delete_records_select('assignsubmission_gitrepo_issues', "repoid $insql", $params);

            // Delete commits.
            $DB->delete_records_select('assignsubmission_gitrepo_commits', "repoid $insql", $params);

            // Delete repositories.
            $DB->delete_records('assignsubmission_gitrepo', ['assignment' => $assignmentid]);
        }

        // Delete config.
        $DB->delete_records('assignsubmission_gitrepo_config', ['assignment' => $assignmentid]);

        return true;
    }

    /**
     * Copy submission data for a new attempt.
     *
     * @param stdClass $sourcesubmission The source submission
     * @param stdClass $destsubmission The destination submission
     * @return bool
     */
    public function copy_submission(stdClass $sourcesubmission, stdClass $destsubmission): bool {
        global $DB;

        $repo = $this->get_repository($sourcesubmission);
        if (!$repo) {
            return true;
        }

        $newRepo = clone $repo;
        unset($newRepo->id);
        $newRepo->submission = $destsubmission->id;
        $newRepo->timecreated = time();
        $newRepo->timemodified = time();
        $newRepo->sync_status = self::SYNC_STATUS_PENDING;
        $newRepo->last_synced = null;
        $newRepo->last_commit_hash = null;

        $DB->insert_record('assignsubmission_gitrepo', $newRepo);

        return true;
    }

    /**
     * Get repository record for a submission.
     *
     * @param stdClass $submission The submission object
     * @return stdClass|null
     */
    public function get_repository(stdClass $submission): ?stdClass {
        global $DB;

        return $DB->get_record('assignsubmission_gitrepo', [
            'submission' => $submission->id,
        ]) ?: null;
    }

    /**
     * Get commits for a repository.
     *
     * @param int $repoid Repository ID
     * @param int $limit Maximum number of commits to return
     * @return array
     */
    public function get_commits(int $repoid, int $limit = 50): array {
        global $DB;

        return $DB->get_records(
            'assignsubmission_gitrepo_commits',
            ['repoid' => $repoid],
            'commit_date DESC',
            '*',
            0,
            $limit
        );
    }

    /**
     * Get statistics for a repository.
     *
     * @param int $repoid Repository ID
     * @return stdClass
     */
    public function get_statistics(int $repoid): stdClass {
        global $DB;

        $stats = new stdClass();

        // Get total commits.
        $stats->total_commits = $DB->count_records('assignsubmission_gitrepo_commits', ['repoid' => $repoid]);

        // Get aggregated stats.
        $sql = "SELECT
                    COUNT(*) as commits,
                    COALESCE(SUM(files_changed), 0) as files_changed,
                    COALESCE(SUM(insertions), 0) as insertions,
                    COALESCE(SUM(deletions), 0) as deletions
                FROM {assignsubmission_gitrepo_commits}
                WHERE repoid = ?";

        $result = $DB->get_record_sql($sql, [$repoid]);

        $stats->files_changed = (int) ($result->files_changed ?? 0);
        $stats->total_insertions = (int) ($result->insertions ?? 0);
        $stats->total_deletions = (int) ($result->deletions ?? 0);
        $stats->total_changes = $stats->total_insertions + $stats->total_deletions;

        // Get unique authors.
        $sql = "SELECT COUNT(DISTINCT author_email) FROM {assignsubmission_gitrepo_commits} WHERE repoid = ?";
        $stats->unique_authors = (int) $DB->count_records_sql($sql, [$repoid]);

        return $stats;
    }

    /**
     * Get synced issues for a repository.
     *
     * @param int $repoid Repository ID
     * @param int $limit Max issue count
     * @return array
     */
    protected function get_issues(int $repoid, int $limit = 20): array {
        global $DB;

        $records = $DB->get_records(
            'assignsubmission_gitrepo_issues',
            ['repoid' => $repoid],
            'github_updated_at DESC',
            '*',
            0,
            $limit
        );

        foreach ($records as $issue) {
            $issue->state_label = ($issue->state ?? 'open') === 'closed' ? 'Closed' : 'Open';
            $issue->updated_formatted = !empty($issue->github_updated_at)
                ? userdate($issue->github_updated_at, get_string('strftimedatetime', 'langconfig'))
                : '';
        }

        return $records;
    }

    /**
     * Build commit heatmap data for recent days.
     *
     * @param int $repoid Repository ID
     * @param int $days Number of days to show
     * @return array
     */
    protected function get_commit_heatmap(int $repoid, int $days = 365): array {
        global $DB;

        $days = max(7, $days);
        $today = strtotime('today');
        $start = $today - (($days - 1) * DAYSECS);
        $startDow = (int) date('N', $start); // 1 (Mon) to 7 (Sun).
        $gridStart = $start - (($startDow - 1) * DAYSECS);
        $totalGridDays = (int) ((($today - $gridStart) / DAYSECS) + 1);

        $records = $DB->get_records_select(
            'assignsubmission_gitrepo_commits',
            'repoid = ? AND commit_date >= ? AND commit_date <= ?',
            [$repoid, $start, ($today + DAYSECS - 1)],
            '',
            'id, commit_date'
        );

        $countsByDate = [];
        foreach ($records as $record) {
            $datekey = date('Y-m-d', (int) $record->commit_date);
            $countsByDate[$datekey] = ($countsByDate[$datekey] ?? 0) + 1;
        }

        $maxCount = empty($countsByDate) ? 0 : max($countsByDate);
        $total = array_sum($countsByDate);

        $weeks = [];
        $currentWeek = [];
        $lastMonth = '';
        $pendingWeekLabel = '';
        for ($i = 0; $i < $totalGridDays; $i++) {
            $timestamp = $gridStart + ($i * DAYSECS);
            $datekey = date('Y-m-d', $timestamp);
            $inRange = ($timestamp >= $start && $timestamp <= $today);
            $count = (int) ($countsByDate[$datekey] ?? 0);

            $level = 0;
            if ($count > 0 && $maxCount > 0) {
                $level = (int) ceil(($count / $maxCount) * 4);
            }

            $levelColors = [
                0 => '#ebedf0',
                1 => '#c6e48b',
                2 => '#7bc96f',
                3 => '#239a3b',
                4 => '#196127',
            ];

            $currentWeek[] = [
                'date' => $datekey,
                'count' => $count,
                'level' => $level,
                'level_color' => $inRange ? $levelColors[$level] : '#ffffff',
                'in_range' => $inRange,
                'count_text' => $count . ' 次提交',
            ];

            $monthKey = date('Y-m', $timestamp);
            if ($inRange && $monthKey !== $lastMonth && ((int) date('j', $timestamp) <= 7)) {
                $pendingWeekLabel = (int) date('n', $timestamp) . '月';
                $lastMonth = $monthKey;
            }

            if (count($currentWeek) === 7 || $i === ($totalGridDays - 1)) {
                $weeks[] = [
                    'days' => $currentWeek,
                    'month_label' => $pendingWeekLabel,
                    'has_month_label' => $pendingWeekLabel !== '',
                ];
                $currentWeek = [];
                $pendingWeekLabel = '';
            }
        }

        return [
            'weeks' => $weeks,
            'total' => $total,
            'period' => date('Y-m-d', $start) . ' ~ ' . date('Y-m-d', $today),
        ];
    }

    /**
     * Get gitrepo configuration for this assignment.
     *
     * @return stdClass|null
     */
    protected function get_gitrepo_config(): ?stdClass {
        global $DB;

        $assignmentid = $this->assignment->get_instance()->id;
        return $DB->get_record('assignsubmission_gitrepo_config', ['assignment' => $assignmentid]) ?: null;
    }

    /**
     * Get allowed platforms from config.
     *
     * @param stdClass|null $config The config object
     * @return array
     */
    protected function get_allowed_platforms(?stdClass $config): array {
        if (!$config || empty($config->allowed_platforms)) {
            return [self::PLATFORM_GITHUB];
        }
        $platforms = array_map('trim', explode(',', (string) $config->allowed_platforms));
        $platforms = array_values(array_intersect($platforms, [self::PLATFORM_GITHUB]));
        return empty($platforms) ? [self::PLATFORM_GITHUB] : $platforms;
    }

    /**
     * Get OAuth statuses for platforms.
     *
     * @param int $userid User ID
     * @param array $platforms Platforms to check
     * @return array
     */
    protected function get_oauth_statuses(int $userid, array $platforms): array {
        global $DB;

        $statuses = [];
        foreach ($platforms as $platform) {
            $oauth = $DB->get_record('assignsubmission_gitrepo_oauth', [
                'userid' => $userid,
                'platform' => $platform,
            ]);
            $statuses[$platform] = $oauth ?: null;
        }

        return $statuses;
    }

    /**
     * Render OAuth connection status HTML.
     *
     * @param string $platform Platform name
     * @param bool $connected Whether connected
     * @return string
     */
    protected function render_oauth_status(string $platform, bool $connected): string {
        global $OUTPUT, $PAGE;

        $platformName = get_string('platform_' . $platform, 'assignsubmission_gitrepo');

        if ($connected) {
            $status = get_string('oauth_connected', 'assignsubmission_gitrepo', $platformName);
            $class = 'alert-success';
            $button = '';
        } else {
            $status = get_string('oauth_notconnected', 'assignsubmission_gitrepo', $platformName);
            $class = 'alert-warning';

            // Generate OAuth authorization URL.
            // Use moodle_url for proper URL handling in Moodle forms.
            $oauthUrl = $this->get_oauth_authorize_url($platform);
            $buttonText = get_string('connectaccount', 'assignsubmission_gitrepo', $platformName);
            // Don't escape the URL - MoodleQuickForm's html element handles this,
            // and double-escaping causes OAuth to fail (& becomes &amp;amp;).
            $button = ' <a href="' . $oauthUrl . '" class="btn btn-sm btn-primary ml-2">' .
                      '<i class="fa fa-link mr-1"></i>' . s($buttonText) . '</a>';
        }

        return '<div class="alert ' . $class . ' mt-2 d-flex justify-content-between align-items-center" data-platform="' . s($platform) . '">' .
               '<span class="oauth-status">' . $status . '</span>' . $button .
               '</div>';
    }

    /**
     * Generate OAuth authorization URL for a platform.
     *
     * @param string $platform Platform name
     * @return string
     */
    protected function get_oauth_authorize_url(string $platform): string {
        global $CFG;

        $service = $this->get_platform_service($platform);
        if (!$service) {
            return '#';
        }

        // Check if OAuth is configured.
        $clientId = get_config('assignsubmission_gitrepo', $platform . '_clientid');
        if (empty($clientId)) {
            // Return to a page that shows configuration needed message.
            $errorUrl = new \moodle_url('/mod/assign/submission/gitrepo/oauth_error.php', [
                'error' => 'notconfigured',
                'platform' => $platform,
            ]);
            return $errorUrl->out(false);
        }

        // Build redirect URI - must be absolute URL.
        $redirectUri = $CFG->wwwroot . '/mod/assign/submission/gitrepo/oauth_callback.php';

        // Build state with return URL and CSRF protection.
        $cm = $this->assignment->get_course_module();
        $returnUrl = new \moodle_url('/mod/assign/view.php', [
            'id' => $cm->id,
            'action' => 'editsubmission',
        ]);

        $stateData = [
            'platform' => $platform,
            'cmid' => $cm->id,
            'return_url' => $returnUrl->out(false),
            'sesskey' => sesskey(),
        ];

        // Use URL-safe base64 encoding.
        $state = rtrim(strtr(base64_encode(json_encode($stateData)), '+/', '-_'), '=');

        // Also store in session as backup (some OAuth providers don't preserve state).
        global $SESSION;
        $SESSION->gitrepo_oauth_state = $stateData;

        return $service->get_oauth_url($state, $redirectUri);
    }

    /**
     * Validate repository URL format.
     *
     * @param string $platform Platform name
     * @param string $url Repository URL
     * @return bool
     */
    protected function validate_repo_url(string $platform, string $url): bool {
        $service = $this->get_platform_service($platform);
        if (!$service) {
            return false;
        }

        return $service->validate_repo_url($url);
    }

    /**
     * Parse repository URL.
     *
     * @param string $platform Platform name
     * @param string $url Repository URL
     * @return array|null
     */
    protected function parse_repo_url(string $platform, string $url): ?array {
        $service = $this->get_platform_service($platform);
        if (!$service) {
            return null;
        }

        return $service->parse_repo_url($url);
    }

    /**
     * Get platform service instance.
     *
     * @param string $platform Platform name
     * @return \assignsubmission_gitrepo\service\base_service|null
     */
    protected function get_platform_service(string $platform): ?\assignsubmission_gitrepo\service\base_service {
        $classname = '\\assignsubmission_gitrepo\\service\\' . $platform . '_service';

        if (!class_exists($classname)) {
            return null;
        }

        return new $classname();
    }

    /**
     * Get CSS class for sync status.
     *
     * @param string $status Sync status
     * @return string
     */
    protected function get_sync_status_class(string $status): string {
        switch ($status) {
            case self::SYNC_STATUS_SUCCESS:
                return 'badge-success';
            case self::SYNC_STATUS_FAILED:
                return 'badge-danger';
            case self::SYNC_STATUS_SYNCING:
                return 'badge-info';
            case self::SYNC_STATUS_PENDING:
            default:
                return 'badge-warning';
        }
    }

}
