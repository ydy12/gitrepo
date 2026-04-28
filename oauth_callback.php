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
 * OAuth callback handler for Git platforms.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');

// Require login first.
require_login();

// Get parameters - state and code may be missing on error.
$code = optional_param('code', '', PARAM_TEXT);
$state = optional_param('state', '', PARAM_TEXT);
$error = optional_param('error', '', PARAM_TEXT);
$errorDescription = optional_param('error_description', '', PARAM_TEXT);

/**
 * Decode URL-safe base64 state parameter.
 *
 * @param string $state
 * @return array|null
 */
function decode_state(string $state): ?array {
    // Decode URL-safe base64 (- and _ instead of + and /).
    $decoded = base64_decode(strtr($state, '-_', '+/'));
    if ($decoded === false) {
        return null;
    }
    return json_decode($decoded, true);
}

// Handle OAuth errors first (may not have state).
if (!empty($error)) {
    $message = $errorDescription ?: $error;
    // Try to get return URL from state, fallback to site home.
    $returnUrl = '/';
    if (!empty($state)) {
        $stateData = decode_state($state);
        if ($stateData && !empty($stateData['return_url'])) {
            $returnUrl = $stateData['return_url'];
        }
    }
    redirect(
        new moodle_url($returnUrl),
        get_string('oauth_failed', 'assignsubmission_gitrepo', 'OAuth') . ': ' . $message,
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

// Validate state parameter - try URL param first, then session backup.
global $SESSION;

$stateData = null;
if (!empty($state)) {
    $stateData = decode_state($state);
}

// Fallback to session if state param missing (some OAuth providers don't preserve state).
if (!$stateData && isset($SESSION->gitrepo_oauth_state) && !empty($SESSION->gitrepo_oauth_state)) {
    $stateData = $SESSION->gitrepo_oauth_state;
    // Clear the session state after use.
    unset($SESSION->gitrepo_oauth_state);
}

if (!$stateData) {
    throw new moodle_exception('invalidstate', 'assignsubmission_gitrepo', '',
        'Missing or invalid state parameter. Please try authorizing again from the assignment page.');
}

$platform = $stateData['platform'] ?? '';
$cmid = $stateData['cmid'] ?? 0;
$returnUrl = $stateData['return_url'] ?? '/';
$sesskey = $stateData['sesskey'] ?? '';

// Validate sesskey for CSRF protection.
if (!confirm_sesskey($sesskey)) {
    throw new moodle_exception('invalidsesskey', 'error');
}

// Validate code parameter.
if (empty($code)) {
    redirect(
        new moodle_url($returnUrl),
        get_string('oauth_failed', 'assignsubmission_gitrepo', $platform) . ': No authorization code received.',
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

// Validate platform.
$validPlatforms = ['github'];
if (!in_array($platform, $validPlatforms)) {
    throw new moodle_exception('invalidplatform', 'assignsubmission_gitrepo');
}

// Get the service class.
$serviceClass = '\\assignsubmission_gitrepo\\service\\' . $platform . '_service';
if (!class_exists($serviceClass)) {
    throw new moodle_exception('servicenotfound', 'assignsubmission_gitrepo');
}

$service = new $serviceClass();

// Generate redirect URI - must match exactly what was used in authorization request.
// Using same format as locallib.php to ensure consistency.
$redirectUri = $CFG->wwwroot . '/mod/assign/submission/gitrepo/oauth_callback.php';

try {
    // Exchange code for access token.
    $tokenData = $service->exchange_token($code, $redirectUri);

    if (empty($tokenData['access_token'])) {
        throw new moodle_exception('notokenreceived', 'assignsubmission_gitrepo');
    }

    // Get user info from the platform.
    $userInfo = $service->get_user_info($tokenData['access_token']);

    // Save or update OAuth record.
    $now = time();
    $existing = $DB->get_record('assignsubmission_gitrepo_oauth', [
        'userid' => $USER->id,
        'platform' => $platform,
    ]);

    // Encrypt the tokens before storing.
    $encryptedAccessToken = encrypt_token($tokenData['access_token']);
    $encryptedRefreshToken = !empty($tokenData['refresh_token'])
        ? encrypt_token($tokenData['refresh_token'])
        : null;

    $record = new stdClass();
    $record->userid = $USER->id;
    $record->platform = $platform;
    $record->access_token = $encryptedAccessToken;
    $record->refresh_token = $encryptedRefreshToken;
    $record->token_expires = !empty($tokenData['expires_in'])
        ? $now + $tokenData['expires_in']
        : null;
    $record->scope = $tokenData['scope'] ?? '';
    $record->platform_userid = $userInfo['id'] ?? '';
    $record->platform_username = $userInfo['username'] ?? '';
    $record->timemodified = $now;

    if ($existing) {
        $record->id = $existing->id;
        $DB->update_record('assignsubmission_gitrepo_oauth', $record);
    } else {
        $record->timecreated = $now;
        $DB->insert_record('assignsubmission_gitrepo_oauth', $record);
    }

    // Redirect back with success message.
    redirect(
        new moodle_url($returnUrl),
        get_string('oauth_success', 'assignsubmission_gitrepo', $service->get_name()),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );

} catch (moodle_exception $e) {
    redirect(
        new moodle_url($returnUrl),
        get_string('oauth_failed', 'assignsubmission_gitrepo', $platform) . ': ' . $e->getMessage(),
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

/**
 * Encrypt a token for storage.
 *
 * @param string $token Plain token
 * @return string Encrypted token
 */
function encrypt_token(string $token): string {
    global $CFG;

    // Use Moodle's encryption if available (Moodle 4.0+).
    if (class_exists('\core\encryption')) {
        return \core\encryption::encrypt($token);
    }

    // Fallback: use simple encryption with site secret.
    $key = hash('sha256', $CFG->secretsaltkey ?? $CFG->passwordsaltmain ?? 'moodle');
    $iv = substr(hash('sha256', $key), 0, 16);
    $encrypted = openssl_encrypt($token, 'AES-256-CBC', $key, 0, $iv);

    return base64_encode($encrypted);
}

/**
 * Decrypt a stored token.
 *
 * @param string $encryptedToken Encrypted token
 * @return string Plain token
 */
function decrypt_token(string $encryptedToken): string {
    global $CFG;

    // Use Moodle's decryption if available (Moodle 4.0+).
    if (class_exists('\core\encryption')) {
        return \core\encryption::decrypt($encryptedToken);
    }

    // Fallback: use simple decryption.
    $key = hash('sha256', $CFG->secretsaltkey ?? $CFG->passwordsaltmain ?? 'moodle');
    $iv = substr(hash('sha256', $key), 0, 16);
    $decrypted = openssl_decrypt(base64_decode($encryptedToken), 'AES-256-CBC', $key, 0, $iv);

    return $decrypted ?: '';
}
