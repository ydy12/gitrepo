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
 * Diff viewer page for Git commits.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');

// Get parameters.
$cmid = required_param('cmid', PARAM_INT);
$commitid = required_param('commit', PARAM_INT);
$showfull = optional_param('full', 0, PARAM_INT); // Show full diff even if large.

// Get course module and context.
$cm = get_coursemodule_from_id('assign', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$context = context_module::instance($cm->id);

// Require login and capability.
require_login($course, false, $cm);
require_capability('assignsubmission/gitrepo:viewcommits', $context);

// Get the commit record.
$commit = $DB->get_record('assignsubmission_gitrepo_commits', ['id' => $commitid], '*', MUST_EXIST);

// Get the repository record.
$repo = $DB->get_record('assignsubmission_gitrepo', ['id' => $commit->repoid], '*', MUST_EXIST);

// Set up the page.
$PAGE->set_url('/mod/assign/submission/gitrepo/diff.php', ['cmid' => $cmid, 'commit' => $commitid]);
$PAGE->set_context($context);
$PAGE->set_title(get_string('diffviewer', 'assignsubmission_gitrepo'));
$PAGE->set_heading($course->fullname);
$PAGE->set_pagelayout('standard');

// Add CSS for diff display.
$PAGE->requires->css(new moodle_url('/mod/assign/submission/gitrepo/styles.css'));

// Get the platform service.
$serviceClass = '\\assignsubmission_gitrepo\\service\\' . $repo->platform . '_service';
if (!class_exists($serviceClass)) {
    throw new moodle_exception('servicenotfound', 'assignsubmission_gitrepo');
}
$service = new $serviceClass();

// Try to get diff from API.
$diffData = null;
$error = null;
$tokenSource = '';

/**
 * Try to get access token from a user.
 */
function try_get_token($userid, $platform) {
    global $DB;
    $oauth = $DB->get_record('assignsubmission_gitrepo_oauth', [
        'userid' => $userid,
        'platform' => $platform,
    ]);
    if ($oauth && !empty($oauth->access_token)) {
        return decrypt_token($oauth->access_token);
    }
    return null;
}

// First try: Use the student's (repository owner's) token.
$accessToken = try_get_token($repo->userid, $repo->platform);
$tokenSource = 'student';

// Second try: If we're a teacher and student's token doesn't work, try our own token.
if (!$accessToken && $USER->id != $repo->userid) {
    $accessToken = try_get_token($USER->id, $repo->platform);
    $tokenSource = 'teacher';
}

if ($accessToken) {
    try {
        // Get commit diff from API.
        $diffData = $service->get_commit_diff(
            $accessToken,
            $repo->repo_owner,
            $repo->repo_name,
            $commit->commit_hash
        );
    } catch (Exception $e) {
        // If student's token failed, try teacher's token.
        if ($tokenSource === 'student' && $USER->id != $repo->userid) {
            $teacherToken = try_get_token($USER->id, $repo->platform);
            if ($teacherToken) {
                try {
                    $diffData = $service->get_commit_diff(
                        $teacherToken,
                        $repo->repo_owner,
                        $repo->repo_name,
                        $commit->commit_hash
                    );
                    $tokenSource = 'teacher';
                } catch (Exception $e2) {
                    $error = get_string('privaterepo_hint', 'assignsubmission_gitrepo');
                }
            } else {
                $error = get_string('privaterepo_hint', 'assignsubmission_gitrepo');
            }
        } else {
            $error = $e->getMessage();
        }
    }
} else {
    $error = get_string('oauthrequired', 'assignsubmission_gitrepo', $service->get_name());
}

// Generate platform URL.
$commitUrl = $service->generate_commit_url($repo->repo_owner, $repo->repo_name, $commit->commit_hash);

// Output the page.
echo $OUTPUT->header();

echo $OUTPUT->heading(get_string('diffviewer', 'assignsubmission_gitrepo'));

// Navigation breadcrumb.
echo '<nav aria-label="breadcrumb" class="mb-3">';
echo '<ol class="breadcrumb">';
echo '<li class="breadcrumb-item"><a href="' . new moodle_url('/mod/assign/view.php', ['id' => $cmid]) . '">' . get_string('modulename', 'assign') . '</a></li>';
echo '<li class="breadcrumb-item active">' . get_string('diffviewer', 'assignsubmission_gitrepo') . '</li>';
echo '</ol>';
echo '</nav>';

// Commit info card.
echo '<div class="card mb-3">';
echo '<div class="card-header bg-primary text-white">';
echo '<h5 class="mb-0">';
echo '<i class="fa fa-code-fork mr-2"></i>';
echo '<code class="text-white">' . substr($commit->commit_hash, 0, 7) . '</code>';
echo '</h5>';
echo '</div>';
echo '<div class="card-body">';

// Commit message.
echo '<div class="mb-3">';
echo '<h6>' . s($commit->message) . '</h6>';
echo '</div>';

// Author and date.
echo '<div class="row">';
echo '<div class="col-md-6">';
echo '<p class="mb-1"><i class="fa fa-user mr-2 text-muted"></i><strong>' . get_string('author', 'assignsubmission_gitrepo') . ':</strong> ' .
     s($commit->author_name) . ' &lt;' . s($commit->author_email) . '&gt;</p>';
echo '</div>';
echo '<div class="col-md-6">';
echo '<p class="mb-1"><i class="fa fa-calendar mr-2 text-muted"></i><strong>' . get_string('date', 'assignsubmission_gitrepo') . ':</strong> ' .
     userdate($commit->commit_date, get_string('strftimedatetime', 'langconfig')) . '</p>';
echo '</div>';
echo '</div>';

// Stats.
echo '<div class="mt-3">';
if ($diffData && isset($diffData['stats'])) {
    echo '<span class="badge badge-secondary mr-2"><i class="fa fa-file-o mr-1"></i>' .
         count($diffData['files']) . ' ' . get_string('fileschanged', 'assignsubmission_gitrepo') . '</span>';
    echo '<span class="badge badge-success mr-2">+' . ($diffData['stats']['additions'] ?? 0) . ' ' .
         get_string('insertions', 'assignsubmission_gitrepo') . '</span>';
    echo '<span class="badge badge-danger">-' . ($diffData['stats']['deletions'] ?? 0) . ' ' .
         get_string('deletions', 'assignsubmission_gitrepo') . '</span>';
} elseif ($commit->files_changed > 0 || $commit->insertions > 0 || $commit->deletions > 0) {
    echo '<span class="badge badge-secondary mr-2"><i class="fa fa-file-o mr-1"></i>' .
         $commit->files_changed . ' ' . get_string('fileschanged', 'assignsubmission_gitrepo') . '</span>';
    echo '<span class="badge badge-success mr-2">+' . $commit->insertions . '</span>';
    echo '<span class="badge badge-danger">-' . $commit->deletions . '</span>';
}
echo '</div>';

// Action buttons.
echo '<div class="mt-3">';
echo '<a href="' . $commitUrl . '" target="_blank" rel="noopener" class="btn btn-primary">';
echo '<i class="fa fa-external-link mr-1"></i>';
echo get_string('viewlargediff', 'assignsubmission_gitrepo', $service->get_name());
echo '</a>';
echo '</div>';

echo '</div>';
echo '</div>';

// Private repo hint for teachers.
if ($repo->is_private && has_capability('assignsubmission/gitrepo:viewall', $context)) {
    echo '<div class="alert alert-info">';
    echo '<i class="fa fa-lock mr-2"></i>';
    echo '<strong>' . get_string('privaterepo', 'assignsubmission_gitrepo') . '</strong> - ';
    echo get_string('privaterepo_teacher_hint', 'assignsubmission_gitrepo');
    echo '</div>';
}

// Display diff or error.
if ($error) {
    echo '<div class="alert alert-warning">';
    echo '<i class="fa fa-exclamation-triangle mr-2"></i>';
    echo $error;
    echo '<div class="mt-2">';
    echo '<a href="' . $commitUrl . '" target="_blank" class="btn btn-sm btn-outline-primary">';
    echo '<i class="fa fa-external-link mr-1"></i>' . get_string('viewonplatform', 'assignsubmission_gitrepo', $service->get_name());
    echo '</a>';
    echo '</div>';
    echo '</div>';
} elseif ($diffData && !empty($diffData['files'])) {
    // File list accordion.
    echo '<div class="card">';
    echo '<div class="card-header d-flex justify-content-between align-items-center">';
    echo '<h5 class="mb-0"><i class="fa fa-files-o mr-2"></i>' . get_string('fileschanged', 'assignsubmission_gitrepo') . ' (' . count($diffData['files']) . ')</h5>';
    echo '<div>';
    echo '<button class="btn btn-sm btn-outline-secondary mr-1" onclick="expandAllDiffs()"><i class="fa fa-expand"></i> 展开全部</button>';
    echo '<button class="btn btn-sm btn-outline-secondary" onclick="collapseAllDiffs()"><i class="fa fa-compress"></i> 折叠全部</button>';
    echo '</div>';
    echo '</div>';
    echo '<div class="list-group list-group-flush" id="diff-files">';

    $fileIndex = 0;
    foreach ($diffData['files'] as $file) {
        $fileIndex++;
        $statusClass = '';
        $statusIcon = 'file-o';
        $statusBadge = '';
        switch ($file['status'] ?? 'modified') {
            case 'added':
                $statusClass = 'border-left-success';
                $statusIcon = 'plus-circle';
                $statusBadge = '<span class="badge badge-success ml-2">新增</span>';
                break;
            case 'removed':
            case 'deleted':
                $statusClass = 'border-left-danger';
                $statusIcon = 'minus-circle';
                $statusBadge = '<span class="badge badge-danger ml-2">删除</span>';
                break;
            case 'modified':
                $statusClass = 'border-left-warning';
                $statusIcon = 'pencil';
                $statusBadge = '<span class="badge badge-warning ml-2">修改</span>';
                break;
            case 'renamed':
                $statusClass = 'border-left-info';
                $statusIcon = 'arrows-h';
                $statusBadge = '<span class="badge badge-info ml-2">重命名</span>';
                break;
        }

        echo '<div class="list-group-item p-0 ' . $statusClass . '" style="border-left-width: 4px !important;">';

        // File header (clickable).
        echo '<div class="p-3 d-flex justify-content-between align-items-center bg-light cursor-pointer" ';
        echo 'onclick="toggleDiff(' . $fileIndex . ')" style="cursor: pointer;">';
        echo '<div>';
        echo '<i class="fa fa-' . $statusIcon . ' mr-2"></i>';
        echo '<code>' . s($file['filename']) . '</code>';
        echo $statusBadge;
        echo '</div>';
        echo '<div>';
        echo '<span class="text-success mr-2">+' . ($file['additions'] ?? 0) . '</span>';
        echo '<span class="text-danger mr-2">-' . ($file['deletions'] ?? 0) . '</span>';
        echo '<i class="fa fa-chevron-down" id="icon-' . $fileIndex . '"></i>';
        echo '</div>';
        echo '</div>';

        // Diff content (collapsible).
        echo '<div id="diff-' . $fileIndex . '" class="diff-content" style="display: none;">';

        if (!empty($file['patch'])) {
            $patchLines = explode("\n", $file['patch']);
            $lineCount = count($patchLines);

            // Show diff if not too large, or if user requested full view.
            $maxLines = $showfull ? 2000 : 500;
            if ($lineCount <= $maxLines) {
                echo '<pre class="m-0 p-2" style="font-size: 12px; line-height: 1.4; overflow-x: auto; background: #f8f9fa;">';
                foreach ($patchLines as $line) {
                    $lineStyle = '';
                    if (strpos($line, '+') === 0 && strpos($line, '+++') !== 0) {
                        $lineStyle = 'background-color: #e6ffed; color: #22863a;';
                    } elseif (strpos($line, '-') === 0 && strpos($line, '---') !== 0) {
                        $lineStyle = 'background-color: #ffeef0; color: #cb2431;';
                    } elseif (strpos($line, '@@') === 0) {
                        $lineStyle = 'background-color: #f1f8ff; color: #0366d6;';
                    }
                    echo '<div style="' . $lineStyle . ' white-space: pre;">' . s($line) . '</div>';
                }
                echo '</pre>';
            } else {
                // Diff too large.
                echo '<div class="p-3 text-center bg-light">';
                echo '<i class="fa fa-file-text-o fa-2x text-muted mb-2"></i>';
                echo '<p class="mb-2">' . get_string('difftoobig', 'assignsubmission_gitrepo') . ' (' . $lineCount . ' 行)</p>';
                echo '<div>';
                $fullUrl = new moodle_url('/mod/assign/submission/gitrepo/diff.php', [
                    'cmid' => $cmid,
                    'commit' => $commitid,
                    'full' => 1,
                ]);
                echo '<a href="' . $fullUrl->out() . '" class="btn btn-sm btn-outline-primary mr-2">';
                echo '<i class="fa fa-expand mr-1"></i>强制显示完整差异</a>';

                // Generate file URL on platform.
                $fileUrl = $commitUrl; // Fallback to commit URL.
                echo '<a href="' . $fileUrl . '" target="_blank" class="btn btn-sm btn-outline-secondary">';
                echo '<i class="fa fa-external-link mr-1"></i>在 ' . $service->get_name() . ' 上查看</a>';
                echo '</div>';
                echo '</div>';
            }
        } else {
            echo '<div class="p-3 text-center text-muted">';
            echo '<i class="fa fa-file-o mr-1"></i>';
            echo get_string('nodiffavailable', 'assignsubmission_gitrepo');
            echo '</div>';
        }

        echo '</div>'; // diff-content
        echo '</div>'; // list-group-item
    }

    echo '</div>'; // list-group
    echo '</div>'; // card
} else {
    echo '<div class="alert alert-info">';
    echo '<i class="fa fa-info-circle mr-2"></i>';
    echo get_string('nodiffavailable', 'assignsubmission_gitrepo');
    echo '<div class="mt-2">';
    echo '<a href="' . $commitUrl . '" target="_blank" class="btn btn-sm btn-primary">';
    echo '<i class="fa fa-external-link mr-1"></i>' . get_string('viewonplatform', 'assignsubmission_gitrepo', $service->get_name());
    echo '</a>';
    echo '</div>';
    echo '</div>';
}

// Back button.
echo '<div class="mt-3">';
echo '<a href="javascript:history.back()" class="btn btn-secondary">';
echo '<i class="fa fa-arrow-left mr-1"></i>';
echo get_string('back');
echo '</a>';
echo '</div>';

// JavaScript for accordion.
echo '<script>
function toggleDiff(index) {
    var content = document.getElementById("diff-" + index);
    var icon = document.getElementById("icon-" + index);
    if (content.style.display === "none") {
        content.style.display = "block";
        icon.className = "fa fa-chevron-up";
    } else {
        content.style.display = "none";
        icon.className = "fa fa-chevron-down";
    }
}

function expandAllDiffs() {
    var diffs = document.querySelectorAll("[id^=diff-]");
    var icons = document.querySelectorAll("[id^=icon-]");
    diffs.forEach(function(diff) {
        diff.style.display = "block";
    });
    icons.forEach(function(icon) {
        icon.className = "fa fa-chevron-up";
    });
}

function collapseAllDiffs() {
    var diffs = document.querySelectorAll("[id^=diff-]");
    var icons = document.querySelectorAll("[id^=icon-]");
    diffs.forEach(function(diff) {
        diff.style.display = "none";
    });
    icons.forEach(function(icon) {
        icon.className = "fa fa-chevron-down";
    });
}

// Auto-expand first file.
document.addEventListener("DOMContentLoaded", function() {
    var firstDiff = document.getElementById("diff-1");
    var firstIcon = document.getElementById("icon-1");
    if (firstDiff) {
        firstDiff.style.display = "block";
        if (firstIcon) firstIcon.className = "fa fa-chevron-up";
    }
});
</script>';

echo $OUTPUT->footer();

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
