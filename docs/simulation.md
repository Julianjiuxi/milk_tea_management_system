# 离线订单、补货与调拨数据生成

本模块实现 [代理数据生成方案](代理数据生成方案.md)。`sim/` 按虚拟事件时间调用同一 PHP 业务层，生成课程所需的销售与物流历史。它是独立 CLI 工具，不通过网页发请求，也不套在菜单初始化器的总事务中；每个业务事件各自提交或回滚。

## 1. 数据库边界与时间

默认从现有业务库的**一致性快照**复制顾客、地点、门店、员工与分类、饮品与配方、菜单及库存配置和实物数量，写入一个**全新的独立数据库**。源库只读，既有订单、请求、在途与历史流水不复制。

目标库仍为同一套 17 张业务表，没有新增 ER 表或运行标记列。目标必须不存在，名称包含 `_sim`，并且不同于源库；程序不提供清库、删历史或覆盖已有数据库的选项。已有实物数量在虚拟起点写成 OPENING 流水，低库存门店通过业务层生成初始请求。因此它是“把当前资料作为假设场景的起点”，不是声称这些历史在现实中发生过。

仿真时间统一为 Asia/Shanghai，精确到毫秒。下单、申请、发货、预计到达、签收、中心补库及其流水都使用对应事件的时间。普通网页仍使用数据库当前时间，HTTP 请求不会转发虚拟时钟参数。

## 2. 运行

启动 XAMPP MySQL，在项目根目录执行：

```powershell
# 只读预览目标与源库数量，不建立数据库
& "D:\xampp\php\php.exe" sim/run.php --database=milk_tea_sim_run1 --source=milk_tea_ms --dry-run

# 小规模试运行；也会保存基线、报告和 SQL
& "D:\xampp\php\php.exe" sim/run.php --database=milk_tea_sim_trial --source=milk_tea_ms --orders=1000

# 完整生成，默认目标为 50,000 笔成功订单
& "D:\xampp\php\php.exe" sim/run.php --database=milk_tea_sim_run1 --source=milk_tea_ms --orders=50000
```

每个名字只能用于一个新库。重复执行会明确拒绝；无需人工判断哪些业务记录属于仿真，也不应手工删除部分订单后重跑。

可选参数：

| 参数 | 默认值 / 含义 |
| --- | --- |
| `--database` | 必填，新目标库名称，包含 `_sim` |
| `--source` | 当前配置的数据库；与 `--baseline` 两种起点任选其一 |
| `--baseline` | 从本工具保存的期初 SQL 重放，使用新目标库 |
| `--orders` | 50,000；计数为成功入库订单，不含缺货拒绝 |
| `--seed` | 42；独立 SHA-256 计数器随机流，不影响 PHP 全局随机状态 |
| `--start` | `2026-01-01 00:00:00`；重放时必须与基线期初时间一致 |
| `--center` | 默认选择 location_id 最小的 CENTER |
| `--progress-every` | 每成功 1000 单向 STDERR 输出一次进度并刷新报告 |
| `--dry-run` | 查看参数、源库数量及新目标名称；正式运行仍会完整检查前置条件 |
| `--no-export` | 测试时可省略最终 dataset.sql；仍保存期初 baseline.sql |

其余建模参数在 `sim/config.php`，不进入业务数据库。

## 3. 生成规则

| 项目 | 规则 |
| --- | --- |
| 订单到达 | 每店独立泊松流，速率 0.25 单/分钟 |
| 营业窗口 | 每日 07:30 ≤ 下单时间 < 22:00；跨天从下一开门时刻重新抽指数等待，不强制所有店 07:30 同时出单 |
| 顾客 | 按 customer_id 稳定排序，全局轮转；每次到达推进一次，拒单也算一次尝试 |
| 购物车 | 总杯数按 N(3,1.5) 取整并裁剪到 1–10；菜品行数均匀抽取，菜品不重复，每行至少一杯，余杯随机分配 |
| 可选饮品 | 已上架、有配方，并且本店有覆盖其分类的员工；缺少条件的商品排除并计入报告，无可选商品的门店拒绝启动 |
| 缺货 | 调用 place_order 后整单回滚；仅记录到外部 rejected-orders.jsonl，不在数据库伪造失败订单 |
| 调度 | 每 5 分钟检查 OPEN/PARTIAL 请求，按目的地分组，从选定中心发货；实际数量仍受待安排量、来源可调出量及目的地含在途剩余容量约束 |
| 运输 | 曼哈顿距离 / 1 格每分钟；签收事件精确安排在 ETA，可以跨营业窗口 |
| 中心补库 | 派发前检查中心库存；低于 99,999 时补到 999,999，使用现有库存维护逻辑写 ADJUSTMENT，按原料各自 g/ml 等单位计算 |
| 事件顺序 | 同一时刻先签收、再派发、再顾客到达；同类事件按入堆序号稳定排序 |
| 排空 | 达到成功订单目标后跳过剩余顾客到达，继续派发和签收；无活动请求后停止周期调度，不再产生无限空轮询 |

本版将选定中心的 `capacity=NULL, reorder_point=0, reserve_level=0` 作为场景前提；这不改变普通业务允许中心配置保留量的规则。中心补库代表场景外供应，账实一致包含这些显式外部流入。

门店用料必须具备有限容量和 `0 < reorder_point < reserve_level`。仅允许初始 OPENING 流水；非空销售/运输历史或时间不符时拒绝运行。虚拟时长最多 730 天、尝试次数最多目标订单数的 20 倍；排空时没有在途且无法再派发则明确失败，避免无限重试。

## 4. 输出与重放

每次运行的文件位于 `sim/runs/<数据库名>/`，已加入 Git 忽略，也被现有 Web 路由隔离：

| 文件 | 内容 |
| --- | --- |
| `baseline.sql` | 期初完整 17 表 SQL，含固定 ID、期初库存、初始请求与密码哈希 |
| `report.json` | 参数、主要源码摘要、PHP/数据库版本、运行状态、进度、数量、校验及逐表内容 SHA-256 |
| `rejected-orders.jsonl` | 每个拒绝的顾客到达、购物车及缺料清单 |
| `dataset.sql` | 完成后全部 17 张表的一份完整 SQL，不带原库 CREATE DATABASE / USE |
| `verification-*.json` | 验证已有库或 SQL 重新导入后的结果 |

按同一基线、种子、参数与代码版本重放：

```powershell
& "D:\xampp\php\php.exe" sim/run.php --database=milk_tea_sim_replay --baseline=sim/runs/milk_tea_sim_run1/baseline.sql --orders=50000 --seed=42
```

只有 seed 相同并不足够：基线资料、稳定排序、时钟精度与事件优先级也必须一致。基线文件固定初始 ID 与哈希，逐表摘要因此能够验证实际内容是否相同，而非只比较总行数。

执行失败时 `report.json` 标记 failed，保留已提交的业务记录用于诊断；本版不做断点续跑。修正原因后，选择另一新库从同一 baseline.sql 重放即可。

## 5. SQL 导入与验收

工具使用 XAMPP 的 mysqldump/mysql，默认从 PHP 安装目录的相邻 mysql/bin 查找；其他安装可设置 `MYSQLDUMP_BIN` 与 `MYSQL_BIN`。连接信息沿用 `DB_*` 配置；密码通过子进程环境传递，不拼进命令行。

在一个新库中验证导出：

```powershell
& "D:\xampp\php\php.exe" sim/verify.php --database=milk_tea_sim_import_check --report=sim/runs/milk_tea_sim_run1/report.json --import=sim/runs/milk_tea_sim_run1/dataset.sql
```

验证器先校验 SQL 文件摘要，再导入，逐表比较内容摘要，并检查外键、订单与配方消耗、库存流水余额、收发货数量及地点、时间顺序、营业窗口、请求分配和排空结果。省略 `--import` 可对已有库做只读数据库验证。

课程数据量验收按真实计数：17 表总数至少 170,000，且至少两张表**各自严格超过** 50,000。50,000 条 sales_order 本身不算超过；订单明细与库存流水可达到该条件，最终以 report.json 的 `course_scale_passed` 为准。小规模测试不会标成达标。

通用导出入口也可独立使用，输出单文件且拒绝覆盖已有文件：

```powershell
$env:DB_NAME = "milk_tea_sim_run1"
& "D:\xampp\php\php.exe" backend/scripts/export_database.php --output=tmp/course-database.sql
Remove-Item Env:DB_NAME
```

## 6. 查看数据与测试

生成库可直接使用现有网页，但需让该网页进程连接生成库，例如另开一个开发服务：

```powershell
$env:DB_NAME = "milk_tea_sim_run1"
& "D:\xampp\php\php.exe" -S 127.0.0.1:8001 -t . backend/router.php
```

结束后清除该终端的 DB_NAME。统计 API 默认查询真实日期最近一年，并支持 `start`/`end` 参数，页面提供起止日期选择器；仿真数据只要虚拟时间落在所选区间即可在统计页直接查看。也可查询历史订单、库存和调拨，或以 SQL 日期筛选与生成报告为准；不能把默认窗口内的图表空白误判为生成失败。

专项测试只重建独立 `_test` 库：

```powershell
$env:DB_NAME = "milk_tea_sim_unit_test"
& "D:\xampp\php\php.exe" tests/simulation.php
Remove-Item Env:DB_NAME
```

覆盖虚拟时间校验、同刻事件顺序、跨天派单、拒单回滚、中心低水位补库、数量范围、排空、账实与外键校验。正常业务仍运行 tests/integration.php 等既有回归检查。大数据操作性能是否达到课程时限，需要另行测量，不能由整轮生成耗时直接推断。

## 7. 2026-12-03 完整验收记录

生成库为 `milk_tea_sim_20261203`，从当前主资料的独立期初快照重放。种子 42；虚拟时间从 2026-01-01 00:00:00 推进至 2026-03-18 12:30:00。共尝试 50,036 次下单，成功 50,000 次，缺货拒绝 36 次；中心补库 63 条 ADJUSTMENT；7,053 批调拨全部签收。生成、验证与导出合计 1,670.691 秒，约 27 分 51 秒。

| 表 | 实际行数 |
| --- | ---: |
| customer | 10,003 |
| location | 4 |
| store | 3 |
| category | 7 |
| drink | 40 |
| employee | 8 |
| employee_category | 25 |
| ingredient | 25 |
| recipe | 150 |
| store_menu | 120 |
| inventory | 100 |
| sales_order | 50,000 |
| order_item | 101,673 |
| replenishment_request | 8,270 |
| transfer | 7,053 |
| transfer_item | 8,270 |
| inventory_movement | 397,801 |
| **总计** | **583,552** |

平均 34,326.59 行/表。`order_item` 与 `inventory_movement` 各自超过 50,000，课程数据量验收通过；原库仍保留原有 5 笔订单与 2 笔调拨，未被替换。

完整导出 [dataset.sql](../sim/runs/milk_tea_sim_20261203/dataset.sql) 为 35,359,052 字节，SHA-256：`02f0bb345c87dd352cf3bcc4f28839280e02f8942145dd22d19a07560766ee8b`。导入新库 `milk_tea_sim_import_20261203` 后，全部 17 表内容摘要与生成库一致，16 项业务与结构检查全部通过。详见 [生成报告](../sim/runs/milk_tea_sim_20261203/report.json) 和 [重导入报告](../sim/runs/milk_tea_sim_20261203/verification-milk_tea_sim_import_20261203.json)。

可复现性另用 1,000 单独立重放验证：同一期初 SQL、种子和参数在两库运行，17 表内容完全一致。普通业务集成、专项仿真及实际 HTTP 回归通过；HTTP 不能传入虚拟时钟，生成产物不能通过网页直接下载。以上结果对应本次本机运行，未代替尚待完成的查询/插入/删除性能验收。
