# 验收证据索引

原性能和 Apache 证据采集日期：2026-12-03；最终提交检查补充于 2026-12-08。解释与复现步骤见 [性能报告](../performance-report.md) 和 [最终提交指南](../submission.md)，功能范围见 [部署前验收](../deployment-readiness.md)，范式结论见 [正式论证](../BCNF-rec.md)。

| 文件 | 内容 |
|---|---|
| performance-before.json | 原查询与旧索引的首次调用、10 次样本、SQL 累计时间、慢查询 EXPLAIN |
| performance-intermediate.json | 第一轮优化的中间结果；非最终验收值 |
| performance-after.json | 最终读取样本、响应大小、查询次数与结果摘要 |
| writes-before.json / writes-after.json | 17 表各 20 次单条 INSERT/SELECT/DELETE；提交计入；原业务数据摘要核对 |
| workflows.json | 各 20 次下单、发货、签收业务事务 |
| http-performance.json | 含认证检查及完整响应体传输的真实 HTTP 计时 |
| query-plans.json | 最终统计 SELECT 的实际执行计划及前后索引分配空间 |
| environment.json | 数据库版本、缓存、持久化、时区、隔离级别 |
| statistics-equivalence.json | 5 个区间的新旧统计逐字段一致 |
| pagination.json | 全目录/历史分页、筛选、顾客隔离与非法输入校验 |
| normalization.json | 当前数据的逻辑恢复前提检查；不是所有合法实例的 FD 证明 |
| index-upgrade-milk_tea_ms.json | 主库索引升级、备份位置和数据未变结论 |
| index-upgrade-milk_tea_sim_20261203.json | 完整生成库索引升级、备份与数据摘要 |
| migration-final-audit.json | 两份升级备份校验、主库重试前后 INSERT 内容一致，以及三库最终无待升级项 |
| release-import.json | 新发布 SQL 重导入、16 项业务规则、逐表内容摘要 |
| performance-cleanup.json | 性能实验和临时管理员清理后，原数据全部恢复 |
| source-manifest.json | 前一轮性能验收代码摘要；Apache 部署后的代码另见下面的新摘要 |
| apache-deployment.json | 正式 Apache 双库入口、权限/会话隔离、只读保护和 HTTP 统计计时 |
| apache-workflows.json | 隔离 Apache 入口的注册、维护、库存与调拨写入闭环 |
| apache-data-integrity.json | 部署前后正式双库全部表内容摘要核对 |
| apache-source-manifest.json | Apache 部署验收时的源码摘要 |
| submission-import-20261208.json | 在独立 MariaDB 实例重导入最终 SQL，16 项业务检查及全部 17 表指纹一致 |
| submission-normalization-20261208.json | 最终导入副本的 6 项范式重建前提复核，均零违规 |
| reviewer-setup-20261208.json | 评审账号 CLI 的库名保护、缺失密码拒绝、账号创建、密码校验、不输出密码和禁止覆盖验收 |

JSON 中绝对路径指向本机产物；SQL、备份、密码哈希与运行日志不提交 Git。基线报告保留采集进程的原时区偏移，比较耗时不依赖墙上时间；不改写原始样本时间戳。报告中的“最大值”只代表已采样值，不是数学上界。
