# 连锁饮品店销售与补货管理系统

> COMP3013 26F · 第 11 组 · 项目描述、定稿 ER 与数据库实现

面向模拟的连锁饮品店，将顾客购买、饮品配方、原料消耗，以及门店与转运中心之间的补货关联起来。目标是保持业务记录一致，并支持用户查询当前运营状态。饮品消费贴近日常生活，也为后续独立研究补货策略提供了明确场景。

## 最终提交（2026-12-09）

按提交页面要求，最终交付为四个独立文件：英文报告 PDF、定稿 ER 图 PDF、网页与后端源码 ZIP、完整数据库 SQL。源码 ZIP 从公开仓库的干净克隆打包，排除 Git 内部文件、本机配置和运行数据；也可从 [固定提交版本](https://github.com/Julianjiuxi/milk_tea_management_system/tree/course-submission-20261209) 下载。公开仓库保存实现、测试与报告源文件，完整业务数据和本机密码不进入 Git。

- [提交与复现指南](docs/submission.md)：SQL 导入、校验、独立评审管理员和运行步骤。
- [正式报告正文](docs/report/final-report.md) · [最终 ER 图](docs/report/assets/final-er.pdf) · [PDF 构建脚本](docs/report/build_report.py)。
- [最终数据校验清单](docs/submission-manifest.json) · [2026-12-08 独立实例重导入结果](docs/evidence/submission-import-20261208.json)：17 表内容指纹一致，16 项业务检查全部通过，583,552 行。

评审使用新建的 `_review` 库，可用 `backend/scripts/create_review_admin.php` 添加本地自选密码的管理员，不需要原作者的账号。先校验原始数据，再添加评审账号；详见复现指南。范式口径仍为“保留 17 张物理表，给出 BCNF 逻辑分解并明确冗余”，不宣称所有物理表严格满足 3NF/BCNF。

***

## 1. 项目目的与交付范围

### 1.1 项目目标

本系统围绕一条核心业务主线展开：

```
顾客下单 → 配方展开原料需求 → 门店库存扣减 → 低于阈值触发补货 → 转运中心调拨 → 签收入库
```

核心挑战在于：把每一笔销售与门店、制作员工、原料扣减精确关联，同时防止重复补货与重复记账。

### 1.2 课程硬性要求

| 维度    | 要求                                    |
| ----- | ------------------------------------- |
| 页面数量  | 至少 10 个页面                             |
| 用户体系  | 支持注册、登录，至少两类用户                        |
| 业务流程  | 至少 4 个完整业务流程                          |
| 部署环境  | XAMPP + Apache                        |
| 数据量   | 平均每表 ≥ 10,000 条记录，且至少两张表各自 > 50,000 条 |
| 约束与范式 | 满足外键约束，达到 3NF 或 BCNF                  |
| 性能    | 页面显示查询耗时；单条插入 < 1s，删除或查询 < 2s         |

> 独立生成库、单条操作性能和优化后的 SQL 重导入已验收。关系模式、FD 与 BCNF 逻辑分解已完成；按确认的交付选择保留 17 张物理表并明确冗余，不宣称物理表全部 BCNF/3NF。Apache 双库部署已完成，见 [部署说明](docs/apache-deployment.md)。详见 [部署前验收](docs/deployment-readiness.md)、[性能报告](docs/performance-report.md) 和 [范式论证](docs/BCNF-rec.md)。

### 1.3 基础交付范围

完成以下业务闭环，即使不启动仿真器，PHP 业务系统与数据库也必须独立可用：

- 顾客下单
- 菜单与配方维护
- 库存查看
- 人工确认调拨与签收
- 销售与调拨记录查询

### 1.4 可拓展部分

- 离散事件仿真器
- 基于 LP 的分配优化
- 网格动画

车辆排班、制作排队、原料保质期、采购和真实支付均不属于基础范围。

***

## 2. 系统分层

| 层   | 职责                                        |
| --- | ----------------------------------------- |
| 展示层 | 顾客页面、管理员页面，以及可选的动画面板                      |
| 业务层 | PHP 校验请求并执行原子业务操作                         |
| 数据层 | 数据库保存业务事实并维护约束                            |
| 仿真层 | 可选的独立进程，根据外部配置与种子调度事件                     |
| 优化层 | 可选求解器向仿真器返回分配方案，由仿真器安排运输事件并调用相同的 PHP 业务操作 |

***

## 3. 核心业务操作与边界

### 3.1 即时订单

输入包含顾客、门店、饮品与数量。PHP 校验菜单，并汇总整笔订单对每种原料的需求；任一种不足就拒绝整单。否则，订单、明细、库存扣减和消耗流水在同一事务中提交，不保存半成功订单或制作中状态。

### 3.2 员工归属

每条完成的订单明细记录一名制作员工，员工须属于订单门店且负责该饮品分类。制作不占模拟时间，也不限制员工并行能力。同一明细的多杯饮品由同一员工负责，需要不同制作人时拆分明细。成交价格在购买时保存。

### 3.3 库存阈值

每个地点与原料组合最多对应一个库存对象。门店满足：

```
0 <= reorder_point <= reserve_level <= capacity
```

转运中心使用 `capacity = NULL` 表示无业务容量上限，仍要求非负库存及 `0 <= reorder_point <= reserve_level`；数量必须在 DECIMAL(12,3) 可表示的范围内。

`on_hand` 是实际在库量；任意调出方最多可提供 `max(0, on_hand - reserve_level)`。转运中心以自身 `Location` 持有库存并配置 `reserve_level`，无容量上限不等于无限供货，调出仍实际扣库。购买数量与配方用量必须为正。

### 3.4 补货请求

扣料后低于 `reorder_point` 时，为该库存创建或保留唯一活动请求。`requested_quantity` 记录该次请求的补货数量；继续分配货源前须考虑已收货量和在途承诺。仅发货不代表请求已完成，同一请求可由多个来源共同满足。

### 3.5 发货与签收

管理员确认来源、目的地及数量后，立即在同一事务中扣减来源库存、写出库流水并创建 `IN_TRANSIT` 调拨。签收在同一事务中改为 `RECEIVED`、增加目的地库存并写入库流水。拒绝重复签收和超容量入库；有活动运输的请求不能直接取消。

### 3.6 物理真实性与数据一致性

`expected_arrival_at` 是可选参考信息，授权人员可提前签收，无须满足理论运输时长；但数量一致性和防重复记账仍然有效。运输时序由仿真器控制，业务数据库不判断交通过程是否真实。

### 3.7 时间与观察

普通运行使用服务端时间；离线仿真器按下一事件推进，不采用固定时间步，并一致地提供业务时间戳。当前支持状态查询与生成报告，网格动画可后续扩展。

***

## 4. 数据模型（ER 模型）

四个分区视图描述同一个模型，共有 **14 个不同实体** 和 **21 条联系**；重复名称表示同一实体。

符号约定：

- 矩形 = 实体，菱形 = 联系，椭圆 = 属性，下划线 = 主键
- `(min, max)` 表示相邻实体参与联系的次数范围，`N` 表示多个
- 联系转换为关系表时再引入相应外键

### 4.1 实体总览

| 实体                     | 说明                      |
| ---------------------- | ----------------------- |
| `Customer`             | 顾客                      |
| `SalesOrder`           | 在一家门店发生的一次购买            |
| `OrderItem`            | 订单明细，记录具体饮品、数量和成交单价     |
| `Drink`                | 饮品                      |
| `Category`             | 饮品分类（奶茶、果茶、咖啡等）         |
| `Employee`             | 员工及角色                   |
| `Store`                | 关联到 `Location` 的零售门店    |
| `Location`             | 门店或转运中心的名称、地址、网格坐标及类型   |
| `Inventory`            | 某地点的某种原料库存，记录实际库存、容量和阈值 |
| `Ingredient`           | 原料及计量单位                 |
| `ReplenishmentRequest` | 补货需求                    |
| `Transfer`             | 一笔已发出的运输及其时间            |
| `TransferItem`         | 针对请求运输的数量               |
| `InventoryMovement`    | 每次实物库存变化、类型与业务时间        |

### 4.2 销售联系（1–8）

| # | 联系           | 实体对                        | 说明                              |
| - | ------------ | -------------------------- | ------------------------------- |
| 1 | `Places`     | `Customer` — `SalesOrder`  | 顾客可有零到多笔订单；每笔订单必须且只能属于一个顾客      |
| 2 | `Contains`   | `SalesOrder` — `OrderItem` | 每笔订单包含一到多条明细；每条明细只属于一笔订单        |
| 3 | `For`        | `OrderItem` — `Drink`      | 每条明细对应一款饮品；一款饮品可出现在零到多条明细中      |
| 4 | `Receives`   | `Store` — `SalesOrder`     | 门店可接收零到多笔订单；每笔订单只能归属一家门店        |
| 5 | `Makes`      | `Employee` — `OrderItem`   | 员工可制作零到多条明细；每条完成明细必须有一名符合条件的制作人 |
| 6 | `Classifies` | `Category` — `Drink`       | 一个分类可包含零到多款饮品；每款饮品必须且只能属于一个分类   |
| 7 | `Employs`    | `Store` — `Employee`       | 门店可有零到多名员工；每名员工固定属于一家门店         |
| 8 | `AssignedTo` | `Employee` — `Category`    | 多对多；被选为制作人的员工必须具备相应分类关联         |

### 4.3 库存与菜单联系（9–13）

| #  | 联系          | 实体对                        | 说明                                                 |
| -- | ----------- | -------------------------- | -------------------------------------------------- |
| 9  | `LocatedAt` | `Store` — `Location`       | 每家门店必须对应一个地点；一个地点关联零或一家门店                          |
| 10 | `Holds`     | `Location` — `Inventory`   | 地点可拥有零到多个库存记录；每个库存只能属于一个地点                         |
| 11 | `Tracks`    | `Inventory` — `Ingredient` | 每个库存对应一种原料；地点与原料的组合必须唯一                            |
| 12 | `Uses`      | `Drink` — `Ingredient`     | 联系属性 `amount` 表示每标准杯所需的正数用量                        |
| 13 | `Offers`    | `Store` — `Drink`          | 联系属性 `current_price`、`is_available` 记录门店菜单项售价及上架状态 |

> `is_available` 表示门店是否启用该饮品，不能代替原料检查。网页显示可购买后，其他请求可能先消耗库存，因此 PHP 必须在下单事务中重新检查汇总需求。历史成交单价 `unit_price` 和流水数量 `quantity_delta` 不随售价或配方改变而变化。

### 4.4 补货与流水联系（14–21）

| #  | 联系              | 实体对                                     | 说明                            |
| -- | --------------- | --------------------------------------- | ----------------------------- |
| 14 | `RequestsFor`   | `Inventory` — `ReplenishmentRequest`    | 同一库存同时最多存在一个活动请求              |
| 15 | `Fulfills`      | `ReplenishmentRequest` — `TransferItem` | 请求可对应零到多条调拨明细；多个运输任务可共同满足同一请求 |
| 16 | `Contains`      | `Transfer` — `TransferItem`             | 调拨包含一到多条明细；全部明细目标与调拨目的地一致     |
| 17 | `From`          | `Transfer` — `Location`                 | 每次调拨只有一个来源地点                  |
| 18 | `To`            | `Transfer` — `Location`                 | 每次调拨只有一个目的地点；来源与目的地必须不同       |
| 19 | `Records`       | `Inventory` — `InventoryMovement`       | 库存可有零到多条流水；余额与流水必须同步维护        |
| 20 | `Consumption`   | `OrderItem` — `InventoryMovement`       | 每条完成明细产生一到多条消耗流水              |
| 21 | `TransferEvent` | `TransferItem` — `InventoryMovement`    | 调拨明细对应一到两条流水：先来源出库，后目的地入库     |

### 4.5 状态机

- **补货请求状态**：`OPEN`、`PARTIAL`、`FULFILLED`、`CANCELLED`（待补货或仍在途时，`OPEN`/`PARTIAL` 保持活动）
- **调拨状态**：`IN_TRANSIT`、`RECEIVED`

***

## 5. 技术栈

- **Web 后端**：PHP（原子业务操作、事务）
- **数据库**：MySQL / MariaDB（XAMPP 集成环境）
- **部署**：XAMPP + Apache
- **前端**：HTML / CSS / JavaScript（通过 PHP 读取数据库）
- **可选扩展**：离散事件仿真器（独立进程）、LP 求解器

***

## 6. 当前实现与目录

截至 2026-12-03，主系统已切换为 **HTML / JavaScript → PHP → MySQL / MariaDB**。14 个页面保留原来风格，业务数据以数据库为准。

| 功能          | 当前行为                                                                            |
| ----------- | ------------------------------------------------------------------------------- |
| 注册与登录       | 顾客用姓名、手机号、密码注册，以手机号登录；管理员以员工登录名登录。密码保存哈希，服务端校验会话和权限。                            |
| 门店、菜单、配方、员工 | 从数据库加载；无数据时显示空列表，连接失败显示错误，不回退到演示数据。                                             |
| 基础维护        | 新建/编辑地点、门店或转运中心、原料、分类、库存、饮品及配方、门店售价/上下架、员工及负责分类。                                |
| 下单          | 服务端重新读取售价、配方和库存，汇总整单需求并选择合资格员工；订单、明细、扣料、流水和必要的补货请求原子提交。                         |
| 我的订单        | 仅查询当前顾客；服务端分页、完整日期/关键词筛选，展示历史成交价、杯数和制作员工。 |
| 库存维护        | 新库存填写期初量；已有库存以增减量调整并记录流水。修改门店容量也计入在途承诺。 |
| 转运中心库存 | 独立页签按页读取原料库存；批量保存当前页实物量、补货点和保留量，无容量限制，按差额记流水并检查并发修改。 |
| 人工调拨        | 请求、来源可调出量、批次均来自数据库；确认即发货，签收才入库。可以取消无在途运输的活动请求。                                  |
| 查询与统计       | 当前库存、完整历史流水与调拨的服务端分页/筛选；销售、库存变动和签收统计按日期汇总（默认最近一年），原料不跨单位相加。 |
| 菜单与库存初始化    | CLI 读取 Markdown 的 40 款单品，覆盖当前各店模板菜单并恢复默认库存；统一签收在途调拨、取消未发货余量、补记平账流水，支持只读预览与幂等重跑。 |
| 耗时          | 显示 SQL 累计、PHP 处理与 HTTP 往返耗时；583,552 行数据上的单条操作、业务事务和统计计时已归档。 |

已删除前端固定门店、商品、员工、订单、调拨、统计序列，以及旧 `seed_*.php` 自动灌入脚本。页面会清除旧键 `coffeeciaga.catalog.v1` 和 `cafeciaga.sessionOrders`；浏览器只保留语言偏好。购物车是待提交输入，不充当订单数据库。

此前备份的静态网页仍可单独展示。主系统不能再通过双击 HTML 或 Python 静态服务器完整运行。

```
milk_tea_management_system/
├── frontend/                    # 14 个页面与统一样式
│   └── assets/js/
│       ├── main.js              # 文案、语言、登录表单
│       ├── catalog.js           # PHP 请求与数据库快照，无业务种子
│       ├── live.js              # 菜单、订单、库存、调拨与页面入口
│       ├── statistics.js        # 统计筛选、日/周/月汇总与离线 SVG 图表
│       └── maintenance.js       # 数据库维护表单
├── backend/
│   ├── api/                    # 认证、读取、业务写入
│   ├── lib/                    # 事务、校验、查询、可复用初始化模块
│   ├── config/database.php      # 数据库配置
│   ├── config/initialization.php # 各原料默认容量及 80%/25%/40% 比例
│   ├── scripts/                # 仅 CLI 的安装、旧库迁移、数据初始化
│   └── router.php              # 本地 PHP 开发路由
├── sql/01_schema.sql            # 17 张表，无演示 INSERT
├── tests/                      # 隔离库集成、初始化、并发、迁移、HTTP 检查
├── docs/                       # 模板、范式证明、性能报告、部署验收及 evidence/ 原始证据
├── sim/                        # 离线事件生成、基线重放、SQL 导出验证；在线展示与优化待扩展
└── tmp/                        # 不提交；迁移备份与测试运行文件
```

### 6.1 ER 到 SQL

14 个实体落为 `customer`、`sales_order`、`order_item`、`drink`、`category`、`employee`、`store`、`location`、`inventory`、`ingredient`、`replenishment_request`、`transfer`、`transfer_item`、`inventory_movement`。

三个多对多联系落为：

| ER 联系      | SQL 表                                         | 联系属性                           |
| ---------- | --------------------------------------------- | ------------------------------ |
| Uses       | `recipe(drink_id, ingredient_id)`             | `amount`                       |
| Offers     | `store_menu(store_id, drink_id)`              | `current_price`、`is_available` |
| AssignedTo | `employee_category(employee_id, category_id)` | 无                              |

门店名称、地址、坐标属于 `location`。员工必须关联门店；饮品分类使用外键，`drink` 不保存全局售价；库存由地点持有。调拨明细通过请求推导原料，不重复保存原料 ID。在途量、待安排量、订单合计和统计值通过查询计算。

`replenishment_request.active_inventory_id` 是用于唯一索引的生成列，确保同一库存至多一条活动请求，不是新业务事实。数量使用三位小数，金额使用两位小数；业务计算使用定点整数。

主外键、唯一性和行内 CHECK 由 SQL 保证。STORE 地点对应门店、饮品至少一种配料、制作员工资格、调拨明细目标一致、流水数量和原子记账等跨表规则由 PHP 事务维护。任意直接 SQL 写入不会自动执行 PHP 业务规则。

### 6.2 当前补货与并发策略

- 低于补货点且没有活动请求时，请求量为 `reserve_level - on_hand - 在途量`，为正才创建。
- 已有活动请求时不重复创建；签收后若仍低于补货点，再检查新请求。
- 发货校验来源保留量、待安排量，以及目的地“现有库存＋全部在途＋本次调入”是否超容量。
- 业务写入使用 InnoDB 事务：下单锁本店，发货按 ID 升序锁来源与目的地，签收/取消锁目的地，库存维护锁当前地点。独立门店可并行提交；主数据修改与初始化仍保守锁全部地点。明确死锁 1213 在回滚后有限重试，未知提交结果不自动重放。
- 普通业务时间统一为 UTC+8；离线仿真可注入毫秒时间，事件堆、中心直发与自动签收已实现；在线动画与 LP 接口待扩展。
- 提交按钮有防重复点击，但没有跨请求幂等键。提交后若网络中断，应先查看“我的订单”再决定重试。
- 历史成交单价、消耗量和制作员工 ID 保留；名称、员工姓名及统计用的饮品分类关联当前主数据，没有额外添加历史名称/分类快照。

## 7. 安装、迁移与启动

要求 PHP 8.1+，启用 `pdo_mysql`、`mbstring`；使用支持并执行 CHECK 的 MariaDB 10.4+ 或 MySQL 8.0.16+。已在 XAMPP PHP 8.2.12 / MariaDB 10.4.32 的隔离测试库验证。

### 7.1 数据库配置

先在 XAMPP 启动 MySQL。默认连接 `127.0.0.1:3306`、库名 `milk_tea_ms`、用户 `root`、空密码。可用 `DB_HOST`、`DB_PORT`、`DB_NAME`、`DB_USER`、`DB_PASS` 环境变量覆盖，也可在 Git 忽略的 `backend/config/database.local.php` 返回：

```
<?php
return [
    'host' => '127.0.0.1',
    'port' => '3306',
    'name' => 'milk_tea_ms',
    'user' => 'root',
    'pass' => '',
];
```

不要将本机密码写进已跟踪的文件。

### 7.2 全新安装

在项目根目录运行：

```
& "D:\xampp\php\php.exe" backend/scripts/setup.php
```

脚本创建缺失的库和表，提示填写第一家实际门店的名称、地址、网格坐标，以及管理员姓名、登录名、密码。第一家门店满足“员工必须属于门店”的 ER 约束。密码也可由临时环境变量 `APP_ADMIN_PASSWORD` 提供；CLI 手工输入密码时字符可见。

没有默认管理员密码，不生成示例顾客、饮品、配方、库存或订单。已有管理员时不覆盖其密码。如果已手工导入 `sql/01_schema.sql`，仍可运行安装脚本创建首个管理员。

`01_schema.sql` 只用于空库，故意不对表使用 IF NOT EXISTS，以免把旧结构误当作已升级。

### 7.3 旧库迁移

适用于此前只有认证表，或另有 `store`、`ingredient`、`product`、`recipe`、`store_ingredient` 的版本。先停止 Web 服务，避免迁移时继续写入。

查看计划和行数：

```
& "D:\xampp\php\php.exe" backend/scripts/migrate_legacy.php
```

正式执行：

```
& "D:\xampp\php\php.exe" backend/scripts/migrate_legacy.php --apply
```

执行顺序：

1. 填写第一家实际门店。
2. 完整备份旧表与记录到 `tmp/legacy-backup-时间-随机标识.sql`；备份失败即停止。
3. 重建 17 张 ER 表，清除旧门店、商品、配方、原料和库存演示数据。
4. 保留所有既有顾客/员工 ID、登录信息和密码哈希，把旧员工关联到新填的实际门店。不会猜测哪些账号是测试账号，也不会替换密码。
5. 对已对齐的结构或含未知表的库拒绝重复清空。

MySQL/MariaDB DDL 不能整体回滚。请保留备份；如中途失败，先在另一个空库导入备份检查，再处理原库。备份含账号哈希，不提交 Git、不公开下载。启动网页不会自动执行迁移。

### 7.4 Apache 双库访问（已部署）

在 XAMPP 启动 Apache 和 MySQL，即可同时使用：

| 用途 | 地址 | 数据库 |
|---|---|---|
| 基础系统：注册、下单、维护与调拨 | [http://127.0.0.1:8080/](http://127.0.0.1:8080/) | `milk_tea_ms` |
| 历史演示：登录、查询与图表，只读 | [http://127.0.0.1:8081/](http://127.0.0.1:8081/) | `milk_tea_sim_20261203` |

**并行演示两个库（基础库 + 演示库）**：当前由同一个 Apache 的两个 VirtualHost 分别设置 `DB_NAME`，PHP 按当前请求读取，优先于 `database.local.php` 和默认值。共用源码，数据库和登录会话隔离；无需反复修改本地配置或启动两个 PHP 进程。

两入口只监听本机 127.0.0.1。8080 保留正常写入；8081 通过 `APP_READ_ONLY=1` 拒绝注册、下单、维护、发货、签收和取消请求，保留登录和查询。页面有明确环境标识。管理员账号和密码均沿用各库已有设置。部署前后基础库仍为 5 笔订单、演示库为 50,000 笔，业务数据未被改写。

配置、备份、日志、可重复安装脚本与验收结果见 [Apache 部署说明](docs/apache-deployment.md)。重新安装配置：

~~~powershell
.\deploy\apache\install.ps1
.\deploy\apache\install.ps1 -Apply
~~~

脚本默认只预览，Apply 会先备份并安装，通过语法检查后在 XAMPP 重启 Apache。它不创建数据库、不清空数据。原有 80/443 和 8001 开发服务保留。

#### 开发备用：两个 PHP 内置服务器

以下仍用于本地开发，8000/8001 与正式 Apache 的 8080/8081 分开。PHP 内置服务器按进程读取启动终端的环境变量：

终端一：

~~~powershell
$env:DB_NAME = "milk_tea_ms"
& "D:\xampp\php\php.exe" -S 127.0.0.1:8000 -t . backend/router.php
~~~

终端二：

~~~powershell
$env:DB_NAME = "milk_tea_sim_20261203"
& "D:\xampp\php\php.exe" -S 127.0.0.1:8001 -t . backend/router.php
~~~

访问对应端口的 `/frontend/index.html`；端口不同、进程各自继承 DB_NAME。路由器只开放前端与 API。原 8001 进程不自动继承 Apache 的只读设置；需要保护历史基线时请使用正式 8081 入口，或启动开发服务器前显式设置 `APP_READ_ONLY=1`。

演示库使用 2026 年 1–3 月的虚拟业务时间。统计页默认最近一年，也可显式选择日期。空白日期的零值只表示无记录，不能解释为已模拟全年营业。

### 7.5 从空数据开始

已有数据库先执行一次中心容量升级（默认命令只预览，`--apply` 执行）：

```powershell
& "D:\xampp\php\php.exe" backend/scripts/migrate_centers.php
& "D:\xampp\php\php.exe" backend/scripts/migrate_centers.php --apply
```

升级前自动保存中心库存与原表定义到 `tmp/center-inventory-before-*.json`。升级允许中心容量为空，保留已有实物库存、阈值和流水，并为全部中心补齐缺失原料的零库存记录。脚本可重复运行；全新安装已使用新定义，无需另行升级。DDL 与后续回填分别执行，发生错误后可依据备份核查并重跑。

先创建需要的实际门店，再从项目根目录执行：

```
& "D:\xampp\php\php.exe" backend/scripts/generate_data.php
```

脚本直接读取 [菜单模板](docs/menu-template.md)，创建或复用 7 个分类、40 款单品、25 种原料和 150 条配方，为**每家当前门店**配置 40 个上架菜单项，并按原料分别估算的容量初始化库存：

| 字段             | 默认值                                     |
| -------------- | --------------------------------------- |
| capacity       | 配置中的该原料最大库存，例如牛奶 30 L、冰块 30 kg、熟珍珠 5 kg |
| reserve\_level | capacity 的 80%                          |
| reorder\_point | capacity 的 25%                          |
| on\_hand       | capacity 的 40%                          |

需要查看将影响的数据时，使用只读预览：

```
& "D:\xampp\php\php.exe" backend/scripts/generate_data.php --dry-run
```

本脚本是**恢复基线**：重跑会恢复模板售价、上下架、简介、配方与门店库存参数。没有中间业务变化时，不增加任何主数据或库存流水；销售后再跑则以 ADJUSTMENT 恢复库存。新增门店后再次执行，会自动补齐新店。

初始化会在同一事务内签收**全库**在途调拨，保留原出库记录，统一使用本次初始化时间写入签收与新流水。全量收到的请求转为 FULFILLED，未发出的剩余需求转为 CANCELLED；已收到的部分与原请求量保留。先签收再重置门店库存，最后核对流水余额。任何异常整批回滚。

后续操作：

1. 在“员工与分类”配置现有员工的制作分类；JSON 报告中的 staff\_gaps 会列出缺口。脚本不虚构员工或修改账号权限。
2. 进入“基础维护 → 转运中心库存”，选择中心，批量填写全部原料的实物库存。中心不设容量上限，不套用门店的百分比；补货点与保留量初始为 0，可按需要填写绝对数量。40% 初始库存低于 80% 保留量，因此门店初始可调出量为 0；中心录入正库存且高于其保留量后即可供货。
3. 顾客注册下单，管理员查看库存、请求、调拨、流水和统计。需要新商品或独立门店售价时仍可通过基础维护修改。

容量依据、25 种默认值、时间语义、幂等边界与公共模块接口见 [数据初始化说明](docs/data-initialization.md)。当前注册模块为 `menu` 与 `customers`；员工等基线模块可继续扩展。规模历史通过独立 `sim/` 逐事件调用业务事务，避免嵌套初始化事务。

客户批量生成直接读取 [顾客模板](docs/user-template.md)，独立运行不会重置菜单或库存：

```powershell
& "D:\xampp\php\php.exe" backend/scripts/generate_data.php --module=customers --customer-count=10000 --dry-run
& "D:\xampp\php\php.exe" backend/scripts/generate_data.php --module=customers --customer-count=10000
```

姓名为模板中的英文名与中文姓氏组合，允许重名；手机号按 5 个前缀轮换生成无空格的 11 位号码，并保证唯一。**新建顾客密码统一为 `00000000`**，保存为密码哈希。数量是目标账号范围，重复执行只补缺失手机号，已有账号的 ID、姓名、密码均保留；把数量扩大到 `50001` 即可继续追加。姓名种子默认 `42`，可用 `--customer-seed` 指定；其他参数与报告解释见模板和初始化说明。

顾客专项验证使用独立测试库：设置 `DB_NAME=milk_tea_customers_test` 后运行 `php tests/customers.php`。它覆盖大批量插入、旧账号保护、幂等与并发、密码验证及失败回滚。

已有库存或配方使用的原料不能直接改单位；现有员工不能通过编辑改归属门店。维护以新建、编辑为主，不提供任意删除历史业务记录的入口。

新建中心、添加原料及菜单初始化都会补齐中心的原料库存记录，缺失项默认为零，不虚构实物库存。中心不出现在顾客选店或门店菜单的下拉框中；其库存页签使用独立的中心选择器。

### 7.6 离线生成订单、补货与调拨

从当前资料建立一个新生成库，以虚拟时钟调用现有业务层。默认生成 50,000 笔成功订单，再完成未结束的补货运输；当前主库只读：

```powershell
& "D:\xampp\php\php.exe" sim/run.php --database=milk_tea_sim_run1 --source=milk_tea_ms --orders=50000
```

输出在 `sim/runs/milk_tea_sim_run1/`：`baseline.sql`、`report.json`、拒单日志和包含全部 17 表的 `dataset.sql`。目标库必须是新库，程序不清空旧库；同一基线与种子可在另一新库重放。

```powershell
& "D:\xampp\php\php.exe" sim/verify.php --database=milk_tea_sim_import_check --report=sim/runs/milk_tea_sim_run1/report.json --import=sim/runs/milk_tea_sim_run1/dataset.sql
```

验证包括全部表内容摘要、外键、库存流水、消耗、调拨、时间与排空结果，并按真实行数判断课程规模。使用说明、参数、失败处理和历史统计窗口见 [离线生成说明](docs/simulation.md)。通用 SQL 导出另有 `backend/scripts/export_database.php --output=PATH.sql`。

2026-12-03 完整验收结果：生成库 `milk_tea_sim_20261203` 有 **50,000 笔订单、101,673 条订单明细、397,801 条库存流水**，全部 17 表共 **583,552 行**，平均 **34,326.59 行/表**；其中订单明细与库存流水各自超过 50,000。7,053 批调拨全部签收，没有活动补货请求或在途批次。完整 SQL 在 `milk_tea_sim_import_20261203` 重导入后，全部表内容摘要一致。

本轮索引优化后的提交产物：[完整 SQL](sim/runs/milk_tea_release_20261203/dataset.sql)、[发布报告](sim/runs/milk_tea_release_20261203/report.json)、[重导入验证](docs/evidence/release-import.json)。SQL 为 35,359,410 字节，SHA-256：`bb09930b7dabce2f2c0da4a3452d7502ce1a873664aa55a809b74af30f42e7ee`。已在新库 `milk_tea_sim_release_verify_20261203` 验证全部 16 项业务规则及逐表内容摘要。

原始生成 SQL/报告仍保留在 `sim/runs/milk_tea_sim_20261203/`，用于复现优化前基线。运行产物不随 Git 提交，交作业时需单独提供发布 SQL；当前主库未被覆盖。

### 7.7 既有库性能索引升级

`milk_tea_ms` 和 `milk_tea_sim_20261203` 已完成本轮升级，业务数据未变。其他已有库按以下步骤预览、备份后升级；新安装和新发布 SQL 已包含这些索引。

~~~powershell
& "D:\xampp\php\php.exe" backend/scripts/migrate_performance.php
& "D:\xampp\php\php.exe" backend/scripts/migrate_performance.php --apply
~~~

执行前确认当前 DB_NAME 并暂停写入。脚本自动完整备份到 `tmp/backups/`，可重复运行，拒绝不认识的同名索引定义。DDL 隐式提交，失败后先预览已完成状态再重跑；不要重跑建表脚本覆盖旧库。索引设计、成本和复现见 [性能报告](docs/performance-report.md)。

## 8. 接口与验证

读取使用 `GET backend/api/data.php?view=...`：

| view       | 权限  | 内容                                |
| ---------- | --- | --------------------------------- |
| catalog    | 已登录 | 小规模下拉字典及分页后的初始饮品/员工/库存；`metadata_only=1` 只取字典 |
| directory  | 已登录 | `kind` 指定目录，服务端搜索与分页；顾客仅可读门店和指定门店菜单 |
| orders     | 顾客  | 本人订单完整历史，日期/门店/关键词筛选与 page 分页 |
| transfers  | 管理员 | 请求与调拨各自的页码、日期、状态及关键词筛选，返回匹配总数 |
| movements  | 管理员 | 指定 inventory_id 全部历史，日期/类型/来源业务 ID 筛选及分页 |
| statistics | 管理员 | 起止日期区间（默认最近一年）的业务汇总，`start`/`end` 参数可选      |

分页默认 `page=1&page_size=50`，page_size 最大 100；返回 `pagination={page,page_size,total,pages}`，超出末页时归到末页。目录支持 `q/id/store_id/location_id/ingredient_id/category_id` 中与该类型相关的筛选，管理员顾客目录不含密码字段。日期参数用 `start/end`，结束日包括其全天。

调拨使用独立前缀：`request_page/request_start/request_end/request_status/request_q` 和 `transfer_page/transfer_start/transfer_end/transfer_status/transfer_q`；各自还支持地点/原料 ID 和 page_size。`transfer_date_field=received` 按签收日筛选，默认按发货日。流水的 `status` 表示 movement_type。接口与页面范围、并发翻页边界见 [分页验收](docs/deployment-readiness.md#1-大目录分页与完整历史)。

统计页顶部为所选日期内全部门店的订单数、杯数、销售额和客单价；下方筛选不改变这些总览指标。销量页支持饮品/分类/门店趋势与 Top 10，原料页展示消耗、调拨入库/出库和历史库存余额，调拨页展示签收量与按批次平均的运输时间。图表不依赖 CDN；保留可展开的数值表。支持日、周（周一开始）、月汇总，自动模式在不超过 45 天时按日、不超过 180 天时按周、其余按月；首尾周期仅统计所选日期。

`statistics` 返回 `period/summary/sales/inventory/movements/transfers/drinks`；drinks 为所选区间有销售的饮品名称元数据，独立于目录第一页，前端保留已经加载的名称以支持空区间筛选。订单数直接统计订单表；销售额取成交价，分类使用当前饮品分类。`inventory.opening_balance` 是起始日之前全部流水之和，叠加区间内流水还原周期末余额；当前库存和在途量另行标示，阈值线仅代表当前配置。`movements` 保留消耗、签收、发货、期初和调整的分量。`transfers` 按签收日统计，同一批次的同一种原料只计一次运输时间，并返回 `transfer_count/total_minutes` 供周/月加权汇总；没有签收时显示无均值，不补零分钟。

日期编辑完成后统一应用，加载期间禁用筛选，旧响应不能覆盖新响应；更新失败保留上次成功结果，重试成功会清除错误。已完成覆盖索引与流水聚合优化；全年查询的 PHP 中位数从 23.39 秒降至 1.37 秒，同机真实 HTTP 中位数约 1.16 秒。样本数、范围、等价核查和执行计划见 [性能报告](docs/performance-report.md)。

写入使用 `POST backend/api/business.php`，发送 JSON 和登录 Cookie。action 为 `checkout`、`maintenance`、`dispatch`、`receive`、`cancel_request`。失败会返回错误，前端不会补造成功结果。原注册、登录、会话检查、退出接口保留。

中心批量库存使用 `action=maintenance, kind=center_inventory`，参数为 `location_id` 及 `items`。每项包含 `ingredient_id`、目标 `on_hand/reorder_point/reserve_level`，以及加载时对应三值的 `expected`。若任一值已被其他操作修改，返回 409 并回滚整批，避免覆盖期间发生的调拨；刷新后重新填写即可。

以下检查会重建指定测试库，必须使用独立的 **\_test 库名**，不能指向主库：

```
$env:DB_NAME = "milk_tea_er_test"
& "D:\xampp\php\php.exe" tests/integration.php
& "D:\xampp\php\php.exe" tests/concurrency.php
```

集成检查覆盖 17 表、空初始化、整单回滚、制作员工、成交价、补货请求、发货扣库、在途分配、防重复签收、提前签收、取消限制、历史价/耗料和流水余额。并发检查使用两个独立 PHP 进程争抢最后一杯，预期只提交一单。

细粒度锁检查另建测试库，先运行 integration.php 初始化，再运行 locking.php（不要复用已被其他测试改变的夹具）：

~~~powershell
$env:DB_NAME = "milk_tea_locks_test"
& "D:\xampp\php\php.exe" tests/integration.php
& "D:\xampp\php\php.exe" tests/locking.php
~~~

它验证其他门店不受无关地点锁阻塞、并发签收只入库一次、并发发货不超分配。索引迁移回归用独立库 `DB_NAME=milk_tea_indexes_test` 运行 `tests/performance_migration.php`。

完整规模的分页、规范化恢复前提、查询等价和性能复测命令统一收录在 [性能报告](docs/performance-report.md#6-升级与复现)；原始证据见 [evidence 索引](docs/evidence/README.md)。Apache 环境的独立验收结果见 [部署说明](docs/apache-deployment.md)。

统计专项检查覆盖毫秒日期边界、多明细订单计数、历史期初/期末余额、拆分批次的运输时长、空数据、日历分组以及日期请求乱序、筛选保留和失败恢复：

```powershell
$env:DB_NAME = "milk_tea_statistics_test"
& "D:\xampp\php\php.exe" tests/statistics.php
node tests/statistics.cjs
```

中心专项检查覆盖升级保留历史数据、自动补齐原料、批量输入、无容量限制、实际供货限制、并发编辑冲突、调拨来源及中心签收：

```powershell
$env:DB_NAME = "milk_tea_centers_test"
& "D:\xampp\php\php.exe" tests/centers.php
```

初始化专项检查使用独立测试库，覆盖只读预览、全部菜单、库存比例、重复/并发执行、销售后平账、部分请求取消、中心签收、容量缩小、统一时间和异常回滚：

```
$env:DB_NAME = "milk_tea_initialization_test"
& "D:\xampp\php\php.exe" tests/initialization.php
```

迁移检查使用另一个测试库：

```
$env:DB_NAME = "milk_tea_legacy_test"
& "D:\xampp\php\php.exe" tests/migration.php
```

HTTP 检查前重新初始化集成测试库，然后让 PHP 测试服务器连接它：

```
$env:DB_NAME = "milk_tea_er_test"
& "D:\xampp\php\php.exe" tests/integration.php
& "D:\xampp\php\php.exe" -S 127.0.0.1:8766 -t . backend/router.php
```

另一个终端运行：

```
node tests/http_smoke.cjs
```

检查实际 HTTP 登录、角色隔离、目录/订单/统计读取、下单、退出和私有路径屏蔽。测试账号只存在于测试脚本初始化的 \_test 库。

测试结束后停止测试 PHP 服务，并在主系统终端移除测试配置：

```
Remove-Item Env:DB_NAME -ErrorAction SilentlyContinue
Remove-Item Env:DB_PORT -ErrorAction SilentlyContinue
```

## 9. 课程交付状态与扩展

- [x] 定稿 ER 对应的 17 表、主外键、唯一性与行内约束
- [x] 14 个页面、真实注册登录、顾客与管理员权限
- [x] 基础维护、整单销售扣料、人工调拨签收、真实查询
- [x] SQL 耗时显示，事务、HTTP、迁移与并发针对性检查
- [x] Markdown 菜单导入、门店库存基线、调拨收尾与幂等初始化模块
- [x] Markdown 顾客模板、确定性批量生成、重名与手机号唯一、幂等扩容和旧账号保护
- [x] 离线事件生成、统一虚拟时间、中心直发签收、期初 SQL 重放与全库导出验证工具
- [x] 函数依赖、关系模式与 BCNF 逻辑分解正式论证；保留 17 表，明确物理冗余
- [x] 完整规模生成结果验收：583,552 行，17 表平均 34,326.59，订单明细/库存流水各 > 50,000，SQL 重导入逐表一致
- [x] 大数据条件下插入、查询、删除性能证据与索引优化
- [x] 大目录服务端分页、完整历史筛选与更细粒度锁
- [x] XAMPP Apache 双库部署、只读演示入口与最终部署验收报告
- [x] 四项提交文件：英文报告 PDF、独立 ER PDF、干净克隆源码 ZIP、已重导入核验的单文件 SQL
- [ ] 可选：在线交互仿真、LP 优化、网格动画（离线事件生成已实现）

验收已归档到 [部署前验收](docs/deployment-readiness.md) 与 [最终提交指南](docs/submission.md)。大列表和完整历史按服务端页码访问，小型下拉字典仍整体加载；地点级业务锁已缩小范围，主数据维护保留全地点保护。Apache 部署、课堂演示及最终报告整理已完成。仿真配置、种子、事件堆和优化器状态不进入业务表。
