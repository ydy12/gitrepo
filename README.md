Git仓库提交插件 (assignsubmission_gitrepo)
Moodle作业提交子插件，允许学生通过绑定Git仓库（GitHub、Gitee、GitLab）来提交编程作业。
 
功能特性
自动同步：定时任务自动同步仓库提交记录
提交历史：显示完整的commit历史、作者、时间、变更统计
差异查看：内置diff查看器，支持外链到平台查看完整差异
截止日期检查：标记截止日期后的提交 
保存到服务器：自动获取仓库源码到服务器数据库中，教师可以随机从服务器上下载
系统要求
Moodle4.5以上的版本，PHP版本8.1+，本地能访问GitHub，本地已安装Git
安装步骤
方法一：手动安装
1. 下载或克隆本插件到本地
2. 将 gitrepo 目录复制到 Moodle 安装目录的 mod/assign/submission/ 下
3. 确保目录结构为：{moodle}/mod/assign/submission/gitrepo/
4. 以管理员身份登录Moodle
5. 访问 网站管理 → 通知，系统会自动检测并安装插件
6. 按照提示完成数据库升级
 
方法二：通过Git安装
         
    cd /path/to/moodle/mod/assign/submission/    
    git clone https://github.com/your-repo/gitrepo.git    
         
 
然后登录Moodle完成安装。
 
配置指南
GitHub OAuth配置
创建GitHub OAuth应用
1. 登录GitHub，访问 https://github.com/settings/developers
2. 点击 OAuth Apps → New OAuth App
3. 填写应用信息：
○Application name: Moodle Git Repository（自定义名称）
○Homepage URL: https://your-moodle-site.com/
○Authorization callback URL: https://your-moodle-site.com/mod/assign/submission/gitrepo/oauth_callback.php
4. 点击 Register application
5. 记录 Client ID
6. 点击 Generate a new client secret，记录 Client Secret
 
在Moodle中配置
1. 以管理员身份登录Moodle
2. 访问 网站管理 → 插件 → 活动模块 → 作业 → 提交插件 → Git仓库提交
3. 在 GitHub设置 部分：
○勾选 启用GitHub
○填写 GitHub Client ID
○填写 GitHub Client Secret
4. 点击 保存更改
 
 
4. 同步设置
在 同步设置 部分可以配置：
 
设置项	说明	默认值
同步间隔	自动同步的时间间隔	30分钟
每次同步最大提交数	限制每次同步获取的提交数量	100
同步超时时间	单个仓库同步的最大等待时间	300秒
使用教程
教师端
创建Git仓库提交作业
1. 进入课程，点击 打开编辑功能
2. 在需要的位置点击 添加活动或资源
3. 选择 作业
4. 在作业设置页面：
○填写作业名称和说明
○展开 提交类型 部分
○勾选 Git仓库提交
○取消其他提交类型（如文件提交、在线文本）
5. 在 Git仓库提交 设置中（位于页面下方）：
○允许的平台：选择学生可以使用的Git平台
○指定分支：（可选）要求学生使用特定分支名
○最少提交数要求：设置最低commit数量要求
○检查截止日期后的提交：启用后会标记迟交的commit
○自动同步仓库：启用自动同步功能
6. 点击 保存并显示
 
查看学生提交
1. 进入作业，点击 查看所有提交
2. 在学生列表中可以看到：
○绑定的仓库平台和地址
○最后同步时间
○提交状态
3. 点击学生的提交可以查看：
○完整的commit历史
○每个commit的详细信息（作者、时间、变更内容）
○代码差异（diff）
○统计数据（总提交数、变更行数等）
 
手动同步仓库
在学生提交详情页面，点击 立即同步 按钮可以手动触发仓库同步。
 
学生端
提交作业
1. 进入作业页面
2. 点击 添加提交 或 编辑提交
3. 在 Git仓库提交 部分：第一步：授权Git平台第二步：填写仓库信息
○选择你的仓库所在平台（GitHub/Gitee/GitLab）
○点击 连接XXX账户 按钮
○在弹出的授权页面中登录并授权
○授权成功后会显示 已连接
○仓库URL：填写你的仓库完整地址
■GitHub: https://github.com/用户名/仓库名
■Gitee: https://gitee.com/用户名/仓库名
■GitLab: https://gitlab.com/用户名/仓库名
○分支：填写要提交的分支名（默认为 main）
4. 点击 保存更改
 
查看提交状态
提交成功后，你可以在作业页面查看：
●仓库同步状态
●已同步的commit列表
●每个commit的详细信息
 
常见问题
 
Q: 授权后提示"连接失败"
可能原因：
1. OAuth Client ID 或 Secret 配置错误
2. 回调URL不匹配
3. 服务器无法访问外部网络
 
解决方案：
1. 检查Moodle插件设置中的凭据是否正确
2. 确认GitHub/Gitee/GitLab中配置的回调URL与Moodle地址完全一致
3. 检查服务器防火墙设置
 
 
Q: 同步失败
可能原因：
1. 仓库已删除或改名
2. OAuth授权已过期
3. 网络连接问题
 
解决方案：
1. 检查仓库是否存在
2. 尝试重新授权Git平台
3. 联系管理员检查服务器网络


Q:下载超时
可能原因：服务器git无法连接github网络
解决方案：将git命令转为由vpn代为转发，打开命令行，输入以下命令
git config --global http.proxy http://127.0.0.1:10809
git config --global https.proxy http://127.0.0.1:10809




 
联系方式：1592738592@qq.copm 
