# 数据初始化与生成脚本

当前有 `menu` 和 `customers` 两个模块。菜单基线包含 7 个分类、40 款单品、25 种原料、150 条配方明细，直接读取 [menu-template.md](menu-template.md) 的第 2–5 节；顾客模块直接读取 [user-template.md](user-template.md) 的姓名表与手机号前缀。

## 1. 运行方式

先启动 XAMPP MySQL，并完成数据库安装或迁移。默认使用 `backend/config/database.php` 的连接配置，也接受既有 `DB_*` 环境变量。以下命令在项目根目录运行。

如果库存表仍为 `capacity NOT NULL`，先执行 `php backend/scripts/migrate_centers.php --apply` 升级。新结构允许转运中心使用 NULL 容量，并在菜单导入时补齐全部原料的零库存记录。

直接执行初始化：

```powershell
& "D:\xampp\php\php.exe" backend/scripts/generate_data.php
```

可选：先只读查看计划，再执行上面的命令：

```powershell
& "D:\xampp\php\php.exe" backend/scripts/generate_data.php --dry-run
```

指定模块或另一份同格式菜单：

```powershell
& "D:\xampp\php\php.exe" backend/scripts/generate_data.php --module=menu --menu-file=docs/menu-template.md
& "D:\xampp\php\php.exe" backend/scripts/generate_data.php --list-modules
& "D:\xampp\php\php.exe" backend/scripts/generate_data.php --help
```

默认命令会执行写入，无交互确认。`--dry-run` 只执行查询和校验，不插入记录、不消耗自增 ID。输出为 JSON，包含目标库名、统一初始化时间、菜单文件及 SHA-256、各店目标数量、库存默认值、要签收的调拨、要关闭的请求、需校准的流水以及员工分类缺口。失败返回非零退出码。

`menu` 模块至少需要一家现有门店；没有门店时明确报错。该模块不创建账号或修改密码。员工分类仍在“基础维护 → 员工与分类”配置；报告中的 `staff_gaps` 列出未覆盖的分类，这些分类在配置制作员工前不能成功下单。

### 1.1 独立生成顾客

```powershell
& "D:\xampp\php\php.exe" backend/scripts/generate_data.php --module=customers --customer-count=10000 --dry-run
& "D:\xampp\php\php.exe" backend/scripts/generate_data.php --module=customers --customer-count=10000
```

`customers` 可在尚无门店的空业务库中运行，只插入顾客，不调整菜单、库存、请求或调拨。新建账号密码统一为 `00000000`，数据库保存密码哈希。姓名允许重复，手机号唯一；号码按模板前缀轮换，8 位流水号逐轮递增。

数量是目标手机号范围的大小，默认 10,000；重跑只补缺失号码。已有账号即使姓名或密码与生成计划不同也保留，并在 JSON 中统计 `existing_name_differences`。扩大 `--customer-count` 追加新范围，缩小不会删除数据。`--customer-seed` 默认 `42`，`--phone-start` 默认 `0`，`--batch-size` 默认 `1000`；`--user-file` 可指定同格式的模板。

脚本使用参数化批量 INSERT。所有批次在同一事务中提交；任何错误整轮回滚。初始化进程使用数据库命名锁串行执行，空地点表时也能防止两个生成器重复插入；写入前按手机号查询并锁定现有记录及待插入位置，手机号唯一约束仍作为最终保护。单独的网页注册保持原流程，数据库冲突会导致本轮失败，可在冲突解决后重跑。

报告包含模板 SHA-256、种子、前缀、起始流水号、目标量、姓名组合数、计划重名数、现有量、预计新增量、实际新增量及前五个身份样本。只读预览不计算密码哈希、不写入、不消耗自增 ID。姓名与手机号可复现，数据库 ID 和密码随机盐不保证跨库一致；全库 SQL 导出仍是后续独立步骤。

如确实需要同时恢复菜单和生成顾客，可显式使用 `--module=menu,customers`，两者共享事务。仅传顾客参数但遗漏 `--module=customers` 会报错，不会误执行默认菜单重置。

## 2. 菜单模块会初始化哪些数据

| 范围 | 执行结果 |
| --- | --- |
| 模板中的分类、原料、单品 | 按英文名称匹配并复用 ID；缺失时创建 |
| 模板单品的描述、分类、配方 | 对齐模板，移除该单品配方中已不在模板里的原料项 |
| 每家当前门店的模板菜单项 | 恢复模板售价并设为上架；门店新增后重跑也会补齐 |
| 每家当前门店的 25 种模板原料 | 恢复默认容量、80% 保留量、25% 补货点、40% 实物库存 |
| 全库在途调拨 | 逐笔签收，补记目的地入库流水；来源不会再次扣库 |
| 全库活动补货请求 | 全量已收货则 FULFILLED；剩余未发货需求则 CANCELLED |
| 全库既有库存的账实差异 | 以当前 on_hand 为实物依据，追加 ADJUSTMENT 使流水合计与实物对应 |
| 转运中心、模板以外原料的实物库存 | 沿用原数量；若它是本次签收目的地，则增加实际收货量 |
| 转运中心缺失的原料记录 | 为全部已定义原料补齐零库存、NULL 容量、零阈值，不套用门店的 40%/25%/80% |
| 历史销售、消耗、发货与已签收记录 | 保留原记录、数量、主键及时间 |

“初始化”是恢复规定基线的操作：会覆盖模板单品已修改的价格、简介、配方、上下架设置及各店这 25 种原料的库存参数。模板以外的商品、配方和菜单不会被删除。名称是导入匹配依据；单品若有多个同名记录会拒绝执行，避免猜测应覆盖哪个 ID。

原料单位冲突时也会拒绝执行，不把现存的 L 数量直接当成 ml。模板中若更改英文名，将被视为另一种原料或单品；需要重命名时应先同步维护数据库记录。新增原料必须同时在容量配置中给出相同单位的上限。

## 3. 默认容量与阈值

容量配置源为 `backend/config/initialization.php`。以下容量是普通中等规模门店的工作备料上限估计，包含工作台和补充备料；不是每天必须备好的量，也不是冰箱的总容积。茶液、咖啡液、熟珍珠和雪糕延续菜单中的“可直接使用的备料”口径。

估算参考了商用饮料设备常见的 10 L 单桶规格；例如 [VEVOR 四桶饮料机](https://www.vevor.com/commercial-beverage-dispenser-c_44772/vevor-commercial-beverage-dispenser-4-tanks-10-l-10-6-qt-per-tank-stainless-steel-juice-dispenser-ice-tea-drink-machine-with-45-to-54-cooling-temperature-for-cold-drink-restaurant-bar-party-p_010200222880)列出每桶 10 L。冰的规模参考商用制冰设备的储冰量，例如 [Hoshizaki FM-60KE-HC 规格表](https://spec-sheets.hoshizaki-europe.com/pdf.php?lang=en&sku=F161)给出 18 kg 储冰容量；本项目按可另配周转储冰空间估算为 30 kg。其余数字为项目估计，不是设备厂家或连锁品牌的库存标准。

固定比例：

- `capacity`：该地点该原料的最大库存。
- `reserve_level = capacity × 80%`：保留量，同时是当前补货逻辑的目标。
- `reorder_point = capacity × 25%`：安全阈值，低于此值触发补货。
- `on_hand = capacity × 40%`：初始化后的实物库存。

下表使用数据库基本单位。液体全为 ml，固体、果浆、酱料、雪糕和冰块全为 g；计算使用千分单位整数，比例运算四舍五入至 0.001。

| 原料 | 单位 | 最大库存 capacity | 初始库存 40% | 安全阈值 25% | 保留量 80% |
| --- | --- | ---: | ---: | ---: | ---: |
| I01 红茶液 | ml | 20,000 | 8,000 | 5,000 | 16,000 |
| I02 茉莉绿茶液 | ml | 30,000 | 12,000 | 7,500 | 24,000 |
| I03 奶茶伴侣粉 | g | 10,000 | 4,000 | 2,500 | 8,000 |
| I04 糖浆 | ml | 10,000 | 4,000 | 2,500 | 8,000 |
| I05 熟珍珠 | g | 5,000 | 2,000 | 1,250 | 4,000 |
| I06 布丁 | g | 3,000 | 1,200 | 750 | 2,400 |
| I07 仙草冻 | g | 3,000 | 1,200 | 750 | 2,400 |
| I08 香芋风味粉 | g | 2,000 | 800 | 500 | 1,600 |
| I09 柠檬汁 | ml | 5,000 | 2,000 | 1,250 | 4,000 |
| I10 百香果浆 | g | 5,000 | 2,000 | 1,250 | 4,000 |
| I11 芒果浆 | g | 5,000 | 2,000 | 1,250 | 4,000 |
| I12 橙汁 | ml | 10,000 | 4,000 | 2,500 | 8,000 |
| I13 椰果 | g | 3,000 | 1,200 | 750 | 2,400 |
| I14 冰块 | g | 30,000 | 12,000 | 7,500 | 24,000 |
| I15 乌龙茶液 | ml | 10,000 | 4,000 | 2,500 | 8,000 |
| I16 草莓浆 | g | 5,000 | 2,000 | 1,250 | 4,000 |
| I17 蜜桃浆 | g | 5,000 | 2,000 | 1,250 | 4,000 |
| I18 全脂牛奶 | ml | 30,000 | 12,000 | 7,500 | 24,000 |
| I19 浓缩咖啡液 | ml | 3,000 | 1,200 | 750 | 2,400 |
| I20 饮用水 | ml | 40,000 | 16,000 | 10,000 | 32,000 |
| I21 香草雪糕 | g | 15,000 | 6,000 | 3,750 | 12,000 |
| I22 巧克力酱 | g | 3,000 | 1,200 | 750 | 2,400 |
| I23 焦糖酱 | g | 3,000 | 1,200 | 750 | 2,400 |
| I24 抹茶粉 | g | 1,000 | 400 | 250 | 800 |
| I25 椰乳 | ml | 10,000 | 4,000 | 2,500 | 8,000 |

例如牛奶容量为 30,000 ml（30 L），初始化库存为 12 L，低于 7.5 L 时需要补货，补货目标为 24 L。熟珍珠容量为 5 kg，初始化为 2 kg，安全阈值为 1.25 kg，保留量为 4 kg。

当前业务规则只允许调出 `max(0, on_hand - reserve_level)`，所以门店 40% 的初始库存可用于销售，但不提供可调出余量。转运中心不套用门店这组默认值，容量为 NULL（无业务上限），新建原料记录的库存和阈值均为 0。通过“基础维护 → 转运中心库存”一次填写全部原料的实物数量及绝对阈值；库存高于保留量后便能调出。中心的批量自动备货量仍可作为后续生成模块配置。

各原料容量是独立上限，系统没有共同冷藏空间约束，也不模拟补水、制冰或备料加工；这些都是当前 ER 的边界。

## 4. 签收、取消与平账顺序

整次运行使用一个 InnoDB 事务，沿用业务层按地点 ID 排序的锁。运行期间其他使用同一业务层的下单、维护、调拨写入会等待，完成后再继续。普通查询通过数据库事务隔离读取已提交状态。

1. 读取并校验 Markdown、容量配置和现有匹配记录，检查在途调拨是否有正确的来源出库流水、目的库存、数量与容量。
2. 核对全库库存流水。若 `SUM(quantity_delta) != on_hand`，以当前实物库存为准补记差额 ADJUSTMENT，保留原始流水。
3. 按现有容量签收全部 IN_TRANSIT 调拨，写 RECEIPT，增加目的库存，改为 RECEIVED。发货时已经扣减的来源库存不再扣第二次。
4. 全量收到的活动请求标记 FULFILLED；只收到部分或完全未发出的请求标记 CANCELLED。取消表示停止剩余需求，原 requested_quantity、已收货明细与入库流水均保留。
5. 对齐分类、原料、单品、配方和所有当前门店的菜单。
6. 将模板原料的门店库存设为容量的 40%。新库存写 OPENING；已有库存按“目标量 − 签收后的当前量”写 ADJUSTMENT，再同步容量和阈值。
7. 再次核对全部库存余额和请求/调拨收尾状态，成功后统一提交；任何一步出错则整批回滚。

先签收再缩小容量，可处理“旧容量允许收货，但收到后超过新默认容量”的情况。后续 ADJUSTMENT 记录恢复基线带来的减少，不会凭空丢失签收记录。若旧数据本身已违反容量、缺少来源出库流水、同一在途明细已经有收货流水或数量超分配，则停止并报告冲突，避免伪造运输历史。

本次签收的 `transfer.received_at` 与所有本次新增流水的 `occurred_at` 均为同一个数据库初始化时间（UTC+8）。已有 `dispatched_at`、`expected_arrival_at` 及历史 `received_at` 不变。请求表没有完成/取消时间字段，因此不改写其 `created_at`；关闭请求的 ID、处理结果及统一时间可在本次 JSON 报告中查到。

本轮收尾不会为仍低库存的转运中心或模板外原料立即重新创建请求。后续正常业务继续按原有规则触发补货。

## 5. 幂等的具体含义

- 中间没有销售、维护或新调拨时，重复执行得到相同业务数据：不新增分类、原料、单品、菜单、库存、OPENING、ADJUSTMENT 或 RECEIPT。已完成调拨的时间不重写。
- 中间发生过销售或维护时，重跑会有意恢复模板基线，使用差额流水说明变化；历史销售与消耗记录仍存在。
- 新增门店后重跑会为新店补齐菜单和库存，已有记录的 ID 保持稳定。
- 两个初始化进程同时运行时先获取同一数据库的初始化命名锁，再使用与业务写入相同的地点锁，依次执行；后执行者看到已提交的基线，不重复创建记录。
- 事务回滚保留所有原业务行；MySQL/MariaDB 在失败的插入中可能消耗自增号码，因此不保证失败后号码连续。

## 6. 公共模块接口与后续数据生成

`backend/lib/initialization.php` 暴露统一入口：

```php
$report = run_data_initialization(['menu'], [
    'menu_file' => __DIR__ . '/../../docs/menu-template.md',
    'dry_run' => false,
]);
```

模块在 `data_initialization_modules()` 中注册，具有 `description`、`prepare` 和 `run` 三个入口：

| 接口 | 职责 |
| --- | --- |
| prepare(array $options): array | 读取外部文件、校验配置，返回可复现的输入；不得写数据库 |
| run(array $prepared, string $time, bool $dryRun): array | 在统一事务内运行；dryRun 时必须只读，返回计划或执行报告 |
| run_data_initialization(array $modules, array $options): array | 校验模块名、统一加锁、取一次业务时间、运行模块、提交或回滚 |
| initialization_set_inventory(...) | 对单个地点—原料恢复指定容量/阈值/库存，并同步 OPENING 或 ADJUSTMENT 流水 |
| initialization_reconcile_ledger(string $time): array | 用调整流水修复全库账实差异，返回校准清单 |
| receive_transfer_in_transaction(...) | 在调用方已有业务事务内使用指定时间签收；初始化可关闭自动补货检查 |

新模块不应自行开启/提交嵌套事务，也不应在事务内发送消息或产生无法回滚的外部写入。当前注册模块为 `menu` 与 `customers`；离线订单、中心补货和调拨生成由独立的 [sim/run.php](../sim/run.php) 逐事件调用业务事务，不能套入这里的外层总事务。它还提供期初快照重放与完整 SQL 导出，详见 [离线生成说明](simulation.md)。生成种子和配置继续存放在业务数据库之外。

顾客模块调用示例：

```php
$report = run_data_initialization(['customers'], [
    'customer_count' => 10000,
    'customer_seed' => '42',
    'phone_start' => 0,
    'batch_size' => 1000,
    'dry_run' => false,
]);
```

## 7. 验证

测试脚本只接受以 `_test` 结尾的独立库，并会重建该测试库：

```powershell
$env:DB_NAME = "milk_tea_initialization_test"
& "D:\xampp\php\php.exe" tests/initialization.php
Remove-Item Env:DB_NAME
```

覆盖 Markdown 解析、只读预览、门店自动发现、40%/25%/80% 默认值、重复执行、并发执行、新门店、真实下单后恢复、历史记录保留、账实差异修复、提前签收、部分请求取消、中心入库、降低容量、统一时间、故障回滚、单位冲突及重复名称拒绝。原有业务集成和订单并发检查继续覆盖正常网页使用的签收入口。

顾客生成专项检查：

```powershell
$env:DB_NAME = "milk_tea_customers_test"
& "D:\xampp\php\php.exe" tests/customers.php
Remove-Item Env:DB_NAME
```

覆盖模板校验、确定性组合、手机号格式与唯一性、重名、共享登录密码、旧账号保护、只读预览、幂等、扩容、晚期失败整轮回滚、无门店时的并发生成及超过 50,000 名顾客的批量插入。该测试会重建指定的 `_test` 库。
