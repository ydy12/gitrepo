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

namespace assignsubmission_gitrepo;

defined('MOODLE_INTERNAL') || die();

use assignsubmission_gitrepo\local\git_command;
use assignsubmission_gitrepo\service\base_service;

/**
 * Repository manager class.
 *
 * Handles repository operations including syncing, commit fetching, and local storage.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class repository_manager {

    /** @var string Workspace directory path */
    protected string $workspace;

    /** @var array|null Cached: which snapshot-related DB columns exist */
    protected static ?array $snapshotdbcaps = null;

    /**
     * Acquire an exclusive file lock for snapshot generation.
     *
     * @param int $repoid
     * @param string $phase
     * @return resource|false
     */
    protected function acquire_snapshot_lock(int $repoid, string $phase) {
        if ($repoid <= 0) {
            return false;
        }
        $lockdir = $this->workspace . '/locks';
        if (!is_dir($lockdir)) {
            make_writable_directory($lockdir);
        }
        $lockfile = $lockdir . '/snapshot_' . $repoid . '_' . $phase . '.lock';
        $handle = @fopen($lockfile, 'c');
        if (!$handle) {
            return false;
        }
        if (!@flock($handle, LOCK_EX)) {
            @fclose($handle);
            return false;
        }
        return $handle;
    }

    /**
     * Release snapshot lock.
     *
     * @param mixed $handle
     * @return void
     */
    protected function release_snapshot_lock($handle): void {
        if (!is_resource($handle)) {
            return;
        }
        @flock($handle, LOCK_UN);
        @fclose($handle);
    }


    /**
     * Normalize external command output into UTF-8 for DB/UI safety.
     *
     * @param string $text
     * @return string
     */
    protected function normalize_to_utf8(string $text): string {
        if ($text === '') {
            return '';
        }
        if (function_exists('mb_check_encoding') && function_exists('mb_convert_encoding')) {
            if (mb_check_encoding($text, 'UTF-8')) {
                return $text;
            }
            foreach (['GB18030', 'GBK', 'CP936', 'Windows-1252', 'ISO-8859-1'] as $enc) {
                $converted = @mb_convert_encoding($text, 'UTF-8', $enc);
                if (is_string($converted) && $converted !== '' && mb_check_encoding($converted, 'UTF-8')) {
                    return $converted;
                }
            }
            $converted = @mb_convert_encoding($text, 'UTF-8', 'UTF-8');
            if (is_string($converted) && $converted !== '' && mb_check_encoding($converted, 'UTF-8')) {
                return $converted;
            }
        }
        return @iconv('UTF-8', 'UTF-8//IGNORE', $text) ?: $text;
    }

    /**
     * Detect clone failures caused by unreachable remote network.
     *
     * @param string $text
     * @return bool
     */
    protected function is_network_unreachable_error(string $text): bool {
        if ($text === '') {
            return false;
        }
        $patterns = [
            'Failed to connect to',
            'Couldn\'t connect to server',
            'Connection timed out',
            'Operation timed out',
            'No route to host',
            'Could not resolve host',
            'Temporary failure in name resolution',
            'Connection reset by peer',
            'Recv failure: Connection was reset',
            'Connection was reset',
            'SSL connect error',
        ];
        foreach ($patterns as $pattern) {
            if (stripos($text, $pattern) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a clone target directory already contains snapshot content.
     * This is intentionally lenient for unstable networks: if clone produced
     * any on-disk content, we accept it as usable snapshot data.
     *
     * @param string $path
     * @return bool
     */
    protected function has_snapshot_content(string $path): bool {
        if ($path === '' || !is_dir($path)) {
            return false;
        }
        $entries = @scandir($path);
        if (!is_array($entries)) {
            return false;
        }
        return count(array_diff($entries, ['.', '..'])) > 0;
    }

    /**
     * Sanitize a path segment for cross-platform filesystem safety.
     *
     * @param string $name
     * @return string
     */
    protected function sanitize_path_segment(string $name): string {
        $name = trim($name);
        $name = str_replace(['\\', '/', ':', '*', '?', '"', '<', '>', '|'], '_', $name);
        $name = preg_replace('/\s+/', '_', $name);
        $name = preg_replace('/_+/', '_', $name);
        $name = trim((string) $name, '._ ');
        return $name === '' ? 'unknown' : $name;
    }

    /**
     * Best-effort path deletion with retries (Windows file lock friendly).
     *
     * @param string $path
     * @param int $maxattempts
     * @return bool
     */
    protected function remove_path_quiet(string $path, int $maxattempts = 6): bool {
        $path = trim($path);
        if ($path === '' || !file_exists($path)) {
            return true;
        }

        $maxattempts = max(1, $maxattempts);
        for ($attempt = 1; $attempt <= $maxattempts; $attempt++) {
            if (is_dir($path)) {
                @remove_dir($path);
            } else {
                @unlink($path);
            }
            clearstatcache(true, $path);
            if (!file_exists($path)) {
                return true;
            }
            // Progressive backoff for transient file locks.
            usleep($attempt * 200000);
        }
        return !file_exists($path);
    }

    /**
     * Build human-readable snapshot directory name:
     * course + assignment + user + phase (+ optional date).
     *
     * @param \stdClass $repo
     * @param string $phase
     * @param array $namecontext Optional overrides
     * @return string
     */
    protected function build_snapshot_dirname(\stdClass $repo, string $phase, array $namecontext = []): string {
        global $DB;

        $courseName = 'course';
        $assignName = 'assignment';
        $userName = 'user';
        $date = '';

        $submission = null;
        if (!empty($repo->submission)) {
            $submission = $DB->get_record('assign_submission', ['id' => (int) $repo->submission], 'id,assignment,userid');
        }
        $assignid = (int) ($submission->assignment ?? $repo->assignment ?? 0);
        $assign = $assignid > 0 ? $DB->get_record('assign', ['id' => $assignid], 'id,name,course') : null;
        if ($assign) {
            $assignName = (string) ($assign->name ?? $assignName);
            $course = get_course((int) $assign->course);
            if ($course) {
                $courseName = (string) (!empty($course->fullname) ? $course->fullname : ($course->shortname ?? $courseName));
            }
        }

        $userid = (int) ($submission->userid ?? 0);
        if ($userid <= 0) {
            $userid = (int) ($repo->userid ?? 0);
        }
        $user = $userid > 0 ? $DB->get_record(
            'user',
            ['id' => $userid],
            'id,firstname,lastname,firstnamephonetic,lastnamephonetic,middlename,alternatename'
        ) : null;
        if ($user) {
            $full = trim(fullname($user));
            if ($full !== '') {
                $userName = $full;
            }
        }

        if (!empty($namecontext['course'])) {
            $courseName = (string) $namecontext['course'];
        }
        if (!empty($namecontext['assignment'])) {
            $assignName = (string) $namecontext['assignment'];
        }
        if (!empty($namecontext['user'])) {
            $userName = (string) $namecontext['user'];
        }
        if (!empty($namecontext['date'])) {
            $date = (string) $namecontext['date'];
        }

        $parts = [
            $this->sanitize_path_segment($courseName),
            $this->sanitize_path_segment($assignName),
            $this->sanitize_path_segment($userName),
            $this->sanitize_path_segment($phase),
        ];
        if ($date !== '') {
            $parts[] = $this->sanitize_path_segment($date);
        }
        return implode('_', $parts);
    }

    /**
     * Constructor.
     */
    public function __construct() {
        global $CFG;

        $workspaceDir = get_config('assignsubmission_gitrepo', 'workspace') ?: 'gitrepo';
        $this->workspace = $CFG->dataroot . '/' . $workspaceDir;

        // Ensure workspace exists.
        if (!is_dir($this->workspace)) {
            make_writable_directory($this->workspace);
        }
    }

    /**
     * Sync a repository - fetch latest commits from the platform.
     *
     * @param \stdClass $repo Repository record
     * @param array $options Options: max_commits, timeout, use_local_git
     * @return array Result with success, commits_synced, last_commit, error
     */
    public function sync_repository(\stdClass $repo, array $options = []): array {
        global $DB;

        $maxCommits = $options['max_commits'] ?? 100;

        try {
            // Get the platform service.
            $service = $this->get_service($repo->platform);
            if (!$service) {
                return ['success' => false, 'error' => 'Platform service not found'];
            }

            // Get OAuth token for the repository owner.
            $oauth = $this->get_oauth_token($repo->userid, $repo->platform);
            if (!$oauth) {
                return ['success' => false, 'error' => 'No OAuth token found'];
            }

            $accessToken = $this->decrypt_token($oauth->access_token);

            // Fetch commits from API.
            $commitOptions = [
                'branch' => $repo->branch ?: 'main',
                'per_page' => min($maxCommits, 100),
            ];

            // If we have a last synced commit, only fetch newer commits.
            if (!empty($repo->last_commit_hash)) {
                // Get commit date of last synced commit to use as 'since'.
                $lastCommit = $DB->get_record('assignsubmission_gitrepo_commits', [
                    'repoid' => $repo->id,
                    'commit_hash' => $repo->last_commit_hash,
                ]);
                if ($lastCommit) {
                    $commitOptions['since'] = $lastCommit->commit_date;
                }
            }

            $commits = $service->get_commits(
                $accessToken,
                $repo->repo_owner,
                $repo->repo_name,
                $commitOptions
            );

            // Process and save commits.
            $newCommits = 0;
            $latestHash = null;

            foreach ($commits as $commit) {
                if (empty($commit['hash'])) {
                    continue;
                }

                $existing = $DB->get_record('assignsubmission_gitrepo_commits', [
                    'repoid' => $repo->id,
                    'commit_hash' => $commit['hash'],
                ]);

                // Existing records with zero stats need backfill.
                $needsBackfill = false;
                if ($existing) {
                    $needsBackfill = ((int) $existing->insertions === 0 &&
                                      (int) $existing->deletions === 0 &&
                                      (int) $existing->files_changed === 0);
                }

                // Get detailed commit info when stats are missing or existing data needs backfill.
                $hasStats = isset($commit['stats']['additions']) && $commit['stats']['additions'] !== null;
                if (!$hasStats || $needsBackfill) {
                    try {
                        $details = $service->get_commit_diff(
                            $accessToken,
                            $repo->repo_owner,
                            $repo->repo_name,
                            $commit['hash']
                        );
                        $commit = array_merge($commit, [
                            'stats' => $details['stats'] ?? $commit['stats'],
                        ]);
                        $filesChanged = count($details['files'] ?? []);
                    } catch (\Throwable $e) {
                        $filesChanged = 0;
                    }
                } else {
                    $filesChanged = 0;
                }

                if ($existing) {
                    if ($needsBackfill) {
                        $existing->files_changed = $filesChanged ?: ($commit['stats']['total'] ?? 0);
                        $existing->insertions = $commit['stats']['additions'] ?? 0;
                        $existing->deletions = $commit['stats']['deletions'] ?? 0;
                        $DB->update_record('assignsubmission_gitrepo_commits', $existing);
                    }
                } else {
                    // Save commit.
                    $commitRecord = new \stdClass();
                    $commitRecord->repoid = $repo->id;
                    $commitRecord->commit_hash = $commit['hash'];
                    $commitRecord->author_name = $commit['author_name'] ?? '';
                    $commitRecord->author_email = $commit['author_email'] ?? '';
                    $commitRecord->committer_name = $commit['committer_name'] ?? '';
                    $commitRecord->committer_email = $commit['committer_email'] ?? '';
                    $commitRecord->message = $commit['message'] ?? '';
                    $commitRecord->commit_date = $commit['author_date'] ?? time();
                    $commitRecord->files_changed = $filesChanged ?: ($commit['stats']['total'] ?? 0);
                    $commitRecord->insertions = $commit['stats']['additions'] ?? 0;
                    $commitRecord->deletions = $commit['stats']['deletions'] ?? 0;
                    $commitRecord->parent_hash = $commit['parents'][0] ?? null;

                    $DB->insert_record('assignsubmission_gitrepo_commits', $commitRecord);
                    $newCommits++;
                }

                // Track latest commit.
                if (!$latestHash) {
                    $latestHash = $commit['hash'];
                }
            }

            return [
                'success' => true,
                'commits_synced' => $newCommits,
                'last_commit' => $latestHash ?: $repo->last_commit_hash,
            ];

        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Sync GitHub issues for a repository (skips pull requests).
     *
     * @param \stdClass $repo Repository record
     * @return array success, issues_synced, error
     */
    public function sync_github_issues(\stdClass $repo): array {
        global $DB;

        if ($repo->platform !== 'github') {
            return ['success' => true, 'issues_synced' => 0];
        }

        $oauth = $this->get_oauth_token($repo->userid, 'github');
        if (!$oauth) {
            return ['success' => false, 'error' => 'No OAuth token'];
        }

        $accessToken = $this->decrypt_token($oauth->access_token);
        $service = new \assignsubmission_gitrepo\service\github_service();
        $now = time();
        $synced = 0;
        $page = 1;

        try {
            while ($page <= 20) {
                $raw = $service->get_issues_raw_page(
                    $accessToken,
                    $repo->repo_owner,
                    $repo->repo_name,
                    $page,
                    100,
                    'all'
                );

                if (empty($raw)) {
                    break;
                }

                foreach ($raw as $item) {
                    if (!empty($item['pull_request'])) {
                        continue;
                    }

                    $number = (int) ($item['number'] ?? 0);
                    if ($number < 1) {
                        continue;
                    }

                    $record = new \stdClass();
                    $record->repoid = $repo->id;
                    $record->issue_number = $number;
                    $record->github_id = (string) ($item['id'] ?? '');
                    $record->title = substr((string) ($item['title'] ?? ''), 0, 255);
                    $record->body = (string) ($item['body'] ?? '');
                    $record->state = substr((string) ($item['state'] ?? 'open'), 0, 20);
                    $record->html_url = substr((string) ($item['html_url'] ?? ''), 0, 500);
                    $record->author_login = substr((string) ($item['user']['login'] ?? ''), 0, 255);
                    $record->github_created_at = isset($item['created_at']) ? (int) strtotime($item['created_at']) : null;
                    $record->github_updated_at = isset($item['updated_at']) ? (int) strtotime($item['updated_at']) : null;
                    $record->timemodified = $now;

                    $existing = $DB->get_record('assignsubmission_gitrepo_issues', [
                        'repoid' => $repo->id,
                        'issue_number' => $number,
                    ]);

                    if ($existing) {
                        $record->id = $existing->id;
                        $DB->update_record('assignsubmission_gitrepo_issues', $record);
                    } else {
                        $DB->insert_record('assignsubmission_gitrepo_issues', $record);
                    }
                    $synced++;
                }

                if (count($raw) < 100) {
                    break;
                }
                $page++;
            }

            return ['success' => true, 'issues_synced' => $synced];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Get decrypted OAuth access token for a user/platform.
     *
     * @param int $userid User id
     * @param string $platform Platform
     * @return string|null
     */
    public function get_decrypted_access_token(int $userid, string $platform): ?string {
        $oauth = $this->get_oauth_token($userid, $platform);
        if (!$oauth || empty($oauth->access_token)) {
            return null;
        }
        return $this->decrypt_token($oauth->access_token);
    }

    /**
     * Get commits for a repository.
     *
     * @param int $repoid Repository ID
     * @param int $limit Maximum commits to return
     * @param int $offset Offset for pagination
     * @return array
     */
    public function get_commits(int $repoid, int $limit = 50, int $offset = 0): array {
        global $DB;

        return $DB->get_records(
            'assignsubmission_gitrepo_commits',
            ['repoid' => $repoid],
            'commit_date DESC',
            '*',
            $offset,
            $limit
        );
    }

    /**
     * Get statistics for a repository.
     *
     * @param int $repoid Repository ID
     * @return \stdClass
     */
    public function get_statistics(int $repoid): \stdClass {
        global $DB;

        $stats = new \stdClass();

        $sql = "SELECT
                    COUNT(*) as total_commits,
                    COUNT(DISTINCT author_email) as unique_authors,
                    COALESCE(SUM(files_changed), 0) as total_files,
                    COALESCE(SUM(insertions), 0) as total_insertions,
                    COALESCE(SUM(deletions), 0) as total_deletions,
                    MIN(commit_date) as first_commit,
                    MAX(commit_date) as last_commit
                FROM {assignsubmission_gitrepo_commits}
                WHERE repoid = ?";

        $result = $DB->get_record_sql($sql, [$repoid]);

        $stats->total_commits = (int) ($result->total_commits ?? 0);
        $stats->unique_authors = (int) ($result->unique_authors ?? 0);
        $stats->total_files = (int) ($result->total_files ?? 0);
        $stats->total_insertions = (int) ($result->total_insertions ?? 0);
        $stats->total_deletions = (int) ($result->total_deletions ?? 0);
        $stats->total_changes = $stats->total_insertions + $stats->total_deletions;
        $stats->first_commit = $result->first_commit;
        $stats->last_commit = $result->last_commit;

        // Get author breakdown.
        $authorSql = "SELECT
                        author_email,
                        author_name,
                        COUNT(*) as commits,
                        SUM(insertions) as insertions,
                        SUM(deletions) as deletions
                      FROM {assignsubmission_gitrepo_commits}
                      WHERE repoid = ?
                      GROUP BY author_email, author_name
                      ORDER BY commits DESC";

        $stats->authors = array_values($DB->get_records_sql($authorSql, [$repoid]));

        return $stats;
    }

    /**
     * Get commits statistics by day.
     *
     * @param int $repoid Repository ID
     * @param int $days Number of days to include
     * @return array
     */
    public function get_commits_by_day(int $repoid, int $days = 30): array {
        global $DB;

        $since = time() - ($days * 86400);

        $sql = "SELECT
                    DATE(FROM_UNIXTIME(commit_date)) as date,
                    COUNT(*) as commits
                FROM {assignsubmission_gitrepo_commits}
                WHERE repoid = ? AND commit_date >= ?
                GROUP BY DATE(FROM_UNIXTIME(commit_date))
                ORDER BY date ASC";

        return $DB->get_records_sql($sql, [$repoid, $since]);
    }

    /**
     * Get commit diff/details.
     *
     * @param int $repoid Repository ID
     * @param string $commitHash Commit hash
     * @return array|null
     */
    public function get_commit_details(int $repoid, string $commitHash): ?array {
        global $DB;

        // Get repository info.
        $repo = $DB->get_record('assignsubmission_gitrepo', ['id' => $repoid]);
        if (!$repo) {
            return null;
        }

        // Get local commit record.
        $commit = $DB->get_record('assignsubmission_gitrepo_commits', [
            'repoid' => $repoid,
            'commit_hash' => $commitHash,
        ]);

        if (!$commit) {
            return null;
        }

        // Try to fetch diff from API.
        try {
            $service = $this->get_service($repo->platform);
            $oauth = $this->get_oauth_token($repo->userid, $repo->platform);

            if ($service && $oauth) {
                $accessToken = $this->decrypt_token($oauth->access_token);
                $diff = $service->get_commit_diff(
                    $accessToken,
                    $repo->repo_owner,
                    $repo->repo_name,
                    $commitHash
                );

                return [
                    'commit' => $commit,
                    'diff' => $diff,
                    'platform_url' => $service->generate_commit_url(
                        $repo->repo_owner,
                        $repo->repo_name,
                        $commitHash
                    ),
                ];
            }
        } catch (\Throwable $e) {
            // Fall through to return basic info.
        }

        // Return basic commit info without diff.
        return [
            'commit' => $commit,
            'diff' => null,
            'platform_url' => $this->generate_commit_url($repo, $commitHash),
        ];
    }

    /**
     * Generate commit URL for a repository.
     *
     * @param \stdClass $repo Repository record
     * @param string $commitHash Commit hash
     * @return string
     */
    public function generate_commit_url(\stdClass $repo, string $commitHash): string {
        $service = $this->get_service($repo->platform);
        if ($service) {
            return $service->generate_commit_url($repo->repo_owner, $repo->repo_name, $commitHash);
        }

        // Fallback URLs.
        switch ($repo->platform) {
            case 'github':
                return "https://github.com/{$repo->repo_owner}/{$repo->repo_name}/commit/{$commitHash}";
            default:
                return '#';
        }
    }

    /**
     * Get platform service instance.
     *
     * @param string $platform Platform name
     * @return base_service|null
     */
    protected function get_service(string $platform): ?base_service {
        $classname = '\\assignsubmission_gitrepo\\service\\' . $platform . '_service';

        if (!class_exists($classname)) {
            return null;
        }

        return new $classname();
    }

    /**
     * Get OAuth token for a user and platform.
     *
     * @param int $userid User ID
     * @param string $platform Platform name
     * @return \stdClass|null
     */
    protected function get_oauth_token(int $userid, string $platform): ?\stdClass {
        global $DB;

        return $DB->get_record('assignsubmission_gitrepo_oauth', [
            'userid' => $userid,
            'platform' => $platform,
        ]) ?: null;
    }

    /**
     * Decrypt a stored token.
     *
     * @param string $encryptedToken Encrypted token
     * @return string Plain token
     */
    protected function decrypt_token(string $encryptedToken): string {
        global $CFG;

        if (class_exists('\core\encryption')) {
            return \core\encryption::decrypt($encryptedToken);
        }

        $key = hash('sha256', $CFG->secretsaltkey ?? $CFG->passwordsaltmain ?? 'moodle');
        $iv = substr(hash('sha256', $key), 0, 16);
        $decrypted = openssl_decrypt(base64_decode($encryptedToken), 'AES-256-CBC', $key, 0, $iv);

        return $decrypted ?: '';
    }

    /**
     * Get the local workspace path for a repository.
     *
     * @param \stdClass $repo Repository record
     * @return string
     */
    public function get_repo_path(\stdClass $repo): string {
        return $this->workspace . '/' . $repo->id . '_' . $repo->repo_owner . '_' . $repo->repo_name;
    }

    /**
     * Whether optional snapshot columns exist (after plugin upgrade).
     *
     * @return array{error:bool, cutoff:bool}
     */
    protected function get_snapshot_db_capabilities(): array {
        global $DB;

        if (self::$snapshotdbcaps !== null) {
            return self::$snapshotdbcaps;
        }

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('assignsubmission_gitrepo');
        // Definitions must match db/upgrade.php for field_exists().
        $fielderror = new \xmldb_field('snapshot_error', XMLDB_TYPE_TEXT, null, null, null, null, null, 'snapshot_cutoff_path');
        $fieldcut = new \xmldb_field('snapshot_cutoff_time', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'snapshot_path');

        self::$snapshotdbcaps = [
            'error' => $dbman->field_exists($table, $fielderror),
            'cutoff' => $dbman->field_exists($table, $fieldcut),
        ];

        return self::$snapshotdbcaps;
    }

    /**
     * Persist snapshot fields; avoids DML errors when optional columns are missing.
     *
     * @param int $repoid
     * @param string $phase 'due'|'cutoff'
     * @param string $targetPath
     * @param string|null $errortext Set when recording a failure; null clears error when column exists
     * @return array{success:bool, error?:string}
     */
    protected function persist_snapshot_record(int $repoid, string $phase, string $targetPath, ?string $errortext): array {
        global $DB;

        $caps = $this->get_snapshot_db_capabilities();
        $now = time();
        $obj = (object) ['id' => $repoid, 'timemodified' => $now];

        if ($errortext !== null) {
            $errortext = $this->normalize_to_utf8($errortext);
            if ($caps['error']) {
                $obj->snapshot_error = $errortext === '' ? null : $errortext;
            }
            try {
                $DB->update_record('assignsubmission_gitrepo', $obj);
            } catch (\dml_exception $e) {
                return ['success' => false, 'error' => $this->snapshot_db_failure_message($e)];
            }
            return ['success' => true];
        }

        if ($phase === 'cutoff' && $caps['cutoff']) {
            $obj->snapshot_cutoff_time = $now;
            $obj->snapshot_cutoff_path = $targetPath;
            if ($caps['error']) {
                $obj->snapshot_error = null;
            }
        } else {
            // Due snapshot, or cutoff before cutoff columns exist (degraded to due fields).
            $obj->snapshot_time = $now;
            $obj->snapshot_path = $targetPath;
            if ($caps['error']) {
                $obj->snapshot_error = null;
            }
        }

        try {
            $DB->update_record('assignsubmission_gitrepo', $obj);
        } catch (\dml_exception $e) {
            return ['success' => false, 'error' => $this->snapshot_db_failure_message($e)];
        }

        return ['success' => true];
    }

    /**
     * Human-readable hint when DB schema is outdated or write fails.
     *
     * @param \dml_exception|null $e
     * @return string
     */
    protected function snapshot_db_failure_message(?\dml_exception $e = null): string {
        $base = get_string('snapshot_db_upgrade_required', 'assignsubmission_gitrepo');
        if ($e && debugging()) {
            return $base . ' (' . $e->getMessage() . ')';
        }
        return $base;
    }

    /**
     * Save repository source to local snapshot after due date (legacy alias).
     *
     * @param \stdClass $repo Repository record
     * @return array
     */
    public function create_deadline_snapshot(\stdClass $repo): array {
        return $this->create_repo_snapshot($repo, 'due');
    }

    /**
     * Clone remote repository into a directory, trying branch fallbacks.
     *
     * @param string $cloneUrl Authenticated HTTPS URL
     * @param string $targetPath Destination directory (must not exist)
     * @param string $preferred Branch from plugin settings
     * @return array success, error?, output lines
     */
    protected function clone_repository_snapshot(string $cloneUrl, string &$targetPath, string $preferred): array {
        $gitpath = get_config('assignsubmission_gitrepo', 'gitpath') ?: 'git';
        $gitpath = trim((string) $gitpath);
        if ($gitpath === '') {
            $gitpath = 'git';
        }
        // Windows deployments often keep the default Linux path in settings.
        // Fall back to PATH git command to avoid immediate "path not found".
        if (DIRECTORY_SEPARATOR === '\\' && preg_match('#^/usr/bin/git$#', $gitpath)) {
            $gitpath = 'git';
        }
        $branches = array_values(array_unique(array_filter([
            $preferred,
        ])));

        $disabled = ini_get('disable_functions');
        if (!function_exists('exec') || (is_string($disabled) && preg_match('/\bexec\b/', $disabled))) {
            return ['success' => false, 'error' => 'PHP exec() is disabled; git clone cannot run.'];
        }

        $prevterminal = getenv('GIT_TERMINAL_PROMPT');
        putenv('GIT_TERMINAL_PROMPT=0');

        $lastoutput = [];
        $lasterr = '';
        $prepareTarget = function (string $basePath): string {
            $candidate = $basePath;
            if (is_dir($candidate)) {
                $this->remove_path_quiet($candidate);
            } else if (file_exists($candidate)) {
                $this->remove_path_quiet($candidate);
            }
            return $candidate;
        };

        foreach ($branches as $branch) {
            $attemptPath = $prepareTarget($targetPath);
            $cmd = escapeshellarg($gitpath) . ' clone --depth 1 --single-branch --no-tags --branch ' . escapeshellarg($branch) . ' ' .
                escapeshellarg($cloneUrl) . ' ' . escapeshellarg($attemptPath) . ' 2>&1';
            exec($cmd, $output, $returnVar);
            $lastoutput = $output;
            if ($returnVar === 0 && is_dir($attemptPath)) {
                $targetPath = $attemptPath;
                if ($prevterminal === false) {
                    putenv('GIT_TERMINAL_PROMPT');
                } else {
                    putenv('GIT_TERMINAL_PROMPT=' . $prevterminal);
                }
                return ['success' => true, 'output' => $lastoutput];
            }
            if ($this->has_snapshot_content($attemptPath)) {
                $targetPath = $attemptPath;
                if ($prevterminal === false) {
                    putenv('GIT_TERMINAL_PROMPT');
                } else {
                    putenv('GIT_TERMINAL_PROMPT=' . $prevterminal);
                }
                return ['success' => true, 'output' => $lastoutput, 'lenient' => true];
            }
            $lasttext = implode("\n", $output);
            if (strpos($lasttext, 'already exists and is not an empty directory') !== false) {
                $attemptPath = $prepareTarget($attemptPath);
                $retryCmd = escapeshellarg($gitpath) . ' clone --depth 1 --single-branch --no-tags --branch ' . escapeshellarg($branch) . ' ' .
                    escapeshellarg($cloneUrl) . ' ' . escapeshellarg($attemptPath) . ' 2>&1';
                exec($retryCmd, $retryOutput, $retryReturnVar);
                $lastoutput = $retryOutput;
                if ($retryReturnVar === 0 && is_dir($attemptPath)) {
                    $targetPath = $attemptPath;
                    if ($prevterminal === false) {
                        putenv('GIT_TERMINAL_PROMPT');
                    } else {
                        putenv('GIT_TERMINAL_PROMPT=' . $prevterminal);
                    }
                    return ['success' => true, 'output' => $lastoutput];
                }
                if ($this->has_snapshot_content($attemptPath)) {
                    $targetPath = $attemptPath;
                    if ($prevterminal === false) {
                        putenv('GIT_TERMINAL_PROMPT');
                    } else {
                        putenv('GIT_TERMINAL_PROMPT=' . $prevterminal);
                    }
                    return ['success' => true, 'output' => $lastoutput, 'lenient' => true];
                }
            }
            if ($this->is_network_unreachable_error($lasttext)) {
                $lasterr = $lasttext;
                break;
            }
            $lasterr = implode("\n", $output);
        }

        // Default branch on remote (no --branch).
        if ($this->is_network_unreachable_error($lasterr)) {
            if ($prevterminal === false) {
                putenv('GIT_TERMINAL_PROMPT');
            } else {
                putenv('GIT_TERMINAL_PROMPT=' . $prevterminal);
            }
            $msg = $this->normalize_to_utf8($lasterr);
            return ['success' => false, 'error' => $msg];
        }
        $attemptPath = $prepareTarget($targetPath);
        $cmd = escapeshellarg($gitpath) . ' clone --depth 1 --single-branch --no-tags ' .
            escapeshellarg($cloneUrl) . ' ' . escapeshellarg($attemptPath) . ' 2>&1';
        exec($cmd, $output, $returnVar);
        $lastoutput = $output;
        if ($returnVar === 0 && is_dir($attemptPath)) {
            $targetPath = $attemptPath;
            if ($prevterminal === false) {
                putenv('GIT_TERMINAL_PROMPT');
            } else {
                putenv('GIT_TERMINAL_PROMPT=' . $prevterminal);
            }
            return ['success' => true, 'output' => $lastoutput];
        }
        if ($this->has_snapshot_content($attemptPath)) {
            $targetPath = $attemptPath;
            if ($prevterminal === false) {
                putenv('GIT_TERMINAL_PROMPT');
            } else {
                putenv('GIT_TERMINAL_PROMPT=' . $prevterminal);
            }
            return ['success' => true, 'output' => $lastoutput, 'lenient' => true];
        }
        $lasttext = implode("\n", $output);
        if (strpos($lasttext, 'already exists and is not an empty directory') !== false) {
            $attemptPath = $prepareTarget($attemptPath);
            $retryCmd = escapeshellarg($gitpath) . ' clone --depth 1 --single-branch --no-tags ' .
                escapeshellarg($cloneUrl) . ' ' . escapeshellarg($attemptPath) . ' 2>&1';
            exec($retryCmd, $retryOutput, $retryReturnVar);
            $lastoutput = $retryOutput;
            if ($retryReturnVar === 0 && is_dir($attemptPath)) {
                $targetPath = $attemptPath;
                if ($prevterminal === false) {
                    putenv('GIT_TERMINAL_PROMPT');
                } else {
                    putenv('GIT_TERMINAL_PROMPT=' . $prevterminal);
                }
                return ['success' => true, 'output' => $lastoutput];
            }
            if ($this->has_snapshot_content($attemptPath)) {
                $targetPath = $attemptPath;
                if ($prevterminal === false) {
                    putenv('GIT_TERMINAL_PROMPT');
                } else {
                    putenv('GIT_TERMINAL_PROMPT=' . $prevterminal);
                }
                return ['success' => true, 'output' => $lastoutput, 'lenient' => true];
            }
        }

        if ($prevterminal === false) {
            putenv('GIT_TERMINAL_PROMPT');
        } else {
            putenv('GIT_TERMINAL_PROMPT=' . $prevterminal);
        }

        $msg = implode("\n", $lastoutput ?: $output);
        if ($msg === '') {
            $msg = $lasterr;
        }
        $msg = $this->normalize_to_utf8($msg ?: 'git clone failed');
        if ($this->is_network_unreachable_error($msg)) {
            $msg .= "\n提示：当前机器访问 GitHub 443 失败，请检查网络、代理或防火墙后重试。";
        }
        if (DIRECTORY_SEPARATOR === '\\' && $msg !== '' && strpos($msg, '系统找不到指定的路径') !== false) {
            $msg .= "\n提示：请在插件设置中将 gitpath 配置为 git.exe 的完整路径（例如 C:\\Program Files\\Git\\bin\\git.exe）";
        }
        return ['success' => false, 'error' => $msg];
    }

    /**
     * Save repository source from remote (git clone). Supports due date and cutoff date snapshots.
     *
     * @param \stdClass $repo Repository record
     * @param string $phase 'due' (after duedate) or 'cutoff' (after cutoffdate)
     * @param bool $forcerefresh If true, always refresh snapshot and replace old one on success
     * @return array success, path?, error?, skipped?
     */
    public function create_repo_snapshot(\stdClass $repo, string $phase = 'due', bool $forcerefresh = false): array {
        global $DB;

        $phase = ($phase === 'cutoff') ? 'cutoff' : 'due';
        $repo = $DB->get_record('assignsubmission_gitrepo', ['id' => $repo->id]) ?: $repo;
        $lockhandle = $this->acquire_snapshot_lock((int) $repo->id, $phase);
        if (!$lockhandle) {
            return ['success' => false, 'error' => 'Unable to acquire snapshot lock'];
        }
        // Re-read after lock to avoid stale decisions in concurrent requests.
        $repo = $DB->get_record('assignsubmission_gitrepo', ['id' => $repo->id]) ?: $repo;
        $caps = $this->get_snapshot_db_capabilities();
        $oldsnapshotpaths = [];

        try {
            // If DB has no separate cutoff columns, store cutoff snapshot in due fields only when due slot is empty.
            $storagephase = $phase;
            if ($phase === 'cutoff' && !$caps['cutoff']) {
                if (!empty($repo->snapshot_path) && is_dir($repo->snapshot_path)) {
                    return [
                        'success' => false,
                        'error' => get_string('snapshot_db_upgrade_required', 'assignsubmission_gitrepo'),
                    ];
                }
                $storagephase = 'due';
            }

            if ($phase === 'due') {
                if (!empty($repo->snapshot_path) && is_dir($repo->snapshot_path)) {
                    $oldsnapshotpaths[] = (string) $repo->snapshot_path;
                }
                if ($forcerefresh && !empty($repo->snapshot_cutoff_path) && is_dir((string) $repo->snapshot_cutoff_path)) {
                    $oldsnapshotpaths[] = (string) $repo->snapshot_cutoff_path;
                }
                if (!$forcerefresh && !empty($oldsnapshotpaths)) {
                    return ['success' => true, 'path' => $repo->snapshot_path, 'skipped' => true];
                }
            } else if ($caps['cutoff']) {
                if (!empty($repo->snapshot_cutoff_path) && is_dir($repo->snapshot_cutoff_path)) {
                    $oldsnapshotpaths[] = (string) $repo->snapshot_cutoff_path;
                }
                if (!$forcerefresh && !empty($oldsnapshotpaths)) {
                    return ['success' => true, 'path' => $repo->snapshot_cutoff_path, 'skipped' => true];
                }
                $assign = $DB->get_record('assign', ['id' => $repo->assignment], 'duedate,cutoffdate');
                if (!$assign) {
                    return ['success' => false, 'error' => 'Assignment not found'];
                }
                $dued = (int) ($assign->duedate ?? 0);
                $cut = (int) ($assign->cutoffdate ?? 0);
            }

            $recorderror = function (string $err) use ($repo, $storagephase): array {
                $w = $this->persist_snapshot_record((int) $repo->id, $storagephase, '', $err);
                if (empty($w['success'])) {
                    return ['success' => false, 'error' => $w['error'] ?? $err];
                }
                return ['success' => false, 'error' => $err];
            };

            $oauth = $this->get_oauth_token((int) $repo->userid, (string) $repo->platform);
            if (!$oauth || empty($oauth->access_token)) {
                return $recorderror('No OAuth token');
            }

            $token = $this->decrypt_token($oauth->access_token);
            $service = $this->get_service($repo->platform);
            if (!$service) {
                return $recorderror('Platform service not found');
            }

            $cloneUrl = $this->build_authenticated_clone_url($repo, $service->generate_clone_url($repo->repo_owner, $repo->repo_name), $token);
            if (empty($cloneUrl)) {
                return $recorderror('Clone URL unavailable');
            }

            $snapshotDir = $this->workspace . '/snapshots';
            if (!is_dir($snapshotDir)) {
                make_writable_directory($snapshotDir);
            }

            $suffix = ($phase === 'cutoff') ? 'cutoff' : 'due';
            // Deterministic fixed directory name, longer to avoid collisions.
            $dirname = 'repo_' . (int) $repo->id .
                '_assign_' . (int) ($repo->assignment ?? 0) .
                '_sub_' . (int) ($repo->submission ?? 0) .
                '_user_' . (int) ($repo->userid ?? 0) .
                '_' . $suffix;
            $targetPath = $snapshotDir . '/' . $dirname;
            if (is_dir($targetPath)) {
                $this->remove_path_quiet($targetPath);
            } else if (file_exists($targetPath)) {
                $this->remove_path_quiet($targetPath);
            }
            $branch = $repo->branch ?: 'main';

            $clone = $this->clone_repository_snapshot($cloneUrl, $targetPath, $branch);
            if (empty($clone['success'])) {
                $err = $clone['error'] ?? 'Clone failed';
                // Concurrent requests can target the same folder. If another request has already
                // created the snapshot directory, treat it as success and persist the path.
                if (is_dir($targetPath)) {
                    $entries = @scandir($targetPath);
                    if (is_array($entries) && count(array_diff($entries, ['.', '..'])) > 0) {
                        if (is_dir($targetPath . '/.git')) {
                            $this->remove_path_quiet($targetPath . '/.git');
                        }
                        $persistexisting = $this->persist_snapshot_record((int) $repo->id, $storagephase, $targetPath, null);
                        if (!empty($persistexisting['success'])) {
                            return ['success' => true, 'path' => $targetPath, 'skipped' => true];
                        }
                    }
                }
                return $recorderror(substr($err, 0, 2000));
            }

            if (is_dir($targetPath . '/.git')) {
                $this->remove_path_quiet($targetPath . '/.git');
            }

            $persist = $this->persist_snapshot_record((int) $repo->id, $storagephase, $targetPath, null);
            if (empty($persist['success'])) {
                return ['success' => false, 'error' => $persist['error'] ?? 'Database write failed'];
            }

            if ($forcerefresh) {
                $newreal = realpath($targetPath);
                foreach (array_unique($oldsnapshotpaths) as $oldsnapshotpath) {
                    $oldreal = realpath((string) $oldsnapshotpath);
                    if ($oldreal !== false && $newreal !== false && $oldreal !== $newreal && is_dir($oldreal)) {
                        try {
                            $this->remove_path_quiet($oldreal);
                        } catch (\Throwable $e) {
                            // Cleanup failure should not fail snapshot creation.
                        }
                    }
                }
                // Enforce one active snapshot path for this submission.
                if ($phase === 'due' && $caps['cutoff']) {
                    try {
                        $DB->update_record('assignsubmission_gitrepo', (object) [
                            'id' => (int) $repo->id,
                            'snapshot_cutoff_time' => null,
                            'snapshot_cutoff_path' => null,
                            'timemodified' => time(),
                        ]);
                    } catch (\Throwable $e) {
                        // Keep successful snapshot even if cleanup metadata update fails.
                    }
                }
            }
            return ['success' => true, 'path' => $targetPath];
        } finally {
            $this->release_snapshot_lock($lockhandle);
        }
    }

    /**
     * Build clone URL with token auth.
     *
     * @param \stdClass $repo Repository record
     * @param string $cloneUrl Clone URL
     * @param string $token Access token
     * @return string
     */
    protected function build_authenticated_clone_url(\stdClass $repo, string $cloneUrl, string $token): string {
        if (empty($cloneUrl) || strpos($cloneUrl, 'http') !== 0) {
            return $cloneUrl;
        }

        $parts = parse_url($cloneUrl);
        if (!$parts || empty($parts['host'])) {
            return $cloneUrl;
        }

        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'];
        $path = $parts['path'] ?? '';
        $authuser = 'oauth2';

        if ($repo->platform === 'github') {
            $authuser = 'x-access-token';
        }

        return $scheme . '://' . rawurlencode($authuser) . ':' . rawurlencode($token) . '@' . $host . $path;
    }

    /**
     * Clean up local repository data.
     *
     * @param int $repoid Repository ID
     * @return bool
     */
    public function cleanup_repository(int $repoid): bool {
        global $DB;

        // Delete commits.
        $DB->delete_records('assignsubmission_gitrepo_commits', ['repoid' => $repoid]);

        // Get repo info for local path cleanup.
        $repo = $DB->get_record('assignsubmission_gitrepo', ['id' => $repoid]);
        if ($repo) {
            $localPath = $this->get_repo_path($repo);
            if (is_dir($localPath)) {
                $this->remove_path_quiet($localPath);
            }
        }

        return true;
    }
}
