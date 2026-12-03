# BCNF 审查记录

审查对象：[01_schema.sql](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L7-L175) 中定稿的 17 张表（14 张实体表 + 3 张关联表）。

## 1. 判定标准与审查方法

**BCNF 定义**：关系 R 满足 BCNF，当且仅当对 R 的每一个**非平凡函数依赖** X → Y，左部 X 都是 R 的**超键**（能唯一确定整行）。等价表述：所有决定因素（determinant）都必须是候选键。

审查方法：

1. 从建表语句中提取每张表的**主键**与**唯一约束**，据此推出**候选键**（最小超键）；
2. 枚举该表在业务语义下的**非平凡函数依赖**；
3. 逐个判断决定因素是否为超键，给出 BCNF 结论。

说明：跨表参与约束与库存/流水的原子效应由 PHP 层强制（[01_schema.sql#L176](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L176)），不属于单张表的函数依赖，故不在逐表判定范围内。

## 2. 逐表审查

### 2.1 customer

- 定义：[L7-L12](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L7-L12)；主键 customer_id（[L8](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L8)）；唯一约束 phone（[L10](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L10)）。
- 候选键：`{customer_id}`、`{phone}`。
- 非平凡函数依赖：`customer_id → name, phone, password_hash`；`phone → customer_id, name, password_hash`。
- 判定：两个决定因素均为候选键（超键），**满足 BCNF**。

### 2.2 location

- 定义：[L13-L20](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L13-L20)；主键 location_id（[L14](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L14)），无其他唯一约束（name 未加 UNIQUE）。
- 候选键：`{location_id}`。
- 非平凡函数依赖：仅 `location_id → name, location_type, grid_x, grid_y, address`。
- 判定：唯一决定因素即候选键，**满足 BCNF**。

### 2.3 store

- 定义：[L21-L25](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L21-L25)；主键 store_id（[L22](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L22)）；location_id 加唯一约束（[L23](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L23)）。
- 候选键：`{store_id}`、`{location_id}`。
- 非平凡函数依赖：`store_id → location_id`；`location_id → store_id`（1:1 关系，双向均成立）。
- 判定：两决定因素均为候选键，**满足 BCNF**。

### 2.4 category

- 定义：[L26-L29](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L26-L29)；主键 category_id（[L27](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L27)）；name 唯一（[L28](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L28)）。
- 候选键：`{category_id}`、`{name}`。
- 非平凡函数依赖：`category_id → name`；`name → category_id`。
- 判定：决定因素均为候选键，**满足 BCNF**。

### 2.5 drink

- 定义：[L30-L36](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L30-L36)；主键 drink_id（[L31](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L31)）；category_id 为外键（[L32](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L32)、[L35](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L35)），非决定因素。
- 候选键：`{drink_id}`。
- 非平凡函数依赖：仅 `drink_id → category_id, name, description`（name 未加唯一约束，不存在 `name →` 依赖）。
- 判定：唯一决定因素即候选键，**满足 BCNF**。

### 2.6 employee

- 定义：[L37-L45](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L37-L45)；主键 employee_id（[L38](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L38)）；login_name 唯一（[L41](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L41)）。
- 候选键：`{employee_id}`、`{login_name}`。
- 非平凡函数依赖：`employee_id → store_id, name, login_name, password_hash, role`；`login_name → employee_id, store_id, name, password_hash, role`。
- 判定：决定因素均为候选键，**满足 BCNF**。

### 2.7 employee_category（关联表）

- 定义：[L46-L52](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L46-L52)；复合主键 `(employee_id, category_id)`（[L49](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L49)）。
- 候选键：`{employee_id, category_id}`。
- 非平凡函数依赖：全键关系，无任何非主属性，只有平凡依赖。
- 判定：**满足 BCNF**（全键表必然满足）。

### 2.8 ingredient

- 定义：[L53-L57](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L53-L57)；主键 ingredient_id（[L54](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L54)）；name 唯一（[L55](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L55)）。
- 候选键：`{ingredient_id}`、`{name}`。
- 非平凡函数依赖：`ingredient_id → name, unit`；`name → ingredient_id, unit`。
- 判定：决定因素均为候选键，**满足 BCNF**。

### 2.9 recipe（关联表）

- 定义：[L58-L66](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L58-L66)；复合主键 `(drink_id, ingredient_id)`（[L62](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L62)）。
- 候选键：`{drink_id, ingredient_id}`。
- 非平凡函数依赖：`(drink_id, ingredient_id) → amount`，决定因素即完整主键。
- 判定：**满足 BCNF**。

### 2.10 store_menu（关联表）

- 定义：[L67-L77](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L67-L77)；复合主键 `(store_id, drink_id)`（[L72](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L72)）。
- 候选键：`{store_id, drink_id}`。
- 非平凡函数依赖：`(store_id, drink_id) → current_price, is_available`，决定因素即完整主键。
- 判定：**满足 BCNF**。售价随门店下沉为门店属性，避免了 `drink_id → price` 这类跨店依赖。

### 2.11 inventory

- 定义：[L78-L94](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L78-L94)；主键 inventory_id（[L79](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L79)）；唯一约束 `(location_id, ingredient_id)`（[L87](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L87)）。
- 候选键：`{inventory_id}`、`{location_id, ingredient_id}`。
- 非平凡函数依赖：`inventory_id → location_id, ingredient_id, on_hand, capacity, reorder_point, reserve_level`；`(location_id, ingredient_id) → inventory_id, on_hand, capacity, reorder_point, reserve_level`。
- 其余说明：`on_hand / capacity / reorder_point / reserve_level` 之间仅有 CHECK 约束（[L88-L91](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L88-L91)），不构成数值函数依赖。
- 判定：决定因素均为候选键，**满足 BCNF**。

### 2.12 sales_order

- 定义：[L95-L104](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L95-L104)；主键 order_id（[L96](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L96)）；customer_id / store_id 为外键，附加索引非唯一（[L100-L101](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L100-L101)）。
- 候选键：`{order_id}`。
- 非平凡函数依赖：仅 `order_id → customer_id, store_id, ordered_at`。
- 判定：唯一决定因素即候选键，**满足 BCNF**。

### 2.13 order_item

- 定义：[L105-L116](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L105-L116)；主键 order_item_id（[L106](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L106)）；order_id / drink_id / maker_employee_id 为外键（[L107-L109](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L107-L109)）。
- 候选键：`{order_item_id}`。
- 非平凡函数依赖：仅 `order_item_id → order_id, drink_id, maker_employee_id, quantity, unit_price`。三者外键均不能决定整行（同一订单可多行、同一饮品可多单）。
- 判定：**满足 BCNF**。`unit_price`（[L111](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L111)）成交价快照不构成违反，详见 §3.3。

### 2.14 replenishment_request

- 定义：[L117-L129](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L117-L129)；主键 request_id（[L118](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L118)）；生成列 active_inventory_id（[L124-L125](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L124-L125)）并加唯一约束（[L126](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L126)）。
- 候选键：`{request_id}`、`{active_inventory_id}`（仅对非 NULL 值成立）。
- 非平凡函数依赖：
  - `request_id → inventory_id, requested_quantity, created_at, status, active_inventory_id`；
  - `active_inventory_id → request_id`（唯一约束）；
  - `(inventory_id, status) → active_inventory_id`（生成列定义）。
- 判定：业务键 `{request_id}` 覆盖全部非平凡依赖；最后一个依赖由**技术性生成列**引起，属于本表唯一需要说明的边界情况，详见 §3.1。按技术列排除的立场判为 **满足 BCNF**。

### 2.15 transfer

- 定义：[L130-L145](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L130-L145)；主键 transfer_id（[L131](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L131)）；source / destination 为外键（[L143-L144](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L143-L144)）。
- 候选键：`{transfer_id}`。
- 非平凡函数依赖：仅 `transfer_id → source_location_id, destination_location_id, dispatched_at, received_at, status, expected_arrival_at`。
- 判定：**满足 BCNF**。`status` 与 `received_at` 由 CHECK 约束绑定（[L140-L142](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L140-L142)），属约束而非函数依赖，详见 §3.4。

### 2.16 transfer_item

- 定义：[L146-L154](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L146-L154)；主键 transfer_item_id（[L147](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L147)）；transfer_id / request_id 为外键（[L148-L149](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L148-L149)）。
- 候选键：`{transfer_item_id}`。
- 非平凡函数依赖：仅 `transfer_item_id → transfer_id, request_id, quantity`。
- 判定：**满足 BCNF**。

### 2.17 inventory_movement

- 定义：[L155-L175](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L155-L175)；主键 movement_id（[L156](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L156)）；唯一约束 `(order_item_id, inventory_id)`（[L163](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L163)）与 `(transfer_item_id, movement_type)`（[L164](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L164)）。
- 候选键：`{movement_id}`、`{order_item_id, inventory_id}`（非 NULL 时）、`{transfer_item_id, movement_type}`。
- 非平凡函数依赖：
  - `movement_id → inventory_id, order_item_id, transfer_item_id, quantity_delta, movement_type, occurred_at`；
  - `(order_item_id, inventory_id) → movement_id`；
  - `(transfer_item_id, movement_type) → movement_id`。
- 其余说明：`movement_type` 与两个外键的非空性、`quantity_delta` 的符号由 CHECK 绑定（[L166-L170](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L166-L170)），产生一个约束派生依赖，详见 §3.2。
- 判定：显式声明的主键/唯一键均为超键，**满足 BCNF**。

## 3. 边界情况说明

### 3.1 replenishment_request 的生成列（[L123-L126](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L123-L126)）

`active_inventory_id = CASE WHEN status IN ('OPEN','PARTIAL') THEN inventory_id ELSE NULL END`，因此存在函数依赖 `(inventory_id, status) → active_inventory_id`，其左部不是超键。

- 该列在注释中被明确标注为「Derived technical index key; not an additional business attribute」（[L123](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L123)），其用途是在 MySQL 缺少「部分唯一索引」时，保证**同一库存至多一条活动补货申请**（[L126](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L126)）。
- 纯技术派生列不承载业务语义，在规范化分析中通常从关系属性集中排除；据此本记录判定为**满足 BCNF**。
- 若评审要求「把生成列也视作普通属性」，则该表在严格意义下**不满足 BCNF**。建议在此处保留一句显式声明以回避歧义。

### 3.2 inventory_movement 的约束派生依赖（[L166-L170](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L166-L170)）

CHECK 规定 `order_item_id` 非空当且仅当 `movement_type = 'CONSUMPTION'`，故对所有合法实例成立 `order_item_id → movement_type`，左部非超键。

- 该依赖由完整性约束而非业务独立属性产生；`transfer_item_id` 则**不**决定 `movement_type`（同一调拨明细可同时产生 DISPATCH 与 RECEIPT 两条流水）。
- 本记录不将其计为业务函数依赖，判为**满足 BCNF**。

### 3.3 order_item.unit_price 成交价快照（[L111](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L111)）

`unit_price` 是下单时门店售价的历史快照（门店售价主数据在 store_menu，[L70](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L70)）。

- 门店售价由 `(store_id, drink_id)` 决定，而 order_item 中只有 `drink_id`、没有 `store_id`，故不存在 `drink_id → unit_price` 之类的依赖，**不构成传递依赖或 BCNF 违反**。
- 这是为「历史订单价格不可变」而做的有意冗余，属正确设计。

### 3.4 transfer 的 status / received_at 绑定（[L140-L142](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L140-L142)）

CHECK 约束要求 `IN_TRANSIT ⇔ received_at IS NULL`。这是取值一致性约束，不是「一个属性值决定另一个属性值」的函数依赖，不影响 BCNF 判定。

## 4. 结论汇总

| # | 表 | 候选键 | 决定因素是否均为超键 | BCNF |
| :-: | :-- | :-- | :-: | :-: |
| 1 | customer | customer_id, phone | 是（[L8](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L8)、[L10](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L10)） | 满足 |
| 2 | location | location_id | 是（[L14](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L14)） | 满足 |
| 3 | store | store_id, location_id | 是（[L22](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L22)、[L23](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L23)） | 满足 |
| 4 | category | category_id, name | 是（[L27](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L27)、[L28](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L28)） | 满足 |
| 5 | drink | drink_id | 是（[L31](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L31)） | 满足 |
| 6 | employee | employee_id, login_name | 是（[L38](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L38)、[L41](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L41)） | 满足 |
| 7 | employee_category | (employee_id, category_id) | 是（[L49](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L49)） | 满足 |
| 8 | ingredient | ingredient_id, name | 是（[L54](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L54)、[L55](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L55)） | 满足 |
| 9 | recipe | (drink_id, ingredient_id) | 是（[L62](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L62)） | 满足 |
| 10 | store_menu | (store_id, drink_id) | 是（[L72](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L72)） | 满足 |
| 11 | inventory | inventory_id, (location_id, ingredient_id) | 是（[L79](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L79)、[L87](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L87)） | 满足 |
| 12 | sales_order | order_id | 是（[L96](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L96)） | 满足 |
| 13 | order_item | order_item_id | 是（[L106](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L106)） | 满足 |
| 14 | replenishment_request | request_id, active_inventory_id | 见 §3.1（[L118](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L118)、[L126](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L126)） | 满足*（技术列口径） |
| 15 | transfer | transfer_id | 是（[L131](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L131)） | 满足 |
| 16 | transfer_item | transfer_item_id | 是（[L147](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L147)） | 满足 |
| 17 | inventory_movement | movement_id, (order_item_id, inventory_id), (transfer_item_id, movement_type) | 见 §3.2（[L156](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L156)、[L163](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L163)、[L164](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L164)） | 满足* |

\* 见 §3.1 / §3.2 的口径说明：排除纯技术性生成列与约束派生依赖后满足 BCNF。

## 5. 结论与建议

1. **整体结论**：17 张表在「键定义 + 业务语义」口径下**全部满足 BCNF**。
2. 采用「代理键 + 自然键唯一约束」的写法（customer、store、category、employee、ingredient、inventory）覆盖了所有决定因素；关联表（employee_category、recipe、store_menu）使用全键设计，天然满足 BCNF。
3. 门店售价下沉至 store_menu、成交价在 order_item 取快照，避免了跨店函数依赖与「价格会变」导致的更新异常。
4. 建议在文档中显式声明 `active_inventory_id`（[L123-L126](file:///d:/桌面/database/Db_trail/milk_tea_management_system/sql/01_schema.sql#L123-L126)）为技术派生列、不计入规范化属性集，以消除 §3.1 的歧义。
