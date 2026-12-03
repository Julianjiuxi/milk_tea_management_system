# 奶茶店菜单初始化模板

适用项目：Coffeeciaga / COMP3013 Group 11

整理日期：2026-12-03

## 1. 菜单范围

本模板确定 **7 个分类、40 款单品、25 种库存原料、150 条每份配方明细**，初始售价为人民币 **6–20 元/份**。在原有 14 款产品基础上增加 26 款，原有产品的文档代码、名称、售价和配方保持不变。

每款商品都有唯一分类、英文名称、英文简介、初始价格和固定配方。本文件是 `backend/scripts/generate_data.php` 的菜单数据源；运行脚本可写入当前每家门店，操作与默认库存见 [数据初始化说明](data-initialization.md)。

菜单搭配参考公开品牌菜单和食谱，具体来源见各品类说明及第 9 节。**全部人民币售价与配方克数、毫升数均为项目设定，不代表品牌官方售价或原版配比。** 本模板优先保证原料复用、单位统一、整单扣库数值可核对。

## 2. 分类与统一约定

| 文档代码 | 中文分类 | category.name | 单品数 | recipe 明细数 | 定义 |
| --- | --- | --- | ---: | ---: | --- |
| C01 | 经典奶茶 | Milk Tea | 8 | 40 | 茶底或抹茶搭配奶茶伴侣粉、牛奶，部分配固定小料。 |
| C02 | 清爽果茶 | Fruit Tea | 8 | 34 | 茶底搭配果汁或果浆，部分配固定小料。 |
| C03 | 原叶纯茶 | Fresh Tea | 4 | 11 | 以茶液为主体；含固定轻糖款及独立的无糖茉莉款。 |
| C04 | 咖啡 | Coffee | 6 | 23 | 以浓缩咖啡液为基础，搭配水、牛奶、酱料、椰乳或雪糕。 |
| C05 | 果汁与果饮 | Fruit Juice | 5 | 20 | 不加茶底；包含橙汁、柠檬水和果浆调制饮品，不统称为纯果汁。 |
| C06 | 雪糕 | Ice Cream | 4 | 8 | 香草雪糕杯及配巧克力酱、果浆、小料的圣代。 |
| C07 | 奶昔 | Milkshake | 5 | 14 | 牛奶与香草雪糕混合，按单品加入果浆或调味料。 |
| 合计 | — | — | **40** | **150** | **7 个分类** |

- 分类、单品和原料的数据库名称使用本文英文值，中文名用于讨论。现有 ER 只有一个 name 字段；英文简介对应 drink.description，不新增双语字段。
- 每款商品只有一种固定标准份。饮品的一份是一杯，雪糕的一份是一杯装甜品；order_item.quantity = 1 均表示制作该商品一份，消耗第 5 节整行配方。
- 各类商品的标准份不要求具有相同体积。配方按 g 或 ml 计量，不能将二者直接相加当作杯容量；本期不建立杯型、体积换算或成品重量字段。
- 甜度、冰量和小料固定，不提供大小杯、糖度、冷热或临时加料选项。纯茶中的无糖款、双拼奶茶、圣代等均是配方固定的独立商品。
- C01、M01、I01 等仅是文档对照代码，不是数据库主键，也不要求增加 code 字段。实际 ID 由数据库分配并建立映射。
- 初始售价写入各店的 store_menu.current_price；drink 不存价格。各店初次可使用相同售价，之后独立调价。
- 雪糕仍作为可售单品记入现有 drink 表，归入 Ice Cream 分类；配方、门店菜单、订单明细和制作员工沿用现有关系，不增加实体或修改 ER。

## 3. 顾客菜单、价格与单品描述

以下英文名称和简介可分别用于 drink.name 与 drink.description。简介为项目自拟，价格单位统一为人民币元/份。

### 3.1 经典奶茶 / Milk Tea（8 款）

保留原有六款，增加乌龙奶茶和抹茶鲜奶茶。传统奶茶、小料搭配参考 [CoCo 官方菜单](https://www.coco-tea.com/products.aspx)；新增款为项目自行组合。M08 使用全脂牛奶，其余七款使用奶茶伴侣粉。

| 代码 | 中文名 | drink.name | 初始单价 | drink.description |
| --- | --- | --- | ---: | --- |
| M01 | 原味奶茶 | Classic Milk Tea | 8.00 | Black tea blended with creamer and syrup. |
| M02 | 茉莉奶绿 | Jasmine Milk Tea | 9.00 | Jasmine tea blended with creamer and syrup. |
| M03 | 珍珠奶茶 | Pearl Milk Tea | 10.00 | Black milk tea served with chewy tapioca pearls. |
| M04 | 香芋奶茶 | Taro Milk Tea | 12.00 | A creamy black-tea drink with taro flavor. |
| M05 | 珍珠布丁奶茶 | Pearl and Pudding Milk Tea | 12.00 | Black milk tea with tapioca pearls and pudding. |
| M06 | 三拼奶茶 | Triple Topping Milk Tea | 14.00 | Black milk tea with pearls, pudding and grass jelly. |
| M07 | 乌龙奶茶 | Oolong Milk Tea | 10.00 | Oolong tea blended with creamer and syrup. |
| M08 | 抹茶鲜奶茶 | Matcha Milk Tea | 14.00 | Matcha mixed with whole milk and syrup, served over ice. |

### 3.2 清爽果茶 / Fruit Tea（8 款）

保留原有六款，增加蜜桃乌龙茶和草莓茉莉茶。茶底与水果搭配参考 [CoCo 官方菜单](https://www.coco-tea.com/products.aspx)，本项目自行确定具体茶底、售价与用量。所有果茶都含茶；与第 3.5 节不含茶的果饮区分。

| 代码 | 中文名 | drink.name | 初始单价 | drink.description |
| --- | --- | --- | ---: | --- |
| F01 | 柠檬绿茶 | Lemon Green Tea | 10.00 | Jasmine tea mixed with lemon juice and syrup. |
| F02 | 柠檬红茶 | Lemon Black Tea | 10.00 | Black tea mixed with lemon juice and syrup. |
| F03 | 百香果绿茶 | Passion Fruit Green Tea | 12.00 | Jasmine tea with passion fruit pulp. |
| F04 | 芒果绿茶 | Mango Green Tea | 12.00 | Jasmine tea with mango puree. |
| F05 | 鲜橙绿茶 | Orange Green Tea | 14.00 | Jasmine tea with orange juice. |
| F06 | 百香果双拼茶 | Passion Fruit Tea with Pearls and Jelly | 14.00 | Passion fruit green tea with tapioca pearls and coconut jelly. |
| F07 | 蜜桃乌龙茶 | Peach Oolong Tea | 14.00 | Oolong tea with peach puree and a touch of syrup. |
| F08 | 草莓茉莉茶 | Strawberry Jasmine Tea | 14.00 | Jasmine tea with strawberry puree, served over ice. |

### 3.3 原叶纯茶 / Fresh Tea（4 款）

保留红茶、茉莉绿茶，增加乌龙茶与独立的无糖茉莉绿茶。前三款固定加糖浆，T04 固定不加糖浆；T04 是单独商品，不依赖额外的糖度选项。

| 代码 | 中文名 | drink.name | 初始单价 | drink.description |
| --- | --- | --- | ---: | --- |
| T01 | 经典红茶 | Classic Black Tea | 6.00 | Lightly sweetened black tea over ice. |
| T02 | 茉莉绿茶 | Jasmine Green Tea | 7.00 | Lightly sweetened jasmine tea over ice. |
| T03 | 清香乌龙 | Oolong Tea | 8.00 | Lightly sweetened oolong tea over ice. |
| T04 | 无糖茉莉绿茶 | Unsweetened Jasmine Tea | 7.00 | Jasmine tea over ice with no added syrup. |

### 3.4 咖啡 / Coffee（6 款）

采用常见的美式、拿铁、摩卡、焦糖、雪糕和椰乳组合。拿铁的“咖啡液＋牛奶＋冰”结构参考 [Starbucks At Home 冰拿铁](https://athome.starbucks.com/recipe/iced-latte)，其他组合及全部用量由本项目设定。K01、K02 不额外加糖浆，K06 同时含椰乳和牛奶。

| 代码 | 中文名 | drink.name | 初始单价 | drink.description |
| --- | --- | --- | ---: | --- |
| K01 | 冰美式 | Iced Americano | 12.00 | Espresso diluted with drinking water and served over ice. |
| K02 | 冰拿铁 | Iced Latte | 16.00 | Espresso with whole milk over ice, without added syrup. |
| K03 | 冰摩卡 | Iced Mocha | 18.00 | Espresso and whole milk blended with chocolate sauce over ice. |
| K04 | 冰焦糖拿铁 | Iced Caramel Latte | 18.00 | Espresso with whole milk and caramel sauce, served over ice. |
| K05 | 雪糕咖啡 | Iced Coffee Float | 18.00 | Iced black coffee topped with vanilla ice cream. |
| K06 | 冰椰乳拿铁 | Iced Coconut Latte | 20.00 | Espresso with coconut milk, whole milk and syrup over ice. |

### 3.5 果汁与果饮 / Fruit Juice（5 款）

这里的“果汁”分类包含果汁与调制果饮，全部不加茶底。草莓、柠檬、水和糖的组合参考 [Good Food 草莓柠檬饮](https://www.bbcgoodfood.com/recipes/strawberry-lemonade)，本项目以现成草莓浆、柠檬汁和糖浆简化备料；J02–J05 不宣称为 100% 纯果汁。

| 代码 | 中文名 | drink.name | 初始单价 | drink.description |
| --- | --- | --- | ---: | --- |
| J01 | 原味橙汁 | Orange Juice | 12.00 | Orange juice over ice with no added water or syrup. |
| J02 | 柠檬水 | Lemonade | 8.00 | Lemon juice mixed with water and syrup, served over ice. |
| J03 | 芒果果饮 | Mango Fruit Drink | 12.00 | Mango puree mixed with water and syrup for a fruity iced drink. |
| J04 | 百香橙汁 | Passion Fruit Orange Drink | 14.00 | Orange juice with passion fruit pulp, water and syrup over ice. |
| J05 | 草莓柠檬饮 | Strawberry Lemonade | 14.00 | Strawberry puree and lemon juice mixed with water and syrup over ice. |

### 3.6 雪糕 / Ice Cream（4 款）

采用杯装雪糕和圣代，避免增加蛋筒原料。“香草雪糕＋巧克力配料”的组合参考 [HERSHEY Foodservice 巧克力圣代](https://www.hersheyfoodservice.com/recipes/commercial-classic-hot-fudge-sundae.html)，本项目简化为雪糕和酱料，不加入参考食谱中的奶油、樱桃装饰；另设计两款果味组合。

| 代码 | 中文名 | drink.name | 初始单价 | drink.description |
| --- | --- | --- | ---: | --- |
| D01 | 香草雪糕杯 | Vanilla Ice Cream Cup | 8.00 | A cup of vanilla ice cream served on its own. |
| D02 | 巧克力圣代 | Chocolate Sundae | 10.00 | Vanilla ice cream topped with chocolate sauce. |
| D03 | 草莓圣代 | Strawberry Sundae | 12.00 | Vanilla ice cream topped with strawberry puree. |
| D04 | 芒果珍珠圣代 | Mango Pearl Sundae | 14.00 | Vanilla ice cream with mango puree and chewy tapioca pearls. |

### 3.7 奶昔 / Milkshake（5 款）

“牛奶＋雪糕＋风味配料”的结构参考 [Hersheyland 巧克力奶昔](https://www.hersheyland.com/recipes/hersheys-chocolate-milkshake.html)。全部使用同一款香草雪糕，不为每种奶昔再新增一种风味雪糕；水果、香芋和巧克力风味由相应配料提供。

| 代码 | 中文名 | drink.name | 初始单价 | drink.description |
| --- | --- | --- | ---: | --- |
| S01 | 香草奶昔 | Vanilla Milkshake | 16.00 | Whole milk blended with vanilla ice cream. |
| S02 | 巧克力奶昔 | Chocolate Milkshake | 18.00 | Whole milk and vanilla ice cream blended with chocolate sauce. |
| S03 | 草莓奶昔 | Strawberry Milkshake | 18.00 | Whole milk and vanilla ice cream blended with strawberry puree. |
| S04 | 芒果奶昔 | Mango Milkshake | 18.00 | Whole milk and vanilla ice cream blended with mango puree. |
| S05 | 香芋奶昔 | Taro Milkshake | 18.00 | Whole milk and vanilla ice cream blended with taro flavor powder. |

## 4. 原料字典与库存口径

25 种原料覆盖全部 40 款单品。ingredient.unit 是数量的解释依据，recipe.amount、库存、调拨、库存流水对同一原料必须采用同一单位。液体使用 ml；粉料、果浆、酱料、小料、冰块和雪糕使用 g。

| 代码 | 中文名 | ingredient.name | unit | 记录口径 |
| --- | --- | --- | --- | --- |
| I01 | 红茶液 | Black Tea Base | ml | 已泡制、未加糖、可直接使用的红茶液。 |
| I02 | 茉莉绿茶液 | Jasmine Green Tea Base | ml | 已泡制、未加糖、可直接使用的茉莉绿茶液。 |
| I03 | 奶茶伴侣粉 | Creamer Powder | g | 传统奶茶使用的奶茶伴侣粉，与全脂牛奶分别计库存。 |
| I04 | 糖浆 | Sugar Syrup | ml | 统一规格的调味糖浆。 |
| I05 | 熟珍珠 | Cooked Tapioca Pearls | g | 已煮熟并沥去多余液体的可用珍珠。 |
| I06 | 布丁 | Prepared Pudding | g | 可直接加入饮品的成品布丁。 |
| I07 | 仙草冻 | Grass Jelly | g | 可直接加入饮品的成品仙草冻。 |
| I08 | 香芋风味粉 | Taro Flavor Powder | g | 同一规格的香芋调味粉，奶茶与奶昔共用。 |
| I09 | 柠檬汁 | Lemon Juice | ml | 已榨取、可直接使用的柠檬汁。 |
| I10 | 百香果浆 | Passion Fruit Pulp | g | 以质量记录的可用果浆，不按整颗水果计数。 |
| I11 | 芒果浆 | Mango Puree | g | 以质量记录的可用果浆。 |
| I12 | 橙汁 | Orange Juice | ml | 可直接使用的橙汁。 |
| I13 | 椰果 | Coconut Jelly | g | 可直接加入饮品的椰果。 |
| I14 | 冰块 | Ice | g | 统一固定冰量，纳入本模板的扣库项目。 |
| I15 | 乌龙茶液 | Oolong Tea Base | ml | 已泡制、未加糖、可直接使用的乌龙茶液。 |
| I16 | 草莓浆 | Strawberry Puree | g | 统一规格、可直接使用的草莓浆，果茶、果饮、圣代和奶昔共用。 |
| I17 | 蜜桃浆 | Peach Puree | g | 统一规格、可直接使用的蜜桃浆。 |
| I18 | 全脂牛奶 | Whole Milk | ml | 可直接使用的全脂牛奶，与奶茶伴侣粉分别计库存。 |
| I19 | 浓缩咖啡液 | Espresso Base | ml | 已萃取、统一浓度的咖啡液；本期不另扣咖啡豆。 |
| I20 | 饮用水 | Drinking Water | ml | 制作时额外加入的饮用水；不包含茶底、咖啡液中已有的水。 |
| I21 | 香草雪糕 | Vanilla Ice Cream | g | 可直接分装或搅打的成品雪糕；咖啡、雪糕杯和奶昔共用。 |
| I22 | 巧克力酱 | Chocolate Sauce | g | 同一规格的即用巧克力酱，按克称量，不混用 ml。 |
| I23 | 焦糖酱 | Caramel Sauce | g | 即用焦糖酱，按克称量，不等同于 I04 糖浆。 |
| I24 | 抹茶粉 | Matcha Powder | g | 不预混奶或糖的抹茶粉；溶解用水单独列入配方。 |
| I25 | 椰乳 | Coconut Milk | ml | 统一规格的可饮用椰乳，与 I13 椰果是不同原料。 |

### 4.1 备料层级与扣库边界

- 茶液、浓缩咖啡液、熟珍珠、布丁、果浆和香草雪糕都是可直接使用的备料。茶叶冲泡、咖啡萃取、珍珠煮制、整果榨汁与雪糕生产不在本期配方中展开；备料通过现有期初库存或库存调整操作入账。
- 使用已泡好的茶液不再扣泡茶用水；使用咖啡液不再扣咖啡豆；使用成品雪糕不再追溯扣生产雪糕所用的牛奶、糖和香草。这样同一批原料不会被重复消耗。
- 奶昔配方中的全脂牛奶是搅打时额外加入的牛奶，因此需要与雪糕分别扣库。I20 饮用水只记录配方明确额外加入的量。
- 所有配方明确列出的冰块、饮用水也属于库存原料，不作为无限供应。任一必需原料不足，都拒绝整个订单。
- 果浆、巧克力酱和焦糖酱固定采用同一采购规格，配方不再拆解它们内部的糖、水或其他成分。I04 只表示制作时额外加入的糖浆。
- 雪糕杯与奶昔不额外加冰，故配方中没有 I14；没有使用某种原料时不建立该原料的 recipe 记录，不填 0。
- 杯、吸管、勺、封口膜和装饰物不计入本期原料；菜单描述也不承诺配方外的奶油、果肉切片或其他装饰。

### 4.2 跨品类共用原料

| 共用原料 | 覆盖的商品示例 |
| --- | --- |
| 全脂牛奶 I18 | 抹茶鲜奶茶、拿铁/摩卡、全部奶昔 |
| 香草雪糕 I21 | 雪糕咖啡、全部雪糕杯/圣代、全部奶昔 |
| 草莓浆 I16 | 草莓茉莉茶、草莓柠檬饮、草莓圣代、草莓奶昔 |
| 芒果浆 I11 | 芒果绿茶、芒果果饮、芒果珍珠圣代、芒果奶昔 |
| 巧克力酱 I22 | 冰摩卡、巧克力圣代、巧克力奶昔 |
| 熟珍珠 I05 | 珍珠类奶茶、百香果双拼茶、芒果珍珠圣代 |

跨分类的商品仍可能争用同一原料。后端应按 ingredient_id 汇总整个购物车的需求，不能按分类或单品逐个检查后就认定整单可制作。

## 5. 每标准份配方

以下用量均为正数，单位由第 4 节定义。每行对应一个商品的完整配方；其中每个“原料—数量”对应 recipe 中一条记录。同一种原料在同一商品内只出现一次，订单数量为 n 时全部用量乘以 n。

### 5.1 经典奶茶

| 单品 | 每份用量 | recipe 条数 |
| --- | --- | ---: |
| M01 原味奶茶 | I01 红茶液 320 ml；I03 奶茶伴侣粉 30 g；I04 糖浆 20 ml；I14 冰块 120 g | 4 |
| M02 茉莉奶绿 | I02 茉莉绿茶液 320 ml；I03 奶茶伴侣粉 30 g；I04 糖浆 20 ml；I14 冰块 120 g | 4 |
| M03 珍珠奶茶 | I01 红茶液 280 ml；I03 奶茶伴侣粉 30 g；I04 糖浆 20 ml；I05 熟珍珠 50 g；I14 冰块 110 g | 5 |
| M04 香芋奶茶 | I01 红茶液 300 ml；I03 奶茶伴侣粉 20 g；I08 香芋风味粉 25 g；I04 糖浆 15 ml；I14 冰块 110 g | 5 |
| M05 珍珠布丁奶茶 | I01 红茶液 250 ml；I03 奶茶伴侣粉 30 g；I04 糖浆 20 ml；I05 熟珍珠 35 g；I06 布丁 40 g；I14 冰块 100 g | 6 |
| M06 三拼奶茶 | I01 红茶液 230 ml；I03 奶茶伴侣粉 30 g；I04 糖浆 20 ml；I05 熟珍珠 30 g；I06 布丁 30 g；I07 仙草冻 30 g；I14 冰块 100 g | 7 |
| M07 乌龙奶茶 | I15 乌龙茶液 320 ml；I03 奶茶伴侣粉 30 g；I04 糖浆 20 ml；I14 冰块 120 g | 4 |
| M08 抹茶鲜奶茶 | I18 全脂牛奶 240 ml；I20 饮用水 100 ml；I24 抹茶粉 4 g；I04 糖浆 20 ml；I14 冰块 100 g | 5 |

本分类合计 **40 条 recipe 记录**。

### 5.2 清爽果茶

| 单品 | 每份用量 | recipe 条数 |
| --- | --- | ---: |
| F01 柠檬绿茶 | I02 茉莉绿茶液 300 ml；I09 柠檬汁 40 ml；I04 糖浆 30 ml；I14 冰块 130 g | 4 |
| F02 柠檬红茶 | I01 红茶液 300 ml；I09 柠檬汁 40 ml；I04 糖浆 30 ml；I14 冰块 130 g | 4 |
| F03 百香果绿茶 | I02 茉莉绿茶液 290 ml；I10 百香果浆 60 g；I04 糖浆 20 ml；I14 冰块 130 g | 4 |
| F04 芒果绿茶 | I02 茉莉绿茶液 290 ml；I11 芒果浆 70 g；I04 糖浆 10 ml；I14 冰块 130 g | 4 |
| F05 鲜橙绿茶 | I02 茉莉绿茶液 220 ml；I12 橙汁 150 ml；I04 糖浆 10 ml；I14 冰块 120 g | 4 |
| F06 百香果双拼茶 | I02 茉莉绿茶液 240 ml；I10 百香果浆 50 g；I04 糖浆 20 ml；I05 熟珍珠 30 g；I13 椰果 30 g；I14 冰块 110 g | 6 |
| F07 蜜桃乌龙茶 | I15 乌龙茶液 280 ml；I17 蜜桃浆 70 g；I04 糖浆 15 ml；I14 冰块 120 g | 4 |
| F08 草莓茉莉茶 | I02 茉莉绿茶液 280 ml；I16 草莓浆 70 g；I04 糖浆 15 ml；I14 冰块 120 g | 4 |

本分类合计 **34 条 recipe 记录**。

### 5.3 原叶纯茶

| 单品 | 每份用量 | recipe 条数 |
| --- | --- | ---: |
| T01 经典红茶 | I01 红茶液 380 ml；I04 糖浆 20 ml；I14 冰块 100 g | 3 |
| T02 茉莉绿茶 | I02 茉莉绿茶液 380 ml；I04 糖浆 20 ml；I14 冰块 100 g | 3 |
| T03 清香乌龙 | I15 乌龙茶液 380 ml；I04 糖浆 20 ml；I14 冰块 100 g | 3 |
| T04 无糖茉莉绿茶 | I02 茉莉绿茶液 400 ml；I14 冰块 100 g | 2 |

本分类合计 **11 条 recipe 记录**。

### 5.4 咖啡

| 单品 | 每份用量 | recipe 条数 |
| --- | --- | ---: |
| K01 冰美式 | I19 浓缩咖啡液 60 ml；I20 饮用水 240 ml；I14 冰块 120 g | 3 |
| K02 冰拿铁 | I19 浓缩咖啡液 60 ml；I18 全脂牛奶 240 ml；I14 冰块 100 g | 3 |
| K03 冰摩卡 | I19 浓缩咖啡液 60 ml；I18 全脂牛奶 220 ml；I22 巧克力酱 25 g；I14 冰块 100 g | 4 |
| K04 冰焦糖拿铁 | I19 浓缩咖啡液 60 ml；I18 全脂牛奶 220 ml；I23 焦糖酱 20 g；I14 冰块 100 g | 4 |
| K05 雪糕咖啡 | I19 浓缩咖啡液 60 ml；I20 饮用水 180 ml；I21 香草雪糕 80 g；I14 冰块 80 g | 4 |
| K06 冰椰乳拿铁 | I19 浓缩咖啡液 60 ml；I25 椰乳 180 ml；I18 全脂牛奶 60 ml；I04 糖浆 10 ml；I14 冰块 100 g | 5 |

本分类合计 **23 条 recipe 记录**。

### 5.5 果汁与果饮

| 单品 | 每份用量 | recipe 条数 |
| --- | --- | ---: |
| J01 原味橙汁 | I12 橙汁 350 ml；I14 冰块 100 g | 2 |
| J02 柠檬水 | I09 柠檬汁 50 ml；I20 饮用水 280 ml；I04 糖浆 35 ml；I14 冰块 120 g | 4 |
| J03 芒果果饮 | I11 芒果浆 120 g；I20 饮用水 240 ml；I04 糖浆 10 ml；I14 冰块 100 g | 4 |
| J04 百香橙汁 | I10 百香果浆 50 g；I12 橙汁 280 ml；I20 饮用水 40 ml；I04 糖浆 10 ml；I14 冰块 100 g | 5 |
| J05 草莓柠檬饮 | I16 草莓浆 90 g；I09 柠檬汁 30 ml；I20 饮用水 220 ml；I04 糖浆 15 ml；I14 冰块 100 g | 5 |

本分类合计 **20 条 recipe 记录**。

### 5.6 雪糕

| 单品 | 每份用量 | recipe 条数 |
| --- | --- | ---: |
| D01 香草雪糕杯 | I21 香草雪糕 180 g | 1 |
| D02 巧克力圣代 | I21 香草雪糕 160 g；I22 巧克力酱 25 g | 2 |
| D03 草莓圣代 | I21 香草雪糕 160 g；I16 草莓浆 50 g | 2 |
| D04 芒果珍珠圣代 | I21 香草雪糕 150 g；I11 芒果浆 50 g；I05 熟珍珠 30 g | 3 |

本分类合计 **8 条 recipe 记录**。

### 5.7 奶昔

| 单品 | 每份用量 | recipe 条数 |
| --- | --- | ---: |
| S01 香草奶昔 | I18 全脂牛奶 220 ml；I21 香草雪糕 160 g | 2 |
| S02 巧克力奶昔 | I18 全脂牛奶 200 ml；I21 香草雪糕 150 g；I22 巧克力酱 25 g | 3 |
| S03 草莓奶昔 | I18 全脂牛奶 180 ml；I21 香草雪糕 140 g；I16 草莓浆 80 g | 3 |
| S04 芒果奶昔 | I18 全脂牛奶 180 ml；I21 香草雪糕 140 g；I11 芒果浆 80 g | 3 |
| S05 香芋奶昔 | I18 全脂牛奶 220 ml；I21 香草雪糕 150 g；I08 香芋风味粉 25 g | 3 |

本分类合计 **14 条 recipe 记录**。

配方合计：**150 条 recipe 记录**。40 款单品均有非空配方，25 种原料全部被使用。D01 只有香草雪糕一种原料，仍是有效配方；T04 没有糖浆记录；雪糕和奶昔均没有冰块记录。

## 6. 与现有 ER 和初始化操作的对应

| 数据表 | 本模板给出的内容 | 初始化目标 |
| --- | --- | --- |
| category | 7 个分类的英文名称 | 7 个分类 |
| ingredient | 名称、单位 | 25 种原料 |
| drink | 名称、简介、分类 | 40 款单品 |
| recipe | 单品、原料、每份用量 | 150 条配方明细 |
| store_menu | 门店、单品、价格、上架状态 | 每家启用完整菜单的门店 40 条 |
| inventory | 地点与原料的库存、容量和阈值 | 完整菜单门店涉及 25 种原料；脚本按默认容量及 40%/25%/80% 比例初始化 |
| employee_category | 本店制作员工与分类的对应 | 每家售卖完整菜单的门店须有员工覆盖全部 7 类，可由同一人负责多类 |

这些数量描述本模板的目标集合，不要求清空已有分类、原料或单品。导入前先核对名称与单位，再复用对应记录。初始化脚本会有意将模板商品的各店售价、上架状态和配方恢复至本文件定义；门店与员工沿用已迁移、已确认的记录。

手动录入时可采用以下顺序。使用初始化脚本时，菜单会统一上架并报告制作员工资格缺口；缺口补齐前，下单仍会被后端拒绝。

1. 创建或核对 7 个分类和 25 种原料，记录文档代码与数据库 ID 的对应关系。
2. 创建或核对 40 款单品，填入名称、分类和英文简介，再建立 150 条配方。
3. 为目标门店配置菜单和初始价格。备料、配方与员工分类尚未就绪的单品先不上架。
4. 为各店配置实际库存及阈值，满足 0 ≤ on_hand ≤ capacity，以及 0 ≤ reorder_point ≤ reserve_level ≤ capacity。脚本默认容量见 `backend/config/initialization.php`，初始量为 40%、安全阈值为 25%、保留量为 80%。第 8 节的用量只是核对基准，不作为期初库存。
5. 核对本店员工覆盖 Milk Tea、Fruit Tea、Fresh Tea、Coffee、Fruit Juice、Ice Cream、Milkshake 七类。员工可以负责多类；只售部分菜单的门店覆盖其实际售卖分类即可。
6. 就绪后将相应 store_menu.is_available 设为 1，再通过顾客端核对成交价格、整单原料校验、制作员工与库存流水。

菜单初始化不创建顾客、订单或新的调拨记录；它会签收现有在途调拨、关闭剩余补货需求，并通过流水平账。转运中心仍使用 Location 与 Inventory，不配置 store_menu；其容量为 NULL，表示无业务上限。初始化只为中心补齐缺失原料的零库存记录，既有数量保留；通过“基础维护 → 转运中心库存”批量录入实物数量，不套用门店默认库存。

## 7. 跨品类订单核对示例

在采用本模板初始价的门店，购买 **K02 冰拿铁 2 份 + D02 巧克力圣代 1 份 + S03 草莓奶昔 1 份 + J05 草莓柠檬饮 1 份**：

- 共 4 个单品条目、5 份商品，覆盖咖啡、雪糕、奶昔、果汁四类。
- 订单合计：2 × 16.00 + 10.00 + 18.00 + 14.00 = **74.00 元**。
- 牛奶、雪糕、草莓浆等跨条目汇总后，再统一检查本店库存。

| 原料 | 汇总计算 | 整单需求量 |
| --- | --- | ---: |
| I04 糖浆 | 草莓柠檬饮 15 | 15 ml |
| I09 柠檬汁 | 草莓柠檬饮 30 | 30 ml |
| I14 冰块 | 冰拿铁 2 × 100 + 草莓柠檬饮 100 | 300 g |
| I16 草莓浆 | 草莓奶昔 80 + 草莓柠檬饮 90 | 170 g |
| I18 全脂牛奶 | 冰拿铁 2 × 240 + 草莓奶昔 180 | 660 ml |
| I19 浓缩咖啡液 | 冰拿铁 2 × 60 | 120 ml |
| I20 饮用水 | 草莓柠檬饮 220 | 220 ml |
| I21 香草雪糕 | 巧克力圣代 160 + 草莓奶昔 140 | 300 g |
| I22 巧克力酱 | 巧克力圣代 25 | 25 g |

例如香草雪糕只有 299 g，巧克力圣代或草莓奶昔单独制作都足够，但二者合计需要 300 g，仍应拒绝整笔订单。订单、明细、扣库和流水都不提交，也不先扣除可制作的冰拿铁原料。全部原料充足且本店具备相应分类的制作员工后，再在同一事务中完成业务写入。

## 8. 40 款各制作一份的用量基准

将 40 款商品各取一份，按本模板售价合计 **511.00 元**。以下是该组合的原料总需求，可用于核对后续导入结果或整单汇总程序；它不是建议库存，也不是补货阈值。

| 原料 | 涉及单品数 | 各制作一份时的总用量 |
| --- | ---: | ---: |
| I01 红茶液 | 7 | 2,060 ml |
| I02 茉莉绿茶液 | 9 | 2,720 ml |
| I03 奶茶伴侣粉 | 7 | 200 g |
| I04 糖浆 | 24 | 445 ml |
| I05 熟珍珠 | 5 | 175 g |
| I06 布丁 | 2 | 70 g |
| I07 仙草冻 | 1 | 30 g |
| I08 香芋风味粉 | 2 | 50 g |
| I09 柠檬汁 | 4 | 160 ml |
| I10 百香果浆 | 3 | 160 g |
| I11 芒果浆 | 4 | 320 g |
| I12 橙汁 | 3 | 780 ml |
| I13 椰果 | 1 | 30 g |
| I14 冰块 | 31 | 3,390 g |
| I15 乌龙茶液 | 3 | 980 ml |
| I16 草莓浆 | 4 | 290 g |
| I17 蜜桃浆 | 1 | 70 g |
| I18 全脂牛奶 | 10 | 1,980 ml |
| I19 浓缩咖啡液 | 6 | 360 ml |
| I20 饮用水 | 7 | 1,300 ml |
| I21 香草雪糕 | 10 | 1,470 g |
| I22 巧克力酱 | 3 | 75 g |
| I23 焦糖酱 | 1 | 20 g |
| I24 抹茶粉 | 1 | 4 g |
| I25 椰乳 | 1 | 180 ml |

各原料分别比较、分别扣库；不要将 g 与 ml 的数量累加成一个“总库存”。实际库存配置还需单独确定每个地点、每种原料的容量、补货点和保留量。

## 9. 参考来源与后续使用

检索日期：2026-12-03。以下来源用于确认常见品类与原料搭配；本文的标准份、售价、精确用量和英文简介由项目自行整理。

| 来源 | 本模板采用的参考内容 | 本项目的处理 |
| --- | --- | --- |
| [CoCo 官方菜单](https://www.coco-tea.com/products.aspx) | 奶茶、果茶、纯茶及珍珠、布丁等组合 | 使用通用名称，扩充茶底与水果组合，统一库存原料 |
| [Starbucks At Home：Iced Latte](https://athome.starbucks.com/recipe/iced-latte) | 咖啡液、牛奶、冰的基本组合 | 将咖啡液作为备料，设定统一的每份扣料数值 |
| [Good Food：Strawberry Lemonade](https://www.bbcgoodfood.com/recipes/strawberry-lemonade) | 草莓、柠檬、糖、水和冰的组合 | 改用即用果浆、柠檬汁与糖浆，统一计量单位 |
| [HERSHEY Foodservice：Classic Hot Fudge Sundae](https://www.hersheyfoodservice.com/recipes/commercial-classic-hot-fudge-sundae.html) | 香草雪糕与巧克力配料的组合 | 简化装饰，按雪糕和巧克力酱分别计量 |
| [Hersheyland：Chocolate Milkshake](https://www.hersheyland.com/recipes/hersheys-chocolate-milkshake.html) | 牛奶、雪糕与巧克力风味的奶昔结构 | 统一为香草雪糕基底，并扩展水果及香芋风味 |

菜单导入脚本直接解析本文件第 2–5 节，按名称复用实际主键。修改表格时应同步更新分类数量与配方条数；原料单位冲突、重复名称或不完整配方会中止初始化。新增原料还需补充容量配置。脚本可以重复执行，其恢复基线、调拨收尾与流水处理规则见 [数据初始化说明](data-initialization.md)。
