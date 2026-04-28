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
 * Download existing local snapshot as a browser file.
 *
 * This endpoint only serves snapshots already stored under moodledata.
 * It does not clone from remote repository providers.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->libdir . '/filelib.php');

$cmid = required_param('cmid', PARAM_INT);
$submissionid = required_param('sid', PARAM_INT);
$sesskey = required_param('sesskey', PARAM_RAW);
$returnurlparam = optional_param('returnurl', '', PARAM_LOCALURL);
$ajax = optional_param('ajax', 0, PARAM_BOOL);

require_sesskey();

$cm = get_coursemodule_from_id('assign', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$context = context_module::instance($cm->id);

require_login($course, false, $cm);
require_capability('assignsubmission/gitrepo:sync', $context);

$submission = $DB->get_record('assign_submission', ['id' => $submissionid], '*', MUST_EXIST);
$repo = $DB->get_record('assignsubmission_gitrepo', ['submission' => $submissionid], '*', MUST_EXIST);
/**
 * Determine whether a path points to a valid local snapshot directory.
 *
 * @param string $path
 * @param string $dataroot
 * @return bool
 */
$is_valid_snapshot_dir = function(string $path, string $dataroot): bool {
    if ($path === '' || !is_dir($path)) {
        return false;
    }
    $realpath = realpath($path);
    $realdataroot = realpath($dataroot);
    if ($realpath === false || $realdataroot === false) {
        return false;
    }
    if (strpos($realpath, $realdataroot . DIRECTORY_SEPARATOR) !== 0 && $realpath !== $realdataroot) {
        return false;
    }
    $entries = @scandir($realpath);
    if (!is_array($entries)) {
        return false;
    }
    return count(array_diff($entries, ['.', '..'])) > 0;
};

/**
 * Build zip archive for a snapshot directory.
 *
 * @param string $snapshotpath
 * @param string $zipfilepath
 * @return bool
 */
$create_snapshot_zip = function(string $snapshotpath, string $zipfilepath): bool {
    $packer = get_file_packer('application/zip');
    if (!$packer) {
        return false;
    }
    $foldername = clean_filename((string) basename($snapshotpath));
    if ($foldername === '') {
        $foldername = 'repository_snapshot';
    }
    return (bool) $packer->archive_to_pathname([$foldername => $snapshotpath], $zipfilepath, true);
};

$snapshotpath = '';
$candidates = [
    [
        'path' => (string) ($repo->snapshot_path ?? ''),
        'time' => (int) ($repo->snapshot_time ?? 0),
    ],
    [
        'path' => (string) ($repo->snapshot_cutoff_path ?? ''),
        'time' => (int) ($repo->snapshot_cutoff_time ?? 0),
    ],
];
usort($candidates, function(array $a, array $b): int {
    return $b['time'] <=> $a['time'];
});
foreach ($candidates as $candidate) {
    $candidatepath = (string) ($candidate['path'] ?? '');
    if ($is_valid_snapshot_dir($candidatepath, $CFG->dataroot)) {
        $snapshotpath = (string) realpath($candidatepath);
        break;
    }
}

if ($snapshotpath === '') {
    $message = get_string('snapshotnotready', 'assignsubmission_gitrepo');
    if ($ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => $message]);
        die();
    }
    $returnurl = !empty($returnurlparam)
        ? new moodle_url($returnurlparam)
        : new moodle_url('/mod/assign/view.php', ['id' => $cmid]);
    redirect($returnurl, $message, null, \core\output\notification::NOTIFY_ERROR);
}

if ($ajax) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'message' => get_string('snapshotdownloadready', 'assignsubmission_gitrepo'),
    ]);
    die();
}

$zipdir = make_temp_directory('assignsubmission_gitrepo_downloads');
$tempbase = tempnam($zipdir, 'snapshot_');
if ($tempbase === false) {
    $message = get_string('snapshotdownloaderror', 'assignsubmission_gitrepo', 'Failed to create temporary file.');
    $returnurl = !empty($returnurlparam)
        ? new moodle_url($returnurlparam)
        : new moodle_url('/mod/assign/view.php', ['id' => $cmid]);
    redirect($returnurl, $message, null, \core\output\notification::NOTIFY_ERROR);
}
@unlink($tempbase);
$zipfilepath = $tempbase . '.zip';

if (!$create_snapshot_zip($snapshotpath, $zipfilepath) || !file_exists($zipfilepath)) {
    $message = get_string('snapshotdownloaderror', 'assignsubmission_gitrepo', 'Failed to create zip archive.');
    $returnurl = !empty($returnurlparam)
        ? new moodle_url($returnurlparam)
        : new moodle_url('/mod/assign/view.php', ['id' => $cmid]);
    redirect($returnurl, $message, null, \core\output\notification::NOTIFY_ERROR);
}

$zipfilename = clean_filename(
    $repo->repo_owner . '_' . $repo->repo_name . '_' . date('Ymd_His') . '.zip'
);
if ($zipfilename === '.zip') {
    $zipfilename = 'repository_snapshot_' . date('Ymd_His') . '.zip';
}

send_temp_file($zipfilepath, $zipfilename);
