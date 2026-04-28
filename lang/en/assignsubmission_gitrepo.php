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
 * English language strings.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Plugin info.
$string['pluginname'] = 'Git Repository Submission';
$string['gitrepo'] = 'Git Repository';
$string['enabled'] = 'Git Repository Submission';
$string['enabled_help'] = 'If enabled, students can submit by linking their GitHub repository.';

// Platform names.
$string['platform_github'] = 'GitHub';

// Settings.
$string['generalsettings'] = 'General Settings';
$string['generalsettings_desc'] = 'Configure general settings for the Git repository submission plugin.';
$string['default'] = 'Enabled by default';
$string['default_help'] = 'If set, this submission method will be enabled by default for all new assignments.';
$string['gitpath'] = 'Git command path';
$string['gitpath_desc'] = 'Path to the git executable on the server.';
$string['workspace'] = 'Workspace directory';
$string['workspace_desc'] = 'Directory name under moodledata to store cloned repositories.';

// Platform settings.
$string['githubsettings'] = 'GitHub Settings';
$string['githubsettings_desc'] = 'Configure GitHub OAuth application credentials.';
$string['platform_enabled'] = 'Enable {$a}';
$string['platform_enabled_desc'] = 'Allow students to connect repositories from {$a}.';
$string['oauth_clientid'] = '{$a} Client ID';
$string['oauth_clientid_desc'] = 'OAuth application Client ID from {$a}.';
$string['oauth_secret'] = '{$a} Client Secret';
$string['oauth_secret_desc'] = 'OAuth application Client Secret from {$a}.';

// Sync settings.
$string['syncsettings'] = 'Sync Settings';
$string['syncsettings_desc'] = 'Configure repository synchronization settings.';
$string['sync_interval'] = 'Sync interval';
$string['sync_interval_desc'] = 'Default interval between repository synchronizations.';
$string['max_commits'] = 'Maximum commits per sync';
$string['max_commits_desc'] = 'Maximum number of commits to fetch per synchronization.';
$string['sync_timeout'] = 'Sync timeout (seconds)';
$string['sync_timeout_desc'] = 'Maximum time allowed for a single repository sync operation.';

// Assignment settings.
$string['allowedplatforms'] = 'Allowed platforms';
$string['allowedplatforms_help'] = 'Select which Git platforms students can use for this assignment.';
$string['requiredbranch'] = 'Required branch';
$string['requiredbranch_help'] = 'If specified, students must use this branch name. Leave empty to allow any branch.';
$string['requiredbranch_hint'] = 'Note: This assignment requires you to use the branch: {$a}';
$string['mincommits'] = 'Minimum commits required';
$string['mincommits_help'] = 'Minimum number of commits required for the submission to be considered complete. Set to 0 to disable.';
$string['deadlinecheck'] = 'Check deadline commits';
$string['deadlinecheck_help'] = 'If enabled, the system will highlight commits made after the assignment deadline.';
$string['autosync'] = 'Auto-sync repositories';
$string['autosync_help'] = 'If enabled, repositories will be automatically synchronized according to the schedule.';

// Submission form.
$string['gitreposubmission'] = 'Git Repository Submission';
$string['selectplatform'] = 'Select platform';
$string['repositoryurl'] = 'Repository URL';
$string['repositoryurl_help'] = 'Enter the full URL of your Git repository (e.g., https://github.com/username/repo).';
$string['branch'] = 'Branch';
$string['branch_help'] = 'The branch to track for this submission. Default is "main".';
$string['connectaccount'] = 'Connect {$a} account';
$string['disconnectaccount'] = 'Disconnect {$a} account';

// OAuth status.
$string['oauth_connected'] = '{$a}: Connected';
$string['oauth_notconnected'] = '{$a}: Not connected - click to authorize';
$string['oauth_success'] = 'Successfully connected to {$a}!';
$string['oauth_failed'] = 'Failed to connect to {$a}. Please try again.';
$string['oauth_expired'] = 'Your {$a} authorization has expired. Please reconnect.';
$string['oauth_notconfigured'] = '{$a} OAuth is not configured';
$string['oauth_notconfigured_help'] = 'The administrator needs to configure the OAuth Client ID and Secret in the plugin settings before you can connect your account.';

// Submission display.
$string['nosubmission'] = 'No repository submitted';
$string['lastsynced'] = 'Last synced';
$string['neversynced'] = 'Never synced';
$string['syncstatus'] = 'Sync status';
$string['syncstatus_pending'] = 'Pending';
$string['syncstatus_syncing'] = 'Syncing...';
$string['syncstatus_success'] = 'Synced';
$string['syncstatus_failed'] = 'Sync failed';
$string['syncnow'] = 'Sync now';
$string['downloadreposource'] = 'Download repository source';
$string['viewonplatform'] = 'View on {$a}';

// Commits display.
$string['commits'] = 'Commits';
$string['nocommits'] = 'No commits found';
$string['commit'] = 'Commit';
$string['author'] = 'Author';
$string['date'] = 'Date';
$string['message'] = 'Message';
$string['fileschanged'] = 'Files changed';
$string['insertions'] = 'Insertions';
$string['deletions'] = 'Deletions';
$string['viewdiff'] = 'View diff';
$string['viewcommit'] = 'View commit';
$string['latestcommits'] = 'Latest commits';
$string['allcommits'] = 'All commits';
$string['commitsbyauthor'] = 'Commits by author';
$string['afterdeadline'] = 'After deadline';

// Statistics.
$string['statistics'] = 'Statistics';
$string['totalcommits'] = 'Total commits';
$string['totalfileschanged'] = 'Total files changed';
$string['totalinsertions'] = 'Total insertions';
$string['totaldeletions'] = 'Total deletions';
$string['uniqueauthors'] = 'Unique authors';
$string['commithistory'] = 'Commit history';
$string['commitheatmap'] = 'Commit heatmap';
$string['commitheatmapdesc'] = 'Recent activity';

// GitHub issues.
$string['githubissues'] = 'GitHub Issues';
$string['issuesgithubonly'] = 'Issues are only available for GitHub repositories.';
$string['syncissues'] = 'Sync issues from GitHub';
$string['noissuesyet'] = 'No issues have been synced yet. Use “Sync issues from GitHub” to pull the list.';
$string['issuessyncedmsg'] = 'Issues synced: {$a}';
$string['issuestate_open'] = 'Open';
$string['issuestate_closed'] = 'Closed';
$string['issuecommentlabel'] = 'Comment';
$string['issuecommentplaceholder'] = 'Your comment will be posted to GitHub on this issue (Markdown supported).';
$string['postissuecomment'] = 'Post comment to GitHub';
$string['issuecommentposted'] = 'Your comment was posted to GitHub.';
$string['emptycomment'] = 'Comment cannot be empty.';

// Diff viewer.
$string['diffviewer'] = 'Diff Viewer';
$string['viewlargediff'] = 'View full diff on {$a}';
$string['difftoobig'] = 'This diff is too large to display inline.';
$string['nodiffavailable'] = 'No diff available for this commit.';
$string['addedlines'] = '+{$a} lines added';
$string['removedlines'] = '-{$a} lines removed';
$string['forceshowfulldiff'] = 'Force show full diff';

// Private repository.
$string['privaterepo'] = 'Private Repository';
$string['privaterepo_hint'] = 'Cannot access this private repository. The repository owner\'s authorization may have expired, or you may not have permission to access it. Please contact the student to re-authorize.';
$string['privaterepo_teacher_hint'] = 'To view code diffs for student private repositories, you can: 1) Ask the student to re-authorize their Git platform account, or 2) If the student has granted you access to the repository, connect your own Git account to access the diff.';

// Errors.
$string['invalidstate'] = 'Invalid OAuth state: {$a}';
$string['invalidrepourl'] = 'Invalid repository URL format';
$string['oautherror'] = 'OAuth error: {$a}';
$string['httprequestfailed'] = 'HTTP request failed: {$a}';
$string['reponotfound'] = 'Repository not found or not accessible';
$string['syncerror'] = 'Sync error: {$a}';
$string['platformnotenabled'] = 'Platform {$a} is not enabled';
$string['oauthrequired'] = 'Please connect your {$a} account first';
$string['branchmismatch'] = 'Repository must use branch: {$a}';
$string['mincommitsnotmet'] = 'Minimum {$a} commits required';
$string['apierror'] = 'API error: {$a}';
$string['invalidplatform'] = 'Invalid platform specified';
$string['servicenotfound'] = 'Service class not found';
$string['notokenreceived'] = 'No access token received from the platform';
$string['refreshnotsupported'] = 'Token refresh is not supported for this platform';
$string['snapshotdownloaderror'] = 'Failed to download repository source: {$a}';
$string['snapshotnotready'] = 'Local source snapshot is not available on the server yet.';
$string['snapshotdownloadready'] = 'Snapshot found. Starting browser download.';
$string['snapshotloadinghint'] = 'The server is fetching repository source code. Please wait, this may take a while.';
$string['snapshotloadingbutton'] = 'Saving and fetching repository code...';
$string['snapshotexistsdue'] = 'Due-date source snapshot already exists.';
$string['snapshotexistscutoff'] = 'Cutoff-date source snapshot already exists.';
$string['snapshot_db_upgrade_required'] = 'Database schema is outdated. Please run Moodle upgrade (admin) so the assignsubmission_gitrepo plugin is updated to the latest version.';

// Tasks.
$string['task_sync_repositories'] = 'Sync Git repositories';
$string['task_process_snapshots'] = 'Process repository source snapshots';
$string['task_cleanup_expired_tokens'] = 'Cleanup expired OAuth tokens';

// Events.
$string['event_repository_synced'] = 'Repository synced';
$string['event_submission_created'] = 'Git repository submission created';

// Privacy.
$string['privacy:metadata:assignsubmission_gitrepo'] = 'Stores repository submission data including URLs and sync status.';
$string['privacy:metadata:assignsubmission_gitrepo:userid'] = 'User ID of the submission owner.';
$string['privacy:metadata:assignsubmission_gitrepo:repo_url'] = 'URL of the submitted repository.';
$string['privacy:metadata:assignsubmission_gitrepo:platform'] = 'Git platform (GitHub).';
$string['privacy:metadata:assignsubmission_gitrepo_commits'] = 'Stores commit information synced from repositories.';
$string['privacy:metadata:assignsubmission_gitrepo_oauth'] = 'Stores OAuth tokens for Git platforms.';
$string['privacy:metadata:assignsubmission_gitrepo_oauth:access_token'] = 'Encrypted OAuth access token.';
$string['privacy:metadata:assignsubmission_gitrepo_issues'] = 'Stores issue titles and descriptions synced from GitHub.';
$string['privacy:metadata:assignsubmission_gitrepo_issues:title'] = 'Issue title.';
$string['privacy:metadata:assignsubmission_gitrepo_issues:body'] = 'Issue body text.';
$string['privacy:metadata:assignsubmission_gitrepo_issue_comments'] = 'Stores comments posted from Moodle to GitHub issues.';
$string['privacy:metadata:assignsubmission_gitrepo_issue_comments:userid'] = 'User who posted the comment from Moodle.';
$string['privacy:metadata:assignsubmission_gitrepo_issue_comments:body'] = 'Comment text sent to GitHub.';

// Remote source snapshots (git clone to server).
$string['snapshotsaveddue'] = 'Due-date source snapshot saved locally.';
$string['snapshotsavedcutoff'] = 'Cutoff date source snapshot saved locally.';

// Log.
$string['logformat'] = '{$a->platform}: {$a->repo}';

// Capabilities.
$string['gitrepo:view'] = 'View Git repository submissions';
$string['gitrepo:viewcommits'] = 'View commit details';
$string['gitrepo:configure'] = 'Configure Git repository settings';
$string['gitrepo:sync'] = 'Manually sync repositories';
$string['gitrepo:viewall'] = 'View all students\' repositories';
$string['gitrepo:export'] = 'Export repository statistics';
$string['gitrepo:commentissue'] = 'Post comments on GitHub issues from Moodle';

