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

namespace assignsubmission_gitrepo\service;

defined('MOODLE_INTERNAL') || die();

/**
 * GitHub service implementation.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class github_service extends base_service {

    /** @var string Platform identifier */
    protected string $platform = 'github';

    /** @var string Base API URL */
    protected string $apiUrl = 'https://api.github.com';

    /** @var string OAuth authorize URL */
    protected string $oauthAuthorizeUrl = 'https://github.com/login/oauth/authorize';

    /** @var string OAuth token URL */
    protected string $oauthTokenUrl = 'https://github.com/login/oauth/access_token';

    /**
     * Get the platform name.
     *
     * @return string
     */
    public function get_name(): string {
        return 'GitHub';
    }

    /**
     * Get OAuth authorization URL.
     *
     * @param string $state State parameter for CSRF protection
     * @param string $redirectUri Redirect URI after authorization
     * @return string
     */
    public function get_oauth_url(string $state, string $redirectUri): string {
        $params = [
            'client_id' => $this->get_client_id(),
            'redirect_uri' => $redirectUri,
            'scope' => 'repo read:user user:email',
            'state' => $state,
        ];

        return $this->oauthAuthorizeUrl . '?' . http_build_query($params);
    }

    /**
     * Exchange authorization code for access token.
     *
     * @param string $code Authorization code
     * @param string $redirectUri Redirect URI
     * @return array Token data
     * @throws \moodle_exception
     */
    public function exchange_token(string $code, string $redirectUri): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $params = [
            'client_id' => $this->get_client_id(),
            'client_secret' => $this->get_client_secret(),
            'code' => $code,
            'redirect_uri' => $redirectUri,
        ];

        $curl = new \curl();
        $curl->setHeader([
            'Accept: application/json',
            'Content-Type: application/x-www-form-urlencoded',
            'User-Agent: Moodle-GitRepo-Plugin/1.0',
        ]);

        // IMPORTANT: Pass params as URL-encoded string, not array.
        // Moodle's curl sends arrays as multipart/form-data which GitHub doesn't accept.
        $postdata = http_build_query($params, '', '&');
        $response = $curl->post($this->oauthTokenUrl, $postdata);
        $info = $curl->get_info();

        $data = json_decode($response, true);

        if (!$data) {
            throw new \moodle_exception('oautherror', 'assignsubmission_gitrepo', '',
                'Invalid response from GitHub: ' . substr($response, 0, 200));
        }

        if (isset($data['error'])) {
            throw new \moodle_exception('oautherror', 'assignsubmission_gitrepo', '',
                ($data['error_description'] ?? $data['error']));
        }

        if (empty($data['access_token'])) {
            throw new \moodle_exception('oautherror', 'assignsubmission_gitrepo', '',
                'No access token received from GitHub');
        }

        return [
            'access_token' => $data['access_token'],
            'token_type' => $data['token_type'] ?? 'bearer',
            'scope' => $data['scope'] ?? '',
            'refresh_token' => null,
            'expires_in' => null,
        ];
    }

    /**
     * Refresh an expired access token.
     * Note: GitHub OAuth tokens don't expire by default, but GitHub Apps do support refresh tokens.
     *
     * @param string $refreshToken Refresh token
     * @return array New token data
     * @throws \moodle_exception
     */
    public function refresh_token(string $refreshToken): array {
        // GitHub OAuth apps don't use refresh tokens by default.
        // This method is included for compatibility but will throw an exception.
        throw new \moodle_exception('refreshnotsupported', 'assignsubmission_gitrepo');
    }

    /**
     * Get authenticated user information.
     *
     * @param string $accessToken Access token
     * @return array User info
     * @throws \moodle_exception
     */
    public function get_user_info(string $accessToken): array {
        $data = $this->api_request($accessToken, 'GET', '/user');

        // Get primary email if not public.
        $email = $data['email'] ?? '';
        if (empty($email)) {
            $emails = $this->api_request($accessToken, 'GET', '/user/emails');
            foreach ($emails as $emailData) {
                if ($emailData['primary'] ?? false) {
                    $email = $emailData['email'];
                    break;
                }
            }
        }

        return [
            'id' => (string) $data['id'],
            'username' => $data['login'],
            'name' => $data['name'] ?? $data['login'],
            'email' => $email,
            'avatar' => $data['avatar_url'] ?? '',
            'profile_url' => $data['html_url'] ?? '',
        ];
    }

    /**
     * Get repository information.
     *
     * @param string $accessToken Access token
     * @param string $owner Repository owner
     * @param string $repo Repository name
     * @return array Repository info
     * @throws \moodle_exception
     */
    public function get_repo_info(string $accessToken, string $owner, string $repo): array {
        $data = $this->api_request($accessToken, 'GET', "/repos/{$owner}/{$repo}");
        return $this->normalize_repo($data);
    }

    /**
     * Get commits from a repository.
     *
     * @param string $accessToken Access token
     * @param string $owner Repository owner
     * @param string $repo Repository name
     * @param array $options Options: branch, since, until, per_page, page
     * @return array List of commits
     * @throws \moodle_exception
     */
    public function get_commits(
        string $accessToken,
        string $owner,
        string $repo,
        array $options = []
    ): array {
        $params = [];

        if (!empty($options['branch'])) {
            $params['sha'] = $options['branch'];
        }
        if (!empty($options['since'])) {
            $params['since'] = date('c', $options['since']);
        }
        if (!empty($options['until'])) {
            $params['until'] = date('c', $options['until']);
        }
        $params['per_page'] = $options['per_page'] ?? 30;
        $params['page'] = $options['page'] ?? 1;

        $data = $this->api_request($accessToken, 'GET', "/repos/{$owner}/{$repo}/commits", $params);

        return array_map([$this, 'normalize_commit'], $data);
    }

    /**
     * Get diff for a specific commit.
     *
     * @param string $accessToken Access token
     * @param string $owner Repository owner
     * @param string $repo Repository name
     * @param string $sha Commit SHA
     * @return array Diff data
     * @throws \moodle_exception
     */
    public function get_commit_diff(
        string $accessToken,
        string $owner,
        string $repo,
        string $sha
    ): array {
        $data = $this->api_request($accessToken, 'GET', "/repos/{$owner}/{$repo}/commits/{$sha}");

        $files = [];
        foreach ($data['files'] ?? [] as $file) {
            $files[] = [
                'filename' => $file['filename'],
                'status' => $file['status'],
                'additions' => $file['additions'],
                'deletions' => $file['deletions'],
                'changes' => $file['changes'],
                'patch' => $file['patch'] ?? null,
            ];
        }

        return [
            'commit' => $this->normalize_commit($data),
            'files' => $files,
            'stats' => [
                'additions' => $data['stats']['additions'] ?? 0,
                'deletions' => $data['stats']['deletions'] ?? 0,
                'total' => $data['stats']['total'] ?? 0,
            ],
        ];
    }

    /**
     * Get list of user's repositories.
     *
     * @param string $accessToken Access token
     * @param array $options Options: visibility, sort, per_page, page
     * @return array List of repositories
     * @throws \moodle_exception
     */
    public function get_user_repos(string $accessToken, array $options = []): array {
        $params = [
            'visibility' => $options['visibility'] ?? 'all',
            'sort' => $options['sort'] ?? 'updated',
            'direction' => 'desc',
            'per_page' => $options['per_page'] ?? 30,
            'page' => $options['page'] ?? 1,
        ];

        $data = $this->api_request($accessToken, 'GET', '/user/repos', $params);

        return array_map([$this, 'normalize_repo'], $data);
    }

    /**
     * Validate repository URL format.
     *
     * @param string $url Repository URL
     * @return bool
     */
    public function validate_repo_url(string $url): bool {
        // Support multiple URL formats:
        // https://github.com/owner/repo
        // https://github.com/owner/repo.git
        // git@github.com:owner/repo.git
        // git://github.com/owner/repo.git

        $patterns = [
            '#^https?://github\.com/([a-zA-Z0-9_-]+)/([a-zA-Z0-9_.-]+?)(?:\.git)?/?$#',
            '#^git@github\.com:([a-zA-Z0-9_-]+)/([a-zA-Z0-9_.-]+?)(?:\.git)?$#',
            '#^git://github\.com/([a-zA-Z0-9_-]+)/([a-zA-Z0-9_.-]+?)(?:\.git)?$#',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $url)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Parse repository URL to extract owner and repo name.
     *
     * @param string $url Repository URL
     * @return array|null Array with 'owner' and 'repo' keys, or null if invalid
     */
    public function parse_repo_url(string $url): ?array {
        $patterns = [
            '#^https?://github\.com/([a-zA-Z0-9_-]+)/([a-zA-Z0-9_.-]+?)(?:\.git)?/?$#',
            '#^git@github\.com:([a-zA-Z0-9_-]+)/([a-zA-Z0-9_.-]+?)(?:\.git)?$#',
            '#^git://github\.com/([a-zA-Z0-9_-]+)/([a-zA-Z0-9_.-]+?)(?:\.git)?$#',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $url, $matches)) {
                return [
                    'owner' => $matches[1],
                    'repo' => $matches[2],
                ];
            }
        }

        return null;
    }

    /**
     * Generate URL to view a commit on GitHub.
     *
     * @param string $owner Repository owner
     * @param string $repo Repository name
     * @param string $sha Commit SHA
     * @return string
     */
    public function generate_commit_url(string $owner, string $repo, string $sha): string {
        return "https://github.com/{$owner}/{$repo}/commit/{$sha}";
    }

    /**
     * Generate URL to view a file on GitHub.
     *
     * @param string $owner Repository owner
     * @param string $repo Repository name
     * @param string $path File path
     * @param string $branch Branch name
     * @return string
     */
    public function generate_file_url(
        string $owner,
        string $repo,
        string $path,
        string $branch = 'main'
    ): string {
        return "https://github.com/{$owner}/{$repo}/blob/{$branch}/{$path}";
    }

    /**
     * Generate clone URL for a repository.
     *
     * @param string $owner Repository owner
     * @param string $repo Repository name
     * @param bool $useSSH Use SSH URL instead of HTTPS
     * @return string
     */
    public function generate_clone_url(string $owner, string $repo, bool $useSSH = false): string {
        if ($useSSH) {
            return "git@github.com:{$owner}/{$repo}.git";
        }
        return "https://github.com/{$owner}/{$repo}.git";
    }

    /**
     * Normalize commit data to a standard format.
     *
     * @param array $commitData Raw commit data from API
     * @return array Normalized commit data
     */
    protected function normalize_commit(array $commitData): array {
        $commit = $commitData['commit'] ?? $commitData;
        $sha = $commitData['sha'] ?? '';

        return [
            'hash' => $sha,
            'short_hash' => substr($sha, 0, 7),
            'author_name' => $commit['author']['name'] ?? '',
            'author_email' => $commit['author']['email'] ?? '',
            'author_date' => isset($commit['author']['date'])
                ? strtotime($commit['author']['date'])
                : null,
            'committer_name' => $commit['committer']['name'] ?? '',
            'committer_email' => $commit['committer']['email'] ?? '',
            'committer_date' => isset($commit['committer']['date'])
                ? strtotime($commit['committer']['date'])
                : null,
            'message' => $commit['message'] ?? '',
            'parents' => array_map(fn($p) => $p['sha'] ?? '', $commitData['parents'] ?? []),
            'url' => $commitData['html_url'] ?? '',
            'stats' => [
                'additions' => $commitData['stats']['additions'] ?? null,
                'deletions' => $commitData['stats']['deletions'] ?? null,
                'total' => $commitData['stats']['total'] ?? null,
            ],
        ];
    }

    /**
     * Normalize repository data to a standard format.
     *
     * @param array $repoData Raw repository data from API
     * @return array Normalized repository data
     */
    protected function normalize_repo(array $repoData): array {
        return [
            'id' => (string) $repoData['id'],
            'name' => $repoData['name'],
            'full_name' => $repoData['full_name'],
            'owner' => $repoData['owner']['login'] ?? '',
            'description' => $repoData['description'] ?? '',
            'private' => $repoData['private'] ?? false,
            'fork' => $repoData['fork'] ?? false,
            'url' => $repoData['html_url'] ?? '',
            'clone_url' => $repoData['clone_url'] ?? '',
            'ssh_url' => $repoData['ssh_url'] ?? '',
            'default_branch' => $repoData['default_branch'] ?? 'main',
            'language' => $repoData['language'] ?? '',
            'size' => $repoData['size'] ?? 0,
            'stars' => $repoData['stargazers_count'] ?? 0,
            'forks' => $repoData['forks_count'] ?? 0,
            'open_issues' => $repoData['open_issues_count'] ?? 0,
            'created_at' => isset($repoData['created_at'])
                ? strtotime($repoData['created_at'])
                : null,
            'updated_at' => isset($repoData['updated_at'])
                ? strtotime($repoData['updated_at'])
                : null,
            'pushed_at' => isset($repoData['pushed_at'])
                ? strtotime($repoData['pushed_at'])
                : null,
        ];
    }

    /**
     * Get authorization headers for GitHub API requests.
     *
     * @param string $accessToken Access token
     * @return array
     */
    protected function get_auth_headers(string $accessToken): array {
        return [
            'Authorization' => 'Bearer ' . $accessToken,
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent' => 'Moodle-GitRepo-Plugin',
        ];
    }

    /**
     * Fetch one page of issues from GitHub (includes pull requests in the same endpoint).
     *
     * @param string $accessToken Access token
     * @param string $owner Repository owner
     * @param string $repo Repository name
     * @param int $page Page number
     * @param int $perpage Page size (max 100)
     * @param string $state all|open|closed
     * @return array Raw list from API
     * @throws \moodle_exception
     */
    public function get_issues_raw_page(
        string $accessToken,
        string $owner,
        string $repo,
        int $page = 1,
        int $perpage = 100,
        string $state = 'all'
    ): array {
        $params = [
            'state' => $state,
            'per_page' => min(100, max(1, $perpage)),
            'page' => max(1, $page),
        ];
        $data = $this->api_request($accessToken, 'GET', "/repos/{$owner}/{$repo}/issues", $params);
        return is_array($data) ? $data : [];
    }

    /**
     * Post a comment on a GitHub issue.
     *
     * @param string $accessToken Access token
     * @param string $owner Repository owner
     * @param string $repo Repository name
     * @param int $issueNumber Issue number
     * @param string $body Comment body (Markdown)
     * @return array API response (includes id, html_url, ...)
     * @throws \moodle_exception
     */
    public function create_issue_comment(
        string $accessToken,
        string $owner,
        string $repo,
        int $issueNumber,
        string $body
    ): array {
        $endpoint = "/repos/{$owner}/{$repo}/issues/{$issueNumber}/comments";
        return $this->api_request($accessToken, 'POST', $endpoint, [], ['body' => $body]);
    }
}
