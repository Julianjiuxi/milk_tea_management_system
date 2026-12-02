-- ================================================================
-- Coffeeciaga / 连锁饮品店销售与补货管理系统
-- 01_schema.sql  建库与基础表（管理员登录所需的最小结构）
-- 目标环境：MySQL / MariaDB（XAMPP 集成）
-- ================================================================

CREATE DATABASE IF NOT EXISTS milk_tea_ms
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE milk_tea_ms;

-- 员工表（V4 实体 Employee）。
-- 管理员即 role = 'admin' 的员工；登录使用 login_name + password_hash。
-- 后续接入门店后，再补 store_id 外键与员工-分类关联表。
CREATE TABLE IF NOT EXISTS employee (
  employee_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  login_name    VARCHAR(64)  NOT NULL COMMENT '员工登录名（唯一）',
  full_name     VARCHAR(64)  NOT NULL COMMENT '员工姓名',
  role          ENUM('admin','staff') NOT NULL DEFAULT 'staff' COMMENT '角色：管理员/门店员工',
  password_hash VARCHAR(255) NOT NULL COMMENT 'password_hash() 生成的哈希，严禁存明文',
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (employee_id),
  UNIQUE KEY uq_employee_login_name (login_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
