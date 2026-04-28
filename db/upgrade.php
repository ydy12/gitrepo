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
 * Plugin upgrade script.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion The old version of the plugin.
 * @return bool
 */
function xmldb_assignsubmission_gitrepo_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2024120200) {
        // GitHub issues + Moodle issue comments audit tables.
        $table = new xmldb_table('assignsubmission_gitrepo_issues');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('repoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('issue_number', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('github_id', XMLDB_TYPE_CHAR, '40', null, null, null, null);
            $table->add_field('title', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('body', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('state', XMLDB_TYPE_CHAR, '20', null, null, null, 'open');
            $table->add_field('html_url', XMLDB_TYPE_CHAR, '500', null, null, null, null);
            $table->add_field('author_login', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('github_created_at', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('github_updated_at', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('repoid', XMLDB_KEY_FOREIGN, ['repoid'], 'assignsubmission_gitrepo', ['id']);
            $table->add_index('repoid_issue_idx', XMLDB_INDEX_UNIQUE, ['repoid', 'issue_number']);
            $dbman->create_table($table);
        }

        $table = new xmldb_table('assignsubmission_gitrepo_issue_comments');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('issueid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('body', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('github_comment_id', XMLDB_TYPE_CHAR, '40', null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('issueid', XMLDB_KEY_FOREIGN, ['issueid'], 'assignsubmission_gitrepo_issues', ['id']);
            $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
            // Do not add a separate index on issueid: foreign key already implies an index in Moodle XMLDB.
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2024120200, 'assignsubmission', 'gitrepo');
    }

    if ($oldversion < 2024120300) {
        $table = new xmldb_table('assignsubmission_gitrepo');
        $field = new xmldb_field('snapshot_time', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'sync_error');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('snapshot_path', XMLDB_TYPE_CHAR, '500', null, null, null, null, 'snapshot_time');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2024120300, 'assignsubmission', 'gitrepo');
    }

    if ($oldversion < 2024120400) {
        $table = new xmldb_table('assignsubmission_gitrepo');
        $field = new xmldb_field('snapshot_cutoff_time', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'snapshot_path');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('snapshot_cutoff_path', XMLDB_TYPE_CHAR, '500', null, null, null, null, 'snapshot_cutoff_time');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('snapshot_error', XMLDB_TYPE_TEXT, null, null, null, null, null, 'snapshot_cutoff_path');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2024120400, 'assignsubmission', 'gitrepo');
    }

    if ($oldversion < 2024120500) {
        upgrade_plugin_savepoint(true, 2024120500, 'assignsubmission', 'gitrepo');
    }

    if ($oldversion < 2026042200) {
        // Make repository sync task run every minute so due/cutoff snapshots
        // are created shortly after deadline without manual intervention.
        $task = \core\task\manager::get_scheduled_task('assignsubmission_gitrepo\task\sync_repositories');
        if ($task) {
            $task->set_minute('*');
            $task->set_hour('*');
            $task->set_day('*');
            $task->set_month('*');
            $task->set_day_of_week('*');
            \core\task\manager::configure_scheduled_task($task);
        }

        upgrade_plugin_savepoint(true, 2026042200, 'assignsubmission', 'gitrepo');
    }

    if ($oldversion < 2026042201) {
        // Split responsibilities:
        // - sync_repositories: keep commit/API sync at a moderate frequency.
        // - process_snapshots: run every minute for timely deadline snapshots.
        $synctask = \core\task\manager::get_scheduled_task('assignsubmission_gitrepo\task\sync_repositories');
        if ($synctask) {
            $synctask->set_minute('*/30');
            $synctask->set_hour('*');
            $synctask->set_day('*');
            $synctask->set_month('*');
            $synctask->set_day_of_week('*');
            \core\task\manager::configure_scheduled_task($synctask);
        }

        $snapshottask = \core\task\manager::get_scheduled_task('assignsubmission_gitrepo\task\process_snapshots');
        if ($snapshottask) {
            $snapshottask->set_minute('*');
            $snapshottask->set_hour('*');
            $snapshottask->set_day('*');
            $snapshottask->set_month('*');
            $snapshottask->set_day_of_week('*');
            \core\task\manager::configure_scheduled_task($snapshottask);
        }

        upgrade_plugin_savepoint(true, 2026042201, 'assignsubmission', 'gitrepo');
    }

    return true;
}
