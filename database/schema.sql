-- =====================================================================
-- Ethiopian Hotel Management System
-- File: database/schema.sql
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
-- Target: MySQL 8.0.16+ / MariaDB 10.2.1+
-- Description: Complete schema. Idempotent — safe to re-run on a fresh DB.
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+03:00';  -- Africa/Addis_Ababa
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- DATABASE
-- ---------------------------------------------------------------------
CREATE DATABASE IF NOT EXISTS `ethio_hms`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `ethio_hms`;

-- =====================================================================
-- 1. IDENTITY & ACCESS
-- =====================================================================

DROP TABLE IF EXISTS `role_permissions`;
DROP TABLE IF EXISTS `permissions`;
DROP TABLE IF EXISTS `staff`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `roles`;

CREATE TABLE `roles` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`        VARCHAR(30)  NOT NULL,
  `name`        VARCHAR(60)  NOT NULL,
  `description` VARCHAR(255) NULL,
  `is_system`   TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `permissions` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`        VARCHAR(60)  NOT NULL,
  `module`      VARCHAR(40)  NOT NULL,
  `action`      VARCHAR(30)  NOT NULL,
  `description` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_perm_code` (`code`),
  KEY `idx_perm_module` (`module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `role_permissions` (
  `role_id`       BIGINT UNSIGNED NOT NULL,
  `permission_id` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`role_id`, `permission_id`),
  KEY `idx_rp_perm` (`permission_id`),
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`)       REFERENCES `roles`(`id`)       ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_rp_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`        VARCHAR(50)  NOT NULL,
  `email`           VARCHAR(120) NULL,
  `password_hash`   VARCHAR(255) NOT NULL,
  `role_id`         BIGINT UNSIGNED NOT NULL,
  `full_name`       VARCHAR(120) NOT NULL,
  `phone`           VARCHAR(20)  NULL,
  `preferred_lang`  CHAR(2)      NOT NULL DEFAULT 'en',
  `is_active`       TINYINT(1)   NOT NULL DEFAULT 1,
  `last_login_at`   DATETIME     NULL,
  `failed_attempts` INT          NOT NULL DEFAULT 0,
  `locked_until`    DATETIME     NULL,
  `created_at`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`      DATETIME     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role`   (`role_id`),
  KEY `idx_users_active` (`is_active`),
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_users_lang` CHECK (`preferred_lang` IN ('en','am','om'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `staff` (
  `id`                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`                 BIGINT UNSIGNED NOT NULL,
  `employee_no`             VARCHAR(30)  NOT NULL,
  `position`                VARCHAR(60)  NULL,
  `hire_date`               DATE         NULL,
  `national_id`             VARCHAR(60)  NULL,
  `emergency_contact_name`  VARCHAR(120) NULL,
  `emergency_contact_phone` VARCHAR(20)  NULL,
  `notes`                   TEXT         NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_staff_user` (`user_id`),
  UNIQUE KEY `uq_staff_emp`  (`employee_no`),
  CONSTRAINT `fk_staff_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 2. SETTINGS
-- =====================================================================

DROP TABLE IF EXISTS `settings`;

CREATE TABLE `settings` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `setting_key`   VARCHAR(60)  NOT NULL,
  `setting_value` TEXT         NULL,
  `setting_type`  VARCHAR(20)  NOT NULL DEFAULT 'string',
  `updated_by`    BIGINT UNSIGNED NULL,
  `updated_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_settings_key` (`setting_key`),
  CONSTRAINT `fk_settings_user` FOREIGN KEY (`updated_by`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 3. HOTEL STRUCTURE
-- =====================================================================

DROP TABLE IF EXISTS `room_amenities`;
DROP TABLE IF EXISTS `room_type_amenities`;
DROP TABLE IF EXISTS `room_type_translations`;
DROP TABLE IF EXISTS `rooms`;
DROP TABLE IF EXISTS `amenities`;
DROP TABLE IF EXISTS `room_types`;
DROP TABLE IF EXISTS `floors`;

CREATE TABLE `floors` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `floor_number` INT          NOT NULL,
  `name`         VARCHAR(60)  NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_floors_number` (`floor_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `room_types` (
  `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`              VARCHAR(30)  NOT NULL,
  `name`              VARCHAR(80)  NOT NULL,
  `description`       TEXT         NULL,
  `base_price`        DECIMAL(12,2) NOT NULL,
  `capacity_adults`   TINYINT UNSIGNED NOT NULL DEFAULT 2,
  `capacity_children` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `is_active`         TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rt_code` (`code`),
  CONSTRAINT `chk_rt_price` CHECK (`base_price` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `room_type_translations` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `room_type_id` BIGINT UNSIGNED NOT NULL,
  `lang`         CHAR(2)      NOT NULL,
  `name`         VARCHAR(80)  NOT NULL,
  `description`  TEXT         NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rtt_type_lang` (`room_type_id`, `lang`),
  CONSTRAINT `fk_rtt_type` FOREIGN KEY (`room_type_id`) REFERENCES `room_types`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_rtt_lang` CHECK (`lang` IN ('en','am','om'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `amenities` (
  `id`   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(30) NOT NULL,
  `name` VARCHAR(80) NOT NULL,
  `icon` VARCHAR(40) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_amen_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `room_type_amenities` (
  `room_type_id` BIGINT UNSIGNED NOT NULL,
  `amenity_id`   BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`room_type_id`, `amenity_id`),
  KEY `idx_rta_amen` (`amenity_id`),
  CONSTRAINT `fk_rta_type` FOREIGN KEY (`room_type_id`) REFERENCES `room_types`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_rta_amen` FOREIGN KEY (`amenity_id`)   REFERENCES `amenities`(`id`)  ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- rooms created here (before room_amenities) — this is the corrected ordering
CREATE TABLE `rooms` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `room_number`         VARCHAR(10)  NOT NULL,
  `floor_id`            BIGINT UNSIGNED NOT NULL,
  `room_type_id`        BIGINT UNSIGNED NOT NULL,
  `status`              VARCHAR(20)  NOT NULL DEFAULT 'available',
  `housekeeping_status` VARCHAR(20)  NOT NULL DEFAULT 'clean',
  `notes`               TEXT         NULL,
  `is_active`           TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rooms_number` (`room_number`),
  KEY `idx_rooms_status` (`status`),
  KEY `idx_rooms_hk`     (`housekeeping_status`),
  KEY `idx_rooms_type`   (`room_type_id`),
  KEY `idx_rooms_floor`  (`floor_id`),
  CONSTRAINT `fk_rooms_floor` FOREIGN KEY (`floor_id`)     REFERENCES `floors`(`id`)     ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_rooms_type`  FOREIGN KEY (`room_type_id`) REFERENCES `room_types`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_rooms_status` CHECK (`status` IN ('available','reserved','occupied','maintenance','out_of_service')),
  CONSTRAINT `chk_rooms_hk`     CHECK (`housekeeping_status` IN ('clean','dirty','cleaning','inspected'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Now safe: rooms + amenities both exist
CREATE TABLE `room_amenities` (
  `room_id`    BIGINT UNSIGNED NOT NULL,
  `amenity_id` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`room_id`, `amenity_id`),
  KEY `idx_ra_amen` (`amenity_id`),
  CONSTRAINT `fk_ra_room` FOREIGN KEY (`room_id`)    REFERENCES `rooms`(`id`)     ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_ra_amen` FOREIGN KEY (`amenity_id`) REFERENCES `amenities`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 4. GUESTS
-- =====================================================================

DROP TABLE IF EXISTS `guests`;

CREATE TABLE `guests` (
  `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `guest_no`          VARCHAR(20)  NOT NULL,
  `given_name`        VARCHAR(80)  NOT NULL,
  `father_name`       VARCHAR(80)  NULL,
  `grandfather_name`  VARCHAR(80)  NULL,
  `family_name`       VARCHAR(80)  NULL,
  `gender`            VARCHAR(15)  NULL,
  `date_of_birth`     DATE         NULL,
  `nationality`       VARCHAR(60)  NULL,
  `country`           VARCHAR(60)  NULL,
  `phone`             VARCHAR(20)  NULL,
  `email`             VARCHAR(120) NULL,
  `region`            VARCHAR(60)  NULL,
  `city`              VARCHAR(60)  NULL,
  `sub_city`          VARCHAR(60)  NULL,
  `woreda`            VARCHAR(60)  NULL,
  `kebele`            VARCHAR(60)  NULL,
  `house_number`      VARCHAR(30)  NULL,
  `address_line`      VARCHAR(255) NULL,
  `id_type`           VARCHAR(30)  NULL,
  `id_number`         VARCHAR(60)  NULL,
  `id_issued_country` VARCHAR(60)  NULL,
  `emergency_name`    VARCHAR(120) NULL,
  `emergency_phone`   VARCHAR(20)  NULL,
  `notes`             TEXT         NULL,
  `created_by`        BIGINT UNSIGNED NULL,
  `created_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`        DATETIME     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_guests_no` (`guest_no`),
  KEY `idx_guests_phone` (`phone`),
  KEY `idx_guests_name`  (`given_name`, `father_name`),
  KEY `idx_guests_email` (`email`),
  CONSTRAINT `fk_guests_user` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_guests_gender` CHECK (`gender` IS NULL OR `gender` IN ('male','female','other','undisclosed')),
  CONSTRAINT `chk_guests_idtype` CHECK (`id_type` IS NULL OR `id_type` IN ('kebele_id','passport','drivers_license','resident_permit','other'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 5. SERVICES
-- =====================================================================

DROP TABLE IF EXISTS `service_translations`;
DROP TABLE IF EXISTS `services`;

CREATE TABLE `services` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`        VARCHAR(30)   NOT NULL,
  `name`        VARCHAR(80)   NOT NULL,
  `description` TEXT          NULL,
  `price`       DECIMAL(12,2) NOT NULL,
  `image_path`  VARCHAR(255)  NULL,
  `image_mime`  VARCHAR(80)   NULL,
  `image_data`  MEDIUMTEXT    NULL,
  `is_active`   TINYINT(1)    NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_services_code` (`code`),
  CONSTRAINT `chk_services_price` CHECK (`price` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `service_translations` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `service_id`  BIGINT UNSIGNED NOT NULL,
  `lang`        CHAR(2)      NOT NULL,
  `name`        VARCHAR(80)  NOT NULL,
  `description` TEXT         NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_st_service_lang` (`service_id`, `lang`),
  CONSTRAINT `fk_st_service` FOREIGN KEY (`service_id`) REFERENCES `services`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_st_lang` CHECK (`lang` IN ('en','am','om'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 6. RESERVATIONS
-- =====================================================================

DROP TABLE IF EXISTS `reservation_services`;
DROP TABLE IF EXISTS `invoices`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `reservations`;

CREATE TABLE `reservations` (
  `id`                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reservation_no`     VARCHAR(20)  NOT NULL,
  `guest_id`           BIGINT UNSIGNED NOT NULL,
  `room_id`            BIGINT UNSIGNED NOT NULL,
  `room_type_id`       BIGINT UNSIGNED NOT NULL,
  `check_in_date`      DATE         NOT NULL,
  `check_out_date`     DATE         NOT NULL,
  `adults`             TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `children`           TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `nights`             SMALLINT UNSIGNED NOT NULL,
  `room_rate`          DECIMAL(12,2) NOT NULL,
  `discount_amount`    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax_percent`        DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
  `service_percent`    DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
  `subtotal`           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax_amount`         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `service_amount`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_amount`       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount`        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `balance_amount`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status`             VARCHAR(20)  NOT NULL DEFAULT 'pending',
  `booking_source`     VARCHAR(30)  NOT NULL DEFAULT 'walk_in',
  `notes`              TEXT         NULL,
  `actual_check_in_at`  DATETIME    NULL,
  `actual_check_out_at` DATETIME    NULL,
  `checked_in_by`      BIGINT UNSIGNED NULL,
  `checked_out_by`     BIGINT UNSIGNED NULL,
  `created_by`         BIGINT UNSIGNED NOT NULL,
  `created_at`         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_res_no` (`reservation_no`),
  KEY `idx_res_room_dates` (`room_id`, `check_in_date`, `check_out_date`),
  KEY `idx_res_status`     (`status`),
  KEY `idx_res_guest`      (`guest_id`),
  KEY `idx_res_checkin`    (`check_in_date`),
  KEY `idx_res_checkout`   (`check_out_date`),
  CONSTRAINT `fk_res_guest`   FOREIGN KEY (`guest_id`)       REFERENCES `guests`(`id`)     ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_res_room`    FOREIGN KEY (`room_id`)        REFERENCES `rooms`(`id`)      ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_res_type`    FOREIGN KEY (`room_type_id`)   REFERENCES `room_types`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_res_ci_user` FOREIGN KEY (`checked_in_by`)  REFERENCES `users`(`id`)      ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_res_co_user` FOREIGN KEY (`checked_out_by`) REFERENCES `users`(`id`)      ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_res_creator` FOREIGN KEY (`created_by`)     REFERENCES `users`(`id`)      ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_res_dates`  CHECK (`check_out_date` > `check_in_date`),
  CONSTRAINT `chk_res_nights` CHECK (`nights` > 0),
  CONSTRAINT `chk_res_status` CHECK (`status` IN ('pending','confirmed','checked_in','checked_out','cancelled','no_show')),
  CONSTRAINT `chk_res_source` CHECK (`booking_source` IN ('walk_in','phone','email','website','travel_agency','online_platform','other'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reservation_services` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reservation_id` BIGINT UNSIGNED NOT NULL,
  `service_id`     BIGINT UNSIGNED NOT NULL,
  `quantity`       DECIMAL(8,2)  NOT NULL DEFAULT 1.00,
  `unit_price`     DECIMAL(12,2) NOT NULL,
  `amount`         DECIMAL(12,2) NOT NULL,
  `service_date`   DATE          NOT NULL,
  `added_by`       BIGINT UNSIGNED NOT NULL,
  `created_at`     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rs_res`     (`reservation_id`),
  KEY `idx_rs_service` (`service_id`),
  CONSTRAINT `fk_rs_res`     FOREIGN KEY (`reservation_id`) REFERENCES `reservations`(`id`) ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT `fk_rs_service` FOREIGN KEY (`service_id`)     REFERENCES `services`(`id`)     ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_rs_user`    FOREIGN KEY (`added_by`)       REFERENCES `users`(`id`)        ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_rs_qty`    CHECK (`quantity` > 0),
  CONSTRAINT `chk_rs_amount` CHECK (`amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 7. PAYMENTS & INVOICES
-- =====================================================================

DROP TABLE IF EXISTS `payment_methods`;

CREATE TABLE `payment_methods` (
  `id`        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`      VARCHAR(30) NOT NULL,
  `name`      VARCHAR(60) NOT NULL,
  `is_active` TINYINT(1)  NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pm_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payments` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payment_no`     VARCHAR(20)  NOT NULL,
  `reservation_id` BIGINT UNSIGNED NOT NULL,
  `amount`         DECIMAL(12,2) NOT NULL,
  `method_id`      BIGINT UNSIGNED NOT NULL,
  `reference`      VARCHAR(80)  NULL,
  `status`         VARCHAR(20)  NOT NULL DEFAULT 'paid',
  `paid_at`        DATETIME     NOT NULL,
  `received_by`    BIGINT UNSIGNED NOT NULL,
  `notes`          VARCHAR(255) NULL,
  `created_at`     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pay_no` (`payment_no`),
  KEY `idx_pay_res`     (`reservation_id`),
  KEY `idx_pay_paid_at` (`paid_at`),
  KEY `idx_pay_method`  (`method_id`),
  CONSTRAINT `fk_pay_res`    FOREIGN KEY (`reservation_id`) REFERENCES `reservations`(`id`)     ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_pay_method` FOREIGN KEY (`method_id`)      REFERENCES `payment_methods`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_pay_user`   FOREIGN KEY (`received_by`)    REFERENCES `users`(`id`)            ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_pay_amount` CHECK (`amount` > 0),
  CONSTRAINT `chk_pay_status` CHECK (`status` IN ('pending','paid','partially_paid','failed','refunded'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `invoices` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_no`      VARCHAR(20)  NOT NULL,
  `reservation_id`  BIGINT UNSIGNED NOT NULL,
  `subtotal`        DECIMAL(12,2) NOT NULL,
  `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax_amount`      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `service_amount`  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_amount`    DECIMAL(12,2) NOT NULL,
  `paid_amount`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `balance_amount`  DECIMAL(12,2) NOT NULL,
  `issued_at`       DATETIME     NOT NULL,
  `issued_by`       BIGINT UNSIGNED NOT NULL,
  `pdf_path`        VARCHAR(255) NULL,
  `notes`           VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inv_no`  (`invoice_no`),
  UNIQUE KEY `uq_inv_res` (`reservation_id`),
  CONSTRAINT `fk_inv_res`  FOREIGN KEY (`reservation_id`) REFERENCES `reservations`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_inv_user` FOREIGN KEY (`issued_by`)      REFERENCES `users`(`id`)        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 8. HOUSEKEEPING & MAINTENANCE
-- =====================================================================

DROP TABLE IF EXISTS `housekeeping_tasks`;
DROP TABLE IF EXISTS `maintenance_reports`;

CREATE TABLE `housekeeping_tasks` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `room_id`      BIGINT UNSIGNED NOT NULL,
  `task_type`    VARCHAR(20)  NOT NULL,
  `status`       VARCHAR(20)  NOT NULL DEFAULT 'pending',
  `assigned_to`  BIGINT UNSIGNED NULL,
  `notes`        VARCHAR(255) NULL,
  `created_by`   BIGINT UNSIGNED NOT NULL,
  `created_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at` DATETIME     NULL,
  PRIMARY KEY (`id`),
  KEY `idx_hk_room_status` (`room_id`, `status`),
  KEY `idx_hk_status`      (`status`),
  KEY `idx_hk_assigned`    (`assigned_to`),
  CONSTRAINT `fk_hk_room`    FOREIGN KEY (`room_id`)     REFERENCES `rooms`(`id`) ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT `fk_hk_user`    FOREIGN KEY (`assigned_to`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_hk_creator` FOREIGN KEY (`created_by`)  REFERENCES `users`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_hk_type`   CHECK (`task_type` IN ('cleaning','inspection','turndown')),
  CONSTRAINT `chk_hk_status` CHECK (`status` IN ('pending','in_progress','done','verified'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `maintenance_reports` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `room_id`     BIGINT UNSIGNED NOT NULL,
  `description` TEXT          NOT NULL,
  `priority`    VARCHAR(10)   NOT NULL DEFAULT 'normal',
  `status`      VARCHAR(20)   NOT NULL DEFAULT 'open',
  `reported_by` BIGINT UNSIGNED NOT NULL,
  `resolved_by` BIGINT UNSIGNED NULL,
  `created_at`  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `resolved_at` DATETIME      NULL,
  PRIMARY KEY (`id`),
  KEY `idx_mr_room`   (`room_id`),
  KEY `idx_mr_status` (`status`),
  CONSTRAINT `fk_mr_room`     FOREIGN KEY (`room_id`)     REFERENCES `rooms`(`id`) ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT `fk_mr_reporter` FOREIGN KEY (`reported_by`) REFERENCES `users`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_mr_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_mr_priority` CHECK (`priority` IN ('low','normal','high','urgent')),
  CONSTRAINT `chk_mr_status`   CHECK (`status` IN ('open','in_progress','resolved','cancelled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 9. NOTIFICATIONS & AUDIT
-- =====================================================================

DROP TABLE IF EXISTS `password_reset_otps`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `audit_logs`;
DROP TABLE IF EXISTS `login_attempts`;

CREATE TABLE `password_reset_otps` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`       BIGINT UNSIGNED NOT NULL,
  `email`         VARCHAR(120)    NOT NULL,
  `otp_hash`      VARCHAR(255)    NOT NULL,
  `expires_at`    DATETIME        NOT NULL,
  `attempts`      INT             NOT NULL DEFAULT 0,
  `used_at`       DATETIME        NULL,
  `ip_address`    VARCHAR(45)     NULL,
  `created_at`    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pro_user_active` (`user_id`, `used_at`, `expires_at`),
  KEY `idx_pro_email` (`email`),
  CONSTRAINT `fk_pro_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notifications` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    BIGINT UNSIGNED NOT NULL,
  `type`       VARCHAR(40) NOT NULL,
  `title_key`  VARCHAR(60) NOT NULL,
  `payload`    JSON        NULL,
  `read_at`    DATETIME    NULL,
  `created_at` TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user_read` (`user_id`, `read_at`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     BIGINT UNSIGNED NULL,
  `action`      VARCHAR(40)  NOT NULL,
  `module`      VARCHAR(40)  NOT NULL,
  `record_id`   BIGINT UNSIGNED NULL,
  `description` VARCHAR(255) NULL,
  `ip_address`  VARCHAR(45)  NULL,
  `user_agent`  VARCHAR(255) NULL,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user`    (`user_id`),
  KEY `idx_audit_module`  (`module`, `record_id`),
  KEY `idx_audit_created` (`created_at`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `login_attempts` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`     VARCHAR(50) NOT NULL,
  `ip_address`   VARCHAR(45) NOT NULL,
  `succeeded`    TINYINT(1)  NOT NULL,
  `attempted_at` TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_la_username_time` (`username`, `attempted_at`),
  KEY `idx_la_ip_time`       (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `room_transfers` (
  `id`             BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `reservation_id` BIGINT(20) UNSIGNED NOT NULL,
  `from_room_id`   BIGINT(20) UNSIGNED NOT NULL,
  `to_room_id`     BIGINT(20) UNSIGNED NOT NULL,
  `from_rate`      DECIMAL(12,2) NOT NULL,
  `to_rate`        DECIMAL(12,2) NOT NULL,
  `price_delta`    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `reason`         VARCHAR(255) NOT NULL,
  `transferred_by` BIGINT(20) UNSIGNED NOT NULL,
  `transferred_at` DATETIME NOT NULL,
  `created_at`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rt_res`  (`reservation_id`),
  KEY `idx_rt_from` (`from_room_id`),
  KEY `idx_rt_to`   (`to_room_id`),
  KEY `idx_rt_at`   (`transferred_at`),
  CONSTRAINT `fk_rt_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rt_from`        FOREIGN KEY (`from_room_id`)   REFERENCES `rooms`(`id`)        ON DELETE RESTRICT,
  CONSTRAINT `fk_rt_to`          FOREIGN KEY (`to_room_id`)     REFERENCES `rooms`(`id`)        ON DELETE RESTRICT,
  CONSTRAINT `fk_rt_user`        FOREIGN KEY (`transferred_by`) REFERENCES `users`(`id`)        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- PASSWORD RESET OTPs (Email OTP flow)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_reset_otps` (
  `id`         BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    BIGINT(20) UNSIGNED NOT NULL,
  `email`      VARCHAR(120) NOT NULL,
  `otp_hash`   VARCHAR(255) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `attempts`   INT(10) UNSIGNED NOT NULL DEFAULT 0,
  `used_at`    DATETIME NULL DEFAULT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_otp_user`    (`user_id`),
  KEY `idx_otp_email`   (`email`),
  KEY `idx_otp_expires` (`expires_at`),
  CONSTRAINT `fk_otp_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- EXTENDED HOTEL SERVICE CONFIGS (Mail/OTP, Payment Accounts, GPS)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `hotel_service_configs` (
  `config_key`   VARCHAR(80)  NOT NULL,
  `config_value` TEXT         NULL,
  `updated_by`   BIGINT UNSIGNED NULL,
  `updated_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`config_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- CUSTOMER PORTAL ACCOUNTS & CUSTOMER EMAIL OTPs
-- ---------------------------------------------------------------------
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- REMOTE ORDERS & LOCATION-BASED DELIVERY (Tulu Bolo / Asgori-Waliso)
-- ---------------------------------------------------------------------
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
  `receipt_mime`      VARCHAR(80)  NULL,
  `receipt_data`      MEDIUMTEXT   NULL,
  `national_id_path`  VARCHAR(255) NULL,
  `national_id_mime`  VARCHAR(80)  NULL,
  `national_id_data`  MEDIUMTEXT   NULL,
  `subtotal`          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `delivery_fee`      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_amount`      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `notes`             TEXT         NULL,
  `status`            ENUM('pending_verification','verified','preparing','out_for_delivery','delivered','rejected','cancelled') NOT NULL DEFAULT 'pending_verification',
  `verified_by`       BIGINT UNSIGNED NULL,
  `verified_at`       DATETIME     NULL,
  `rejection_reason`  VARCHAR(255) NULL,
  `customer_ack_recipient` ENUM('admin','manager','both') NULL,
  `customer_ack_message`   VARCHAR(400) NULL,
  `customer_ack_at`        DATETIME     NULL,
  `created_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_remote_orders_no` (`order_no`),
  KEY `idx_ro_status` (`status`),
  KEY `idx_ro_phone`  (`customer_phone`),
  KEY `idx_ro_created`(`created_at`),
  CONSTRAINT `fk_ro_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- End of schema.sql
-- =====================================================================
