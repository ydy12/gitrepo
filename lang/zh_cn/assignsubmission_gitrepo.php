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
 * Chinese (Simplified) language strings.
 *
 * @package    assignsubmission_gitrepo
 * @copyright  2024 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// 插件信息
$string['pluginname'] = 'Git仓库提交';
$string['gitrepo'] = 'Git仓库';
$string['enabled'] = 'Git仓库提交';
$string['enabled_help'] = '启用后，学生可以通过绑定 GitHub 仓库来提交作业。';

// 平台名称
$string['platform_github'] = 'GitHub';

// 设置
$string['generalsettings'] = '常规设置';
$string['generalsettings_desc'] = '配置Git仓库提交插件的常规设置。';
$string['default'] = '默认启用';
$string['default_help'] = '如果设置，此提交方式将默认为所有新作业启用。';
$string['gitpath'] = 'Git命令路径';
$string['gitpath_desc'] = '服务器上git可执行文件的路径。';
$string['workspace'] = '工作空间目录';
$string['workspace_desc'] = 'moodledata下用于存储克隆仓库的目录名。';

// 平台设置
$string['githubsettings'] = 'GitHub设置';
$string['githubsettings_desc'] = '配置GitHub OAuth应用凭据。';
$string['platform_enabled'] = '启用{$a}';
$string['platform_enabled_desc'] = '允许学生从{$a}连接仓库。';
$string['oauth_clientid'] = '{$a} Client ID';
$string['oauth_clientid_desc'] = '{$a}的OAuth应用Client ID。';
$string['oauth_secret'] = '{$a} Client Secret';
$string['oauth_secret_desc'] = '{$a}的OAuth应用Client Secret。';

// 同步设置
$string['syncsettings'] = '同步设置';
$string['syncsettings_desc'] = '配置仓库同步设置。';
$string['sync_interval'] = '同步间隔';
$string['sync_interval_desc'] = '仓库同步的默认时间间隔。';
$string['max_commits'] = '每次同步最大提交数';
$string['max_commits_desc'] = '每次同步时获取的最大提交数量。';
$string['sync_timeout'] = '同步超时时间（秒）';
$string['sync_timeout_desc'] = '单个仓库同步操作允许的最大时间。';

// 作业设置
$string['allowedplatforms'] = '允许的平台';
$string['allowedplatforms_help'] = '选择学生可以在此作业中使用的Git平台。';
$string['requiredbranch'] = '指定分支';
$string['requiredbranch_help'] = '如果指定，学生必须使用此分支名称。留空则允许任何分支。';
$string['requiredbranch_hint'] = '注意：此作业要求您使用分支：{$a}';
$string['mincommits'] = '最少提交数要求';
$string['mincommits_help'] = '提交被视为完成所需的最少提交数量。设置为0则禁用此要求。';
$string['deadlinecheck'] = '检查截止日期后的提交';
$string['deadlinecheck_help'] = '如果启用，系统将标记在作业截止日期后进行的提交。';
$string['autosync'] = '自动同步仓库';
$string['autosync_help'] = '如果启用，仓库将按计划自动同步。';

// 提交表单
$string['gitreposubmission'] = 'Git仓库提交';
$string['selectplatform'] = '选择平台';
$string['repositoryurl'] = '仓库URL';
$string['repositoryurl_help'] = '输入您的Git仓库完整URL（例如：https://github.com/username/repo）。';
$string['branch'] = '分支';
$string['branch_help'] = '此提交要跟踪的分支。默认为"main"。';
$string['connectaccount'] = '连接{$a}账户';
$string['disconnectaccount'] = '断开{$a}账户';

// OAuth状态
$string['oauth_connected'] = '{$a}：已连接';
$string['oauth_notconnected'] = '{$a}：未连接 - 点击授权';
$string['oauth_success'] = '成功连接到{$a}！';
$string['oauth_failed'] = '连接{$a}失败，请重试。';
$string['oauth_expired'] = '您的{$a}授权已过期，请重新连接。';
$string['oauth_notconfigured'] = '{$a} OAuth未配置';
$string['oauth_notconfigured_help'] = '管理员需要先在插件设置中配置OAuth Client ID和Secret，然后您才能连接账户。';

// 提交显示
$string['nosubmission'] = '未提交仓库';
$string['lastsynced'] = '最后同步时间';
$string['neversynced'] = '从未同步';
$string['syncstatus'] = '同步状态';
$string['syncstatus_pending'] = '待同步';
$string['syncstatus_syncing'] = '同步中...';
$string['syncstatus_success'] = '已同步';
$string['syncstatus_failed'] = '同步失败';
$string['syncnow'] = '立即同步';
$string['downloadreposource'] = '手动下载仓库源码';
$string['viewonplatform'] = '在{$a}上查看';

// 提交记录显示
$string['commits'] = '提交记录';
$string['nocommits'] = '未找到提交记录';
$string['commit'] = '提交';
$string['author'] = '作者';
$string['date'] = '日期';
$string['message'] = '提交信息';
$string['fileschanged'] = '变更文件数';
$string['insertions'] = '增加行数';
$string['deletions'] = '删除行数';
$string['viewdiff'] = '查看差异';
$string['viewcommit'] = '查看提交';
$string['latestcommits'] = '最近提交';
$string['allcommits'] = '全部提交';
$string['commitsbyauthor'] = '按作者统计';
$string['afterdeadline'] = '截止日期后';

// 统计数据
$string['statistics'] = '统计数据';
$string['totalcommits'] = '总提交数';
$string['totalfileschanged'] = '总变更文件数';
$string['totalinsertions'] = '总增加行数';
$string['totaldeletions'] = '总删除行数';
$string['uniqueauthors'] = '作者数';
$string['commithistory'] = '提交历史';
$string['commitheatmap'] = '提交记录';
$string['commitheatmapdesc'] = '最近提交次数';

// GitHub Issues
$string['githubissues'] = 'GitHub Issues';
$string['issuesgithubonly'] = '仅 GitHub 仓库支持 Issues 功能。';
$string['syncissues'] = '从 GitHub 同步 Issues';
$string['noissuesyet'] = '尚未同步任何 Issue。请点击「从 GitHub 同步 Issues」拉取列表。';
$string['issuessyncedmsg'] = '已同步 Issues：{$a} 条';
$string['issuestate_open'] = 'Open';
$string['issuestate_closed'] = 'Closed';
$string['issuecommentlabel'] = '评论';
$string['issuecommentplaceholder'] = '评论将发布到 GitHub 该 Issue 下（支持 Markdown）。';
$string['postissuecomment'] = '发布到 GitHub';
$string['issuecommentposted'] = '评论已发布到 GitHub。';
$string['emptycomment'] = '评论内容不能为空。';

// 差异查看器
$string['diffviewer'] = '差异查看器';
$string['viewlargediff'] = '在{$a}上查看完整差异';
$string['difftoobig'] = '此差异太大，无法内联显示。';
$string['nodiffavailable'] = '此提交没有可用的差异信息。';
$string['addedlines'] = '+{$a}行增加';
$string['removedlines'] = '-{$a}行删除';
$string['forceshowfulldiff'] = '强制显示完整差异';

// 私有仓库
$string['privaterepo'] = '私有仓库';
$string['privaterepo_hint'] = '无法访问此私有仓库。仓库所有者的授权可能已过期，或您没有访问权限。请联系学生重新授权。';
$string['privaterepo_teacher_hint'] = '要查看学生私有仓库的代码差异，您可以：1）请学生重新授权其Git平台账户；2）如果学生已授予您该仓库的访问权限，您也可以连接自己的Git账户来查看差异。';

// 错误信息
$string['invalidstate'] = '无效的OAuth状态：{$a}';
$string['invalidrepourl'] = '无效的仓库URL格式';
$string['oautherror'] = 'OAuth错误：{$a}';
$string['httprequestfailed'] = 'HTTP请求失败：{$a}';
$string['reponotfound'] = '仓库未找到或无法访问';
$string['syncerror'] = '同步错误：{$a}';
$string['platformnotenabled'] = '平台{$a}未启用';
$string['oauthrequired'] = '请先连接您的{$a}账户';
$string['branchmismatch'] = '仓库必须使用分支：{$a}';
$string['mincommitsnotmet'] = '至少需要{$a}个提交';
$string['apierror'] = 'API错误：{$a}';
$string['invalidplatform'] = '无效的平台';
$string['servicenotfound'] = '服务类未找到';
$string['notokenreceived'] = '未从平台收到访问令牌';
$string['refreshnotsupported'] = '此平台不支持令牌刷新';
$string['snapshotdownloaderror'] = '下载仓库源码失败：{$a}';
$string['snapshotnotready'] = '服务器本地源码快照尚未生成，暂时无法下载。';
$string['snapshotdownloadready'] = '已找到快照，正在开始下载。';
$string['snapshotloadinghint'] = '服务器正在获取仓库代码，请耐心等待（可能需要几十秒）。';
$string['snapshotloadingbutton'] = '正在保存并获取仓库代码...';
$string['snapshotexistsdue'] = '到期时间的仓库源码已存在，无需重复下载。';
$string['snapshotexistscutoff'] = '截至时间的仓库源码已存在，无需重复下载。';
$string['snapshot_db_upgrade_required'] = '数据库结构未更新：请在网站管理执行 Moodle 升级，将 assignsubmission_gitrepo 插件升级到最新版本。';

// 计划任务
$string['task_sync_repositories'] = '同步Git仓库';
$string['task_process_snapshots'] = '处理仓库源码快照';
$string['task_cleanup_expired_tokens'] = '清理过期的OAuth令牌';

// 事件
$string['event_repository_synced'] = '仓库已同步';
$string['event_submission_created'] = 'Git仓库提交已创建';

// 隐私
$string['privacy:metadata:assignsubmission_gitrepo'] = '存储仓库提交数据，包括URL和同步状态。';
$string['privacy:metadata:assignsubmission_gitrepo:userid'] = '提交所有者的用户ID。';
$string['privacy:metadata:assignsubmission_gitrepo:repo_url'] = '提交的仓库URL。';
$string['privacy:metadata:assignsubmission_gitrepo:platform'] = 'Git 平台（GitHub）。';
$string['privacy:metadata:assignsubmission_gitrepo_commits'] = '存储从仓库同步的提交信息。';
$string['privacy:metadata:assignsubmission_gitrepo_oauth'] = '存储Git平台的OAuth令牌。';
$string['privacy:metadata:assignsubmission_gitrepo_oauth:access_token'] = '加密的OAuth访问令牌。';
$string['privacy:metadata:assignsubmission_gitrepo_issues'] = '存储从 GitHub 同步的 Issue 标题与正文。';
$string['privacy:metadata:assignsubmission_gitrepo_issues:title'] = 'Issue 标题。';
$string['privacy:metadata:assignsubmission_gitrepo_issues:body'] = 'Issue 正文。';
$string['privacy:metadata:assignsubmission_gitrepo_issue_comments'] = '存储从 Moodle 发布到 GitHub Issue 的评论。';
$string['privacy:metadata:assignsubmission_gitrepo_issue_comments:userid'] = '在 Moodle 发表评论的用户。';
$string['privacy:metadata:assignsubmission_gitrepo_issue_comments:body'] = '发送到 GitHub 的评论内容。';

// 远程源码快照（服务器上 git clone）
$string['snapshotsaveddue'] = '已按「截止日期」将远程仓库源码保存到服务器。';
$string['snapshotsavedcutoff'] = '已按「最晚提交时间」将远程仓库源码保存到服务器。';

// 日志
$string['logformat'] = '{$a->platform}：{$a->repo}';

// 权限
$string['gitrepo:view'] = '查看Git仓库提交';
$string['gitrepo:viewcommits'] = '查看提交详情';
$string['gitrepo:configure'] = '配置Git仓库设置';
$string['gitrepo:sync'] = '手动同步仓库';
$string['gitrepo:viewall'] = '查看所有学生的仓库';
$string['gitrepo:export'] = '导出仓库统计数据';
$string['gitrepo:commentissue'] = '在 Moodle 发表评论并同步到 GitHub Issue';

