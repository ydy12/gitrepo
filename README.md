# Git 仓库提交插件（assignsubmission_gitrepo）

`assignsubmission_gitrepo` 是 Moodle 作业（Assignment）模块的提交子插件，用于将学生代码仓库与作业提交流程集成。  
学生提交仓库地址后，系统可同步提交记录，并在服务器侧保存仓库源码快照，供教师审核与下载。

---

## 1. 功能概览

- **仓库接入**：支持通过 OAuth 绑定代码托管平台账号（当前主线为 GitHub）。
- **提交历史同步**：自动/手动同步 commit 历史、作者、时间与变更统计。
- **差异查看**：内置 diff 查看入口，并支持跳转平台查看完整改动。
- **截止时间校验**：可标记截止时间后的提交记录。
- **服务器快照**：学生保存提交时，服务器将仓库源码拉取到 `moodledata`（固定命名目录）。
- **教师下载**：教师在作业页面可将服务器快照下载到浏览器默认下载目录。

> 说明：文档中若提及 Gitee / GitLab，属于扩展方向；请以当前插件代码实际启用的平台配置为准。

---

## 2. 系统要求

- Moodle `4.5+`
- PHP `8.1+`
- 服务器可执行 `git` 命令
- 服务器可访问代码托管平台（如 GitHub）

---

## 3. 安装方式

### 3.1 手动安装

1. 下载或克隆插件源码到本地。
2. 将 `gitrepo` 目录复制到：
   - `{moodle}/mod/assign/submission/gitrepo/`
3. 以管理员登录 Moodle。
4. 进入：
   - `网站管理 -> 通知`
5. 按提示完成插件安装与数据库升级。

### 3.2 Git 安装

```bash
cd /path/to/moodle/mod/assign/submission/
git clone https://github.com/your-repo/gitrepo.git
```

随后访问 Moodle 管理页完成升级。

---

## 4. 配置指南

### 4.1 OAuth 配置（以 GitHub 为例）

#### A. 在 GitHub 创建 OAuth App

1. 打开：`https://github.com/settings/developers`
2. 选择：`OAuth Apps -> New OAuth App`
3. 填写信息：
   - `Application name`：`Moodle Git Repository`（可自定义）
   - `Homepage URL`：`https://your-moodle-site.com/`
   - `Authorization callback URL`：  
     `https://your-moodle-site.com/mod/assign/submission/gitrepo/oauth_callback.php`
4. 记录 `Client ID` 与 `Client Secret`

#### B. 在 Moodle 中配置插件

路径：

`网站管理 -> 插件 -> 活动模块 -> 作业 -> 提交插件 -> Git仓库提交`

填写并保存：

- 启用对应平台
- Client ID
- Client Secret

### 4.2 同步参数建议

| 配置项 | 说明 | 建议默认值 |
|---|---|---|
| 同步间隔 | 自动同步任务执行频率 | 30 分钟 |
| 每次同步最大提交数 | 单次拉取 commit 上限 | 100 |
| 同步超时时间 | 单仓库同步最大耗时 | 300 秒 |

### 4.3 Git 命令路径

如果 Windows 环境下默认路径不可用，请显式配置 `git.exe` 绝对路径，例如：

`C:\Program Files\Git\bin\git.exe`

---

## 5. 使用说明

## 5.1 教师端

### 创建作业

1. 进入课程，开启编辑。
2. 添加活动，选择“作业”。
3. 在“提交类型”中启用“Git仓库提交”。
4. 建议关闭其他提交类型（文件/在线文本），避免混用。
5. 在“Git仓库提交”设置中配置：
   - 允许平台
   - 指定分支（可选）
   - 最少提交数要求
   - 截止后提交检查
   - 自动同步开关

### 查看与下载学生代码

在学生提交详情页可以：

- 查看 commit 列表与统计
- 手动触发“立即同步”
- 点击“获取仓库源码”从服务器快照下载到浏览器默认下载目录

> 下载来源是服务器 `moodledata` 快照，不是直接从 GitHub 在线拉取。

## 5.2 学生端

### 首次提交

1. 进入作业，点击“添加提交”或“编辑提交”。
2. 授权代码平台账号。
3. 填写仓库 URL 与分支（默认 `main`）。
4. 点击“保存更改”。

保存后，系统会在服务器端拉取仓库源码快照（页面会显示“正在获取仓库代码，请耐心等待”）。

### 后续更新

- 向仓库 push 新 commit 后，等待自动同步或由教师手动同步。
- 如修改仓库地址，再次保存会触发重新拉取并覆盖该提交对应快照。

---

## 6. 服务器快照与命名策略

当前采用固定长命名（避免重复、便于定位）：

- `repo_{repoid}_assign_{assignmentid}_sub_{submissionid}_user_{userid}_due`
- `repo_{repoid}_assign_{assignmentid}_sub_{submissionid}_user_{userid}_cutoff`

特性：

- **固定目录**：同一提交反复保存会覆盖更新，不会无限新增。
- **高区分度**：包含仓库记录、作业、提交、用户等关键 ID。

---

## 7. 常见问题（FAQ）

### Q1：授权后连接失败

可能原因：

1. Client ID / Secret 填写错误
2. 回调 URL 不一致
3. 服务器无法访问外网

排查建议：

1. 核对插件配置
2. 核对 OAuth App 回调地址（必须完全一致）
3. 检查网络、防火墙、代理

### Q2：同步失败或下载超时

可能原因：

1. 仓库不存在/已改名
2. OAuth 令牌过期
3. 服务器无法访问 GitHub

### Q3：服务器无法访问 GitHub，如何通过 v2ray 转发

可为 Git 设置代理（示例为 HTTP 代理端口 `10809`）：

```bash
git config --global http.proxy http://127.0.0.1:10809
git config --global https.proxy http://127.0.0.1:10809
```

如需取消：

```bash
git config --global --unset http.proxy
git config --global --unset https.proxy
```

> 注意：若 Moodle 由 Apache/Nginx 服务进程调用 Git，需确保服务进程可见该代理配置（系统级配置通常更稳妥）。

### Q4：教师点击下载提示“未发现快照”

说明服务器端尚无有效快照。请检查：

1. 学生是否已成功“保存更改”
2. OAuth 是否仍有效
3. 服务器 git/network 是否正常

---

## 8. 运维建议

- 将 `moodledata` 目录加入杀毒软件排除（尤其 Windows 环境），降低文件锁冲突概率。
- 定期检查计划任务状态：  
  `网站管理 -> 服务器 -> 计划任务`
- 建议关闭生产环境页面级调试输出，仅写日志。

---

## 9. 隐私与合规

插件会存储以下数据：

- 仓库元数据（URL、分支、所有者、仓库名）
- OAuth 令牌（加密存储）
- commit 元数据（哈希、作者、时间、变更统计）
- 服务器快照路径元数据

用户可通过 Moodle 隐私工具导出/删除个人相关数据。

---

## 10. 联系方式

- Email: `1592738592@qq.com`

