# 大数据性能与索引优化验收

验收日期：2026-12-03。针对 COMP3013 的单条操作要求，以及本项目统计页、历史查询的实际负载。保留定稿 ER 和 17 张业务表，只调整查询、索引、分页与事务锁范围。

## 1. 数据规模与测试边界

完整生成数据共 **583,552 行，17 表平均 34,326.59 行**。订单为 50,000 行；真正满足“超过 50,000”的两张表是订单明细 101,673 行和库存流水 397,801 行。表级行数见第 3 节。

数据来自离散事件生成器，实际营业记录为 2026-01-01 至 2026-03-18；“全年查询”指查询 2026-01-01 至 2026-12-31，不能说成生成了全年每天的业务。5 万笔订单累计 153,020 杯、成交额 ¥1,955,875.00。

- 机器：Windows，Intel Core i7-11390H @ 3.40 GHz，4 核 8 线程，约 15.79 GiB 内存。
- PHP 8.2.12、MariaDB 10.4.32、InnoDB；数据库与 PHP 同机。
- InnoDB buffer pool 16 MiB，query cache OFF，`innodb_flush_log_at_trx_commit=1`，REPEATABLE READ，连接时区 +08:00。详见 [环境参数](evidence/environment.json)。
- 基线代码：`cf07f9b`。测试使用完整生成 SQL 的隔离副本 `milk_tea_sim_perf_20261203_test`，没有在主库做性能写入或删除实验。
- 读取每项单列一次首次调用，再采样 10 次；表级写入/查询/删除每表每项 20 次；真实业务操作各 20 次。所有原始样本保留。
- 中位数为排序后中间两值的平均，P95 使用 nearest-rank。10 次读取的 P95 等于这 10 次中的最大值，样本不足以估计生产环境长尾。
- 没有清空 OS/数据库缓存，首次调用也不是严格“冷缓存”。这是串行、同机验收，不是并发吞吐压测或任意机器上的 SLA。

课程文件要求单条 INSERT < 1 秒，单条 DELETE/查询 < 2 秒，以及网页展示查询耗时。本项目额外将统计页约 2 秒作为交互目标；不把该目标冒充课程对所有聚合查询的硬性要求。

## 2. 查询优化前后

计时含查询函数、读取事务的提交和 JSON 编码，不含 HTTP 网络；各项单位均为 **ms**。SQL 累计计量 PDO 准备、执行和取回结果的墙钟时间，不是数据库内核 CPU 时间。该值、首次调用、完整样本和 EXPLAIN 在 JSON 中单列。

| 场景 | 优化前中位数 | 优化后中位数 | 优化后最大值 |
|---|---:|---:|---:|
| 单日统计 | 7858.56 | 279.49 | 319.23 |
| 一周统计 | 8589.41 | 264.70 | 363.16 |
| 一月统计 | 14675.59 | 595.94 | 817.60 |
| 全年区间统计 | 23391.58 | 1365.99 | 1572.77 |
| 空区间统计 | 2521.66 | 2.78 | 3.53 |
| 顾客订单页 | 3.86 | 1.05 | 1.96 |
| 初始目录 | 85.09 | 11.35 | 14.99 |
| 补货与调拨页 | 371.08 | 95.59 | 114.86 |

统计的 5 个日期区间，使用原提交中的函数和新函数在同一快照内逐字段比较：销售额、杯数、订单数、历史余额、各类流水与运输时长均相同；仅新增饮品名称元数据。见 [等价核查](evidence/statistics-equivalence.json)。汇总行按集合比较，忽略无意义的同日行顺序。

目录和调拨页改变了返回工作量：旧目录全量加载，新目录按页和门店加载；旧调拨各最多 200 条，新版默认各 50 条。因此不能把这两项差值全部归因于索引。调拨页查询次数由 **604 次降为 7 次**，顾客订单由 **8 次降为 3 次**，来自批量查询明细/统计，消除了逐条查询。

原始记录：[优化前](evidence/performance-before.json)、[最终优化后](evidence/performance-after.json)。[中间结果](evidence/performance-intermediate.json) 单独保留：第一轮仍出现全年统计约 2 秒的慢样本，随后继续调整流水聚合；它不是最终验收值。

## 3. 17 表单条 INSERT / SELECT / DELETE

每轮建立一个满足外键和 CHECK 的临时关联图，逐表插入一行、按主键读取一行，再按反向外键依赖删除这些新行。**INSERT 和 DELETE 包含 COMMIT**，不以回滚速度代替真实提交。这里计量数据库操作，不包含密码哈希生成或整个业务流程。

表内单位为 ms；“最大值”取 20 个样本中最慢值。删除的是新增且无剩余引用的测试记录，并非任意有历史引用的记录；应用不提供绕过 FK 删除订单历史的入口。

| 表 | 原有行数 | 插入中位数 | 插入最大值 | 主键查询最大值 | 删除最大值 |
|---|---:|---:|---:|---:|---:|
| customer | 10,003 | 4.14 | 80.22 | 3.12 | 8.56 |
| location | 4 | 4.31 | 9.30 | 2.14 | 9.40 |
| store | 3 | 4.11 | 7.93 | 2.22 | 8.67 |
| category | 7 | 4.28 | 9.58 | 1.89 | 10.31 |
| drink | 40 | 4.03 | 7.12 | 2.36 | 10.28 |
| employee | 8 | 4.02 | 9.31 | 2.98 | 9.38 |
| employee_category | 25 | 4.05 | 8.74 | 3.81 | 8.32 |
| ingredient | 25 | 4.07 | 9.00 | 3.85 | 6.42 |
| recipe | 150 | 4.00 | 5.77 | 2.79 | 12.57 |
| store_menu | 120 | 4.24 | 8.21 | 2.80 | 7.98 |
| inventory | 100 | 4.43 | 8.12 | 3.38 | 10.61 |
| sales_order | 50,000 | 4.12 | 7.68 | 3.25 | 9.71 |
| order_item | 101,673 | 4.74 | 14.37 | 2.85 | 7.87 |
| replenishment_request | 8,270 | 4.06 | 50.86 | 2.75 | 9.03 |
| transfer | 7,053 | 4.12 | 55.70 | 4.25 | 6.36 |
| transfer_item | 8,270 | 4.19 | 41.49 | 8.84 | 30.82 |
| inventory_movement | 397,801 | 4.43 | 10.48 | 3.18 | 63.78 |

本轮全部样本满足课程时限。主键点查/删除访问的是刚创建的记录，缓存较热；不能据此保证任意冷历史记录或复杂筛选都有同样延迟。实验前后逐表内容摘要一致，原有业务数据未变；AUTO_INCREMENT 计数器因测试插入而前进，因此只在隔离副本运行。

索引前写入也留有 [基线样本](evidence/writes-before.json)，[优化后样本](evidence/writes-after.json) 包含所有表及阈值判断。新增索引会增加维护成本，单机有限样本的波动不能证明写入也必然提速。

## 4. 真实业务与 HTTP

业务测试完整调用 PHP 业务函数，包含锁、规则校验、库存/流水/请求变更和 COMMIT；原料准备在计时外，测试结束恢复隔离库并核对摘要。

| 业务 | 中位数 ms | P95 ms | 最大值 ms |
|---|---:|---:|---:|
| 整单下单 | 35.38 | 51.87 | 99.88 |
| 调拨发货 | 20.47 | 26.06 | 30.53 |
| 签收入库 | 16.23 | 21.74 | 24.05 |

HTTP 测试登录后执行真实 API，请求计时包含会话权限检查、读事务、JSON 传输及客户端读完整响应体，不包含最初登录动作。服务器是本机 PHP 内置服务器，**不代表 Apache 并发性能**。

| API | HTTP 中位数 ms | 最大值 ms |
|---|---:|---:|
| 全年统计 | 1160.33 | 1284.23 |
| 完整历史筛选 | 95.98 | 116.16 |
| 顾客目录末页 | 26.27 | 39.98 |
| 库存流水末页 | 77.51 | 84.11 |

页面同时显示最近一次请求的 SQL 累计耗时、PHP 处理耗时和客户端 HTTP 往返耗时，三者含义不同。证据：[业务事务](evidence/workflows.json)、[真实 HTTP](evidence/http-performance.json)、[测试清理与余额核对](evidence/performance-cleanup.json)。

## 5. 查询与索引改动

| 表/索引 | 列顺序 | 目的 |
|---|---|---|
| sales_order / ix_order_time_store | ordered_at, store_id | 时间范围查询、订单计数 |
| order_item / ix_item_order_sales | order_id, drink_id, quantity, unit_price | 订单关联及销量金额覆盖读取；替代冗余的单列 order_id 索引 |
| inventory_movement / ix_movement_inventory_time | inventory_id, occurred_at, quantity_delta | 按库存计算历史期初余额 |
| inventory_movement / ix_movement_time_flow | occurred_at, inventory_id, movement_type, quantity_delta | 区间流水聚合的覆盖扫描 |
| replenishment_request / ix_request_time | created_at | 历史请求的日期范围和排序 |
| transfer / ix_transfer_dispatched | dispatched_at | 发货历史范围和排序 |
| transfer / ix_transfer_received | status, received_at | 已签收历史和运输统计 |

流水聚合先按“日、库存、类型”汇总数量，再连接库存档案并计算各类净变动，减少对近 40 万流水逐行做宽聚合和随机回表。销售和历史余额使用覆盖索引。没有关闭外键、CHECK 或提交持久化来换取速度，也未预存统计结果或引入缓存表。

information_schema 中全部表的 INDEX_LENGTH 从 **50,167,808 字节（47.84 MiB）增加至 85,442,560 字节（81.48 MiB）**，增加约 33.64 MiB。这是引擎分配的索引空间估计，不等同于 SQL 文件大小或磁盘精确使用量。


[query-plans.json](evidence/query-plans.json) 保存最终 7 条 SELECT 的 SQL、参数和 MariaDB `ANALYZE FORMAT=JSON` 实际执行计划，索引前 EXPLAIN 保存在基线文件内。不同选择率下优化器可能选全扫描，不能仅凭“没用某个索引”判断失败；应结合实际扫描行数和耗时。方法依据：[MariaDB 索引说明](https://mariadb.com/docs/server/ha-and-performance/optimization-and-tuning/optimization-and-indexes/building-the-best-index-for-a-given-select)、[ANALYZE FORMAT=JSON](https://mariadb.com/docs/server/reference/sql-statements/administrative-sql-statements/analyze-and-explain-statements/analyze-format-json)。

## 6. 升级与复现

已在完整备份后升级 `milk_tea_ms` 和 `milk_tea_sim_20261203`，逐表业务摘要未变。新安装的 `sql/01_schema.sql` 和发布 SQL 已含索引。对其他既有库先预览、在无业务写入时应用：

~~~powershell
$env:DB_NAME = "目标既有库"
& "D:\xampp\php\php.exe" backend/scripts/migrate_performance.php
& "D:\xampp\php\php.exe" backend/scripts/migrate_performance.php --apply
~~~

脚本在第一次 DDL 前完整导出到 `tmp/backups/`；无变更时不会重复备份。DDL 会隐式提交，失败后保留已完成部分，再预览重跑；拒绝覆盖不认识的同名索引定义。已覆盖 MariaDB 自动删除旧外键支撑索引以及 SQL 重导入后索引仍保留的两种情况。不要通过重跑建表 SQL 升级已有数据。

复测最终版本时，先将发布 SQL 导入一个**新建、独占、可丢弃的生成测试库**，再运行：

~~~powershell
& "D:\xampp\php\php.exe" sim/verify.php --database=milk_tea_sim_perf_repeat_test --report=sim/runs/milk_tea_release_20261203/report.json --import=sim/runs/milk_tea_release_20261203/dataset.sql
$env:DB_NAME = "milk_tea_sim_perf_repeat_test"
& "D:\xampp\php\php.exe" tests/performance.php --phase=after --samples=10 --output=tmp/performance-repeat.json
& "D:\xampp\php\php.exe" tests/performance_writes.php --phase=after --samples=20 --output=tmp/writes-repeat.json
& "D:\xampp\php\php.exe" tests/performance_workflows.php
& "D:\xampp\php\php.exe" tests/pagination.php
& "D:\xampp\php\php.exe" tests/normalization.php
~~~

后三项脚本默认更新各自的 `docs/evidence/*.json`；复测前保留现有证据或在副本中执行。写入测试只允许 `_sim_*_test`，测试期间不得有其他客户端写入；不能把库名后缀当作真实隔离的替代。

`--phase=before` **只是报告标签，不会切回旧代码或删索引**。要复现原始对比，需在另一个代码副本恢复 `cf07f9b` 的查询实现和原始 `milk_tea_sim_20261203/dataset.sql` 的索引，再使用同样计时脚本与只读 SQL 计时钩子。最终代码直接换 phase 不能产生可信的优化前结果。`tests/performance_equivalence.php` 则会读取该旧提交，在当前库同一事务快照内进行语义等价核查。

HTTP 复测使用上述隔离副本：`tests/http_performance_fixture.php --create` 创建测试管理员；让 PHP 测试服务器通过 DB_NAME 指向它，设置 `TEST_BASE_URL=http://127.0.0.1:指定端口` 后运行 `node tests/http_performance.cjs`。结束后停止该服务，再执行 `tests/http_performance_fixture.php --remove`，并用 `sim/verify.php` 核对原始报告。测试账号不进入发布 SQL。

## 7. 本轮结论

在明确的数据量、硬件与测量协议下，课程要求的单条操作通过；全年统计和历史分页具备可展示的实际响应速度。保留原始样本、旧新查询等价证据、执行计划和索引空间成本。后续 XAMPP Apache 双库部署与独立环境复测已完成，见 [Apache 部署报告](apache-deployment.md)。本报告原始开发服务器样本保持不变。
