# XAMPP Apache 双库部署与验收

部署日期：2026-12-03。当前同一份代码由一个 XAMPP Apache 服务提供两个独立入口，已实际运行并验收。

## 1. 日常启动与访问

打开 XAMPP Control Panel，启动 **Apache** 和 **MySQL**，然后访问：

| 入口 | 地址 | 数据库 | 用途 |
|---|---|---|---|
| 基础系统 | [http://127.0.0.1:8080/](http://127.0.0.1:8080/) | `milk_tea_ms` | 注册、下单、维护、调拨、查询等业务操作 |
| 历史演示 | [http://127.0.0.1:8081/](http://127.0.0.1:8081/) | `milk_tea_sim_20261203` | 登录、查询、图表及历史浏览；HTTP 业务写入只读 |

基础库部署时为 5 笔订单，演示库为 50,000 笔订单、583,552 行记录。部署没有清空基础库、复制演示数据到基础库、修改密码或重建表。

两个入口使用原有各库账号，登录会话按数据库隔离，可以同时打开；在一个入口登录不会自动获得另一个库的身份。顾客生成账号仍沿用此前设定的密码。页面标注“基础系统 · 可操作”或“历史演示 · 只读”，演示页面提供进入基础系统的链接。

无需再为正式演示运行两个 `php -S` 命令，也无需修改 `database.local.php` 来回切库。8080/8081 仅监听 127.0.0.1，供本机课程展示；没有为这两个入口开放公网或局域网访问。

修改前端文件后无需重启 Apache：两个入口直接读取工作区源码。项目 `.htaccess` 为 HTML、CSS 和 JS 设置 `Cache-Control: no-cache, must-revalidate`，浏览器再次请求时会检查更新，未变化的文件仍可返回 304。首次从旧缓存规则切换时可用 Ctrl+F5；若旧菜单页面仍未更新，访问 `/frontend/menu.html?store_id=1&layout=20261204`（管理员为 `/frontend/admin-store-menu.html?store_id=1&layout=20261204`，门店编号按实际选择），让浏览器重新获取 HTML。菜单页同时使用带版本号的样式地址，避免新 HTML 配上旧 CSS。

停止时在 XAMPP 停止 Apache；需要停止数据库时再停止 MySQL。本次未注册新的 Windows 服务或设置开机自启。既有 XAMPP 的 80/443 配置保留。

## 2. 数据库与访问隔离的实现

每个 VirtualHost 有独立的 `SetEnv DB_NAME`，PHP 在当前请求中通过 `getenv` 读取；它优先于本地配置文件。共享 Apache 进程不等于共享一个业务数据库连接。没有通过请求参数切库，也没有在 mod_php 中使用进程级 putenv 切换库名。

`bootstrap.php` 既有的会话名与 app_scope 包含数据库连接范围。测试同时发送两个 Cookie，并并发交替请求两个入口，仍分别得到 5 / 50,000 笔订单；仅携带另一库 Cookie 的请求被拒绝。

历史入口另设 `APP_READ_ONLY=1`：服务端拒绝 customer_signup 和 business API 的下单、维护、发货、签收、取消请求。读取、登录和退出仍可用。这是 **8081 HTTP 入口的写入限制**，不是将整个数据库账号改为只读；CLI 初始化、仿真器及其他独立服务仍有其原有权限。

旧 8000/8001 PHP 开发入口可继续按 README 使用。本次没有停止原先运行的 8001，也没有为那个旧进程追加只读设置；正式历史演示请使用 8081。历史时间仍是 2026 年 1–3 月的虚拟时间，选全年窗口不表示模拟了全年营业。

配置参考：[Apache 虚拟主机](https://httpd.apache.org/docs/2.4/vhosts/examples.html)、[SetEnv](https://httpd.apache.org/docs/2.4/mod/mod_env.html#setenv)。项目入口规则只开放前端与 API；配置、SQL、测试、备份，以及 XAMPP 的 phpMyAdmin/CGI 别名在这两个入口均不可访问。原 localhost:80 的 XAMPP 工具未调整。

## 3. 配置文件、安装与回退

- 已安装配置：`D:/xampp/apache/conf/extra/httpd-milk-tea.conf`。
- Apache 主配置仅增加对应的 Include，继续使用原 PHP、扩展和 80/443 配置。
- 项目源码仍在原 Git 目录，未复制出第二套源码。
- 可重建模板：[dual-database.conf.template](../deploy/apache/dual-database.conf.template)。
- 安装脚本：[install.ps1](../deploy/apache/install.ps1)。
- 本次配置备份：`D:/桌面/database/Db_trail/milk_tea_management_system/tmp/apache/backup-20261203-213857-3c99b7`。
- 两入口日志分别位于 `tmp/apache/logs/base-*.log` 与 `demo-*.log`；本机安装信息在 `tmp/apache/installation.json`。这些运行文件不进入 Git。

在项目根目录预览或重装：

~~~powershell
.\deploy\apache\install.ps1
.\deploy\apache\install.ps1 -Apply
~~~

脚本检查端口/库名参数不同，先生成候选配置并运行 Apache `-t`；应用前备份原配置，安装检查失败自动还原。已是相同配置时不重复改文件。换电脑可指定 `-XamppRoot`；换数据库或端口可指定 `-BaseDatabase/-DemoDatabase/-BasePort/-DemoPort`。它不创建/导入数据库，不接触业务数据，也不自动终止正在处理请求的 Apache。

安装后在 XAMPP **Stop → Start Apache** 生效。当前 Apache 不是注册的 Windows 服务，不能假定 `httpd -k restart` 可以使用默认服务名 Apache2.4 重启。本次核对进程后重启了 XAMPP Apache，随后完整验证了两个入口。

若需撤销本次部署，先停止 Apache，恢复备份中的 `httpd.conf`，再启动 Apache。原先没有专用站点配置，因此恢复主配置后该文件即不再被加载；若后续又修改过主配置，应只移除本项目 Include，保留后续其他配置。业务数据库无需回滚。

## 4. 实测结果

| 检查 | 结果 |
|---|---|
| Apache 配置 | Syntax OK；8080/8081 分别为两个 loopback VirtualHost |
| 首页/资源 | 跟随根地址重定向后得到 200；HTML/JS/CSS 正常 |
| 登录与权限 | 实际顾客登录、会话保持、顾客不能读取管理统计通过 |
| 双库隔离 | 各库统计匹配各自订单数；跨库 Cookie 拒绝；混合 Cookie 和并发请求仍正确 |
| 演示只读 | 注册及全部 5 类业务写入均返回 READ_ONLY/403 |
| 私有目录 | 配置、脚本、SQL、Git、tmp、sim 及继承工具别名均返回 403/404 |
| 正式双库数据 | 部署前后全部表的内容摘要一致 |
| Apache 写入闭环 | 在隔离 _test 库通过实际 HTTP 登录、注册、下单、主数据维护、库存调整、发货、提前签收、重复签收拒绝及查询 |
| 浏览器 | 两个正式首页、只读标识、登录页布局、返回基础入口链接均验证；未见页面控制台错误 |

正式入口的 51 项 HTTP 检查见 [apache-deployment.json](evidence/apache-deployment.json)。管理员只读 API 验收使用短期本地 CLI 测试会话，无需改动管理员密码；真正的管理员密码登录在独立 Apache 测试库验证。真实顾客密码登录在两个正式入口均已验证。

写入验收的 18880/18881 监听只连接 `milk_tea_apache_base_test` 和 `milk_tea_apache_demo_test`。测试服务器已停止，正式基础库和演示库没有加入测试账号或订单。写入结果见 [apache-workflows.json](evidence/apache-workflows.json)，数据核对见 [apache-data-integrity.json](evidence/apache-data-integrity.json)。

Apache 下全年统计的 HTTP 计时含认证、查询与完整响应体读取；单列首次调用，再采样 10 次。中位数 **1187.82 ms**，P95/最大样本 **1376.88 ms**。这是本机测量，不是所有机器/并发负载下的响应上界。前一阶段 PHP 内置服务器测量原样保留在 [性能报告](performance-report.md)，不混写为 Apache 数据。

浏览器检查发现并修正了 .htaccess 的相对重定向在 Windows 文档根目录下产生磁盘路径 URL 的问题；验收现在要求最终目标准确为 /frontend/index.html 且可返回 200。HTTP 测试脚本也改为读取最后一条 Set-Cookie，以正确跟随 Apache 登录时的会话 ID 更新。

## 5. 验收复现

正式库只读检查：

~~~powershell
$env:DB_NAME = "milk_tea_ms"
& "D:\xampp\php\php.exe" tests/apache_capture.php --capture
$env:DB_NAME = "milk_tea_sim_20261203"
& "D:\xampp\php\php.exe" tests/apache_capture.php --capture
node tests/apache_deployment.cjs
~~~

该捕获脚本仅限 CLI，记录内容摘要并生成短期管理员验收会话到 Git 忽略的 tmp/apache；不创建账号、不修改密码或业务行。HTTP 脚本结束时注销所用会话，随后分别设置 DB_NAME 执行 `tests/apache_capture.php --verify` 核对数据。不要公开 tmp 文件。

隔离写入检查：为 `milk_tea_apache_base_test` 和 `milk_tea_apache_demo_test` 分别运行 `tests/integration.php`，然后运行 `deploy/apache/prepare-test-server.ps1` 生成临时 Apache 配置。用 XAMPP 的 httpd.exe 和 `-f tmp/apache/test-httpd.conf` 启动独立测试进程；等待 18880 就绪后，设置 `TEST_BASE_URL=http://127.0.0.1:18880` 运行 `node tests/http_smoke.cjs`，再运行 `node tests/apache_workflows.cjs`。结束时仅停止该测试进程。两个脚本的写入夹具都不得指向正式库。

课程完整 SQL 仍使用 [dataset.sql](../sim/runs/milk_tea_release_20261203/dataset.sql)；Apache 部署不改变它的内容。代码和部署说明应随源码提交，SQL 另行附上。
