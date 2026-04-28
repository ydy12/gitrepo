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
 * Plugin settings.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Global settings header.
$settings->add(new admin_setting_heading(
    'assignsubmission_gitrepo/generalsettings',
    get_string('generalsettings', 'assignsubmission_gitrepo'),
    get_string('generalsettings_desc', 'assignsubmission_gitrepo')
));

// Enable plugin by default.
$settings->add(new admin_setting_configcheckbox(
    'assignsubmission_gitrepo/default',
    get_string('default', 'assignsubmission_gitrepo'),
    get_string('default_help', 'assignsubmission_gitrepo'),
    0
));

// Git command path.
$settings->add(new admin_setting_configtext(
    'assignsubmission_gitrepo/gitpath',
    get_string('gitpath', 'assignsubmission_gitrepo'),
    get_string('gitpath_desc', 'assignsubmission_gitrepo'),
    '/usr/bin/git',
    PARAM_PATH
));

// Workspace directory.
$settings->add(new admin_setting_configtext(
    'assignsubmission_gitrepo/workspace',
    get_string('workspace', 'assignsubmission_gitrepo'),
    get_string('workspace_desc', 'assignsubmission_gitrepo'),
    'gitrepo',
    PARAM_TEXT
));

// GitHub settings header.
$settings->add(new admin_setting_heading(
    'assignsubmission_gitrepo/githubsettings',
    get_string('githubsettings', 'assignsubmission_gitrepo'),
    get_string('githubsettings_desc', 'assignsubmission_gitrepo')
));

// GitHub enable.
$settings->add(new admin_setting_configcheckbox(
    'assignsubmission_gitrepo/github_enabled',
    get_string('platform_enabled', 'assignsubmission_gitrepo', 'GitHub'),
    get_string('platform_enabled_desc', 'assignsubmission_gitrepo', 'GitHub'),
    1
));

// GitHub Client ID.
$settings->add(new admin_setting_configtext(
    'assignsubmission_gitrepo/github_clientid',
    get_string('oauth_clientid', 'assignsubmission_gitrepo', 'GitHub'),
    get_string('oauth_clientid_desc', 'assignsubmission_gitrepo', 'GitHub'),
    '',
    PARAM_TEXT
));

// GitHub Client Secret.
$settings->add(new admin_setting_configpasswordunmask(
    'assignsubmission_gitrepo/github_secret',
    get_string('oauth_secret', 'assignsubmission_gitrepo', 'GitHub'),
    get_string('oauth_secret_desc', 'assignsubmission_gitrepo', 'GitHub'),
    ''
));

// Sync settings header.
$settings->add(new admin_setting_heading(
    'assignsubmission_gitrepo/syncsettings',
    get_string('syncsettings', 'assignsubmission_gitrepo'),
    get_string('syncsettings_desc', 'assignsubmission_gitrepo')
));

// Default sync interval.
$settings->add(new admin_setting_configselect(
    'assignsubmission_gitrepo/sync_interval',
    get_string('sync_interval', 'assignsubmission_gitrepo'),
    get_string('sync_interval_desc', 'assignsubmission_gitrepo'),
    1800,
    [
        900 => '15 ' . get_string('minutes'),
        1800 => '30 ' . get_string('minutes'),
        3600 => '1 ' . get_string('hour'),
        7200 => '2 ' . get_string('hours'),
        21600 => '6 ' . get_string('hours'),
        86400 => '1 ' . get_string('day'),
    ]
));

// Max commits to fetch per sync.
$settings->add(new admin_setting_configtext(
    'assignsubmission_gitrepo/max_commits',
    get_string('max_commits', 'assignsubmission_gitrepo'),
    get_string('max_commits_desc', 'assignsubmission_gitrepo'),
    100,
    PARAM_INT
));

// Sync timeout.
$settings->add(new admin_setting_configtext(
    'assignsubmission_gitrepo/sync_timeout',
    get_string('sync_timeout', 'assignsubmission_gitrepo'),
    get_string('sync_timeout_desc', 'assignsubmission_gitrepo'),
    60,
    PARAM_INT
));
