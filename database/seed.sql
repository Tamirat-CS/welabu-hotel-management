-- =====================================================================
-- Ethiopian Hotel Management System
-- File: database/seed.sql
-- Purpose: Demo/development seed data. Fictional data only.
-- Target: Run AFTER schema.sql. Requires ethio_hms database.
-- Note: Idempotent — safe to re-run. Uses INSERT ... ON DUPLICATE KEY.
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+03:00';

USE `ethio_hms`;

-- =====================================================================
-- 1. ROLES (5 system roles)
-- =====================================================================

INSERT INTO `roles` (`code`, `name`, `description`, `is_system`) VALUES
  ('admin',        'Administrator',     'Full system access',                                1),
  ('manager',      'Manager',           'Operations, rooms, reports',                        1),
  ('receptionist', 'Receptionist',      'Front desk, guests, reservations, check-in/out',    1),
  ('accountant',   'Accountant',        'Payments, invoices, financial reports',             1),
  ('housekeeping', 'Housekeeping',      'Room cleaning and maintenance status',              1)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `description` = VALUES(`description`);

-- =====================================================================
-- 2. PERMISSIONS (~40 granular capabilities)
-- =====================================================================
-- Format: module.action  (checked by can('module.action'))

INSERT INTO `permissions` (`code`, `module`, `action`, `description`) VALUES
  -- Settings
  ('settings.view',        'settings', 'view',    'View hotel settings'),
  ('settings.update',      'settings', 'update',  'Update hotel settings'),

  -- Users & roles
  ('users.view',           'users', 'view',    'View users'),
  ('users.create',         'users', 'create',  'Create users'),
  ('users.update',         'users', 'update',  'Update users'),
  ('users.delete',         'users', 'delete',  'Delete users'),

  -- Rooms & structure
  ('rooms.view',           'rooms', 'view',    'View rooms'),
  ('rooms.create',         'rooms', 'create',  'Create rooms'),
  ('rooms.update',         'rooms', 'update',  'Update rooms'),
  ('rooms.delete',         'rooms', 'delete',  'Delete rooms'),
  ('room_types.view',      'room_types', 'view',    'View room types'),
  ('room_types.create',    'room_types', 'create',  'Create room types'),
  ('room_types.update',    'room_types', 'update',  'Update room types'),
  ('room_types.delete',    'room_types', 'delete',  'Delete room types'),
  ('floors.view',          'floors', 'view',    'View floors'),
  ('floors.manage',        'floors', 'manage',  'Manage floors'),
  ('amenities.view',       'amenities', 'view',  'View amenities'),
  ('amenities.manage',     'amenities', 'manage', 'Manage amenities'),

  -- Guests
  ('guests.view',          'guests', 'view',    'View guests'),
  ('guests.create',        'guests', 'create',  'Register guests'),
  ('guests.update',        'guests', 'update',  'Update guest info'),
  ('guests.delete',        'guests', 'delete',  'Delete guests'),

  -- Reservations
  ('reservations.view',    'reservations', 'view',    'View reservations'),
  ('reservations.create',  'reservations', 'create',  'Create reservations'),
  ('reservations.update',  'reservations', 'update',  'Update reservations'),
  ('reservations.cancel',  'reservations', 'cancel',  'Cancel reservations'),
  ('reservations.checkin', 'reservations', 'checkin', 'Perform check-in'),
  ('reservations.checkout','reservations', 'checkout','Perform check-out'),

  -- Services
  ('services.view',        'services', 'view',    'View services'),
  ('services.manage',      'services', 'manage',  'Manage services'),
  ('services.attach',      'services', 'attach',  'Attach services to reservations'),

  -- Payments & invoices
  ('payments.view',        'payments', 'view',    'View payments'),
  ('payments.create',      'payments', 'create',  'Record payments'),
  ('payments.refund',      'payments', 'refund',  'Issue refunds'),
  ('invoices.view',        'invoices', 'view',    'View invoices'),
  ('invoices.generate',    'invoices', 'generate','Generate invoices'),

  -- Housekeeping & maintenance
  ('housekeeping.view',    'housekeeping', 'view',    'View housekeeping board'),
  ('housekeeping.update',  'housekeeping', 'update',  'Update cleaning status'),
  ('housekeeping.inspect', 'housekeeping', 'inspect', 'Approve or reject cleaned rooms'),
  ('maintenance.view',     'maintenance', 'view',     'View maintenance reports'),
  ('maintenance.create',   'maintenance', 'create',   'Report maintenance'),
  ('maintenance.resolve',  'maintenance', 'resolve',  'Resolve maintenance'),

  -- Reports
  ('reports.view',         'reports', 'view',    'View operational reports'),
  ('reports.financial',    'reports', 'financial', 'View financial reports'),

  -- Remote Orders & Delivery
  ('remote_orders.view',   'remote_orders', 'view',   'View online remote orders and payment screenshots'),
  ('remote_orders.manage', 'remote_orders', 'manage', 'Verify payment screenshots and update delivery status'),

  -- Roles & Audit
  ('roles.view',           'roles', 'view',    'View roles and permission matrix'),
  ('roles.manage',         'roles', 'manage',  'Edit role permission assignments'),
  ('audit.view',           'audit', 'view',    'View audit logs')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `action` = VALUES(`action`), `description` = VALUES(`description`);

-- =====================================================================
-- 3. ROLE-PERMISSION MAPPINGS (per Phase 1 matrix)
-- =====================================================================

-- Administrator: everything
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.code = 'admin'
ON DUPLICATE KEY UPDATE `role_id` = `role_id`;

-- Manager: view/edit hotel structure, guests, reservations (no payments.create, no users, no audit)
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
JOIN `permissions` p ON p.code IN (
  'settings.view',
  'rooms.view','rooms.create','rooms.update',
  'room_types.view','room_types.create','room_types.update',
  'floors.view','amenities.view',
  'guests.view','guests.create','guests.update',
  'reservations.view','reservations.create','reservations.update','reservations.cancel',
  'services.view','services.attach',
  'payments.view','invoices.view',
  'housekeeping.view','housekeeping.inspect','maintenance.view','maintenance.create',
  'remote_orders.view','remote_orders.manage',
  'reports.view','reports.financial',
  'audit.view'
)
WHERE r.code = 'manager'
ON DUPLICATE KEY UPDATE `role_id` = `role_id`;

-- Receptionist: front desk operations
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
JOIN `permissions` p ON p.code IN (
  'rooms.view','room_types.view','floors.view','amenities.view',
  'guests.view','guests.create','guests.update',
  'reservations.view','reservations.create','reservations.update','reservations.cancel',
  'reservations.checkin','reservations.checkout',
  'services.view','services.attach',
  'payments.view','payments.create',
  'invoices.view','invoices.generate',
  'remote_orders.view','remote_orders.manage',
  'housekeeping.view','maintenance.view','maintenance.create'
)
WHERE r.code = 'receptionist'
ON DUPLICATE KEY UPDATE `role_id` = `role_id`;

-- Accountant: money & reports
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
JOIN `permissions` p ON p.code IN (
  'settings.view',
  'guests.view',
  'reservations.view',
  'services.view',
  'payments.view','payments.create','payments.refund',
  'invoices.view','invoices.generate',
  'remote_orders.view','remote_orders.manage',
  'reports.view','reports.financial',
  'audit.view'
)
WHERE r.code = 'accountant'
ON DUPLICATE KEY UPDATE `role_id` = `role_id`;

-- Housekeeping: room state, maintenance + incoming service/order visibility
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
JOIN `permissions` p ON p.code IN (
  'rooms.view','rooms.update',
  'room_types.view','floors.view','amenities.view',
  'housekeeping.view','housekeeping.update',
  'maintenance.view','maintenance.create',
  'remote_orders.view'
)
WHERE r.code = 'housekeeping'
ON DUPLICATE KEY UPDATE `role_id` = `role_id`;

-- =====================================================================
-- 4. DEMO USERS
-- =====================================================================
-- Password for ALL demo accounts: ChangeMe!2025
-- bcrypt hash generated with: password_hash('ChangeMe!2025', PASSWORD_BCRYPT, ['cost' => 10])
-- NOTE: Change all passwords immediately in production.

INSERT INTO `users` (`username`, `email`, `password_hash`, `role_id`, `full_name`, `phone`, `preferred_lang`, `is_active`)
SELECT 'admin', 'admin@abayhorizon.et', '$2y$10$CQQi2.f1vJt4rsEZ8UZ0rOFGZG2iIvTQgFd1m2pfCtvecDoluSRCu', r.id, 'System Administrator', '+251911000001', 'en', 1
FROM `roles` r WHERE r.code = 'admin'
ON DUPLICATE KEY UPDATE `full_name` = VALUES(`full_name`), `password_hash` = VALUES(`password_hash`);

INSERT INTO `users` (`username`, `email`, `password_hash`, `role_id`, `full_name`, `phone`, `preferred_lang`, `is_active`)
SELECT 'manager', 'manager@abayhorizon.et', '$2y$10$CQQi2.f1vJt4rsEZ8UZ0rOFGZG2iIvTQgFd1m2pfCtvecDoluSRCu', r.id, 'Hanna Tesfaye', '+251911000002', 'am', 1
FROM `roles` r WHERE r.code = 'manager'
ON DUPLICATE KEY UPDATE `full_name` = VALUES(`full_name`), `password_hash` = VALUES(`password_hash`);

INSERT INTO `users` (`username`, `email`, `password_hash`, `role_id`, `full_name`, `phone`, `preferred_lang`, `is_active`)
SELECT 'reception', 'reception@abayhorizon.et', '$2y$10$CQQi2.f1vJt4rsEZ8UZ0rOFGZG2iIvTQgFd1m2pfCtvecDoluSRCu', r.id, 'Dawit Bekele', '+251911000003', 'am', 1
FROM `roles` r WHERE r.code = 'receptionist'
ON DUPLICATE KEY UPDATE `full_name` = VALUES(`full_name`), `password_hash` = VALUES(`password_hash`);

INSERT INTO `users` (`username`, `email`, `password_hash`, `role_id`, `full_name`, `phone`, `preferred_lang`, `is_active`)
SELECT 'accountant', 'accounting@abayhorizon.et', '$2y$10$CQQi2.f1vJt4rsEZ8UZ0rOFGZG2iIvTQgFd1m2pfCtvecDoluSRCu', r.id, 'Selam Girma', '+251911000004', 'en', 1
FROM `roles` r WHERE r.code = 'accountant'
ON DUPLICATE KEY UPDATE `full_name` = VALUES(`full_name`), `password_hash` = VALUES(`password_hash`);

INSERT INTO `users` (`username`, `email`, `password_hash`, `role_id`, `full_name`, `phone`, `preferred_lang`, `is_active`)
SELECT 'hk_staff', 'hk@abayhorizon.et', '$2y$10$CQQi2.f1vJt4rsEZ8UZ0rOFGZG2iIvTQgFd1m2pfCtvecDoluSRCu', r.id, 'Marta Alemu', '+251911000005', 'om', 1
FROM `roles` r WHERE r.code = 'housekeeping'
ON DUPLICATE KEY UPDATE `full_name` = VALUES(`full_name`), `password_hash` = VALUES(`password_hash`);

-- =====================================================================
-- 5. STAFF (link user accounts to HR records)
-- =====================================================================

INSERT INTO `staff` (`user_id`, `employee_no`, `position`, `hire_date`)
SELECT u.id, 'EMP-0001', 'System Administrator', '2024-01-01'
FROM `users` u WHERE u.username = 'admin'
ON DUPLICATE KEY UPDATE `position` = VALUES(`position`);

INSERT INTO `staff` (`user_id`, `employee_no`, `position`, `hire_date`)
SELECT u.id, 'EMP-0002', 'Hotel Manager', '2024-02-01'
FROM `users` u WHERE u.username = 'manager'
ON DUPLICATE KEY UPDATE `position` = VALUES(`position`);

INSERT INTO `staff` (`user_id`, `employee_no`, `position`, `hire_date`)
SELECT u.id, 'EMP-0003', 'Front Desk Receptionist', '2024-03-15'
FROM `users` u WHERE u.username = 'reception'
ON DUPLICATE KEY UPDATE `position` = VALUES(`position`);

INSERT INTO `staff` (`user_id`, `employee_no`, `position`, `hire_date`)
SELECT u.id, 'EMP-0004', 'Accountant', '2024-04-01'
FROM `users` u WHERE u.username = 'accountant'
ON DUPLICATE KEY UPDATE `position` = VALUES(`position`);

INSERT INTO `staff` (`user_id`, `employee_no`, `position`, `hire_date`)
SELECT u.id, 'EMP-0005', 'Housekeeping Staff', '2024-05-01'
FROM `users` u WHERE u.username = 'hk_staff'
ON DUPLICATE KEY UPDATE `position` = VALUES(`position`);

-- =====================================================================
-- 6. SETTINGS (hotel identity & business rules)
-- =====================================================================

INSERT INTO `settings` (`setting_key`, `setting_value`, `setting_type`) VALUES
  ('hotel.name',           'Welabu Motel',                                                    'string'),
  ('hotel.logo',           '',                                                                'string'),
  ('hotel.address',        'Tulu Bolo Town, Addis-Jimma Main Road (Between Asgori & Waliso)','string'),
  ('hotel.region',         'Oromia (South West Shewa)',                                       'string'),
  ('hotel.city',           'Tulu Bolo',                                                       'string'),
  ('hotel.phone',          '+251 93 090 9214',                                                'string'),
  ('hotel.email',          'info@welabuhotel.et',                                             'string'),
  ('hotel.tin',            '0001234567',                                                      'string'),
  ('hotel.license',        'OR-TB-HTL-2024-001',                                              'string'),
  ('currency.code',        'ETB',                                                             'string'),
  ('currency.symbol',      'ETB',                                                             'string'),
  ('tax.vat_percent',      '15.00',                                                           'decimal'),
  ('tax.service_percent',  '10.00',                                                           'decimal'),
  ('checkin.time',         '14:00',                                                           'string'),
  ('checkout.time',        '12:00',                                                           'string'),
  ('reservation.prefix',   'RES-',                                                            'string'),
  ('invoice.prefix',       'INV-',                                                            'string'),
  ('payment.prefix',       'PAY-',                                                            'string'),
  ('guest.prefix',         'G-',                                                              'string')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);

INSERT INTO `hotel_service_configs` (`config_key`, `config_value`) VALUES
  ('hotel.lat',              '8.6667'),
  ('hotel.lng',              '38.2167'),
  ('payment.cbe_account',    '1000371325836'),
  ('payment.telebirr_number','0930909214'),
  ('delivery.tulu_bolo_fee', '50.00'),
  ('delivery.corridor_fee',  '150.00'),
  ('mail.driver',            'log'),
  ('mail.from_address',      'noreply@welabuhotel.et'),
  ('mail.from_name',         'Welabu Motel'),
  ('mail.brevo_api_key',     ''),
  ('mail.webhook_url',       ''),
  ('mail.smtp_host',         'smtp.gmail.com'),
  ('mail.smtp_port',         '587'),
  ('mail.smtp_username',     ''),
  ('mail.smtp_password',     ''),
  ('mail.smtp_encryption',   'tls')
ON DUPLICATE KEY UPDATE `config_value` = VALUES(`config_value`);

-- =====================================================================
-- 7. FLOORS (4 floors)
-- =====================================================================

INSERT INTO `floors` (`floor_number`, `name`) VALUES
  (1, 'First Floor'),
  (2, 'Second Floor'),
  (3, 'Third Floor'),
  (4, 'Fourth Floor')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- =====================================================================
-- 8. ROOM TYPES (6 types, realistic Ethiopian hotel pricing in ETB)
-- =====================================================================

INSERT INTO `room_types` (`code`, `name`, `description`, `base_price`, `capacity_adults`, `capacity_children`, `is_active`) VALUES
  ('STD',  'Standard',  'Comfortable standard room with city view',               1800.00, 2, 1, 1),
  ('DBL',  'Double',    'Double room with one queen bed',                          2200.00, 2, 1, 1),
  ('TWN',  'Twin',      'Twin room with two single beds',                          2200.00, 2, 1, 1),
  ('DLX',  'Deluxe',    'Spacious deluxe room with premium amenities',             3200.00, 2, 2, 1),
  ('FAM',  'Family',    'Family room suitable for up to 4 guests',                 3800.00, 4, 2, 1),
  ('STE',  'Suite',     'Executive suite with separate living area',               5500.00, 2, 2, 1)
ON DUPLICATE KEY UPDATE `base_price` = VALUES(`base_price`), `name` = VALUES(`name`);

-- Room type translations (EN already in room_types.name; add AM and OM)
INSERT INTO `room_type_translations` (`room_type_id`, `lang`, `name`, `description`)
SELECT rt.id, 'am', 'መደበኛ', 'ምቹ መደበኛ ክፍል ከከተማ እይታ ጋር' FROM `room_types` rt WHERE rt.code = 'STD'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `room_type_translations` (`room_type_id`, `lang`, `name`, `description`)
SELECT rt.id, 'om', 'Idilee', 'Kutaa idilee mijataa fi mul''ata magaalaa' FROM `room_types` rt WHERE rt.code = 'STD'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `room_type_translations` (`room_type_id`, `lang`, `name`, `description`)
SELECT rt.id, 'am', 'ድርብ', 'ድርብ ክፍል አንድ ንግስት አልጋ' FROM `room_types` rt WHERE rt.code = 'DBL'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `room_type_translations` (`room_type_id`, `lang`, `name`, `description`)
SELECT rt.id, 'om', 'Lamee', 'Kutaa lamee siree tokko' FROM `room_types` rt WHERE rt.code = 'DBL'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `room_type_translations` (`room_type_id`, `lang`, `name`, `description`)
SELECT rt.id, 'am', 'ሁለት አልጋ', 'ሁለት ነጠላ አልጋ ያለው ክፍል' FROM `room_types` rt WHERE rt.code = 'TWN'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `room_type_translations` (`room_type_id`, `lang`, `name`, `description`)
SELECT rt.id, 'om', 'Lama siree', 'Kutaa siree lama qabu' FROM `room_types` rt WHERE rt.code = 'TWN'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `room_type_translations` (`room_type_id`, `lang`, `name`, `description`)
SELECT rt.id, 'am', 'ዴሉክስ', 'ሰፊ ዴሉክስ ክፍል ከፍተኛ አገልግሎት' FROM `room_types` rt WHERE rt.code = 'DLX'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `room_type_translations` (`room_type_id`, `lang`, `name`, `description`)
SELECT rt.id, 'om', 'Deeluxii', 'Kutaa bal''aa tajaajila olaanaa' FROM `room_types` rt WHERE rt.code = 'DLX'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `room_type_translations` (`room_type_id`, `lang`, `name`, `description`)
SELECT rt.id, 'am', 'የቤተሰብ', 'እስከ 4 እንግዶች የሚይዝ የቤተሰብ ክፍል' FROM `room_types` rt WHERE rt.code = 'FAM'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `room_type_translations` (`room_type_id`, `lang`, `name`, `description`)
SELECT rt.id, 'om', 'Maatii', 'Kutaa maatii hanga keessummeessaa 4' FROM `room_types` rt WHERE rt.code = 'FAM'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `room_type_translations` (`room_type_id`, `lang`, `name`, `description`)
SELECT rt.id, 'am', 'ስዊት', 'የተለየ የመኖሪያ ክፍል ያለው ስዊት' FROM `room_types` rt WHERE rt.code = 'STE'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `room_type_translations` (`room_type_id`, `lang`, `name`, `description`)
SELECT rt.id, 'om', 'Suutii', 'Suutii bakka jireenyaa adda qabu' FROM `room_types` rt WHERE rt.code = 'STE'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- =====================================================================
-- 9. AMENITIES (10)
-- =====================================================================

INSERT INTO `amenities` (`code`, `name`, `icon`) VALUES
  ('WIFI',     'Free Wi-Fi',         'bi-wifi'),
  ('AC',       'Air Conditioning',   'bi-snow'),
  ('TV',       'Flat-screen TV',     'bi-tv'),
  ('MINIBAR',  'Minibar',            'bi-cup-straw'),
  ('SAFE',     'In-room Safe',       'bi-safe'),
  ('BALCONY',  'Balcony',            'bi-tree'),
  ('BATHTUB',  'Bathtub',            'bi-droplet'),
  ('DESK',     'Work Desk',          'bi-laptop'),
  ('CITYVIEW', 'City View',          'bi-buildings'),
  ('BREAKFAST','Breakfast Included', 'bi-egg-fried')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `icon` = VALUES(`icon`);

-- Map amenities to room types (Wi-Fi + TV in all, deluxe+ extras)
INSERT INTO `room_type_amenities` (`room_type_id`, `amenity_id`)
SELECT rt.id, a.id FROM `room_types` rt CROSS JOIN `amenities` a
WHERE a.code IN ('WIFI','TV','AC','BREAKFAST')
ON DUPLICATE KEY UPDATE `room_type_id` = `room_type_id`;

INSERT INTO `room_type_amenities` (`room_type_id`, `amenity_id`)
SELECT rt.id, a.id FROM `room_types` rt CROSS JOIN `amenities` a
WHERE rt.code = 'DLX' AND a.code IN ('MINIBAR','SAFE','DESK','CITYVIEW')
ON DUPLICATE KEY UPDATE `room_type_id` = `room_type_id`;

INSERT INTO `room_type_amenities` (`room_type_id`, `amenity_id`)
SELECT rt.id, a.id FROM `room_types` rt CROSS JOIN `amenities` a
WHERE rt.code = 'STE' AND a.code IN ('MINIBAR','SAFE','DESK','CITYVIEW','BALCONY','BATHTUB')
ON DUPLICATE KEY UPDATE `room_type_id` = `room_type_id`;

-- =====================================================================
-- 10. ROOMS (20 rooms across 4 floors)
-- =====================================================================

-- Floor 1: rooms 101-105
INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '101', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 1 AND rt.code = 'STD'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '102', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 1 AND rt.code = 'STD'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '103', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 1 AND rt.code = 'DBL'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '104', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 1 AND rt.code = 'TWN'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '105', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 1 AND rt.code = 'FAM'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

-- Floor 2: rooms 201-205
INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '201', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 2 AND rt.code = 'STD'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '202', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 2 AND rt.code = 'DBL'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '203', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 2 AND rt.code = 'DLX'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '204', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 2 AND rt.code = 'DLX'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '205', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 2 AND rt.code = 'TWN'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

-- Floor 3: rooms 301-305
INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '301', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 3 AND rt.code = 'DBL'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '302', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 3 AND rt.code = 'DLX'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '303', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 3 AND rt.code = 'DLX'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '304', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 3 AND rt.code = 'FAM'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '305', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 3 AND rt.code = 'STE'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

-- Floor 4: rooms 401-405
INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '401', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 4 AND rt.code = 'DLX'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '402', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 4 AND rt.code = 'DLX'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '403', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 4 AND rt.code = 'STE'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '404', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 4 AND rt.code = 'STE'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `rooms` (`room_number`, `floor_id`, `room_type_id`, `status`, `housekeeping_status`, `is_active`)
SELECT '405', f.id, rt.id, 'available', 'clean', 1 FROM `floors` f, `room_types` rt WHERE f.floor_number = 4 AND rt.code = 'STE'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

-- =====================================================================
-- 11. SERVICES (6 hotel services)
-- =====================================================================

INSERT INTO `services` (`code`, `name`, `description`, `price`, `is_active`) VALUES
  ('REST',    'Restaurant',       'Breakfast, lunch, dinner at Welabu Motel Tulu Bolo', 350.00, 1),
  ('ROOMSVC', 'Room Service',     'In-room dining service',                             450.00, 1),
  ('LAUNDRY', 'Laundry Service',  'Wash, dry, and iron (per kg)',                        200.00, 1),
  ('AIRPORT', 'Airport Pickup',   'Transfer between Bole Airport / Addis & Tulu Bolo',  1500.00, 1),
  ('SPA',     'Spa & Massage',    'Relaxing massage and spa treatments',               1200.00, 1),
  ('CONF',    'Conference Room',  'Full-day conference room rental',                   5000.00, 1),
  ('TIBS',    'Welabu Special Tibs & Injera', 'Hot sizzling beef tibs with fresh injera for dine-in or delivery', 480.00, 1),
  ('FIRFIR',  'Special Firfir & Buna Ceremony', 'Traditional spiced firfir with Ethiopian coffee service', 260.00, 1),
  ('DORO',    'Doro Wat Family Platter', 'Traditional Ethiopian chicken stew platter (serves 2-3)', 950.00, 1),
  ('MEALBOX', 'Executive Delivery Lunch Box', 'Freshly packed hot meal, salad, juice & water (Tulu Bolo / Asgori-Waliso)', 380.00, 1)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `description` = VALUES(`description`), `price` = VALUES(`price`);

-- Service translations
INSERT INTO `service_translations` (`service_id`, `lang`, `name`, `description`)
SELECT s.id, 'am', 'ምግብ ቤት', 'የሆቴሉ ምግብ ቤት ቁርስ፣ ምሳ፣ እራት' FROM `services` s WHERE s.code = 'REST'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `service_translations` (`service_id`, `lang`, `name`, `description`)
SELECT s.id, 'om', 'Mana Nyaataa', 'Nyaata ganama, waaree fi galgala' FROM `services` s WHERE s.code = 'REST'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `service_translations` (`service_id`, `lang`, `name`, `description`)
SELECT s.id, 'am', 'የክፍል አገልግሎት', 'የክፍል ውስጥ የምግብ አገልግሎት' FROM `services` s WHERE s.code = 'ROOMSVC'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `service_translations` (`service_id`, `lang`, `name`, `description`)
SELECT s.id, 'om', 'Tajaajila Kutaa', 'Nyaata kutaa keessatti' FROM `services` s WHERE s.code = 'ROOMSVC'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `service_translations` (`service_id`, `lang`, `name`, `description`)
SELECT s.id, 'am', 'የልብስ ማጠቢያ', 'የልብስ ማጠብ፣ ማድረቅ እና ብረት' FROM `services` s WHERE s.code = 'LAUNDRY'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `service_translations` (`service_id`, `lang`, `name`, `description`)
SELECT s.id, 'om', 'Uffata Dhiqannaa', 'Uffata dhiqachuu, gogsuu fi sibiiluu' FROM `services` s WHERE s.code = 'LAUNDRY'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `service_translations` (`service_id`, `lang`, `name`, `description`)
SELECT s.id, 'am', 'የአውሮፕላን ማምጣት', 'ከቦሌ ዓለም አቀፍ አውሮፕላን ማረፊያ መውሰድ' FROM `services` s WHERE s.code = 'AIRPORT'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `service_translations` (`service_id`, `lang`, `name`, `description`)
SELECT s.id, 'om', 'Buusuu Xiyyaaraa', 'Buusuu xiyyaaraa idil-addunyaa Bole' FROM `services` s WHERE s.code = 'AIRPORT'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `service_translations` (`service_id`, `lang`, `name`, `description`)
SELECT s.id, 'am', 'ስፓ እና ማሳጅ', 'ዘናጭ የሆነ ማሳጅ እና ስፓ ህክምና' FROM `services` s WHERE s.code = 'SPA'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `service_translations` (`service_id`, `lang`, `name`, `description`)
SELECT s.id, 'om', 'Spaa fi Massaajii', 'Massaajii fi yaalaa spaa' FROM `services` s WHERE s.code = 'SPA'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `service_translations` (`service_id`, `lang`, `name`, `description`)
SELECT s.id, 'am', 'የስብሰባ ክፍል', 'የሙሉ ቀን የስብሰባ ክፍል ኪራይ' FROM `services` s WHERE s.code = 'CONF'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `service_translations` (`service_id`, `lang`, `name`, `description`)
SELECT s.id, 'om', 'Kutaa Marii', 'Kutaa marii guyyaa guutuu kireeffachuu' FROM `services` s WHERE s.code = 'CONF'
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- =====================================================================
-- 12. PAYMENT METHODS (5)
-- =====================================================================

INSERT INTO `payment_methods` (`code`, `name`, `is_active`) VALUES
  ('cash',          'Cash',             1),
  ('bank_transfer', 'Bank Transfer',    1),
  ('card',          'Credit/Debit Card',1),
  ('telebirr',      'Telebirr',         1),
  ('cbe_birr',      'CBE Birr',         1)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- =====================================================================
-- 13. GUESTS (8 fictional guests, mix of Ethiopian and foreign)
-- =====================================================================

INSERT INTO `guests` (`guest_no`, `given_name`, `father_name`, `grandfather_name`, `gender`, `nationality`, `country`, `phone`, `email`, `region`, `city`, `sub_city`, `woreda`, `kebele`, `id_type`, `id_number`) VALUES
  ('G-2025-0001', 'Abebe',   'Kebede',  'Tesfaye',  'male',   'Ethiopian', 'Ethiopia', '+251911111001', 'abebe.kebede@example.et',   'Addis Ababa', 'Addis Ababa', 'Bole', '03', '05', 'kebele_id', 'ET-KB-1234567'),
  ('G-2025-0002', 'Hanna',   'Tesfaye', 'Alemu',    'female', 'Ethiopian', 'Ethiopia', '+251911111002', 'hanna.tesfaye@example.et',  'Addis Ababa', 'Addis Ababa', 'Yeka', '04', '08', 'kebele_id', 'ET-KB-2345678'),
  ('G-2025-0003', 'Dawit',   'Bekele',  'Girma',    'male',   'Ethiopian', 'Ethiopia', '+251911111003', 'dawit.bekele@example.et',   'Oromia',      'Adama',       NULL,   '05', '12', 'kebele_id', 'ET-KB-3456789'),
  ('G-2025-0004', 'Selam',   'Girma',   'Worku',    'female', 'Ethiopian', 'Ethiopia', '+251911111004', 'selam.girma@example.et',    'Amhara',      'Bahir Dar',   NULL,   '02', '07', 'kebele_id', 'ET-KB-4567890'),
  ('G-2025-0005', 'John',    'Smith',   NULL,       'male',   'British',   'UK',       '+447700900001', 'john.smith@example.com',    NULL,          NULL,          NULL,   NULL, NULL, 'passport',  'GB123456789'),
  ('G-2025-0006', 'Marie',   'Dubois',  NULL,       'female', 'French',    'France',   '+33612345678',  'marie.dubois@example.fr',   NULL,          NULL,          NULL,   NULL, NULL, 'passport',  'FR987654321'),
  ('G-2025-0007', 'Khalid',  'Al-Rashid', NULL,     'male',   'Emirati',   'UAE',      '+971501234567', 'khalid.rashid@example.ae',  NULL,          NULL,          NULL,   NULL, NULL, 'passport',  'AE555123456'),
  ('G-2025-0008', 'Chen',    'Wei',     NULL,       'male',   'Chinese',   'China',    '+8613800138000','chen.wei@example.cn',       NULL,          NULL,          NULL,   NULL, NULL, 'passport',  'CN-G12345678')
ON DUPLICATE KEY UPDATE `given_name` = VALUES(`given_name`);

-- =====================================================================
-- 14. RESERVATIONS (5 demo bookings, non-overlapping on same room)
-- =====================================================================
-- Dates chosen relative to a base of "today + N days" using DATE_ADD(CURDATE(), ...)
-- This keeps the demo always meaningful regardless of when it is run.

-- RES 1: Guest 1 in Room 103, checked-in (arrived 2 days ago, departs in 2 days)
INSERT INTO `reservations`
  (`reservation_no`, `guest_id`, `room_id`, `room_type_id`, `check_in_date`, `check_out_date`, `adults`, `children`, `nights`,
   `room_rate`, `discount_amount`, `tax_percent`, `service_percent`, `subtotal`, `tax_amount`, `service_amount`, `total_amount`,
   `paid_amount`, `balance_amount`, `status`, `booking_source`, `actual_check_in_at`, `checked_in_by`, `created_by`, `notes`)
SELECT
  'RES-2025-0001', g.id, r.id, r.room_type_id, DATE_SUB(CURDATE(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL 2 DAY),
  2, 0, 4,
  rt.base_price, 0.00, 15.00, 10.00,
  rt.base_price * 4, ROUND(rt.base_price * 4 * 0.15, 2), ROUND(rt.base_price * 4 * 0.10, 2),
  ROUND(rt.base_price * 4 * 1.25, 2),
  ROUND(rt.base_price * 4 * 1.25, 2) * 0.5, ROUND(rt.base_price * 4 * 1.25, 2) * 0.5,
  'checked_in', 'walk_in', DATE_SUB(NOW(), INTERVAL 2 DAY), u.id, u.id,
  'Business trip, requested extra pillows.'
FROM `guests` g, `rooms` r, `room_types` rt, `users` u
WHERE g.guest_no = 'G-2025-0001' AND r.room_number = '103' AND rt.id = r.room_type_id AND u.username = 'reception'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

-- RES 2: Guest 2 in Room 202, confirmed (arrives in 3 days, departs in 6 days)
INSERT INTO `reservations`
  (`reservation_no`, `guest_id`, `room_id`, `room_type_id`, `check_in_date`, `check_out_date`, `adults`, `children`, `nights`,
   `room_rate`, `discount_amount`, `tax_percent`, `service_percent`, `subtotal`, `tax_amount`, `service_amount`, `total_amount`,
   `paid_amount`, `balance_amount`, `status`, `booking_source`, `created_by`, `notes`)
SELECT
  'RES-2025-0002', g.id, r.id, r.room_type_id, DATE_ADD(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 6 DAY),
  2, 1, 3,
  rt.base_price, 0.00, 15.00, 10.00,
  rt.base_price * 3, ROUND(rt.base_price * 3 * 0.15, 2), ROUND(rt.base_price * 3 * 0.10, 2),
  ROUND(rt.base_price * 3 * 1.25, 2),
  0.00, ROUND(rt.base_price * 3 * 1.25, 2),
  'confirmed', 'phone', u.id,
  'Family visit.'
FROM `guests` g, `rooms` r, `room_types` rt, `users` u
WHERE g.guest_no = 'G-2025-0002' AND r.room_number = '202' AND rt.id = r.room_type_id AND u.username = 'reception'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

-- RES 3: Guest 5 (British) in Room 305, pending (arrives in 10 days, departs in 14 days)
INSERT INTO `reservations`
  (`reservation_no`, `guest_id`, `room_id`, `room_type_id`, `check_in_date`, `check_out_date`, `adults`, `children`, `nights`,
   `room_rate`, `discount_amount`, `tax_percent`, `service_percent`, `subtotal`, `tax_amount`, `service_amount`, `total_amount`,
   `paid_amount`, `balance_amount`, `status`, `booking_source`, `created_by`, `notes`)
SELECT
  'RES-2025-0003', g.id, r.id, r.room_type_id, DATE_ADD(CURDATE(), INTERVAL 10 DAY), DATE_ADD(CURDATE(), INTERVAL 14 DAY),
  2, 0, 4,
  rt.base_price, 0.00, 15.00, 10.00,
  rt.base_price * 4, ROUND(rt.base_price * 4 * 0.15, 2), ROUND(rt.base_price * 4 * 0.10, 2),
  ROUND(rt.base_price * 4 * 1.25, 2),
  0.00, ROUND(rt.base_price * 4 * 1.25, 2),
  'pending', 'online_platform', u.id,
  'Tourist, interested in airport pickup.'
FROM `guests` g, `rooms` r, `room_types` rt, `users` u
WHERE g.guest_no = 'G-2025-0005' AND r.room_number = '305' AND rt.id = r.room_type_id AND u.username = 'reception'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

-- RES 4: Guest 3 in Room 201, checked-out (arrived 5 days ago, departed 3 days ago)
INSERT INTO `reservations`
  (`reservation_no`, `guest_id`, `room_id`, `room_type_id`, `check_in_date`, `check_out_date`, `adults`, `children`, `nights`,
   `room_rate`, `discount_amount`, `tax_percent`, `service_percent`, `subtotal`, `tax_amount`, `service_amount`, `total_amount`,
   `paid_amount`, `balance_amount`, `status`, `booking_source`, `actual_check_in_at`, `actual_check_out_at`, `checked_in_by`, `checked_out_by`, `created_by`, `notes`)
SELECT
  'RES-2025-0004', g.id, r.id, r.room_type_id, DATE_SUB(CURDATE(), INTERVAL 5 DAY), DATE_SUB(CURDATE(), INTERVAL 3 DAY),
  1, 0, 2,
  rt.base_price, 0.00, 15.00, 10.00,
  rt.base_price * 2, ROUND(rt.base_price * 2 * 0.15, 2), ROUND(rt.base_price * 2 * 0.10, 2),
  ROUND(rt.base_price * 2 * 1.25, 2),
  ROUND(rt.base_price * 2 * 1.25, 2), 0.00,
  'checked_out', 'walk_in', DATE_SUB(NOW(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 3 DAY), u.id, u.id, u.id,
  'Paid in full at checkout.'
FROM `guests` g, `rooms` r, `room_types` rt, `users` u
WHERE g.guest_no = 'G-2025-0003' AND r.room_number = '201' AND rt.id = r.room_type_id AND u.username = 'reception'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

-- RES 5: Guest 6 (French) in Room 401, cancelled
INSERT INTO `reservations`
  (`reservation_no`, `guest_id`, `room_id`, `room_type_id`, `check_in_date`, `check_out_date`, `adults`, `children`, `nights`,
   `room_rate`, `discount_amount`, `tax_percent`, `service_percent`, `subtotal`, `tax_amount`, `service_amount`, `total_amount`,
   `paid_amount`, `balance_amount`, `status`, `booking_source`, `created_by`, `notes`)
SELECT
  'RES-2025-0005', g.id, r.id, r.room_type_id, DATE_ADD(CURDATE(), INTERVAL 20 DAY), DATE_ADD(CURDATE(), INTERVAL 22 DAY),
  1, 0, 2,
  rt.base_price, 0.00, 15.00, 10.00,
  rt.base_price * 2, ROUND(rt.base_price * 2 * 0.15, 2), ROUND(rt.base_price * 2 * 0.10, 2),
  ROUND(rt.base_price * 2 * 1.25, 2),
  0.00, 0.00,
  'cancelled', 'email', u.id,
  'Guest cancelled due to travel changes.'
FROM `guests` g, `rooms` r, `room_types` rt, `users` u
WHERE g.guest_no = 'G-2025-0006' AND r.room_number = '401' AND rt.id = r.room_type_id AND u.username = 'reception'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

-- =====================================================================
-- 15. PAYMENTS (matching the seeded reservations)
-- =====================================================================

-- Payment for RES-2025-0001 (partial — 50%)
INSERT INTO `payments`
  (`payment_no`, `reservation_id`, `amount`, `method_id`, `reference`, `status`, `paid_at`, `received_by`, `notes`)
SELECT
  'PAY-2025-0001', r.id,
  ROUND(r.total_amount * 0.5, 2),
  pm.id, 'CASH-001', 'paid', DATE_SUB(NOW(), INTERVAL 2 DAY), u.id,
  'Advance payment at check-in.'
FROM `reservations` r, `payment_methods` pm, `users` u
WHERE r.reservation_no = 'RES-2025-0001' AND pm.code = 'cash' AND u.username = 'reception'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

-- Payment for RES-2025-0004 (full — for the checked-out reservation)
INSERT INTO `payments`
  (`payment_no`, `reservation_id`, `amount`, `method_id`, `reference`, `status`, `paid_at`, `received_by`, `notes`)
SELECT
  'PAY-2025-0002', r.id,
  r.total_amount,
  pm.id, 'CBE-TXN-8834', 'paid', DATE_SUB(NOW(), INTERVAL 3 DAY), u.id,
  'Paid in full at checkout via CBE.'
FROM `reservations` r, `payment_methods` pm, `users` u
WHERE r.reservation_no = 'RES-2025-0004' AND pm.code = 'bank_transfer' AND u.username = 'accountant'
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

-- =====================================================================
-- 16. INVOICE for RES-2025-0004 (checked-out)
-- =====================================================================

INSERT INTO `invoices`
  (`invoice_no`, `reservation_id`, `subtotal`, `discount_amount`, `tax_amount`, `service_amount`,
   `total_amount`, `paid_amount`, `balance_amount`, `issued_at`, `issued_by`, `notes`)
SELECT
  'INV-2025-0001', r.id,
  r.subtotal, r.discount_amount, r.tax_amount, r.service_amount,
  r.total_amount, r.paid_amount, r.balance_amount,
  DATE_SUB(NOW(), INTERVAL 3 DAY), u.id,
  'Paid in full.'
FROM `reservations` r, `users` u
WHERE r.reservation_no = 'RES-2025-0004' AND u.username = 'reception'
ON DUPLICATE KEY UPDATE `paid_amount` = VALUES(`paid_amount`);

-- =====================================================================
-- 17. HOUSEKEEPING TASKS (demo)
-- =====================================================================

INSERT INTO `housekeeping_tasks` (`room_id`, `task_type`, `status`, `assigned_to`, `created_by`, `notes`)
SELECT r.id, 'cleaning', 'pending', u.id, u.id, 'Post-checkout cleaning'
FROM `rooms` r, `users` u
WHERE r.room_number = '201' AND u.username = 'hk_staff';

INSERT INTO `housekeeping_tasks` (`room_id`, `task_type`, `status`, `assigned_to`, `created_by`, `notes`)
SELECT r.id, 'inspection', 'pending', u.id, u.id, 'Routine inspection'
FROM `rooms` r, `users` u
WHERE r.room_number = '305' AND u.username = 'hk_staff';

-- =====================================================================
-- 18. NOTIFICATIONS (sample for demo)
-- =====================================================================

INSERT INTO `notifications` (`user_id`, `type`, `title_key`, `payload`)
SELECT u.id, 'arrival_today', 'notif.arrival_today', JSON_OBJECT('reservation_no', 'RES-2025-0002')
FROM `users` u WHERE u.username = 'reception';

INSERT INTO `notifications` (`user_id`, `type`, `title_key`, `payload`)
SELECT u.id, 'payment_due', 'notif.payment_due', JSON_OBJECT('reservation_no', 'RES-2025-0001', 'balance', 4500.00)
FROM `users` u WHERE u.username = 'accountant';

-- =====================================================================
-- 19. AUDIT LOG (sample of expected actions)
-- =====================================================================

INSERT INTO `audit_logs` (`user_id`, `action`, `module`, `record_id`, `description`, `ip_address`)
SELECT u.id, 'login', 'auth', u.id, 'User logged in', '127.0.0.1'
FROM `users` u WHERE u.username = 'admin';

INSERT INTO `audit_logs` (`user_id`, `action`, `module`, `description`, `ip_address`)
SELECT u.id, 'reservation.create', 'reservations', 'Created demo reservations during seed', '127.0.0.1'
FROM `users` u WHERE u.username = 'reception';

-- =====================================================================
-- 20. DEFAULT CUSTOMER PORTAL ACCOUNT (demo login)
-- =====================================================================
INSERT IGNORE INTO `customers` (`username`, `email`, `phone`, `full_name`, `password_hash`, `preferred_lang`, `is_active`)
VALUES ('customer', 'customer@welabuhotel.et', '+251930909215', 'Welabu Customer', '$2y$11$TwjbljuREMnvBtcz3PXFo.08DOrokaH1MrCcSkNpE1HNt7yjHFAsy', 'en', 1);

-- =====================================================================
-- END OF SEED
-- =====================================================================

SELECT 'Seed complete.' AS status;
