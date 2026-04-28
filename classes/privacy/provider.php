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

namespace assignsubmission_gitrepo\privacy;

defined('MOODLE_INTERNAL') || die();

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\writer;
use mod_assign\privacy\assign_plugin_request_data;

/**
 * Privacy API provider for assignsubmission_gitrepo.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \mod_assign\privacy\assignsubmission_provider,
    \mod_assign\privacy\assignsubmission_user_provider {

    /**
     * Return meta data about this plugin.
     *
     * @param collection $collection A list of information to add to.
     * @return collection The updated collection.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'assignsubmission_gitrepo',
            [
                'assignment' => 'privacy:metadata:assignsubmission_gitrepo:assignment',
                'submission' => 'privacy:metadata:assignsubmission_gitrepo:submission',
                'userid' => 'privacy:metadata:assignsubmission_gitrepo:userid',
                'platform' => 'privacy:metadata:assignsubmission_gitrepo:platform',
                'repo_url' => 'privacy:metadata:assignsubmission_gitrepo:repo_url',
                'repo_owner' => 'privacy:metadata:assignsubmission_gitrepo:repo_owner',
                'repo_name' => 'privacy:metadata:assignsubmission_gitrepo:repo_name',
            ],
            'privacy:metadata:assignsubmission_gitrepo'
        );

        $collection->add_database_table(
            'assignsubmission_gitrepo_commits',
            [
                'author_name' => 'privacy:metadata:assignsubmission_gitrepo_commits:author_name',
                'author_email' => 'privacy:metadata:assignsubmission_gitrepo_commits:author_email',
                'message' => 'privacy:metadata:assignsubmission_gitrepo_commits:message',
            ],
            'privacy:metadata:assignsubmission_gitrepo_commits'
        );

        $collection->add_database_table(
            'assignsubmission_gitrepo_oauth',
            [
                'userid' => 'privacy:metadata:assignsubmission_gitrepo_oauth:userid',
                'platform' => 'privacy:metadata:assignsubmission_gitrepo_oauth:platform',
                'access_token' => 'privacy:metadata:assignsubmission_gitrepo_oauth:access_token',
                'platform_username' => 'privacy:metadata:assignsubmission_gitrepo_oauth:platform_username',
            ],
            'privacy:metadata:assignsubmission_gitrepo_oauth'
        );

        $collection->add_database_table(
            'assignsubmission_gitrepo_issues',
            [
                'title' => 'privacy:metadata:assignsubmission_gitrepo_issues:title',
                'body' => 'privacy:metadata:assignsubmission_gitrepo_issues:body',
            ],
            'privacy:metadata:assignsubmission_gitrepo_issues'
        );

        $collection->add_database_table(
            'assignsubmission_gitrepo_issue_comments',
            [
                'userid' => 'privacy:metadata:assignsubmission_gitrepo_issue_comments:userid',
                'body' => 'privacy:metadata:assignsubmission_gitrepo_issue_comments:body',
            ],
            'privacy:metadata:assignsubmission_gitrepo_issue_comments'
        );

        return $collection;
    }

    /**
     * Export all user data for the specified submission.
     *
     * @param assign_plugin_request_data $exportdata Data to export
     * @return void
     */
    public static function export_submission_user_data(assign_plugin_request_data $exportdata): void {
        global $DB;

        $submission = $exportdata->get_pluginobject();
        $context = $exportdata->get_context();

        // Get repository data.
        $repo = $DB->get_record('assignsubmission_gitrepo', [
            'submission' => $submission->id,
        ]);

        if ($repo) {
            // Get commits.
            $commits = $DB->get_records('assignsubmission_gitrepo_commits', [
                'repoid' => $repo->id,
            ], 'commit_date DESC');

            $data = (object) [
                'platform' => $repo->platform,
                'repo_url' => $repo->repo_url,
                'repo_owner' => $repo->repo_owner,
                'repo_name' => $repo->repo_name,
                'branch' => $repo->branch,
                'commits' => [],
            ];

            foreach ($commits as $commit) {
                $data->commits[] = (object) [
                    'hash' => $commit->commit_hash,
                    'author' => $commit->author_name . ' <' . $commit->author_email . '>',
                    'date' => transform::datetime($commit->commit_date),
                    'message' => $commit->message,
                    'insertions' => $commit->insertions,
                    'deletions' => $commit->deletions,
                ];
            }

            writer::with_context($context)
                ->export_data(['gitrepo'], $data);
        }
    }

    /**
     * Delete all user data for the specified submission.
     *
     * @param assign_plugin_request_data $deletedata Data to delete
     * @return void
     */
    public static function delete_submission_for_userid(assign_plugin_request_data $deletedata): void {
        global $DB;

        $submission = $deletedata->get_pluginobject();

        // Get repository.
        $repo = $DB->get_record('assignsubmission_gitrepo', [
            'submission' => $submission->id,
        ]);

        if ($repo) {
            self::delete_issues_for_repoids([$repo->id]);
            // Delete commits.
            $DB->delete_records('assignsubmission_gitrepo_commits', ['repoid' => $repo->id]);

            // Delete repository.
            $DB->delete_records('assignsubmission_gitrepo', ['id' => $repo->id]);
        }
    }

    /**
     * Delete all user data for the specified context.
     *
     * @param assign_plugin_request_data $deletedata Data to delete
     * @return void
     */
    public static function delete_submission_for_context(assign_plugin_request_data $deletedata): void {
        global $DB;

        $assignid = $deletedata->get_assignid();

        // Get all repositories for this assignment.
        $repos = $DB->get_records('assignsubmission_gitrepo', ['assignment' => $assignid], '', 'id');

        if ($repos) {
            $repoids = array_keys($repos);
            list($insql, $params) = $DB->get_in_or_equal($repoids);

            self::delete_issues_for_repoids($repoids);

            // Delete commits.
            $DB->delete_records_select('assignsubmission_gitrepo_commits', "repoid $insql", $params);

            // Delete repositories.
            $DB->delete_records('assignsubmission_gitrepo', ['assignment' => $assignid]);
        }
    }

    /**
     * Get the list of users who have data within a context.
     *
     * @param userlist $userlist The userlist containing the list of users
     * @return void
     */
    public static function get_userids_from_context(userlist $userlist): void {
        $context = $userlist->get_context();

        if ($context->contextlevel != CONTEXT_MODULE) {
            return;
        }

        $sql = "SELECT gr.userid
                FROM {assignsubmission_gitrepo} gr
                JOIN {assign_submission} s ON s.id = gr.submission
                JOIN {assign} a ON a.id = s.assignment
                JOIN {course_modules} cm ON cm.instance = a.id
                JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
                WHERE cm.id = ?";

        $userlist->add_from_sql('userid', $sql, [$context->instanceid]);
    }

    /**
     * Delete all data for a list of users in a context.
     *
     * @param approved_userlist $userlist The approved context and user information to delete
     * @return void
     */
    public static function delete_submissions(assign_plugin_request_data $deletedata): void {
        global $DB;

        $userids = $deletedata->get_userids();
        $assignid = $deletedata->get_assignid();

        if (empty($userids)) {
            return;
        }

        list($usersql, $userparams) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params = array_merge(['assignid' => $assignid], $userparams);

        // Get affected repositories.
        $sql = "SELECT gr.id
                FROM {assignsubmission_gitrepo} gr
                WHERE gr.assignment = :assignid AND gr.userid $usersql";
        $repos = $DB->get_records_sql($sql, $params);

        if ($repos) {
            $repoids = array_keys($repos);
            list($insql, $inparams) = $DB->get_in_or_equal($repoids);

            self::delete_issues_for_repoids($repoids);

            // Delete commits.
            $DB->delete_records_select('assignsubmission_gitrepo_commits', "repoid $insql", $inparams);

            // Delete repositories.
            $DB->delete_records_select(
                'assignsubmission_gitrepo',
                "assignment = :assignid AND userid $usersql",
                $params
            );
        }
    }

    /**
     * A call to this method should delete user data (where practical) using the userid.
     *
     * @param assign_plugin_request_data $exportdata Data to export
     * @return void
     */
    public static function delete_submission_for_userid_from_userlist(assign_plugin_request_data $deletedata): void {
        self::delete_submission_for_userid($deletedata);
    }

    /**
     * Delete issue comments and issues for the given repository ids.
     *
     * @param array $repoids Repository ids
     * @return void
     */
    private static function delete_issues_for_repoids(array $repoids): void {
        global $DB;

        if (empty($repoids)) {
            return;
        }

        list($insql, $params) = $DB->get_in_or_equal($repoids);
        $issueids = $DB->get_fieldset_select(
            'assignsubmission_gitrepo_issues',
            'id',
            "repoid $insql",
            $params
        );

        if (!empty($issueids)) {
            list($insql2, $params2) = $DB->get_in_or_equal($issueids);
            $DB->delete_records_select('assignsubmission_gitrepo_issue_comments', "issueid $insql2", $params2);
        }

        $DB->delete_records_select('assignsubmission_gitrepo_issues', "repoid $insql", $params);
    }
}
