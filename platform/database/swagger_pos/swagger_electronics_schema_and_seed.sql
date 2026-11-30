-- ============================================================================
-- Swagger Electronics (سواجر للإلكترونيات) — Standalone Local POS Database
-- Engine: MariaDB 11.4+ / MySQL 8+ (utf8mb4_unicode_ci)
-- Currency: YER (Yemeni Riyal, DECIMAL(18,4))
-- Note: Completely independent from rbd_platform and mock_pos_db.
-- ============================================================================

DROP DATABASE IF EXISTS `swagger_electronics_pos`;
CREATE DATABASE `swagger_electronics_pos`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `swagger_electronics_pos`;

-- 1. Branches
CREATE TABLE `swg_branches` (
    `branch_key` VARCHAR(40) NOT NULL,
    `branch_title` VARCHAR(150) NOT NULL,
    `city_name` VARCHAR(80) NOT NULL,
    `modified_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`branch_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Warehouses
CREATE TABLE `swg_warehouses` (
    `wh_key` VARCHAR(40) NOT NULL,
    `branch_key` VARCHAR(40) NOT NULL,
    `wh_title` VARCHAR(150) NOT NULL,
    `modified_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`wh_key`),
    KEY `idx_swg_wh_branch` (`branch_key`),
    CONSTRAINT `fk_swg_wh_branch` FOREIGN KEY (`branch_key`) REFERENCES `swg_branches` (`branch_key`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Products (28 realistic laptop & electronics SKUs in YER)
CREATE TABLE `swg_products` (
    `prod_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sku_code` VARCHAR(60) NOT NULL,
    `prod_name` VARCHAR(180) NOT NULL,
    `category_title` VARCHAR(100) NOT NULL,
    `sell_price_yer` DECIMAL(18,4) NOT NULL,
    `cost_price_yer` DECIMAL(18,4) NULL,
    `reorder_min` DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    `active_flag` TINYINT(1) NOT NULL DEFAULT 1,
    `modified_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`prod_id`),
    UNIQUE KEY `uq_swg_sku` (`sku_code`),
    KEY `idx_swg_prod_mod` (`modified_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Multi-Warehouse Stock
CREATE TABLE `swg_stock` (
    `wh_key` VARCHAR(40) NOT NULL,
    `prod_id` INT UNSIGNED NOT NULL,
    `on_hand_qty` DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    `reserved_qty` DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`wh_key`, `prod_id`),
    KEY `idx_swg_stock_upd` (`updated_at`),
    CONSTRAINT `fk_swg_stock_wh` FOREIGN KEY (`wh_key`) REFERENCES `swg_warehouses` (`wh_key`) ON UPDATE CASCADE,
    CONSTRAINT `fk_swg_stock_prod` FOREIGN KEY (`prod_id`) REFERENCES `swg_products` (`prod_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Customers (20 Yemeni individual & corporate accounts)
CREATE TABLE `swg_customers` (
    `cust_code` VARCHAR(40) NOT NULL,
    `cust_name` VARCHAR(160) NOT NULL,
    `phone_num` VARCHAR(40) NULL,
    `email_text` VARCHAR(160) NULL,
    `branch_key` VARCHAR(40) NOT NULL,
    `modified_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`cust_code`),
    KEY `idx_swg_cust_branch` (`branch_key`),
    KEY `idx_swg_cust_mod` (`modified_at`),
    CONSTRAINT `fk_swg_cust_branch` FOREIGN KEY (`branch_key`) REFERENCES `swg_branches` (`branch_key`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Sales Invoices (36 invoices spanning last 60 days)
CREATE TABLE `swg_sales` (
    `sale_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `invoice_no` VARCHAR(60) NOT NULL,
    `branch_key` VARCHAR(40) NOT NULL,
    `wh_key` VARCHAR(40) NOT NULL,
    `cust_code` VARCHAR(40) NULL,
    `sale_status` VARCHAR(30) NOT NULL DEFAULT 'completed',
    `gross_yer` DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    `discount_yer` DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    `tax_yer` DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    `net_yer` DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    `paid_yer` DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    `refunded_yer` DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    `currency_code` VARCHAR(10) NOT NULL DEFAULT 'YER',
    `sold_at` DATETIME NOT NULL,
    `modified_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`sale_id`),
    UNIQUE KEY `uq_swg_invoice_no` (`invoice_no`),
    KEY `idx_swg_sales_branch` (`branch_key`),
    KEY `idx_swg_sales_mod` (`modified_at`),
    CONSTRAINT `fk_swg_sales_branch` FOREIGN KEY (`branch_key`) REFERENCES `swg_branches` (`branch_key`) ON UPDATE CASCADE,
    CONSTRAINT `fk_swg_sales_wh` FOREIGN KEY (`wh_key`) REFERENCES `swg_warehouses` (`wh_key`) ON UPDATE CASCADE,
    CONSTRAINT `fk_swg_sales_cust` FOREIGN KEY (`cust_code`) REFERENCES `swg_customers` (`cust_code`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Sale Line Items
CREATE TABLE `swg_sale_items` (
    `item_row_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sale_id` INT UNSIGNED NOT NULL,
    `prod_id` INT UNSIGNED NOT NULL,
    `qty_sold` DECIMAL(18,4) NOT NULL,
    `unit_price_yer` DECIMAL(18,4) NOT NULL,
    `line_net_yer` DECIMAL(18,4) NOT NULL,
    PRIMARY KEY (`item_row_id`),
    KEY `idx_swg_si_sale` (`sale_id`),
    CONSTRAINT `fk_swg_si_sale` FOREIGN KEY (`sale_id`) REFERENCES `swg_sales` (`sale_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_swg_si_prod` FOREIGN KEY (`prod_id`) REFERENCES `swg_products` (`prod_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEED DATA
-- ============================================================================

INSERT INTO `swg_branches` (`branch_key`, `branch_title`, `city_name`, `modified_at`) VALUES
('SANA-SAKHR', 'فرع صنعاء - شارع صخر', 'صنعاء', DATE_SUB(NOW(), INTERVAL 65 DAY)),
('IBB-ODAIN', 'فرع إب - شارع العدين', 'إب', DATE_SUB(NOW(), INTERVAL 65 DAY));

INSERT INTO `swg_warehouses` (`wh_key`, `branch_key`, `wh_title`, `modified_at`) VALUES
('WH-SANA-01', 'SANA-SAKHR', 'مستودع صنعاء الرئيسي - شارع صخر', DATE_SUB(NOW(), INTERVAL 65 DAY)),
('WH-IBB-01', 'IBB-ODAIN', 'مستودع فرع إب - شارع العدين', DATE_SUB(NOW(), INTERVAL 65 DAY));

-- 28 Products in YER
-- Edge cases planted:
--   Out of stock: #6 (MacBook Air M3), #21 (Epson Thermal Printer)
--   Low stock:    #3 (Dell XPS 13), #5 (ASUS ROG Strix), #11 (Samsung 990 PRO), #14 (Type-C Charger 65W)
--   Slow-moving:  #26 (Thunderbolt Dock), #27 (Logitech Brio 4K), #28 (DisplayPort Cable) -> zero sales in 60 days
--   NULL cost:    #15 (230W Gaming Charger), #23 (HyperX Cloud II) -> triggers Net Profit Completeness Guard
INSERT INTO `swg_products` (`prod_id`, `sku_code`, `prod_name`, `category_title`, `sell_price_yer`, `cost_price_yer`, `reorder_min`, `active_flag`, `modified_at`) VALUES
(1,  'SWG-LPT-001', 'لابتوب Lenovo ThinkPad X1 Carbon G11',      'لابتوبات الأعمال',     680000.0000, 540000.0000,  3.0000, 1, DATE_SUB(NOW(), INTERVAL 60 DAY)),
(2,  'SWG-LPT-002', 'لابتوب HP EliteBook 840 G10 i7',           'لابتوبات الأعمال',     495000.0000, 390000.0000,  4.0000, 1, DATE_SUB(NOW(), INTERVAL 60 DAY)),
(3,  'SWG-LPT-003', 'لابتوب Dell XPS 13 9320 OLED',             'لابتوبات الأعمال',     720000.0000, 580000.0000,  3.0000, 1, DATE_SUB(NOW(), INTERVAL 58 DAY)),
(4,  'SWG-LPT-004', 'لابتوب Dell Latitude 7430 Core i7',        'لابتوبات الأعمال',     430000.0000, 340000.0000,  3.0000, 1, DATE_SUB(NOW(), INTERVAL 58 DAY)),
(5,  'SWG-LPT-005', 'لابتوب ألعاب ASUS ROG Strix G16 RTX 4060', 'لابتوبات الألعاب',     890000.0000, 730000.0000,  3.0000, 1, DATE_SUB(NOW(), INTERVAL 55 DAY)),
(6,  'SWG-LPT-006', 'لابتوب Apple MacBook Air M3 15-inch',      'لابتوبات الأعمال',     950000.0000, 790000.0000,  2.0000, 1, DATE_SUB(NOW(), INTERVAL 55 DAY)),
(7,  'SWG-LPT-007', 'لابتوب Acer Aspire 5 Core i5 16GB',        'لابتوبات الطلاب',      235000.0000, 185000.0000,  5.0000, 1, DATE_SUB(NOW(), INTERVAL 54 DAY)),
(8,  'SWG-LPT-008', 'لابتوب Lenovo Legion 5 Pro RTX 4070',      'لابتوبات الألعاب',     920000.0000, 760000.0000,  2.0000, 1, DATE_SUB(NOW(), INTERVAL 54 DAY)),
(9,  'SWG-LPT-009', 'لابتوب HP ProBook 450 G10 512GB',          'لابتوبات الأعمال',     310000.0000, 245000.0000,  4.0000, 1, DATE_SUB(NOW(), INTERVAL 52 DAY)),
(10, 'SWG-LPT-010', 'لابتوب Dell Inspiron 15 3520 i5',          'لابتوبات الطلاب',      195000.0000, 152000.0000,  5.0000, 1, DATE_SUB(NOW(), INTERVAL 52 DAY)),
(11, 'SWG-SSD-011', 'قرص تخزين Samsung 990 PRO NVMe 1TB',       'مكونات وذواكر',        58000.0000,  44000.0000,  8.0000, 1, DATE_SUB(NOW(), INTERVAL 50 DAY)),
(12, 'SWG-SSD-012', 'قرص تخزين Kingston NV2 NVMe 512GB',        'مكونات وذواكر',        24500.0000,  18000.0000,  8.0000, 1, DATE_SUB(NOW(), INTERVAL 50 DAY)),
(13, 'SWG-RAM-013', 'ذاكرة Crucial DDR5 16GB 5600MHz',          'مكونات وذواكر',        34000.0000,  25500.0000,  6.0000, 1, DATE_SUB(NOW(), INTERVAL 48 DAY)),
(14, 'SWG-CHG-014', 'شاحن لابتوب أصلي Type-C 65W PD',           'شواحن وإكسسوارات',     18500.0000,  12500.0000, 10.0000, 1, DATE_SUB(NOW(), INTERVAL 48 DAY)),
(15, 'SWG-CHG-015', 'شاحن ألعاب ASUS/Lenovo 230W أصلي',         'شواحن وإكسسوارات',     42000.0000,        NULL,  3.0000, 1, DATE_SUB(NOW(), INTERVAL 45 DAY)),
(16, 'SWG-BAG-016', 'حقيبة ظهر لابتوب مقاومة للماء 16 إنش',     'شواحن وإكسسوارات',     16000.0000,  10500.0000,  8.0000, 1, DATE_SUB(NOW(), INTERVAL 45 DAY)),
(17, 'SWG-CLD-017', 'قاعدة تبريد لابتوب 6 مراوح RGB',           'شواحن وإكسسوارات',     14500.0000,   9500.0000,  5.0000, 1, DATE_SUB(NOW(), INTERVAL 44 DAY)),
(18, 'SWG-MSE-018', 'فأرة لاسلكية Logitech MX Master 3S',       'ملحقات مكتبية',        56000.0000,  43000.0000,  4.0000, 1, DATE_SUB(NOW(), INTERVAL 44 DAY)),
(19, 'SWG-KBD-019', 'لوحة مفاتيح ميكانيكية Keychron K2',        'ملحقات مكتبية',        48000.0000,  36000.0000,  4.0000, 1, DATE_SUB(NOW(), INTERVAL 42 DAY)),
(20, 'SWG-MON-020', 'شاشة Dell 27-inch UltraSharp 2K IPS',      'شاشات وطابعات',       145000.0000, 116000.0000,  3.0000, 1, DATE_SUB(NOW(), INTERVAL 42 DAY)),
(21, 'SWG-PRT-021', 'طابعة فواتير حرارية Epson TM-T88VII 80mm', 'شاشات وطابعات',        68000.0000,  51000.0000,  3.0000, 1, DATE_SUB(NOW(), INTERVAL 40 DAY)),
(22, 'SWG-HUB-022', 'محول USB-C 8-in-1 HDMI 4K + Ethernet',     'شواحن وإكسسوارات',     19500.0000,  13000.0000,  6.0000, 1, DATE_SUB(NOW(), INTERVAL 40 DAY)),
(23, 'SWG-AUD-023', 'سماعة HyperX Cloud II Gaming Headset',     'ملحقات مكتبية',        46000.0000,        NULL,  4.0000, 1, DATE_SUB(NOW(), INTERVAL 38 DAY)),
(24, 'SWG-UPS-024', 'بطارية احتياطية Mini UPS للراوتر والكاشير', 'طاقة وشبكات',          22000.0000,  15500.0000,  5.0000, 1, DATE_SUB(NOW(), INTERVAL 38 DAY)),
(25, 'SWG-NET-025', 'راوتر شبكات أعمال MikroTik hEX S',         'طاقة وشبكات',          49000.0000,  38000.0000,  4.0000, 1, DATE_SUB(NOW(), INTERVAL 35 DAY)),
(26, 'SWG-DOC-026', 'قاعدة توصيل Dell Thunderbolt 4 Dock',      'شواحن وإكسسوارات',    125000.0000,  98000.0000,  2.0000, 1, DATE_SUB(NOW(), INTERVAL 60 DAY)),
(27, 'SWG-CAM-027', 'كاميرا ويب احترافية Logitech Brio 4K',     'ملحقات مكتبية',        82000.0000,  64000.0000,  2.0000, 1, DATE_SUB(NOW(), INTERVAL 60 DAY)),
(28, 'SWG-CBL-028', 'كابل DisplayPort 1.4 مضفر 3 متر',          'شواحن وإكسسوارات',      4500.0000,   2500.0000,  5.0000, 1, DATE_SUB(NOW(), INTERVAL 60 DAY));

-- Multi-Warehouse Stock Balances (WH-SANA-01 & WH-IBB-01)
-- Reserved quantities reflect the pending invoices (#31 and #32) cleanly!
INSERT INTO `swg_stock` (`wh_key`, `prod_id`, `on_hand_qty`, `reserved_qty`, `updated_at`) VALUES
('WH-SANA-01', 1,  8.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 2 DAY)),
('WH-IBB-01',  1,  4.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 4 DAY)),
('WH-SANA-01', 2,  9.0000, 1.0000, DATE_SUB(NOW(), INTERVAL 1 DAY)),
('WH-IBB-01',  2,  5.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 5 DAY)),
('WH-SANA-01', 3,  1.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 3 DAY)), -- Low stock (total avail 1 <= reorder 3)
('WH-IBB-01',  3,  0.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 8 DAY)),
('WH-SANA-01', 4,  7.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 2 DAY)),
('WH-IBB-01',  4,  4.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 6 DAY)),
('WH-SANA-01', 5,  1.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 2 DAY)), -- Low stock (total avail 2 <= reorder 3)
('WH-IBB-01',  5,  1.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 4 DAY)),
('WH-SANA-01', 6,  0.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 1 DAY)), -- Out of stock
('WH-IBB-01',  6,  0.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 3 DAY)),
('WH-SANA-01', 7, 14.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 2 DAY)),
('WH-IBB-01',  7,  9.0000, 1.0000, DATE_SUB(NOW(), INTERVAL 1 DAY)),
('WH-SANA-01', 8,  5.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 3 DAY)),
('WH-IBB-01',  8,  3.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 5 DAY)),
('WH-SANA-01', 9, 10.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 2 DAY)),
('WH-IBB-01',  9,  6.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 4 DAY)),
('WH-SANA-01', 10, 12.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 1 DAY)),
('WH-IBB-01',  10, 8.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 3 DAY)),
('WH-SANA-01', 11, 3.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 1 DAY)), -- Low stock (total avail 5 <= reorder 8)
('WH-IBB-01',  11, 2.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 4 DAY)),
('WH-SANA-01', 12, 18.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 2 DAY)),
('WH-IBB-01',  12, 11.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 6 DAY)),
('WH-SANA-01', 13, 14.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 2 DAY)),
('WH-IBB-01',  13, 8.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 5 DAY)),
('WH-SANA-01', 14, 4.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 1 DAY)), -- Low stock (total avail 6 <= reorder 10)
('WH-IBB-01',  14, 2.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 3 DAY)),
('WH-SANA-01', 15, 6.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 3 DAY)),
('WH-IBB-01',  15, 4.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 6 DAY)),
('WH-SANA-01', 16, 22.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 2 DAY)),
('WH-IBB-01',  16, 15.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 5 DAY)),
('WH-SANA-01', 17, 13.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 4 DAY)),
('WH-IBB-01',  17, 7.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 7 DAY)),
('WH-SANA-01', 18, 9.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 2 DAY)),
('WH-IBB-01',  18, 5.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 5 DAY)),
('WH-SANA-01', 19, 8.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 3 DAY)),
('WH-IBB-01',  19, 4.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 6 DAY)),
('WH-SANA-01', 20, 6.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 2 DAY)),
('WH-IBB-01',  20, 4.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 5 DAY)),
('WH-SANA-01', 21, 0.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 1 DAY)), -- Out of stock
('WH-IBB-01',  21, 0.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 4 DAY)),
('WH-SANA-01', 22, 16.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 2 DAY)),
('WH-IBB-01',  22, 10.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 5 DAY)),
('WH-SANA-01', 23, 7.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 3 DAY)),
('WH-IBB-01',  23, 5.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 6 DAY)),
('WH-SANA-01', 24, 15.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 2 DAY)),
('WH-IBB-01',  24, 9.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 4 DAY)),
('WH-SANA-01', 25, 8.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 3 DAY)),
('WH-IBB-01',  25, 5.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 5 DAY)),
('WH-SANA-01', 26, 6.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 30 DAY)), -- Slow moving #1
('WH-IBB-01',  26, 3.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 30 DAY)),
('WH-SANA-01', 27, 7.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 30 DAY)), -- Slow moving #2
('WH-IBB-01',  27, 4.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 30 DAY)),
('WH-SANA-01', 28, 25.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 30 DAY)), -- Slow moving #3
('WH-IBB-01',  28, 15.0000, 0.0000, DATE_SUB(NOW(), INTERVAL 30 DAY));

-- 20 Yemeni Customers (12 in Sana'a, 8 in Ibb)
INSERT INTO `swg_customers` (`cust_code`, `cust_name`, `phone_num`, `email_text`, `branch_key`, `modified_at`) VALUES
('SWG-CUST-001', 'شركة سبأ لتقنية المعلومات والبرمجيات', '+967771100201', 'procurement@sabatech.ye', 'SANA-SAKHR', DATE_SUB(NOW(), INTERVAL 58 DAY)),
('SWG-CUST-002', 'مكتب الأمل للاستشارات الهندسية', '+967771100202', 'finance@alamal-eng.ye', 'SANA-SAKHR', DATE_SUB(NOW(), INTERVAL 56 DAY)),
('SWG-CUST-003', 'مجموعة هائل للتجارة والتوكيلات - صنعاء', '+967771100203', 'it@hsa-sanaa.ye', 'SANA-SAKHR', DATE_SUB(NOW(), INTERVAL 54 DAY)),
('SWG-CUST-004', 'المهندس عبدالرحمن محمد الحداد', '+967777220304', 'abdulrahman.haddad@mail.ye', 'SANA-SAKHR', DATE_SUB(NOW(), INTERVAL 50 DAY)),
('SWG-CUST-005', 'أكاديمية الرواد للتدريب التقني', '+967771100205', 'admin@rowad-acad.ye', 'SANA-SAKHR', DATE_SUB(NOW(), INTERVAL 48 DAY)),
('SWG-CUST-006', 'الدكتورة سارة يحيى المتوكل', '+967773330106', 'sara.mutawakel@mail.ye', 'SANA-SAKHR', DATE_SUB(NOW(), INTERVAL 46 DAY)),
('SWG-CUST-007', 'مؤسسة النخبة للتصميم والمونتاج', '+967771100207', 'studio@nokhba-ye.com', 'SANA-SAKHR', DATE_SUB(NOW(), INTERVAL 44 DAY)),
('SWG-CUST-008', 'الأستاذ طارق عبدالله الأصبحي', '+967774440108', 'tareq.asbahi@mail.ye', 'SANA-SAKHR', DATE_SUB(NOW(), INTERVAL 40 DAY)),
('SWG-CUST-009', 'عيادات الشفاء التخصصية - حدة', '+967771100209', 'accounts@alshifa-ye.org', 'SANA-SAKHR', DATE_SUB(NOW(), INTERVAL 35 DAY)),
('SWG-CUST-010', 'الأستاذ مازن علي الشامي', '+967775550110', 'mazen.shami@mail.ye', 'SANA-SAKHR', DATE_SUB(NOW(), INTERVAL 30 DAY)),
('SWG-CUST-011', 'شركة يمن كلاود للحلول الرقمية', '+967771100211', 'ops@yemencloud.ye', 'SANA-SAKHR', DATE_SUB(NOW(), INTERVAL 25 DAY)),
('SWG-CUST-012', 'المهندسة ريم نبيل الإرياني', '+967776660112', 'reem.eryani@mail.ye', 'SANA-SAKHR', DATE_SUB(NOW(), INTERVAL 20 DAY)),
('SWG-CUST-013', 'جامعة العلوم والتكنولوجيا - فرع إب', '+967772200313', 'purchasing@ust-ibb.ye', 'IBB-ODAIN', DATE_SUB(NOW(), INTERVAL 55 DAY)),
('SWG-CUST-014', 'مكتب العدين للمحاسبة والتدقيق', '+967772200314', 'info@odain-audit.ye', 'IBB-ODAIN', DATE_SUB(NOW(), INTERVAL 50 DAY)),
('SWG-CUST-015', 'الأستاذ وائل قاسم المعمري', '+967778880115', 'wael.maamari@mail.ye', 'IBB-ODAIN', DATE_SUB(NOW(), INTERVAL 45 DAY)),
('SWG-CUST-016', 'مركز إب الطبي التشخيصي', '+967772200316', 'it@ibb-medical.ye', 'IBB-ODAIN', DATE_SUB(NOW(), INTERVAL 40 DAY)),
('SWG-CUST-017', 'الأستاذ بلال أحمد الشهاري', '+967779990117', 'bilal.shahari@mail.ye', 'IBB-ODAIN', DATE_SUB(NOW(), INTERVAL 35 DAY)),
('SWG-CUST-018', 'شركة المرتفعات الخضراء للمقاولات - إب', '+967772200318', 'contracts@greenhills.ye', 'IBB-ODAIN', DATE_SUB(NOW(), INTERVAL 28 DAY)),
('SWG-CUST-019', 'الأستاذة هدى صالح البعداني', '+967771230119', 'huda.baadani@mail.ye', 'IBB-ODAIN', DATE_SUB(NOW(), INTERVAL 22 DAY)),
('SWG-CUST-020', 'مكتبة المعرفة الحديثة - شارع العدين', '+967772200320', 'sales@almaarifa-ibb.ye', 'IBB-ODAIN', DATE_SUB(NOW(), INTERVAL 15 DAY));

-- ============================================================================
-- 36 SALES INVOICES OVER THE LAST 60 DAYS (Exact DECIMAL(18,4) YER Totals)
-- Period Breakdown:
--   Prior window (days 58..31 ago): #1..#15
--   Current 30d window (days 29..1 ago): #16..#36
-- Status Breakdown:
--   28 Completed (paid in full)
--    4 Partial (corporate receivables)
--    2 Pending / Unpaid (#31, #32 -> match reserved_qty in swg_stock)
--    2 Cancelled (#33, #34)
--    2 Refunded (#35, #36)  -> WAIT: 26 Completed + 4 Partial + 2 Unpaid + 2 Cancelled + 2 Refunded = 36 total!
-- ============================================================================

INSERT INTO `swg_sales`
(`sale_id`, `invoice_no`, `branch_key`, `wh_key`, `cust_code`, `sale_status`, `gross_yer`, `discount_yer`, `tax_yer`, `net_yer`, `paid_yer`, `refunded_yer`, `currency_code`, `sold_at`, `modified_at`)
VALUES
-- Prior 30-day window (1..15)
(1,  'SWG-2026-0001', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-001', 'completed', 1360000.0000,  40000.0000,     0.0000, 1320000.0000, 1320000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 58 DAY), DATE_SUB(NOW(), INTERVAL 58 DAY)),
(2,  'SWG-2026-0002', 'IBB-ODAIN',  'WH-IBB-01',  'SWG-CUST-013', 'completed',  990000.0000,  20000.0000,     0.0000,  970000.0000,  970000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 56 DAY), DATE_SUB(NOW(), INTERVAL 56 DAY)),
(3,  'SWG-2026-0003', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-002', 'completed',  720000.0000,      0.0000,     0.0000,  720000.0000,  720000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 54 DAY), DATE_SUB(NOW(), INTERVAL 54 DAY)),
(4,  'SWG-2026-0004', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-004', 'completed',  251000.0000,   6000.0000,     0.0000,  245000.0000,  245000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 52 DAY), DATE_SUB(NOW(), INTERVAL 52 DAY)),
(5,  'SWG-2026-0005', 'IBB-ODAIN',  'WH-IBB-01',  'SWG-CUST-014', 'completed',  430000.0000,  10000.0000,     0.0000,  420000.0000,  420000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 50 DAY), DATE_SUB(NOW(), INTERVAL 50 DAY)),
(6,  'SWG-2026-0006', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-005', 'completed',  930000.0000,  30000.0000,     0.0000,  900000.0000,  900000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 48 DAY), DATE_SUB(NOW(), INTERVAL 48 DAY)),
(7,  'SWG-2026-0007', 'IBB-ODAIN',  'WH-IBB-01',  'SWG-CUST-015', 'completed',  235000.0000,      0.0000,     0.0000,  235000.0000,  235000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 46 DAY), DATE_SUB(NOW(), INTERVAL 46 DAY)),
(8,  'SWG-2026-0008', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-003', 'partial',   1780000.0000,  50000.0000,     0.0000, 1730000.0000, 1100000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 44 DAY), DATE_SUB(NOW(), INTERVAL 44 DAY)),
(9,  'SWG-2026-0009', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-006', 'completed',  950000.0000,      0.0000,     0.0000,  950000.0000,  950000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 42 DAY), DATE_SUB(NOW(), INTERVAL 42 DAY)),
(10, 'SWG-2026-0010', 'IBB-ODAIN',  'WH-IBB-01',  'SWG-CUST-016', 'completed',  310000.0000,  10000.0000,     0.0000,  300000.0000,  300000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 40 DAY), DATE_SUB(NOW(), INTERVAL 40 DAY)),
(11, 'SWG-2026-0011', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-007', 'completed',  920000.0000,  20000.0000,     0.0000,  900000.0000,  900000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 38 DAY), DATE_SUB(NOW(), INTERVAL 38 DAY)),
(12, 'SWG-2026-0012', 'IBB-ODAIN',  'WH-IBB-01',  'SWG-CUST-017', 'completed',  195000.0000,      0.0000,     0.0000,  195000.0000,  195000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 36 DAY), DATE_SUB(NOW(), INTERVAL 36 DAY)),
(13, 'SWG-2026-0013', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-008', 'completed',  290000.0000,  10000.0000,     0.0000,  280000.0000,  280000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 34 DAY), DATE_SUB(NOW(), INTERVAL 34 DAY)),
(14, 'SWG-2026-0014', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-009', 'completed',  158000.0000,   3000.0000,     0.0000,  155000.0000,  155000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 32 DAY), DATE_SUB(NOW(), INTERVAL 32 DAY)),
(15, 'SWG-2026-0015', 'IBB-ODAIN',  'WH-IBB-01',  'SWG-CUST-018', 'partial',    680000.0000,      0.0000,     0.0000,  680000.0000,  400000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 31 DAY), DATE_SUB(NOW(), INTERVAL 31 DAY)),

-- Current 30-day window (16..36)
(16, 'SWG-2026-0016', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-001', 'completed', 1484500.0000,  34500.0000,     0.0000, 1450000.0000, 1450000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 28 DAY), DATE_SUB(NOW(), INTERVAL 28 DAY)),
(17, 'SWG-2026-0017', 'IBB-ODAIN',  'WH-IBB-01',  'SWG-CUST-013', 'completed',  890000.0000,  15000.0000,     0.0000,  875000.0000,  875000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 26 DAY), DATE_SUB(NOW(), INTERVAL 26 DAY)),
(18, 'SWG-2026-0018', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-010', 'completed',  495000.0000,  10000.0000,     0.0000,  485000.0000,  485000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 24 DAY), DATE_SUB(NOW(), INTERVAL 24 DAY)),
(19, 'SWG-2026-0019', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-011', 'completed', 1360000.0000,  40000.0000,     0.0000, 1320000.0000, 1320000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 22 DAY), DATE_SUB(NOW(), INTERVAL 22 DAY)),
(20, 'SWG-2026-0020', 'IBB-ODAIN',  'WH-IBB-01',  'SWG-CUST-019', 'completed',  253500.0000,   3500.0000,     0.0000,  250000.0000,  250000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 20 DAY), DATE_SUB(NOW(), INTERVAL 20 DAY)),
(21, 'SWG-2026-0021', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-012', 'completed',  950000.0000,  20000.0000,     0.0000,  930000.0000,  930000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 18 DAY), DATE_SUB(NOW(), INTERVAL 18 DAY)),
(22, 'SWG-2026-0022', 'IBB-ODAIN',  'WH-IBB-01',  'SWG-CUST-020', 'completed',  136000.0000,   6000.0000,     0.0000,  130000.0000,  130000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 16 DAY), DATE_SUB(NOW(), INTERVAL 16 DAY)),
(23, 'SWG-2026-0023', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-003', 'completed',  860000.0000,  20000.0000,     0.0000,  840000.0000,  840000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 14 DAY), DATE_SUB(NOW(), INTERVAL 14 DAY)),
(24, 'SWG-2026-0024', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-004', 'completed',  149000.0000,      0.0000,     0.0000,  149000.0000,  149000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 12 DAY), DATE_SUB(NOW(), INTERVAL 12 DAY)),
(25, 'SWG-2026-0025', 'IBB-ODAIN',  'WH-IBB-01',  'SWG-CUST-014', 'completed',  310000.0000,   5000.0000,     0.0000,  305000.0000,  305000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 10 DAY), DATE_SUB(NOW(), INTERVAL 10 DAY)),
(26, 'SWG-2026-0026', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-002', 'partial',    920000.0000,  20000.0000,     0.0000,  900000.0000,  500000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 9 DAY),  DATE_SUB(NOW(), INTERVAL 9 DAY)),
(27, 'SWG-2026-0027', 'IBB-ODAIN',  'WH-IBB-01',  'SWG-CUST-018', 'partial',    430000.0000,  10000.0000,     0.0000,  420000.0000,  220000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 7 DAY),  DATE_SUB(NOW(), INTERVAL 7 DAY)),
-- Invoices with NULL-cost items (#15 & #23) -> Triggers Net Profit Guard
(28, 'SWG-2026-0028', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-007', 'completed',  130000.0000,      0.0000,     0.0000,  130000.0000,  130000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 6 DAY),  DATE_SUB(NOW(), INTERVAL 6 DAY)),
(29, 'SWG-2026-0029', 'IBB-ODAIN',  'WH-IBB-01',  'SWG-CUST-015', 'completed',  241000.0000,   6000.0000,     0.0000,  235000.0000,  235000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 4 DAY),  DATE_SUB(NOW(), INTERVAL 4 DAY)),
(30, 'SWG-2026-0030', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-011', 'completed',  729000.0000,  15000.0000,     0.0000,  714000.0000,  714000.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 2 DAY),  DATE_SUB(NOW(), INTERVAL 2 DAY)),
-- Pending / Unpaid orders (matching reserved stock: prod #2 in WH-SANA-01, prod #7 in WH-IBB-01)
(31, 'SWG-2026-0031', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-009', 'unpaid',     495000.0000,      0.0000,     0.0000,  495000.0000,       0.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 3 DAY),  DATE_SUB(NOW(), INTERVAL 3 DAY)),
(32, 'SWG-2026-0032', 'IBB-ODAIN',  'WH-IBB-01',  'SWG-CUST-016', 'unpaid',     235000.0000,      0.0000,     0.0000,  235000.0000,       0.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 2 DAY),  DATE_SUB(NOW(), INTERVAL 2 DAY)),
-- 2 Cancelled invoices
(33, 'SWG-2026-0033', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-010', 'cancelled',  195000.0000,      0.0000,     0.0000,  195000.0000,       0.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 5 DAY),  DATE_SUB(NOW(), INTERVAL 5 DAY)),
(34, 'SWG-2026-0034', 'IBB-ODAIN',  'WH-IBB-01',  'SWG-CUST-017', 'cancelled',  145000.0000,      0.0000,     0.0000,  145000.0000,       0.0000, 0.0000, 'YER', DATE_SUB(NOW(), INTERVAL 4 DAY),  DATE_SUB(NOW(), INTERVAL 4 DAY)),
-- 2 Refunded invoices
(35, 'SWG-2026-0035', 'SANA-SAKHR', 'WH-SANA-01', 'SWG-CUST-008', 'refunded',    56000.0000,      0.0000,     0.0000,   56000.0000,   56000.0000, 56000.0000, 'YER', DATE_SUB(NOW(), INTERVAL 11 DAY), DATE_SUB(NOW(), INTERVAL 10 DAY)),
(36, 'SWG-2026-0036', 'IBB-ODAIN',  'WH-IBB-01',  'SWG-CUST-020', 'refunded',    48000.0000,      0.0000,     0.0000,   48000.0000,   48000.0000, 48000.0000, 'YER', DATE_SUB(NOW(), INTERVAL 8 DAY),  DATE_SUB(NOW(), INTERVAL 7 DAY));

-- Line items for all 36 invoices (SUM(qty_sold * unit_price_yer) matches gross_yer 100%)
INSERT INTO `swg_sale_items` (`sale_id`, `prod_id`, `qty_sold`, `unit_price_yer`, `line_net_yer`) VALUES
(1,  1, 2.0000, 680000.0000, 1360000.0000),
(2,  2, 2.0000, 495000.0000,  990000.0000),
(3,  3, 1.0000, 720000.0000,  720000.0000),
(4,  7, 1.0000, 235000.0000,  235000.0000),
(4, 16, 1.0000,  16000.0000,   16000.0000),
(5,  4, 1.0000, 430000.0000,  430000.0000),
(6,  9, 3.0000, 310000.0000,  930000.0000),
(7,  7, 1.0000, 235000.0000,  235000.0000),
(8,  5, 2.0000, 890000.0000, 1780000.0000),
(9,  6, 1.0000, 950000.0000,  950000.0000),
(10, 9, 1.0000, 310000.0000,  310000.0000),
(11, 8, 1.0000, 920000.0000,  920000.0000),
(12, 10, 1.0000, 195000.0000, 195000.0000),
(13, 20, 2.0000, 145000.0000, 290000.0000),
(14, 11, 2.0000,  58000.0000, 116000.0000),
(14, 15, 1.0000,  42000.0000,  42000.0000), -- NULL cost item
(15, 1, 1.0000, 680000.0000,  680000.0000),
(16, 1, 2.0000, 680000.0000, 1360000.0000),
(16, 13, 2.0000,  34000.0000,  68000.0000),
(16, 14, 2.0000,  18500.0000,  37000.0000),
(16, 22, 1.0000,  19500.0000,  19500.0000),
(17, 5, 1.0000, 890000.0000,  890000.0000),
(18, 2, 1.0000, 495000.0000,  495000.0000),
(19, 1, 2.0000, 680000.0000, 1360000.0000),
(20, 7, 1.0000, 235000.0000,  235000.0000),
(20, 14, 1.0000,  18500.0000,  18500.0000),
(21, 6, 1.0000, 950000.0000,  950000.0000),
(22, 21, 2.0000,  68000.0000, 136000.0000),
(23, 4, 2.0000, 430000.0000,  860000.0000),
(24, 12, 4.0000,  24500.0000,  98000.0000),
(24, 17, 2.0000,  14500.0000,  29000.0000),
(24, 24, 1.0000,  22000.0000,  22000.0000),
(25, 9, 1.0000, 310000.0000,  310000.0000),
(26, 8, 1.0000, 920000.0000,  920000.0000),
(27, 4, 1.0000, 430000.0000,  430000.0000),
(28, 15, 2.0000,  42000.0000,  84000.0000), -- NULL cost #15
(28, 23, 1.0000,  46000.0000,  46000.0000), -- NULL cost #23
(29, 10, 1.0000, 195000.0000, 195000.0000),
(29, 23, 1.0000,  46000.0000,  46000.0000), -- NULL cost #23
(30, 1, 1.0000, 680000.0000,  680000.0000),
(30, 25, 1.0000, 49000.0000,   49000.0000),
(31, 2, 1.0000, 495000.0000,  495000.0000),
(32, 7, 1.0000, 235000.0000,  235000.0000),
(33, 10, 1.0000, 195000.0000, 195000.0000),
(34, 20, 1.0000, 145000.0000, 145000.0000),
(35, 18, 1.0000,  56000.0000,  56000.0000),
(36, 19, 1.0000,  48000.0000,  48000.0000);
