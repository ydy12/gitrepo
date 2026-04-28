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

/**
 * Scheduled task to cleanup expired OAuth tokens.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_expired_tokens extends \core\task\scheduled_task {

    /**
     * Get the name of this task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_cleanup_expired_tokens', 'assignsubmission_gitrepo');
    }

    /**
     * Execute the task.
     *
     * @return void
     */
    public function execute(): void {
        global $DB;

        mtrace('Cleaning up expired OAuth tokens...');

        $now = time();

        // Find expired tokens that have refresh tokens - attempt to refresh.
        $expiredWithRefresh = $DB->get_records_sql(
            "SELECT * FROM {assignsubmission_gitrepo_oauth}
             WHERE token_expires IS NOT NULL
               AND token_expires < ?
               AND refresh_token IS NOT NULL",
            [$now]
        );

        $refreshed = 0;
        $deleted = 0;

        foreach ($expiredWithRefresh as $oauth) {
            try {
                $this->refresh_token($oauth);
                $refreshed++;
                mtrace("  Refreshed token for user {$oauth->userid} on {$oauth->platform}");
            } catch (\Throwable $e) {
                // If refresh fails, delete the token.
                $DB->delete_records('assignsubmission_gitrepo_oauth', ['id' => $oauth->id]);
                $deleted++;
                mtrace("  Deleted expired token for user {$oauth->userid} on {$oauth->platform}: " . $e->getMessage());
            }
        }

        // Delete tokens that are expired and have no refresh token.
        // Also delete tokens for users that no longer exist.
        $deleteCount = $DB->execute(
            "DELETE FROM {assignsubmission_gitrepo_oauth}
             WHERE (token_expires IS NOT NULL AND token_expires < ? AND refresh_token IS NULL)
                OR userid NOT IN (SELECT id FROM {user})",
            [$now]
        );

        mtrace("Cleanup complete: {$refreshed} refreshed, {$deleted} deleted due to refresh failure.");
    }

    /**
     * Attempt to refresh an expired token.
     *
     * @param \stdClass $oauth OAuth record
     * @return void
     * @throws \Exception
     */
    protected function refresh_token(\stdClass $oauth): void {
        global $DB;

        $serviceClass = '\\assignsubmission_gitrepo\\service\\' . $oauth->platform . '_service';
        if (!class_exists($serviceClass)) {
            throw new \Exception('Service class not found');
        }

        $service = new $serviceClass();

        // Decrypt refresh token.
        $refreshToken = $this->decrypt_token($oauth->refresh_token);

        // Attempt refresh.
        $tokenData = $service->refresh_token($refreshToken);

        if (empty($tokenData['access_token'])) {
            throw new \Exception('No access token received');
        }

        // Update the record.
        $now = time();
        $DB->update_record('assignsubmission_gitrepo_oauth', (object) [
            'id' => $oauth->id,
            'access_token' => $this->encrypt_token($tokenData['access_token']),
            'refresh_token' => !empty($tokenData['refresh_token'])
                ? $this->encrypt_token($tokenData['refresh_token'])
                : $oauth->refresh_token,
            'token_expires' => !empty($tokenData['expires_in'])
                ? $now + $tokenData['expires_in']
                : null,
            'timemodified' => $now,
        ]);
    }

    /**
     * Encrypt a token for storage.
     *
     * @param string $token Plain token
     * @return string Encrypted token
     */
    protected function encrypt_token(string $token): string {
        global $CFG;

        if (class_exists('\core\encryption')) {
            return \core\encryption::encrypt($token);
        }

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
}
