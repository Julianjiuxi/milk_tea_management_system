-- Final submitted ER: 14 entities + Uses / Offers / AssignedTo = 17 tables.
-- Fresh installations only. Use migrate_legacy.php for the old seven-table schema.
-- No IF NOT EXISTS on tables: an old schema must not be silently accepted.
CREATE DATABASE IF NOT EXISTS milk_tea_ms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE milk_tea_ms;

CREATE TABLE customer (
  customer_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  phone VARCHAR(24) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE location (
  location_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  location_type ENUM('STORE','CENTER') NOT NULL,
  grid_x INT NOT NULL,
  grid_y INT NOT NULL,
  address VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE store (
  store_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  location_id INT UNSIGNED NOT NULL UNIQUE,
  CONSTRAINT fk_store_location FOREIGN KEY (location_id) REFERENCES location(location_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE category (
  category_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE drink (
  drink_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  description VARCHAR(500) NOT NULL DEFAULT '',
  CONSTRAINT fk_drink_category FOREIGN KEY (category_id) REFERENCES category(category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE employee (
  employee_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  login_name VARCHAR(64) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','staff') NOT NULL DEFAULT 'staff',
  CONSTRAINT fk_employee_store FOREIGN KEY (store_id) REFERENCES store(store_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE employee_category (
  employee_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (employee_id, category_id),
  CONSTRAINT fk_ec_employee FOREIGN KEY (employee_id) REFERENCES employee(employee_id),
  CONSTRAINT fk_ec_category FOREIGN KEY (category_id) REFERENCES category(category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE ingredient (
  ingredient_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  unit VARCHAR(16) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE recipe (
  drink_id INT UNSIGNED NOT NULL,
  ingredient_id INT UNSIGNED NOT NULL,
  amount DECIMAL(12,3) NOT NULL,
  PRIMARY KEY (drink_id, ingredient_id),
  CONSTRAINT ck_recipe_amount CHECK (amount > 0),
  CONSTRAINT fk_recipe_drink FOREIGN KEY (drink_id) REFERENCES drink(drink_id),
  CONSTRAINT fk_recipe_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredient(ingredient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE store_menu (
  store_id INT UNSIGNED NOT NULL,
  drink_id INT UNSIGNED NOT NULL,
  current_price DECIMAL(10,2) NOT NULL,
  is_available TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (store_id, drink_id),
  CONSTRAINT ck_menu_price CHECK (current_price > 0),
  CONSTRAINT ck_menu_available CHECK (is_available IN (0,1)),
  CONSTRAINT fk_menu_store FOREIGN KEY (store_id) REFERENCES store(store_id),
  CONSTRAINT fk_menu_drink FOREIGN KEY (drink_id) REFERENCES drink(drink_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE inventory (
  inventory_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  location_id INT UNSIGNED NOT NULL,
  ingredient_id INT UNSIGNED NOT NULL,
  on_hand DECIMAL(12,3) NOT NULL DEFAULT 0,
  -- NULL means no business capacity limit (CENTER only; enforced by PHP).
  capacity DECIMAL(12,3) NULL,
  reorder_point DECIMAL(12,3) NOT NULL DEFAULT 0,
  reserve_level DECIMAL(12,3) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_inventory_pair (location_id, ingredient_id),
  CONSTRAINT ck_inventory_levels CHECK (
    on_hand >= 0 AND (capacity IS NULL OR on_hand <= capacity) AND
    0 <= reorder_point AND reorder_point <= reserve_level AND
    (capacity IS NULL OR reserve_level <= capacity)),
  CONSTRAINT fk_inventory_location FOREIGN KEY (location_id) REFERENCES location(location_id),
  CONSTRAINT fk_inventory_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredient(ingredient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE sales_order (
  order_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  ordered_at DATETIME(3) NOT NULL,
  KEY ix_order_customer_time (customer_id, ordered_at),
  KEY ix_order_store_time (store_id, ordered_at),
  KEY ix_order_time_store (ordered_at, store_id),
  CONSTRAINT fk_order_customer FOREIGN KEY (customer_id) REFERENCES customer(customer_id),
  CONSTRAINT fk_order_store FOREIGN KEY (store_id) REFERENCES store(store_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE order_item (
  order_item_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  drink_id INT UNSIGNED NOT NULL,
  maker_employee_id INT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  KEY ix_item_order_sales (order_id, drink_id, quantity, unit_price),
  CONSTRAINT ck_item_values CHECK (quantity > 0 AND unit_price > 0),
  CONSTRAINT fk_item_order FOREIGN KEY (order_id) REFERENCES sales_order(order_id),
  CONSTRAINT fk_item_drink FOREIGN KEY (drink_id) REFERENCES drink(drink_id),
  CONSTRAINT fk_item_maker FOREIGN KEY (maker_employee_id) REFERENCES employee(employee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE replenishment_request (
  request_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  inventory_id INT UNSIGNED NOT NULL,
  requested_quantity DECIMAL(12,3) NOT NULL,
  created_at DATETIME(3) NOT NULL,
  status ENUM('OPEN','PARTIAL','FULFILLED','CANCELLED') NOT NULL DEFAULT 'OPEN',
  -- Derived technical index key; not an additional business attribute.
  active_inventory_id INT UNSIGNED GENERATED ALWAYS AS
    (CASE WHEN status IN ('OPEN','PARTIAL') THEN inventory_id ELSE NULL END) STORED,
  UNIQUE KEY uq_one_active_request (active_inventory_id),
  KEY ix_request_time (created_at),
  CONSTRAINT ck_request_quantity CHECK (requested_quantity > 0),
  CONSTRAINT fk_request_inventory FOREIGN KEY (inventory_id) REFERENCES inventory(inventory_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE transfer (
  transfer_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  source_location_id INT UNSIGNED NOT NULL,
  destination_location_id INT UNSIGNED NOT NULL,
  dispatched_at DATETIME(3) NOT NULL,
  received_at DATETIME(3) NULL,
  status ENUM('IN_TRANSIT','RECEIVED') NOT NULL DEFAULT 'IN_TRANSIT',
  expected_arrival_at DATETIME(3) NULL,
  KEY ix_transfer_destination_status (destination_location_id, status),
  KEY ix_transfer_dispatched (dispatched_at),
  KEY ix_transfer_received (status, received_at),
  CONSTRAINT ck_transfer_locations CHECK (source_location_id <> destination_location_id),
  CONSTRAINT ck_transfer_receipt CHECK (
    (status = 'IN_TRANSIT' AND received_at IS NULL) OR
    (status = 'RECEIVED' AND received_at IS NOT NULL)),
  CONSTRAINT fk_transfer_source FOREIGN KEY (source_location_id) REFERENCES location(location_id),
  CONSTRAINT fk_transfer_destination FOREIGN KEY (destination_location_id) REFERENCES location(location_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE transfer_item (
  transfer_item_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transfer_id BIGINT UNSIGNED NOT NULL,
  request_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(12,3) NOT NULL,
  CONSTRAINT ck_transfer_item_quantity CHECK (quantity > 0),
  CONSTRAINT fk_ti_transfer FOREIGN KEY (transfer_id) REFERENCES transfer(transfer_id),
  CONSTRAINT fk_ti_request FOREIGN KEY (request_id) REFERENCES replenishment_request(request_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE inventory_movement (
  movement_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  inventory_id INT UNSIGNED NOT NULL,
  order_item_id BIGINT UNSIGNED NULL,
  transfer_item_id BIGINT UNSIGNED NULL,
  quantity_delta DECIMAL(12,3) NOT NULL,
  movement_type ENUM('OPENING','ADJUSTMENT','CONSUMPTION','DISPATCH','RECEIPT') NOT NULL,
  occurred_at DATETIME(3) NOT NULL,
  UNIQUE KEY uq_consumption (order_item_id, inventory_id),
  UNIQUE KEY uq_transfer_effect (transfer_item_id, movement_type),
  KEY ix_movement_inventory_time (inventory_id, occurred_at, quantity_delta),
  KEY ix_movement_time_flow (occurred_at, inventory_id, movement_type, quantity_delta),
  CONSTRAINT ck_movement_cause CHECK (
    (movement_type IN ('OPENING','ADJUSTMENT') AND order_item_id IS NULL AND transfer_item_id IS NULL) OR
    (movement_type = 'CONSUMPTION' AND order_item_id IS NOT NULL AND transfer_item_id IS NULL AND quantity_delta < 0) OR
    (movement_type = 'DISPATCH' AND order_item_id IS NULL AND transfer_item_id IS NOT NULL AND quantity_delta < 0) OR
    (movement_type = 'RECEIPT' AND order_item_id IS NULL AND transfer_item_id IS NOT NULL AND quantity_delta > 0)),
  CONSTRAINT ck_movement_nonzero CHECK (quantity_delta <> 0),
  CONSTRAINT fk_movement_inventory FOREIGN KEY (inventory_id) REFERENCES inventory(inventory_id),
  CONSTRAINT fk_movement_order_item FOREIGN KEY (order_item_id) REFERENCES order_item(order_item_id),
  CONSTRAINT fk_movement_transfer_item FOREIGN KEY (transfer_item_id) REFERENCES transfer_item(transfer_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Cross-table participation and atomic stock/movement effects are enforced by PHP.
-- No demo INSERTs. Initialize real location/admin details explicitly via setup.php.
