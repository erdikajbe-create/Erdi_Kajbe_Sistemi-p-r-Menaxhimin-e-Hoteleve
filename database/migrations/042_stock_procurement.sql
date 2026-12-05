CREATE TABLE IF NOT EXISTS stock_categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(500) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_stock_category_name (name),
    CONSTRAINT fk_stock_category_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_warehouses (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(30) NOT NULL,
    name VARCHAR(120) NOT NULL,
    building VARCHAR(120) NULL,
    floor_label VARCHAR(40) NULL,
    sector VARCHAR(100) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_stock_warehouse_code (code),
    CONSTRAINT fk_stock_warehouse_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_suppliers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(160) NOT NULL,
    contact_name VARCHAR(120) NULL,
    email VARCHAR(190) NULL,
    phone VARCHAR(40) NULL,
    payment_terms VARCHAR(300) NULL,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    lead_time_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    notes VARCHAR(1500) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_stock_supplier_name (name,active),
    CONSTRAINT fk_stock_supplier_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sku VARCHAR(60) NOT NULL,
    barcode VARCHAR(100) NULL,
    name VARCHAR(160) NOT NULL,
    category_id INT UNSIGNED NULL,
    description VARCHAR(1500) NULL,
    unit VARCHAR(24) NOT NULL,
    unit_cost DECIMAL(14,4) NOT NULL DEFAULT 0,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    tax_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    preferred_supplier_id INT UNSIGNED NULL,
    default_warehouse_id INT UNSIGNED NULL,
    minimum_qty DECIMAL(14,3) NOT NULL DEFAULT 0,
    safety_qty DECIMAL(14,3) NOT NULL DEFAULT 0,
    reorder_point DECIMAL(14,3) NOT NULL DEFAULT 0,
    perishable TINYINT(1) NOT NULL DEFAULT 0,
    storage_notes VARCHAR(500) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_stock_item_sku (sku), UNIQUE KEY uq_stock_item_barcode (barcode),
    KEY idx_stock_item_category (category_id,active),
    CONSTRAINT fk_stock_item_category FOREIGN KEY (category_id) REFERENCES stock_categories(id) ON DELETE SET NULL,
    CONSTRAINT fk_stock_item_supplier FOREIGN KEY (preferred_supplier_id) REFERENCES stock_suppliers(id) ON DELETE SET NULL,
    CONSTRAINT fk_stock_item_warehouse FOREIGN KEY (default_warehouse_id) REFERENCES stock_warehouses(id) ON DELETE SET NULL,
    CONSTRAINT fk_stock_item_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_stock_item_values CHECK (unit_cost >= 0 AND tax_percent BETWEEN 0 AND 100 AND minimum_qty >= 0 AND safety_qty >= 0 AND reorder_point >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_balances (
    item_id BIGINT UNSIGNED NOT NULL,
    warehouse_id INT UNSIGNED NOT NULL,
    quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (item_id,warehouse_id),
    CONSTRAINT fk_stock_balance_item FOREIGN KEY (item_id) REFERENCES stock_items(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_balance_warehouse FOREIGN KEY (warehouse_id) REFERENCES stock_warehouses(id) ON DELETE RESTRICT,
    CONSTRAINT chk_stock_balance_qty CHECK (quantity >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_purchase_orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_code VARCHAR(40) NOT NULL,
    supplier_id INT UNSIGNED NOT NULL,
    warehouse_id INT UNSIGNED NOT NULL,
    status ENUM('draft','pending_approval','approved','sent','partially_received','received','cancelled') NOT NULL DEFAULT 'draft',
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    shipping_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
    expected_delivery DATE NULL,
    department VARCHAR(80) NULL,
    notes VARCHAR(1500) NULL,
    created_by INT UNSIGNED NOT NULL,
    approved_by INT UNSIGNED NULL,
    approved_at DATETIME NULL,
    sent_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_stock_order_code (order_code), KEY idx_stock_order_status_date (status,expected_delivery),
    CONSTRAINT fk_stock_order_supplier FOREIGN KEY (supplier_id) REFERENCES stock_suppliers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_order_warehouse FOREIGN KEY (warehouse_id) REFERENCES stock_warehouses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_order_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_order_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_stock_order_shipping CHECK (shipping_cost >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_purchase_order_lines (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    item_id BIGINT UNSIGNED NOT NULL,
    item_name_snapshot VARCHAR(160) NOT NULL,
    sku_snapshot VARCHAR(60) NOT NULL,
    unit_snapshot VARCHAR(24) NOT NULL,
    qty_ordered DECIMAL(14,3) NOT NULL,
    qty_received DECIMAL(14,3) NOT NULL DEFAULT 0,
    unit_cost DECIMAL(14,4) NOT NULL,
    tax_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_stock_order_line (order_id,item_id),
    CONSTRAINT fk_stock_order_line_order FOREIGN KEY (order_id) REFERENCES stock_purchase_orders(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_order_line_item FOREIGN KEY (item_id) REFERENCES stock_items(id) ON DELETE RESTRICT,
    CONSTRAINT chk_stock_order_line_values CHECK (qty_ordered > 0 AND qty_received >= 0 AND qty_received <= qty_ordered AND unit_cost >= 0 AND tax_percent BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_lots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id BIGINT UNSIGNED NOT NULL,
    warehouse_id INT UNSIGNED NOT NULL,
    lot_code VARCHAR(100) NULL,
    expires_on DATE NULL,
    quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
    received_at DATETIME NOT NULL,
    PRIMARY KEY (id), KEY idx_stock_lot_expiry (item_id,warehouse_id,expires_on),
    CONSTRAINT fk_stock_lot_item FOREIGN KEY (item_id) REFERENCES stock_items(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_lot_warehouse FOREIGN KEY (warehouse_id) REFERENCES stock_warehouses(id) ON DELETE RESTRICT,
    CONSTRAINT chk_stock_lot_qty CHECK (quantity >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_movements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id BIGINT UNSIGNED NOT NULL,
    warehouse_id INT UNSIGNED NOT NULL,
    lot_id BIGINT UNSIGNED NULL,
    movement_type ENUM('purchase','consumption','transfer_in','transfer_out','return_supplier','return_stock','loss','damage','expiry','adjustment','count') NOT NULL,
    quantity_delta DECIMAL(14,3) NOT NULL,
    unit_cost DECIMAL(14,4) NOT NULL DEFAULT 0,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    department VARCHAR(80) NULL,
    reference_type VARCHAR(40) NULL,
    reference_id BIGINT UNSIGNED NULL,
    reason VARCHAR(500) NOT NULL,
    actor_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_stock_movement_history (item_id,warehouse_id,created_at), KEY idx_stock_movement_department (department,created_at),
    CONSTRAINT fk_stock_movement_item FOREIGN KEY (item_id) REFERENCES stock_items(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_movement_warehouse FOREIGN KEY (warehouse_id) REFERENCES stock_warehouses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_movement_lot FOREIGN KEY (lot_id) REFERENCES stock_lots(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_movement_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_stock_movement_nonzero CHECK (quantity_delta <> 0 AND unit_cost >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_transfers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id BIGINT UNSIGNED NOT NULL,
    source_warehouse_id INT UNSIGNED NOT NULL,
    destination_warehouse_id INT UNSIGNED NOT NULL,
    quantity DECIMAL(14,3) NOT NULL,
    reason VARCHAR(500) NOT NULL,
    actor_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_stock_transfer_item FOREIGN KEY (item_id) REFERENCES stock_items(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_transfer_source FOREIGN KEY (source_warehouse_id) REFERENCES stock_warehouses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_transfer_destination FOREIGN KEY (destination_warehouse_id) REFERENCES stock_warehouses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_transfer_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_stock_transfer_values CHECK (quantity > 0 AND source_warehouse_id <> destination_warehouse_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_counts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    warehouse_id INT UNSIGNED NOT NULL,
    status ENUM('draft','completed','cancelled') NOT NULL DEFAULT 'draft',
    reason VARCHAR(500) NOT NULL,
    created_by INT UNSIGNED NULL,
    completed_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    PRIMARY KEY (id), CONSTRAINT fk_stock_count_warehouse FOREIGN KEY (warehouse_id) REFERENCES stock_warehouses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_count_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_stock_count_completer FOREIGN KEY (completed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_count_lines (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    count_id BIGINT UNSIGNED NOT NULL,
    item_id BIGINT UNSIGNED NOT NULL,
    expected_qty DECIMAL(14,3) NOT NULL,
    counted_qty DECIMAL(14,3) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_stock_count_item (count_id,item_id),
    CONSTRAINT fk_stock_count_line_count FOREIGN KEY (count_id) REFERENCES stock_counts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_count_line_item FOREIGN KEY (item_id) REFERENCES stock_items(id) ON DELETE RESTRICT,
    CONSTRAINT chk_stock_count_line_qty CHECK (expected_qty >= 0 AND counted_qty >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
