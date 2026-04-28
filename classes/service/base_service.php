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

global $CFG;
require_once($CFG->libdir . '/filelib.php');

/**
 * Abstract base class for Git platform services.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base_service {

    /** @var int Default timeout for HTTP requests in seconds */
    protected const DEFAULT_TIMEOUT = 30;

    /** @var string Platform identifier */
    protected string $platform;

    /** @var string Base API URL */
    protected string $apiUrl;

    /** @var string OAuth authorize URL */
    protected string $oauthAuthorizeUrl;

    /** @var string OAuth token URL */
    protected string $oauthTokenUrl;

    /**
     * Get the platform name.
     *
     * @return string
     */
    abstract public function get_name(): string;

    /**
     * Get the platform identifier.
     *
     * @return string
     */
    public function get_platform(): string {
        return $this->platform;
    }

    /**
     * Get OAuth authorization URL.
     *
     * @param string $state State parameter for CSRF protection
     * @param string $redirectUri Redirect URI after authorization
     * @return string
     */
    abstract public function get_oauth_url(string $state, string $redirectUri): string;

    /**
     * Exchange authorization code for access token.
     *
     * @param string $code Authorization code
     * @param string $redirectUri Redirect URI
     * @return array Token data including access_token, refresh_token, expires_in
     * @throws \moodle_exception
     */
    abstract public function exchange_token(string $code, string $redirectUri): array;

    /**
     * Refresh an expired access token.
     *
     * @param string $refreshToken Refresh token
     * @return array New token data
     * @throws \moodle_exception
     */
    abstract public function refresh_token(string $refreshToken): array;

    /**
     * Get authenticated user information.
     *
     * @param string $accessToken Access token
     * @return array User info including id, username, email, avatar
     * @throws \moodle_exception
     */
    abstract public function get_user_info(string $accessToken): array;

    /**
     * Get repository information.
     *
     * @param string $accessToken Access token
     * @param string $owner Repository owner
     * @param string $repo Repository name
     * @return array Repository info
     * @throws \moodle_exception
     */
    abstract public function get_repo_info(string $accessToken, string $owner, string $repo): array;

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
    abstract public function get_commits(
        string $accessToken,
        string $owner,
        string $repo,
        array $options = []
    ): array;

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
    abstract public function get_commit_diff(
        string $accessToken,
        string $owner,
        string $repo,
        string $sha
    ): array;

    /**
     * Get list of user's repositories.
     *
     * @param string $accessToken Access token
     * @param array $options Options: visibility, sort, per_page, page
     * @return array List of repositories
     * @throws \moodle_exception
     */
    abstract public function get_user_repos(string $accessToken, array $options = []): array;

    /**
     * Validate repository URL format.
     *
     * @param string $url Repository URL
     * @return bool
     */
    abstract public function validate_repo_url(string $url): bool;

    /**
     * Parse repository URL to extract owner and repo name.
     *
     * @param string $url Repository URL
     * @return array|null Array with 'owner' and 'repo' keys, or null if invalid
     */
    abstract public function parse_repo_url(string $url): ?array;

    /**
     * Generate URL to view a commit on the platform.
     *
     * @param string $owner Repository owner
     * @param string $repo Repository name
     * @param string $sha Commit SHA
     * @return string
     */
    abstract public function generate_commit_url(string $owner, string $repo, string $sha): string;

    /**
     * Generate URL to view a file on the platform.
     *
     * @param string $owner Repository owner
     * @param string $repo Repository name
     * @param string $path File path
     * @param string $branch Branch name
     * @return string
     */
    abstract public function generate_file_url(
        string $owner,
        string $repo,
        string $path,
        string $branch = 'main'
    ): string;

    /**
     * Generate clone URL for a repository.
     *
     * @param string $owner Repository owner
     * @param string $repo Repository name
     * @param bool $useSSH Use SSH URL instead of HTTPS
     * @return string
     */
    abstract public function generate_clone_url(string $owner, string $repo, bool $useSSH = false): string;

    /**
     * Make an HTTP request.
     *
     * @param string $method HTTP method
     * @param string $url Request URL
     * @param array $headers Request headers
     * @param string|array|null $body Request body
     * @param int $timeout Request timeout in seconds
     * @return array Response with 'status', 'headers', 'body' keys
     * @throws \moodle_exception
     */
    protected function http_request(
        string $method,
        string $url,
        array $headers = [],
        $body = null,
        int $timeout = self::DEFAULT_TIMEOUT
    ): array {
        $curl = new \curl();
        $curl->setopt([
            'CURLOPT_TIMEOUT' => $timeout,
            'CURLOPT_RETURNTRANSFER' => true,
            'CURLOPT_FOLLOWLOCATION' => true,
            'CURLOPT_MAXREDIRS' => 5,
        ]);

        // Set headers.
        $headerArray = [];
        foreach ($headers as $name => $value) {
            $headerArray[] = "$name: $value";
        }
        $curl->setHeader($headerArray);

        // Make request.
        $method = strtolower($method);
        switch ($method) {
            case 'get':
                $response = $curl->get($url);
                break;
            case 'post':
                $response = $curl->post($url, is_array($body) ? json_encode($body) : $body);
                break;
            case 'put':
                $response = $curl->put($url, is_array($body) ? json_encode($body) : $body);
                break;
            case 'delete':
                $response = $curl->delete($url);
                break;
            default:
                throw new \moodle_exception('invalidhttpmethod', 'assignsubmission_gitrepo');
        }

        $info = $curl->get_info();
        $error = $curl->get_errno();

        if ($error) {
            throw new \moodle_exception('httprequestfailed', 'assignsubmission_gitrepo', '', $curl->error);
        }

        return [
            'status' => $info['http_code'] ?? 0,
            'body' => $response ?? '',
        ];
    }

    /**
     * Make an authenticated API request.
     *
     * @param string $accessToken Access token
     * @param string $method HTTP method
     * @param string $endpoint API endpoint (relative to base URL)
     * @param array $params Query parameters
     * @param array|null $body Request body
     * @return array Decoded JSON response
     * @throws \moodle_exception
     */
    protected function api_request(
        string $accessToken,
        string $method,
        string $endpoint,
        array $params = [],
        ?array $body = null
    ): array {
        $url = $this->apiUrl . $endpoint;

        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }

        $headers = $this->get_auth_headers($accessToken);
        $headers['Accept'] = 'application/json';
        $headers['Content-Type'] = 'application/json';

        $response = $this->http_request($method, $url, $headers, $body);

        if ($response['status'] >= 400) {
            $errorData = json_decode($response['body'], true);
            $errorMessage = $errorData['message'] ?? $errorData['error'] ?? 'API request failed';
            throw new \moodle_exception('apierror', 'assignsubmission_gitrepo', '', $errorMessage);
        }

        return json_decode($response['body'], true) ?? [];
    }

    /**
     * Get authorization headers for API requests.
     *
     * @param string $accessToken Access token
     * @return array
     */
    protected function get_auth_headers(string $accessToken): array {
        return [
            'Authorization' => 'Bearer ' . $accessToken,
        ];
    }

    /**
     * Get plugin configuration value.
     *
     * @param string $name Setting name
     * @return mixed
     */
    protected function get_config(string $name) {
        return get_config('assignsubmission_gitrepo', $this->platform . '_' . $name);
    }

    /**
     * Check if the platform is enabled.
     *
     * @return bool
     */
    public function is_enabled(): bool {
        return (bool) $this->get_config('enabled');
    }

    /**
     * Get client ID from configuration.
     *
     * @return string
     */
    protected function get_client_id(): string {
        return $this->get_config('clientid') ?: '';
    }

    /**
     * Get client secret from configuration.
     *
     * @return string
     */
    protected function get_client_secret(): string {
        return $this->get_config('secret') ?: '';
    }

    /**
     * Normalize commit data to a standard format.
     *
     * @param array $commitData Raw commit data from API
     * @return array Normalized commit data
     */
    abstract protected function normalize_commit(array $commitData): array;

    /**
     * Normalize repository data to a standard format.
     *
     * @param array $repoData Raw repository data from API
     * @return array Normalized repository data
     */
    abstract protected function normalize_repo(array $repoData): array;
}
