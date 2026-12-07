<?php

declare(strict_types=1);

/**
 * database/phase32_migrate.php
 * =========================================================
 * Idempotent migration for:
 *   - Welabu Hotel, Tulu Bolo town location settings
 *   - hotel_service_configs (email OTP, payment accounts, GPS)
 *   - remote_orders + remote_order_items tables
 *   - remote_orders.view / remote_orders.manage permissions
 *   - Welabu Hotel delivery & catering items in services
 * =========================================================
 */

require_once __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
$db = \App\Core\Database::instance($config['db']);

echo "=== Welabu Hotel (Tulu Bolo) Phase 32 Migration ===\n";

// 1. Create tables
$db->execute("
CREATE TABLE IF NOT EXISTS `hotel_service_configs` (
  `config_key`   VARCHAR(80)  NOT NULL,
  `config_value` TEXT         NULL,
  `updated_by`   BIGINT UNSIGNED NULL,
  `updated_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`config_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
echo "  ✓ hotel_service_configs table ensured\n";

$db->execute("
CREATE TABLE IF NOT EXISTS `customers` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`       VARCHAR(50)  NOT NULL,
  `email`          VARCHAR(120) NOT NULL,
  `phone`          VARCHAR(25)  NOT NULL,
  `full_name`      VARCHAR(120) NOT NULL,
  `password_hash`  VARCHAR(255) NOT NULL,
  `preferred_lang` CHAR(2)      NOT NULL DEFAULT 'en',
  `is_active`      TINYINT(1)   NOT NULL DEFAULT 1,
  `last_login_at`  DATETIME     NULL,
  `created_at`     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customers_username` (`username`),
  UNIQUE KEY `uq_customers_email`    (`email`),
  KEY `idx_customers_phone` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
echo "  ✓ customers table ensured\n";

$db->execute("
CREATE TABLE IF NOT EXISTS `customer_password_reset_otps` (
  `id`          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id` BIGINT(20) UNSIGNED NOT NULL,
  `email`       VARCHAR(120) NOT NULL,
  `otp_hash`    VARCHAR(255) NOT NULL,
  `expires_at`  DATETIME NOT NULL,
  `attempts`    INT(10) UNSIGNED NOT NULL DEFAULT 0,
  `used_at`     DATETIME NULL DEFAULT NULL,
  `ip_address`  VARCHAR(45) NULL DEFAULT NULL,
  `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cotp_cust`    (`customer_id`),
  KEY `idx_cotp_email`   (`email`),
  KEY `idx_cotp_expires` (`expires_at`),
  CONSTRAINT `fk_cotp_cust` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
echo "  ✓ customer_password_reset_otps table ensured\n";

$db->execute("
CREATE TABLE IF NOT EXISTS `remote_orders` (
  `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id`       BIGINT UNSIGNED NULL,
  `order_no`          VARCHAR(32)  NOT NULL,
  `customer_name`     VARCHAR(120) NOT NULL,
  `customer_phone`    VARCHAR(25)  NOT NULL,
  `customer_email`    VARCHAR(120) NULL,
  `service_mode`      ENUM('pickup','tulu_bolo_delivery','corridor_delivery') NOT NULL DEFAULT 'tulu_bolo_delivery',
  `corridor_point`    VARCHAR(80)  NULL,
  `delivery_address`  VARCHAR(255) NULL,
  `customer_lat`      DECIMAL(10,7) NULL,
  `customer_lng`      DECIMAL(10,7) NULL,
  `distance_km`       DECIMAL(8,2)  NULL,
  `delivery_zone`     VARCHAR(80)  NULL,
  `payment_method`    ENUM('cbe','telebirr') NOT NULL,
  `payment_account`   VARCHAR(40)  NOT NULL,
  `payment_reference` VARCHAR(80)  NULL,
  `screenshot_path`   VARCHAR(255) NOT NULL,
  `subtotal`          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `delivery_fee`      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_amount`      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `notes`             TEXT         NULL,
  `status`            ENUM('pending_verification','verified','preparing','out_for_delivery','delivered','rejected','cancelled') NOT NULL DEFAULT 'pending_verification',
  `verified_by`       BIGINT UNSIGNED NULL,
  `verified_at`       DATETIME     NULL,
  `rejection_reason`  VARCHAR(255) NULL,
  `created_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_remote_orders_no` (`order_no`),
  KEY `idx_ro_status` (`status`),
  KEY `idx_ro_phone`  (`customer_phone`),
  KEY `idx_ro_created`(`created_at`),
  CONSTRAINT `fk_ro_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
echo "  ✓ remote_orders table ensured\n";

// Add missing columns on existing remote_orders tables cleanly (single change per ALTER for TiDB compatibility)
foreach ([
    'customer_id'            => 'ADD COLUMN `customer_id` BIGINT UNSIGNED NULL AFTER `id`',
    'receipt_mime'           => 'ADD COLUMN `receipt_mime` VARCHAR(80) NULL AFTER `screenshot_path`',
    'receipt_data'           => 'ADD COLUMN `receipt_data` MEDIUMTEXT NULL AFTER `receipt_mime`',
    'national_id_path'       => 'ADD COLUMN `national_id_path` VARCHAR(255) NULL AFTER `receipt_data`',
    'national_id_mime'       => 'ADD COLUMN `national_id_mime` VARCHAR(80) NULL AFTER `national_id_path`',
    'national_id_data'       => 'ADD COLUMN `national_id_data` MEDIUMTEXT NULL AFTER `national_id_mime`',
    'customer_ack_recipient' => "ADD COLUMN `customer_ack_recipient` ENUM('admin','manager','both') NULL AFTER `rejection_reason`",
    'customer_ack_message'   => 'ADD COLUMN `customer_ack_message` VARCHAR(400) NULL AFTER `customer_ack_recipient`',
    'customer_ack_at'        => 'ADD COLUMN `customer_ack_at` DATETIME NULL AFTER `customer_ack_message`',
] as $colName => $alterSql) {
    $colExists = (int) $db->fetchValue(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'remote_orders\' AND COLUMN_NAME = ?',
        [$colName],
        0
    );
    if ($colExists === 0) {
        $db->execute('ALTER TABLE `remote_orders` ' . $alterSql);
        echo "  ✓ Added {$colName} column to remote_orders\n";
    }
}

foreach ([
    'image_path' => 'ADD COLUMN `image_path` VARCHAR(255) NULL AFTER `price`',
    'image_mime' => 'ADD COLUMN `image_mime` VARCHAR(80) NULL AFTER `image_path`',
    'image_data' => 'ADD COLUMN `image_data` MEDIUMTEXT NULL AFTER `image_mime`',
] as $svcCol => $svcAlterSql) {
    $svcColExists = (int) $db->fetchValue(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'services\' AND COLUMN_NAME = ?',
        [$svcCol],
        0
    );
    if ($svcColExists === 0) {
        $db->execute('ALTER TABLE `services` ' . $svcAlterSql);
        echo "  ✓ Added {$svcCol} column to services\n";
    }
}

$db->execute("
CREATE TABLE IF NOT EXISTS `remote_order_items` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `remote_order_id` BIGINT UNSIGNED NOT NULL,
  `service_id`      BIGINT UNSIGNED NULL,
  `item_name`       VARCHAR(120) NOT NULL,
  `unit_price`      DECIMAL(12,2) NOT NULL,
  `quantity`        INT UNSIGNED NOT NULL DEFAULT 1,
  `line_total`      DECIMAL(12,2) NOT NULL,
  `created_at`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_roi_order` (`remote_order_id`),
  CONSTRAINT `fk_roi_order`   FOREIGN KEY (`remote_order_id`) REFERENCES `remote_orders`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_roi_service` FOREIGN KEY (`service_id`)      REFERENCES `services`(`id`)      ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
echo "  ✓ remote_order_items table ensured\n";

// 2. Update settings for Welabu Motel in Tulu Bolo (keeping exact 19 rows!)
$hotelSettings = [
    'hotel.name'    => 'Welabu Motel',
    'hotel.address' => 'Tulu Bolo Town, Addis-Jimma Main Road (Between Asgori & Waliso)',
    'hotel.region'  => 'Oromia (South West Shewa)',
    'hotel.city'    => 'Tulu Bolo',
    'hotel.phone'   => '+251 93 090 9214',
    'hotel.email'   => 'info@welabuhotel.et',
    'hotel.license' => 'OR-TB-HTL-2024-001',
];
foreach ($hotelSettings as $k => $v) {
    $db->execute('UPDATE settings SET setting_value = ? WHERE setting_key = ?', [$v, $k]);
}
echo "  ✓ Hotel location updated to Welabu Motel, Tulu Bolo\n";

// 3. Seed hotel_service_configs (insert ignore so existing admin values aren't wiped)
$serviceConfigs = [
    'hotel.lat'               => '8.6667',
    'hotel.lng'               => '38.2167',
    'payment.cbe_account'     => '1000371325836',
    'payment.telebirr_number' => '0930909214',
    'delivery.tulu_bolo_fee'  => '50.00',
    'delivery.corridor_fee'   => '150.00',
    'mail.driver'             => 'log',
    'mail.from_address'       => 'noreply@welabuhotel.et',
    'mail.from_name'          => 'Welabu Motel',
    'mail.brevo_api_key'      => '',
    'mail.webhook_url'        => '',
    'mail.smtp_host'          => 'smtp.gmail.com',
    'mail.smtp_port'          => '587',
    'mail.smtp_username'      => '',
    'mail.smtp_password'      => '',
    'mail.smtp_encryption'    => 'tls',
];
foreach ($serviceConfigs as $k => $v) {
    $db->execute(
        'INSERT IGNORE INTO hotel_service_configs (config_key, config_value) VALUES (?, ?)',
        [$k, $v]
    );
}
echo "  ✓ hotel_service_configs defaults seeded (CBE=1000371325836, Telebirr=0930909214)\n";

// 4. Permissions & Role assignments
$db->execute("
INSERT IGNORE INTO permissions (code, module, action, description) VALUES
  ('remote_orders.view',   'remote_orders', 'view',   'View online remote orders and payment screenshots'),
  ('remote_orders.manage', 'remote_orders', 'manage', 'Verify payment screenshots and update delivery status')
");
$db->execute("
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
  FROM roles r, permissions p
 WHERE r.code IN ('admin', 'manager', 'receptionist', 'accountant')
   AND p.code IN ('remote_orders.view', 'remote_orders.manage')
");
$db->execute("
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
  FROM roles r, permissions p
 WHERE r.code = 'housekeeping'
   AND p.code = 'remote_orders.view'
");
echo "  ✓ remote_orders permissions granted\n";

// 5. Add Welabu Hotel Tulu Bolo delivery/dining items
$newServices = [
    ['TIBS',    'Welabu Special Tibs & Injera', 'Hot sizzling beef tibs with fresh injera for dine-in or delivery', 480.00],
    ['FIRFIR',  'Special Firfir & Buna Ceremony', 'Traditional spiced firfir with Ethiopian coffee service', 260.00],
    ['DORO',    'Doro Wat Family Platter', 'Traditional Ethiopian chicken stew platter (serves 2-3)', 950.00],
    ['MEALBOX', 'Executive Delivery Lunch Box', 'Freshly packed hot meal, salad, juice & water (Tulu Bolo / Asgori-Waliso)', 380.00],
];
foreach ($newServices as [$code, $name, $desc, $price]) {
    $db->execute(
        'INSERT INTO services (code, name, description, price, is_active)
         VALUES (?, ?, ?, ?, 1)
         ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), price = VALUES(price)',
        [$code, $name, $desc, $price]
    );
}
echo "  ✓ Welabu delivery/dining services seeded\n";

// 6. Seed demo Customer account for unified /login selector
$custHash = '$2y$11$TwjbljuREMnvBtcz3PXFo.08DOrokaH1MrCcSkNpE1HNt7yjHFAsy'; // Customer@1234
$db->execute(
    'INSERT IGNORE INTO customers (username, email, phone, full_name, password_hash, preferred_lang, is_active)
     VALUES (?, ?, ?, ?, ?, ?, 1)',
    ['customer', 'customer@welabuhotel.et', '+251930909215', 'Welabu Customer', $custHash, 'en']
);
echo "  ✓ Default Customer account ensured (username: customer)\n";

// 7. Ensure upload directory exists for payment screenshots
$uploadDir = dirname(__DIR__) . '/storage/uploads/payment_screenshots';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0775, true);
}
echo "  ✓ Upload directory ready: {$uploadDir}\n";
echo "Migration completed cleanly.\n";
