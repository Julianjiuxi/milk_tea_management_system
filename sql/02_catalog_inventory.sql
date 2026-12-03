-- ================================================================
-- Coffeeciaga / 连锁饮品店销售与补货管理系统
-- 02_catalog_inventory.sql  门店 / 原料 / 饮品 / 配方 / 库存
-- 目标环境：MySQL / MariaDB（XAMPP 集成）
-- ================================================================

USE milk_tea_ms;

-- ----------------------------------------------------------------
-- 门店表（V4 实体 Store）
-- status = 'open'  → 可下单
-- status = 'closed' → 前端拦截提交（硬约束：Closed 门店禁用下单）
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS store (
  store_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(64)  NOT NULL COMMENT '门店名称',
  address     VARCHAR(255) NOT NULL COMMENT '门店地址',
  phone       VARCHAR(24)  NOT NULL COMMENT '门店联系电话',
  status      ENUM('open','closed') NOT NULL DEFAULT 'open' COMMENT '营业状态',
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (store_id),
  UNIQUE KEY uq_store_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------
-- 原料表（V4 实体 Ingredient）
-- unit 为计量单位（g / ml / 个 等），下单扣减时按此单位计数。
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ingredient (
  ingredient_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name           VARCHAR(64)  NOT NULL COMMENT '原料名称',
  unit           VARCHAR(16)  NOT NULL COMMENT '计量单位（g/ml/个）',
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (ingredient_id),
  UNIQUE KEY uq_ingredient_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------
-- 饮品表（V4 实体 Product）
-- category 用于前端分类展示（奶茶 / 果茶 / 咖啡 等）。
-- price 为售价；is_active 控制是否可下单（下架饮品不可点）。
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS product (
  product_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name         VARCHAR(64)  NOT NULL COMMENT '饮品名称',
  category     VARCHAR(32)  NOT NULL COMMENT '分类（奶茶/果茶/咖啡）',
  price        DECIMAL(10,2) NOT NULL COMMENT '售价',
  is_active    TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '1=在售 0=下架',
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (product_id),
  UNIQUE KEY uq_product_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------
-- 配方表（recipe / BOM，饮品级粒度）
-- 一杯饮品 = N 行 recipe，每行声明用多少量的某原料。
-- 下单时按 recipe 展开需求量，逐料校验 store_ingredient.on_hand。
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS recipe (
  recipe_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id    INT UNSIGNED NOT NULL COMMENT '关联饮品',
  ingredient_id INT UNSIGNED NOT NULL COMMENT '关联原料',
  qty_per_cup   DECIMAL(10,2) NOT NULL COMMENT '单杯用量',
  PRIMARY KEY (recipe_id),
  UNIQUE KEY uq_recipe_product_ingredient (product_id, ingredient_id),
  CONSTRAINT fk_recipe_product    FOREIGN KEY (product_id)    REFERENCES product(product_id)    ON DELETE CASCADE,
  CONSTRAINT fk_recipe_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredient(ingredient_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------
-- 门店库存表（store_ingredient）
-- 核心列：
--   on_hand        — 当前实物库存
--   reserve_level  — 保留量（调拨不允许低于此值）
--   reorder_point  — 补货阈值（低于此值触发补货建议）
--   in_transit     — 在途量（已下单补货但尚未到货）
-- 硬约束：调拨可调出量 = on_hand - reserve_level
-- 幂等补货：remaining = requested - received - in_transit
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS store_ingredient (
  store_ingredient_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  store_id             INT UNSIGNED NOT NULL,
  ingredient_id        INT UNSIGNED NOT NULL,
  on_hand              DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT '当前库存',
  reserve_level        DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT '保留量（调拨下限）',
  reorder_point        DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT '补货阈值',
  in_transit           DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT '在途量',
  updated_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (store_ingredient_id),
  UNIQUE KEY uq_si_store_ingredient (store_id, ingredient_id),
  CONSTRAINT fk_si_store      FOREIGN KEY (store_id)      REFERENCES store(store_id)             ON DELETE CASCADE,
  CONSTRAINT fk_si_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredient(ingredient_id)   ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
