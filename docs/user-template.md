# 顾客数据生成模板

顾客姓名 `customer.name` 由 **英文名 + 中文姓氏** 两部分拼接而成，二者之间以空格分隔。登录账号是独立的 `customer.phone`，姓名可以重复。下方姓名表和手机号前缀是生成脚本的直接输入，不另维护一份姓名清单。

## 英文名（60 个）

| 英文名 | 英文名 | 英文名 | 英文名 | 英文名 |
| :----: | :----: | :----: | :----: | :----: |
| William | Mike | Jake | Jack | Julian |
| Toby | Peter | Annie | Emily | Sophia |
| Mia | Olivia | Emma | Lucas | Ethan |
| Noah | Liam | Oliver | Henry | Leo |
| Max | Ryan | Kevin | Brian | Eric |
| Chris | Daniel | Alexander | Benjamin | Samuel |
| Nathan | Andrew | Jason | Adam | Grace |
| Chloe | Lily | Zoe | Ella | Hannah |
| Alice | Bella | Clara | Daisy | Eva |
| Fiona | Iris | Julia | Katie | Laura |
| Simon | Thomas | Victor | Walter | Zachary |
| Marcus | Oscar | Patrick | Raymond | Vincent |

## 中文姓氏（60 个）

| 中文姓氏 | 中文姓氏 | 中文姓氏 | 中文姓氏 | 中文姓氏 |
| :------: | :------: | :------: | :------: | :------: |
| Zhang | Wang | Tang | He | Ding |
| Li | Zhao | Peng | Wu | Zheng |
| Chen | Liu | Yang | Huang | Zhou |
| Xu | Sun | Ma | Zhu | Hu |
| Guo | Lin | Gao | Luo | Liang |
| Xie | Song | Han | Feng | Yu |
| Dong | Xiao | Cheng | Cao | Yuan |
| Deng | Fu | Shen | Zeng | Jiang |
| Qian | Lu | Qiu | Fang | Hou |
| Xia | Bai | Gu | Meng | Yin |
| Jin | Qin | Wei | Pan | Duan |
| Lei | Long | Tao | Yan | Xiong |

## 电话号码

电话号码为 **11 位数字 = 3 位合法前缀 + 8 位流水号**。

- **合法前缀（共 5 个）**：`132`、`186`、`180`、`177`、`135`
- **流水号**：默认从 `00000000` 起，按上方前缀顺序轮换；五个前缀各使用一次后，流水号加一。`--phone-start` 可指定起始流水号。
- **存储格式**：始终是没有空格的 11 位数字。示例中的空格只用于阅读。
- **唯一性**：号码全局唯一，不允许重复，一个号码只能分配给一个顾客；遇到已存在号码时保留原账号，不覆盖姓名或密码。

| 序号 | 电话号码 |
| :--: | :--------: |
| 1 | 132 0000 0000 |
| 2 | 186 0000 0000 |
| 3 | 180 0000 0000 |
| 4 | 177 0000 0000 |
| 5 | 135 0000 0000 |
| 6 | 132 0000 0001 |

## 唯一键与重名规则

- 姓名池理论上共有 **60 × 60 = 3600** 种不重名组合（英文名与姓氏各自不重复，任意组合即为唯一）。
- 当前 ER 与 SQL 的主键是 `customer_id`，唯一账号是 `phone`；`name` 没有唯一约束。不同顾客重名是正常业务数据，不应拒绝。
- 同一种子下，脚本按 SHA-256 排序得到固定的姓名组合顺序；先用完全部 3600 个组合，再循环使用。生成 10,000 名顾客时，重名不可避免，但手机号不会重复。
- 唯一键冲突测试针对重复手机号，并在独立测试库执行；无需向主库刻意插入冲突记录。

## 密码

- 所有**本次新建**顾客的登录密码统一为 `00000000`。
- `customer.password_hash` 保存 `password_hash(..., PASSWORD_DEFAULT)` 的结果，不保存明文。批量生成时每次执行计算一份共享测试密码的哈希并复用，避免逐账号重复执行昂贵的哈希计算。
- 已存在手机号的姓名、主键与密码全部保留，不会因重跑被重置。

## 生成方式与可复现边界

在项目根目录运行，默认数量为 10,000，默认姓名种子为 `42`，默认每批写入 1000 行：

```powershell
# 只读检查目标账号与预计新增量
& "D:\xampp\php\php.exe" backend/scripts/generate_data.php --module=customers --customer-count=10000 --dry-run

# 实际写入；只运行 customers，不重置菜单、库存或调拨
& "D:\xampp\php\php.exe" backend/scripts/generate_data.php --module=customers --customer-count=10000

# 扩展同一组目标手机号，只补齐尚不存在的部分
& "D:\xampp\php\php.exe" backend/scripts/generate_data.php --module=customers --customer-count=50001
```

`--customer-count` 表示本次覆盖的目标手机号数量，不是每次额外增加的数量，也不是强制把 customer 表总数重置到该数值。目标范围内已有账号计入覆盖数，范围外账号不受影响；把数量调小不会删除任何顾客。

可选参数包括 `--user-file=PATH`、`--customer-seed=42`、`--phone-start=0` 和 `--batch-size=1000`。数量范围为 1–1,000,000，批大小为 1–5000；号码的 8 位流水号不得溢出。

相同模板、姓名种子和起始流水号产生相同的“手机号—计划姓名”对应关系，与批大小及执行次数无关。修改种子或模板不会覆盖已有账号；报告会统计已有姓名与计划姓名的差异，避免把旧账号误认为本次新建。

这是身份数据的可复现性；自增 ID 由数据库分配，密码哈希使用随机盐，因此不同空库独立生成的 SQL 字节不保证相同。最终完整数据库仍需单独导出为 SQL；该生成模块本身不负责全库导出。

## 合法示例

- **姓名字段**：形如 **Annie Deng**、**Julian Zhang**、**Toby Ding**，即「英文名 + 空格 + 中文姓氏」。
- **电话号码字段**：形如 **132 0000 0000**，即前缀 `132` + 流水号 `00000000`。
