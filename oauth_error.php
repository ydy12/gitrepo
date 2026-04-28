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
 * OAuth error display page.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');

require_login();

$error = required_param('error', PARAM_ALPHA);
$platform = required_param('platform', PARAM_ALPHA);

$PAGE->set_url('/mod/assign/submission/gitrepo/oauth_error.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_title(get_string('pluginname', 'assignsubmission_gitrepo'));
$PAGE->set_heading(get_string('pluginname', 'assignsubmission_gitrepo'));

echo $OUTPUT->header();

$platformName = get_string('platform_' . $platform, 'assignsubmission_gitrepo');

if ($error === 'notconfigured') {
    echo $OUTPUT->notification(
        get_string('oauth_notconfigured', 'assignsubmission_gitrepo', $platformName),
        \core\output\notification::NOTIFY_ERROR
    );

    echo html_writer::tag('p', get_string('oauth_notconfigured_help', 'assignsubmission_gitrepo'));

    if (is_siteadmin()) {
        $settingsUrl = new moodle_url('/admin/settings.php', [
            'section' => 'assignsubmission_gitrepo',
        ]);
        echo html_writer::tag('p',
            html_writer::link($settingsUrl, get_string('configuresettings', 'admin'), ['class' => 'btn btn-primary'])
        );
    }
}

echo $OUTPUT->footer();
