# 关系模式、函数依赖与范式正式复核

审查日期：2026-12-03。对象：`sql/01_schema.sql` 的 17 张业务表及 PHP 业务语义。本文替代原来“17 表全部 BCNF”的结论。性能索引不改变业务属性、键或 ER 联系。

**结论：基础业务关系可以给出 BCNF 逻辑设计；当前物理实现保留派生属性、状态标记和流水副本，不能无条件称为 17 张物理表全部达到 BCNF/3NF。** 本文给出完整模式、键、依赖、严格例外和可无损重建的规范化方案。本次保留定稿 ER 和现有 17 表，未执行拆表迁移。若评分要求物理表逐一满足 3NF，必须采用第 5 节方案并重新迁移、验收；仅提交本文不能使物理冗余自动符合该要求。

## 1. 定义、证明方法与语义边界

FD `X→Y`：在任意合法实例中，X 相同的元组，其 Y 必相同。一次快照中的偶然相同不是业务 FD；有无 UNIQUE 也不是发现 FD 的唯一依据。

- 属性闭包 `X+`：反复应用 F，直到无法增加属性。
- 超键：`X+=R`；候选键：没有真子集仍为超键的 X。
- BCNF：F+ 中每个非平凡 `X→A` 的 X 都是超键。
- 3NF：每个非平凡 `X→A` 的 X 是超键，或 A 是某个候选键的成员（主属性）。BCNF 蕴含 3NF。
- 对二元分解，交集决定一个分关系时，相对 F 无损。依赖保持另需验证投影依赖之并能推出 F；BCNF 分解并非总保持依赖。

这些是经典无 NULL 关系模型的定义。SQL 可空列须解释为可选事实/分支，不能把 NULL 直接当自然键。MariaDB UNIQUE 允许多个 NULL，故可空 UNIQUE 不等于全表候选键。[课程讲义](https://www.cs.rpi.edu/~sibel/csci4380/fall2020/course_notes/normalization.html)；[MariaDB NULL 文档](https://mariadb.com/docs/server/reference/data-types/null-values)。

业务假设：

1. 同名顾客、门店、饮品及同网格/地址的地点可以存在。手机号、员工登录名、分类名、原料名分别唯一；相等遵循数据库排序规则。
2. 每个员工只归属一个门店，可以负责多个分类；一个分类可由多个员工负责。
3. 配方的饮品—原料组合确定用量；菜单的门店—饮品组合确定当前价格和可售状态。
4. 同地同原料只有一个库存档案。库存、容量和阈值无固定数值依赖；40%/25%/80% 是初始化值，之后可独立调整。
5. 顾客可在同一时刻多次购买；顾客/门店/时间不构成订单键。同一订单的同一饮品可拆成不同制作人的多条明细，故 `(order_id,drink_id)` 不是明细键。
6. 当前下单流程在一个事务内读取门店售价，同单同饮品使用同一单价。这产生第 5.1 节的 FD。当前“选择首名合资格员工”的算法不提升为永久业务 FD。
7. 批次可有多行对应同一请求，一个请求可由多个批次供应；`(transfer_id,request_id)` 不是调拨明细键。
8. 消耗流水与订单事件同刻；调出/签收流水分别与发货/收货事件同刻，数量与调拨明细相符。当前配方不能用于重算历史耗用量。

## 2. 完整物理关系模式

PK 为主键，AK 为额外全表候选键，`?` 表示 SQL 可空。可空唯一索引单独讨论。

```text
Customer(customer_id PK, name, phone AK, password_hash)
Location(location_id PK, name, location_type, grid_x, grid_y, address)
Store(store_id PK, location_id AK FK→Location)
Category(category_id PK, name AK)
Drink(drink_id PK, category_id FK→Category, name, description)
Employee(employee_id PK, store_id FK→Store, name, login_name AK, password_hash, role)
EmployeeCategory(employee_id FK→Employee, category_id FK→Category;
                 PK=(employee_id,category_id))
Ingredient(ingredient_id PK, name AK, unit)
Recipe(drink_id FK→Drink, ingredient_id FK→Ingredient, amount;
       PK=(drink_id,ingredient_id))
StoreMenu(store_id FK→Store, drink_id FK→Drink, current_price, is_available;
          PK=(store_id,drink_id))
Inventory(inventory_id PK, location_id FK→Location, ingredient_id FK→Ingredient,
          on_hand, capacity?, reorder_point, reserve_level;
          AK=(location_id,ingredient_id))
SalesOrder(order_id PK, customer_id FK→Customer, store_id FK→Store, ordered_at)
OrderItem(order_item_id PK, order_id FK→SalesOrder, drink_id FK→Drink,
          maker_employee_id FK→Employee, quantity, unit_price)
ReplenishmentRequest(request_id PK, inventory_id FK→Inventory,
                     requested_quantity, created_at, status, active_inventory_id? generated)
Transfer(transfer_id PK, source_location_id FK→Location,
         destination_location_id FK→Location, dispatched_at, received_at?, status,
         expected_arrival_at?)
TransferItem(transfer_item_id PK, transfer_id FK→Transfer,
             request_id FK→ReplenishmentRequest, quantity)
InventoryMovement(movement_id PK, inventory_id FK→Inventory,
                  order_item_id? FK→OrderItem, transfer_item_id? FK→TransferItem,
                  quantity_delta, movement_type, occurred_at)
```

地址、描述使用非空列，未填写时用空字符串；它们不决定其他业务属性。CENTER 的 capacity=NULL 表达“不设业务上限”，不是库存无限。

## 3. 基础 FD、键与逐关系判定

`K→rest` 缩写 `K→R−K`；证明时将右部拆成单属性。该合写清单不冒称已是最小覆盖。分号分隔不同候选键。

| 关系 | 候选键 | 基础 FD | 结论 |
|---|---|---|---|
| Customer | customer_id；phone | customer_id→rest；phone→customer_id | BCNF |
| Location | location_id | location_id→rest | BCNF |
| Store | store_id；location_id | store_id→location_id；location_id→store_id | BCNF |
| Category | category_id；name | category_id→name；name→category_id | BCNF |
| Drink | drink_id | drink_id→rest | BCNF |
| Employee | employee_id；login_name | employee_id→rest；login_name→employee_id | BCNF |
| EmployeeCategory | (employee_id,category_id) | 无非平凡 FD | BCNF |
| Ingredient | ingredient_id；name | ingredient_id→name,unit；name→ingredient_id | BCNF |
| Recipe | (drink_id,ingredient_id) | (drink_id,ingredient_id)→amount | BCNF |
| StoreMenu | (store_id,drink_id) | (store_id,drink_id)→current_price,is_available | BCNF |
| Inventory | inventory_id；(location_id,ingredient_id) | inventory_id→rest；(location_id,ingredient_id)→inventory_id | BCNF，按上述可选容量解释 |
| SalesOrder | order_id | order_id→customer_id,store_id,ordered_at | BCNF |
| OrderItem | order_item_id | order_item_id→rest；(order_id,drink_id)→unit_price | **当前统一定价规则下不满足 3NF/BCNF** |
| RequestBase，去除生成列 | request_id | request_id→inventory_id,requested_quantity,created_at,status | BCNF；完整物理表见第 4 节 |
| TransferCore，去除派生状态和可选事实 | transfer_id | transfer_id→source,destination,dispatched_at | BCNF；完整物理表见第 5 节 |
| TransferItem | transfer_item_id | transfer_item_id→transfer_id,request_id,quantity | BCNF |
| InventoryMovement | movement_id，全表 | movement_id→rest；非空分支还有其他 FD | **不能直接判为 BCNF** |

对于只含键决定其余属性的 FD 集：不含任何候选键的 X 不能触发能增加属性的基础 FD，因而不能推出非平凡依赖；包含键的 X 是超键。这覆盖 F+，而非仅检查显式清单。

闭包与最小性：Customer 的 `{phone}+` 先得到 customer_id，再得到全部属性；空集闭包为空，phone 为最小键。Inventory 的 `{location_id,ingredient_id}+` 先得到 inventory_id，再得到全部属性；任一单列都不能得到 inventory_id，组合最小。Recipe 中单个 drink_id 不能确定原料或用量，单个 ingredient_id 不能确定饮品或用量，组合才是键。

EmployeeCategory 的二元关系在给定语义下无非平凡 FD，故 BCNF。原文“所有全键表天然 BCNF”对一般关系不成立，不能用作通用证明。

## 4. 技术列、NULL 与约束的边界

### 4.1 活动补货唯一索引

生成列为 `CASE WHEN status IN ('OPEN','PARTIAL') THEN inventory_id ELSE NULL END`。多条已结束请求可以同时取 NULL，因此 active_inventory_id 不是全表键。活动请求子关系中 inventory_id 才是额外候选键。

若把生成列当普通属性，存在 `(inventory_id,status)→active_inventory_id`；左部非超键，右部也非全表主属性，故这个完整属性集不能宣称 3NF/BCNF。排除技术列后的 RequestBase 是明确命名的另一逻辑关系。数据库自动生成能防止手工更新副本，却不会改变范式定义。[MariaDB 生成列文档](https://mariadb.com/docs/server/reference/sql-statements/data-definition/create/generated-columns)。

### 4.2 流水可空唯一索引

`(order_item_id,inventory_id)` 只在 CONSUMPTION 子关系是候选键；`(transfer_item_id,movement_type)` 只在 DISPATCH/RECEIPT 子关系是候选键。手工流水两个来源都可为 NULL，因此二者均非全表键。

`order_item_id→movement_type` 不能不加条件套到整个 SQL 表：NULL 行有多种类型。在非空消耗子关系中类型是常量，应从逻辑关系去掉，再在统一视图补回标签。**不能因为依赖源于 CHECK 就不分析它。**

### 4.3 调拨状态与收货时间

两个状态满足 `IN_TRANSIT ⇔ received_at IS NULL`，状态可由收货事实是否存在推导。原文“CHECK 不是 FD 所以不影响范式”的推断不成立。经典 FD 不直接把 SQL NULL 当普通值；第 5.3 节的无 NULL 可选关系能明确表达事实。

### 4.4 跨表规则和历史快照

员工归属正确门店、库存属于目的地、库存等于累计流水，属于连接/聚合一致性规则。它们若进一步推出同表 FD，例如消耗分支 `order_item_id→occurred_at`，就必须分析。

成交单价和当前菜单价是两个时间的事实，历史消耗与当前配方同理。不能用当前值覆盖历史。历史字段本身合理，需要处理的是同一历史事实在多行重复。

## 5. BCNF 逻辑分解、无损恢复与依赖保持

以下是**已论证、尚未迁移的逻辑方案**。一个 ER 实体可以映射为多个关系；固定实体数不是范式证明的数学前提。

### 5.1 订单明细的单价重复

```text
OrderPrice(order_id, drink_id, unit_price)         PK=(order_id,drink_id)
OrderLine(order_item_id, order_id, drink_id, maker_employee_id, quantity)
                                                 PK=order_item_id
```

交集 `(order_id,drink_id)` 是 OrderPrice 的键，故自然连接无损。由 `order_item_id→order_id,drink_id` 和 `order_id,drink_id→unit_price` 可推出原 `order_item_id→unit_price`，依赖保持。每个非平凡决定因素都是对应关系的键，二者 BCNF。制作人和数量仍可按行不同，不合并业务明细。

若未来明确允许同单同饮品不同单价，则撤销统一定价 FD，原 OrderItem 可在新语义下 BCNF；不能为证明而假称当前已有行级定价功能。

### 5.2 补货请求与活动约束

```text
RequestBase(request_id,inventory_id,requested_quantity,created_at,status)
ActiveRequest(inventory_id,request_id) -- 活动状态筛选的派生关系，两个列各自为键
```

RequestBase 的非平凡 FD 由 request_id 决定，BCNF。ActiveRequest 由筛选产生，无需重复存储；技术列通过 CASE 可完全恢复，投影再重建无信息损失。活动唯一性仍需数据库约束或持有地点锁的事务维护，不会因分解而自动解决并发问题。

### 5.3 调拨的可选事实

```text
TransferCore(transfer_id,source_location_id,destination_location_id,dispatched_at)
TransferETA(transfer_id,expected_arrival_at)
TransferReceipt(transfer_id,received_at)
```

三关系均以 transfer_id 为键，全部非键属性由键决定，故 BCNF。ETA/Receipt 仅在事实存在时保存一行，无 NULL。状态按 Receipt 是否存在计算。

Core LEFT JOIN ETA LEFT JOIN Receipt 可恢复原事实，再按 Receipt 是否存在补状态。可选表的键防止增殖行，外键防止游离事实，拆回有值事实可得到原关系，表示双向可恢复。这是**可选事实的无损编码**，不是对含 NULL 原表直接套经典自然连接无损定理。未限制理论运输时间，提前签收仍可记录。

### 5.4 流水事件子关系

```text
ManualMovement(movement_id,inventory_id,quantity_delta,movement_type,occurred_at)
    PK=movement_id; movement_type∈{OPENING,ADJUSTMENT}
ConsumptionEffect(movement_id,order_item_id,inventory_id,quantity_delta)
    PK=movement_id; AK=(order_item_id,inventory_id)
TransferEffect(movement_id,transfer_item_id,movement_type)
    PK=movement_id; AK=(transfer_item_id,movement_type)
    movement_type∈{DISPATCH,RECEIPT}
```

ConsumptionEffect 的时间通过 OrderLine→SalesOrder.ordered_at 取得，类型在统一视图补为 CONSUMPTION。实际耗用量保留，因为当前配方不是历史配方。原消耗分支中 order_item_id 决定 occurred_at，却不能确定整行，正是要去除的重复。

TransferEffect 数量由 TransferItem.quantity 加类型的正负号得到；DISPATCH 的库存通过 `(source_location_id,请求库存的 ingredient_id)` 找到，RECEIPT 使用请求的 inventory_id；时间来自 dispatched_at 或 TransferReceipt.received_at。库存自然键保证连接唯一。

三个关系均为 BCNF：ManualMovement 仅有主键 FD，其余每个非平凡决定因素都是所列主键或候选键。movement_id 还需跨三个分支全局唯一，分支互斥。按唯一关联事实补回来源 NULL 和类型后 UNION ALL 可恢复统一流水，各分支反向投影可逆。

这不是单靠投影就成立的纯 FD 分解：恢复依赖正确的跨表业务规则。如果历史数据违反时间、数量或来源约束，应报错修复，不能重建时静默改写。生成器已有消费/调出/签收/平账校验；范式数据核查另验证同单同饮品价格、消耗时间和调拨来源/时间。

## 6. 交付口径

本次完成完整模式、FD/候选键分析、闭包依据、范式判定、规范化分解与恢复证明。2026-12-03 已确认交付选择：**保留 17 张物理表，报告提交逻辑分解证明并明确物理冗余**，不执行拆表迁移。当前部署版本依靠生成列、CHECK、FK、唯一索引和地点事务锁维护约束。

英文报告可表述：

> The logical analysis identifies candidate keys and functional dependencies for all business relations, and gives BCNF decompositions for repeated order prices, optional transfer facts and movement subtypes. The deployed 17-table schema retains explicitly documented derived/index attributes and materialized audit facts. It is not claimed to be an unconditional BCNF implementation. A strict physical-schema interpretation of the normal-form requirement requires applying these decompositions.

不应继续写“有主键就是 BCNF”“非唯一字段之间没有依赖”或“忽略技术列即证明整个物理表 BCNF”。上述交付选择不等于教师已确认接受物理冗余；若评分坚持所有物理表均为 3NF，需要另行执行本节给出的迁移方案。
