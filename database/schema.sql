-- =============================================================================
-- ฐานข้อมูลระบบจองและบริหารจัดการบริการศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน
-- เทศบาลตำบลรังกาใหญ่ อำเภอพิมาย จังหวัดนครราชสีมา
-- =============================================================================

CREATE DATABASE IF NOT EXISTS `sukjai_klaibaan_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `sukjai_klaibaan_db`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `site_settings`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `service_records`;
DROP TABLE IF EXISTS `health_screenings`;
DROP TABLE IF EXISTS `bookings`;
DROP TABLE IF EXISTS `service_schedules`;
DROP TABLE IF EXISTS `services`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- -----------------------------------------------------------------------------
-- 0. แฟ้มข้อมูลตั้งค่าเว็บแอปพลิเคชัน (Site Settings: ชื่อเว็บ & โลโก้)
-- -----------------------------------------------------------------------------
CREATE TABLE `site_settings` (
  `id` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `app_name` VARCHAR(100) NOT NULL DEFAULT 'สุขใจใกล้บ้าน',
  `app_subtitle` VARCHAR(120) NOT NULL DEFAULT 'ทต.รังกาใหญ่ อ.พิมาย',
  `app_full_title` VARCHAR(180) NOT NULL DEFAULT 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน',
  `logo_path` VARCHAR(255) DEFAULT NULL,
  `auto_cancel_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `auto_cancel_minutes` INT UNSIGNED NOT NULL DEFAULT 30,
  `auto_cancel_ignore_activity` TINYINT(1) NOT NULL DEFAULT 1,
  `overdue_alert_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `overdue_alert_minutes` INT UNSIGNED NOT NULL DEFAULT 15,
  `survey_url` VARCHAR(500) DEFAULT NULL,
  `updated_by` INT UNSIGNED DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `site_settings` (`id`, `app_name`, `app_subtitle`, `app_full_title`, `logo_path`) VALUES
(1, 'สุขใจใกล้บ้าน', 'ทต.รังกาใหญ่ อ.พิมาย', 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน', NULL);

-- -----------------------------------------------------------------------------
-- 1. แฟ้มข้อมูลผู้ใช้งาน (Users: user, staff, admin, executive)
-- -----------------------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('user', 'staff', 'admin', 'executive') NOT NULL DEFAULT 'user',
  `full_name` VARCHAR(150) NOT NULL,
  `citizen_id` VARCHAR(20) DEFAULT NULL COMMENT 'เลขบัตรประชาชน (เก็บแบบปิดบังบางส่วนได้ตาม PDPA)',
  `age` TINYINT UNSIGNED DEFAULT NULL,
  `gender` ENUM('ชาย', 'หญิง', 'อื่นๆ') DEFAULT 'หญิง',
  `phone` VARCHAR(20) NOT NULL,
  `address` TEXT DEFAULT NULL,
  `underlying_disease` VARCHAR(255) DEFAULT NULL,
  `line_user_id` VARCHAR(100) DEFAULT NULL COMMENT 'สำหรับแจ้งเตือนผ่าน LINE',
  `line_linked_at` DATETIME DEFAULT NULL COMMENT 'วันเวลาที่เชื่อมต่อ LINE Messaging API',
  `pdpa_consent` TINYINT(1) NOT NULL DEFAULT 1,
  `pdpa_consented_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_users_role` (`role`),
  INDEX `idx_users_phone` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. แฟ้มข้อมูลบริการ (Services: 3 โซนหลัก, 7 บริการ + กติกาโควตาตามตารางศูนย์ฯ)
-- -----------------------------------------------------------------------------
CREATE TABLE `services` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category` ENUM('ห้องเครื่องออกกำลังกาย', 'ห้องกายภาพบำบัด', 'ตู้อบสมุนไพร') NOT NULL,
  `service_name` VARCHAR(150) NOT NULL,
  `description` TEXT NOT NULL,
  `benefits` TEXT DEFAULT NULL,
  `preparation_note` VARCHAR(255) DEFAULT NULL,
  `duration_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  `default_capacity` SMALLINT UNSIGNED NOT NULL DEFAULT 4,
  `daily_limit` SMALLINT UNSIGNED DEFAULT NULL COMMENT 'จำกัดจำนวนผู้รับบริการสูงสุดต่อวัน (NULL = ไม่จำกัดรายวัน)',
  `daily_group` VARCHAR(40) DEFAULT NULL COMMENT 'กลุ่มบริการที่นับโควตาต่อวันร่วมกัน เช่น thu_fri_herbal',
  `schedule_note` VARCHAR(150) DEFAULT NULL COMMENT 'หมายเหตุตามตารางบริการ เช่น ผู้รับบริการไม่เกิน 4 ท่าน/วัน',
  `requires_screening` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = ต้องทำแบบคัดกรองสุขภาพก่อนจอง/รับบริการ',
  `icon_class` VARCHAR(60) NOT NULL DEFAULT 'bi-heart-pulse',
  `image_path` VARCHAR(255) DEFAULT NULL COMMENT 'พาธรูปประกอบบริการที่ผู้ดูแล/เจ้าหน้าที่อัปโหลดแก้ไขเอง',
  `icon_image_path` VARCHAR(255) DEFAULT NULL COMMENT 'พาธไอคอน 3D ของบริการที่ผู้ดูแล/เจ้าหน้าที่อัปโหลดแก้ไขเอง',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2.1 แฟ้มข้อมูลตารางวันและเวลาให้บริการ (Service Schedules)
-- day_of_week: 1=จันทร์, 2=อังคาร, 3=พุธ, 4=พฤหัสบดี, 5=ศุกร์, 6=เสาร์, 7=อาทิตย์
-- -----------------------------------------------------------------------------
CREATE TABLE `service_schedules` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `service_id` INT UNSIGNED NOT NULL,
  `day_of_week` TINYINT UNSIGNED NOT NULL COMMENT '1=จันทร์..7=อาทิตย์',
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `max_capacity` SMALLINT UNSIGNED NOT NULL DEFAULT 4,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  INDEX `idx_sched_service_day` (`service_id`, `day_of_week`),
  CONSTRAINT `fk_sched_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. แฟ้มข้อมูลการจองคิว (Bookings)
-- -----------------------------------------------------------------------------
CREATE TABLE `bookings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_code` VARCHAR(30) NOT NULL UNIQUE,
  `user_id` INT UNSIGNED NOT NULL,
  `service_id` INT UNSIGNED NOT NULL,
  `schedule_id` INT UNSIGNED DEFAULT NULL,
  `booking_date` DATE NOT NULL,
  `time_slot` VARCHAR(30) NOT NULL,
  `queue_number` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  `status` ENUM('confirmed', 'waiting', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'confirmed',
  `notes` TEXT DEFAULT NULL,
  `cancel_reason` VARCHAR(255) DEFAULT NULL,
  `cancelled_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_bookings_date_service` (`booking_date`, `service_id`),
  INDEX `idx_bookings_user` (`user_id`),
  INDEX `idx_bookings_status` (`status`),
  CONSTRAINT `fk_booking_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_booking_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_booking_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `service_schedules` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. แฟ้มข้อมูลคัดกรองสุขภาพเบื้องต้น (Health Screenings)
-- -----------------------------------------------------------------------------
CREATE TABLE `health_screenings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL UNIQUE,
  `user_id` INT UNSIGNED NOT NULL,
  `has_fever` TINYINT(1) NOT NULL DEFAULT 0,
  `has_high_bp` TINYINT(1) NOT NULL DEFAULT 0,
  `has_heart_disease` TINYINT(1) NOT NULL DEFAULT 0,
  `has_respiratory_issue` TINYINT(1) NOT NULL DEFAULT 0,
  `has_dizziness` TINYINT(1) NOT NULL DEFAULT 0,
  `has_open_wound` TINYINT(1) NOT NULL DEFAULT 0,
  `is_pregnant` TINYINT(1) NOT NULL DEFAULT 0,
  `no_symptoms` TINYINT(1) NOT NULL DEFAULT 0,
  `has_other_symptom` TINYINT(1) NOT NULL DEFAULT 0,
  `other_symptom_detail` TEXT DEFAULT NULL,
  `blood_pressure` VARCHAR(20) DEFAULT NULL COMMENT 'เช่น 120/80 mmHg',
  `temperature` DECIMAL(4,1) DEFAULT NULL COMMENT 'อุณหภูมิร่างกาย (C)',
  `chronic_diseases` VARCHAR(255) DEFAULT NULL,
  `allergies_or_precautions` TEXT DEFAULT NULL,
  `screening_result` ENUM('pass', 'caution', 'fail') NOT NULL DEFAULT 'pass',
  `screened_by_staff_id` INT UNSIGNED DEFAULT NULL,
  `staff_note` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_screen_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_screen_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_screen_staff` FOREIGN KEY (`screened_by_staff_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 5. แฟ้มข้อมูลการให้บริการและผลการรักษา (Service Records)
-- ประเภทผู้รับบริการ 5 กลุ่มตามบันทึกข้อความราชการ เทศบาลตำบลรังกาใหญ่
-- -----------------------------------------------------------------------------
CREATE TABLE `service_records` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL UNIQUE,
  `user_id` INT UNSIGNED NOT NULL,
  `staff_id` INT UNSIGNED DEFAULT NULL,
  `service_id` INT UNSIGNED NOT NULL,
  `service_date` DATE NOT NULL,
  `patient_type` ENUM(
    'กลุ่มคนพิการ',
    'กลุ่มผู้สูงอายุ',
    'กลุ่มผู้ป่วยที่อยู่ในระยะกึ่งเฉียบพลัน',
    'กลุ่มผู้ที่มีภาวะพึ่งพิง',
    'กลุ่มอื่นๆ'
  ) NOT NULL DEFAULT 'กลุ่มผู้สูงอายุ',
  `activities_performed` TEXT NOT NULL,
  `treatment_result` TEXT NOT NULL,
  `next_appointment_date` DATE DEFAULT NULL,
  `next_appointment_note` VARCHAR(255) DEFAULT NULL,
  `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_record_date` (`service_date`),
  INDEX `idx_record_user` (`user_id`),
  CONSTRAINT `fk_rec_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rec_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rec_staff` FOREIGN KEY (`staff_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rec_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 6. แฟ้มข้อมูลการแจ้งเตือน (Web & LINE Simulation Notifications)
-- -----------------------------------------------------------------------------
CREATE TABLE `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `booking_id` INT UNSIGNED DEFAULT NULL,
  `channel` ENUM('web', 'line') NOT NULL DEFAULT 'web',
  `title` VARCHAR(150) NOT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_notif_user_read` (`user_id`, `is_read`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notif_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
-- ข้อมูลตัวอย่างเริ่มต้น (Seed Data) - รหัสผ่านบัญชีทดสอบทั้งหมดคือ: 123456
-- =============================================================================
INSERT INTO `users` (`username`, `password_hash`, `role`, `full_name`, `citizen_id`, `age`, `gender`, `phone`, `address`, `underlying_disease`, `line_user_id`) VALUES
('admin', '$2y$10$PHbTnsZwJBLRtIlp321EpexIPg20Kkfk/rhPjDm/VqgSw0xrfiR3q', 'admin', 'ผู้ดูแลระบบ ศูนย์สุขใจใกล้บ้าน', '33015000XXXXX', 35, 'หญิง', '098-623-8254', 'เทศบาลตำบลรังกาใหญ่ อ.พิมาย จ.นครราชสีมา', NULL, '@sukjai_admin'),
('executive', '$2y$10$PHbTnsZwJBLRtIlp321EpexIPg20Kkfk/rhPjDm/VqgSw0xrfiR3q', 'executive', 'นายกเทศมนตรีตำบลรังกาใหญ่', '33015001XXXXX', 54, 'ชาย', '044-471-002', 'สำนักงานเทศบาลตำบลรังกาใหญ่ อ.พิมาย จ.นครราชสีมา', NULL, '@mayor_rangkayai'),
('staff1', '$2y$10$PHbTnsZwJBLRtIlp321EpexIPg20Kkfk/rhPjDm/VqgSw0xrfiR3q', 'staff', 'นางสาวยุพา มะธิมาตา (พยาบาลวิชาชีพชำนาญการ)', '13099012XXXXX', 38, 'หญิง', '098-623-8254', 'ต.รังกาใหญ่ อ.พิมาย จ.นครราชสีมา', NULL, '@staff_yupa'),
('staff2', '$2y$10$PHbTnsZwJBLRtIlp321EpexIPg20Kkfk/rhPjDm/VqgSw0xrfiR3q', 'staff', 'นายสมชาย รักบริการ (นักกายภาพบำบัด)', '13099015XXXXX', 36, 'ชาย', '081-222-3344', 'ต.รังกาใหญ่ อ.พิมาย จ.นครราชสีมา', NULL, '@staff_somchai'),
('user1', '$2y$10$PHbTnsZwJBLRtIlp321EpexIPg20Kkfk/rhPjDm/VqgSw0xrfiR3q', 'user', 'นางสมศรี สุขใจ', '33015004XXXXX', 67, 'หญิง', '081-555-6677', '45 หมู่ 3 ต.รังกาใหญ่ อ.พิมาย จ.นครราชสีมา', 'ปวดเข่า, ความดันโลหิตควบคุมได้', '@somsri_line'),
('user2', '$2y$10$PHbTnsZwJBLRtIlp321EpexIPg20Kkfk/rhPjDm/VqgSw0xrfiR3q', 'user', 'นายบุญมี แข็งแรง', '33015008XXXXX', 71, 'ชาย', '086-777-8899', '112 หมู่ 5 ต.รังกาใหญ่ อ.พิมาย จ.นครราชสีมา', 'เบาหวานเล็กน้อย, เคยผ่าตัดข้อเข่า', '@boonmee_line'),
('user3', '$2y$10$PHbTnsZwJBLRtIlp321EpexIPg20Kkfk/rhPjDm/VqgSw0xrfiR3q', 'user', 'นางมาลี ยิ้มแย้ม', '33015009XXXXX', 63, 'หญิง', '085-444-5566', '78 หมู่ 2 ต.รังกาใหญ่ อ.พิมาย จ.นครราชสีมา', 'ปวดบ่าไหล่, ออฟฟิศซินโดรม', '@malee_line'),
('user4', '$2y$10$PHbTnsZwJBLRtIlp321EpexIPg20Kkfk/rhPjDm/VqgSw0xrfiR3q', 'user', 'นายประเสริฐ มั่นคง', '33015011XXXXX', 69, 'ชาย', '082-333-4455', '29 หมู่ 1 ต.รังกาใหญ่ อ.พิมาย จ.นครราชสีมา', 'ไม่มีโรคประจำตัว', NULL);

-- บริการทั้ง 7 ประเภท ภายใต้ 3 โซนหลัก และเงื่อนไขตามตารางศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน
INSERT INTO `services` (`id`, `category`, `service_name`, `description`, `benefits`, `preparation_note`, `duration_minutes`, `default_capacity`, `daily_limit`, `daily_group`, `schedule_note`, `requires_screening`, `icon_class`, `is_active`) VALUES
(1, 'ห้องเครื่องออกกำลังกาย', 'การออกกำลังกาย/กายภาพด้วยตนเอง (ฟิตเนส)', 'บริการห้องเครื่องออกกำลังกายและกายภาพด้วยตนเอง เปิดให้บริการทุกวันจันทร์ - ศุกร์ ทั้งช่วงเช้าและช่วงบ่าย จำกัดไม่เกิน 3 ท่าน/ชั่วโมง', 'เพิ่มความแข็งแรงกล้ามเนื้อ ช่วยการทรงตัว และลดความเสี่ยงการพลัดตกหกล้ม', 'สวมเสื้อผ้าที่คล่องตัวและรองเท้าผ้าใบ ดื่มน้ำให้เพียงพอ', 60, 3, NULL, NULL, 'ให้บริการทุกวัน (ไม่เกิน 3 ท่าน/ชั่วโมง)', 0, 'bi-bicycle', 1),
(2, 'ห้องกายภาพบำบัด', 'การนวดคลายเส้นด้วยเขาควาย', 'บริการนวดกดจุดและคลายกล้ามเนื้อตามแนวเส้นด้วยภูมิปัญญาท้องถิ่น (เขาควาย) เปิดให้บริการเฉพาะวันจันทร์ ช่วงเช้าและช่วงบ่าย (ไม่เกิน 4 ท่าน/วัน)', 'คลายกล้ามเนื้อที่ตึงเกร็ง ลดอาการปวดเรื้อรัง คอ บ่า ไหล่ และหลัง', 'งดรับประทานอาหารมื้อหนักก่อนรับบริการอย่างน้อย 30 นาที', 180, 4, 4, NULL, 'วันจันทร์ | ผู้รับบริการไม่เกิน 4 ท่าน/วัน', 0, 'bi-hand-index-thumb', 1),
(3, 'ห้องกายภาพบำบัด', 'การนวดฝ่าเท้า', 'บริการนวดกดจุดสะท้อนฝ่าเท้าเพื่อกระตุ้นระบบไหลเวียนโลหิตและลดอาการชาปลายเท้า เปิดให้บริการเฉพาะวันอังคาร ช่วงเช้าและช่วงบ่าย (ไม่เกิน 2 ท่าน/วัน)', 'บรรเทาอาการปวดเมื่อยฝ่าเท้า ลดอาการชา และช่วยให้นอนหลับสบาย', 'ทำความสะอาดเท้าก่อนเข้ารับบริการ', 180, 2, 2, NULL, 'วันอังคาร | ผู้รับบริการไม่เกิน 2 ท่าน/วัน', 0, 'bi-activity', 1),
(4, 'ห้องกายภาพบำบัด', 'การฟื้นฟูสุขภาพผู้ป่วยรายเก่า', 'โปรแกรมฟื้นฟูสมรรถภาพร่างกายต่อเนื่องสำหรับผู้ป่วยระยะกึ่งเฉียบพลันและผู้ป่วยรายเก่า (รพ.พิมาย นัดหมาย) เปิดให้บริการเฉพาะวันพุธ ช่วงเช้า 09.00 - 12.00 น.', 'ฟื้นฟูการเคลื่อนไหวของข้อต่อและกล้ามเนื้อ ช่วยให้ดำเนินชีวิตประจำวันได้ดีขึ้น', 'นำใบนัดหมายจาก รพ.พิมาย หรือประวัติการรักษาเดิมมาด้วย', 180, 6, 6, NULL, 'วันพุธ ช่วงเช้า | รพ.พิมาย นัดหมาย', 0, 'bi-person-wheelchair', 1),
(5, 'ห้องกายภาพบำบัด', 'การประคบร้อน-เย็น', 'บริการบำบัดอาการปวดบวม อักเสบ หรือกล้ามเนื้อเกร็งตัวด้วยแผ่นประคบร้อน-เย็น เปิดให้บริการวันพฤหัสบดีและวันศุกร์ (รวมกลุ่มอบ/แช่/ประคบ ไม่เกิน 15 ท่าน/วัน)', 'ลดอาการบวมอักเสบเฉียบพลันหรือคลายกล้ามเนื้อตึงเกร็ง', 'แจ้งเจ้าหน้าที่หากมีอาการชาหรือผิวหนังไวต่ออุณหภูมิ', 60, 15, 15, 'thu_fri_herbal', 'วันพฤหัส-ศุกร์ | ไม่เกิน 15 ท่าน/วัน', 0, 'bi-thermometer-half', 1),
(6, 'ตู้อบสมุนไพร', 'การอบสมุนไพร', 'อบไอน้ำสมุนไพรไทยพื้นบ้านในตู้อบที่ได้มาตรฐาน เปิดให้บริการวันพฤหัสบดีและวันศุกร์ (ต้องได้รับการคัดกรองสุขภาพก่อนรับบริการ)', 'ช่วยให้ระบบทางเดินหายใจโล่ง ขับเหงื่อ และบรรเทาอาการปวดเมื่อย', 'ต้องกรอกแบบคัดกรองสุขภาพเบื้องต้นและตรวจวัดความดันโลหิตก่อนเข้าตู้อบ', 60, 15, 15, 'thu_fri_herbal', 'วันพฤหัส-ศุกร์ | ไม่เกิน 15 ท่าน/วัน (ต้องคัดกรอง)', 1, 'bi-moisture', 1),
(7, 'ตู้อบสมุนไพร', 'การแช่มือ-เท้า', 'บริการแช่มือและเท้าในน้ำสมุนไพรอุ่น เปิดให้บริการวันพฤหัสบดีและวันศุกร์ เพื่อลดอาการปวดข้อและอาการชาปลายมือปลายเท้า', 'ลดอาการชาและเกร็งบริเวณนิ้วมือ-นิ้วเท้า กระตุ้นการไหลเวียนโลหิต', 'ตรวจสอบบาดแผลบริเวณมือและเท้าก่อนแช่สมุนไพร', 60, 15, 15, 'thu_fri_herbal', 'วันพฤหัส-ศุกร์ | ไม่เกิน 15 ท่าน/วัน', 0, 'bi-droplet-half', 1);

-- =============================================================================
-- ตารางวัน-เวลาให้บริการ ตรงตามภาพตารางศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน
-- เวลาทำการ: ช่วงเช้า 09.00 - 12.00 น. | พักกลางวัน 12.00 - 13.00 น. | ช่วงบ่าย 13.00 - 16.00 น.
-- =============================================================================
INSERT INTO `service_schedules` (`service_id`, `day_of_week`, `start_time`, `end_time`, `max_capacity`, `is_active`) VALUES
-- 1. ฟิตเนส/ออกกำลังกายด้วยตนเอง: ทุกวันจันทร์-ศุกร์ (1-5) รอบละ 1 ชม. ไม่เกิน 3 ท่าน/ชม.
(1,1,'09:00:00','10:00:00',3,1),(1,1,'10:00:00','11:00:00',3,1),(1,1,'11:00:00','12:00:00',3,1),(1,1,'13:00:00','14:00:00',3,1),(1,1,'14:00:00','15:00:00',3,1),(1,1,'15:00:00','16:00:00',3,1),
(1,2,'09:00:00','10:00:00',3,1),(1,2,'10:00:00','11:00:00',3,1),(1,2,'11:00:00','12:00:00',3,1),(1,2,'13:00:00','14:00:00',3,1),(1,2,'14:00:00','15:00:00',3,1),(1,2,'15:00:00','16:00:00',3,1),
(1,3,'09:00:00','10:00:00',3,1),(1,3,'10:00:00','11:00:00',3,1),(1,3,'11:00:00','12:00:00',3,1),(1,3,'13:00:00','14:00:00',3,1),(1,3,'14:00:00','15:00:00',3,1),(1,3,'15:00:00','16:00:00',3,1),
(1,4,'09:00:00','10:00:00',3,1),(1,4,'10:00:00','11:00:00',3,1),(1,4,'11:00:00','12:00:00',3,1),(1,4,'13:00:00','14:00:00',3,1),(1,4,'14:00:00','15:00:00',3,1),(1,4,'15:00:00','16:00:00',3,1),
(1,5,'09:00:00','10:00:00',3,1),(1,5,'10:00:00','11:00:00',3,1),(1,5,'11:00:00','12:00:00',3,1),(1,5,'13:00:00','14:00:00',3,1),(1,5,'14:00:00','15:00:00',3,1),(1,5,'15:00:00','16:00:00',3,1),

-- 2. นวดคลายเส้นด้วยเขาควาย: เฉพาะวันจันทร์ (1) เช้า 09:00-12:00, บ่าย 13:00-16:00 (จำกัดรวม 4 ท่าน/วัน)
(2,1,'09:00:00','12:00:00',4,1),
(2,1,'13:00:00','16:00:00',4,1),

-- 3. นวดฝ่าเท้า: เฉพาะวันอังคาร (2) เช้า 09:00-12:00, บ่าย 13:00-16:00 (จำกัดรวม 2 ท่าน/วัน)
(3,2,'09:00:00','12:00:00',2,1),
(3,2,'13:00:00','16:00:00',2,1),

-- 4. ฟื้นฟูสุขภาพผู้ป่วยรายเก่า: เฉพาะวันพุธ (3) ช่วงเช้า 09:00-12:00 (ช่วงบ่ายปิด)
(4,3,'09:00:00','12:00:00',6,1),

-- 5. ประคบร้อน-เย็น: วันพฤหัสบดี (4) และวันศุกร์ (5) เช้า/บ่าย (จำกัดกลุ่ม 15 ท่าน/วัน)
(5,4,'09:00:00','12:00:00',15,1),(5,4,'13:00:00','16:00:00',15,1),
(5,5,'09:00:00','12:00:00',15,1),(5,5,'13:00:00','16:00:00',15,1),

-- 6. อบสมุนไพร: วันพฤหัสบดี (4) และวันศุกร์ (5) เช้า/บ่าย (ต้องคัดกรอง, จำกัดกลุ่ม 15 ท่าน/วัน)
(6,4,'09:00:00','12:00:00',15,1),(6,4,'13:00:00','16:00:00',15,1),
(6,5,'09:00:00','12:00:00',15,1),(6,5,'13:00:00','16:00:00',15,1),

-- 7. แช่มือ-เท้า: วันพฤหัสบดี (4) และวันศุกร์ (5) เช้า/บ่าย (จำกัดกลุ่ม 15 ท่าน/วัน)
(7,4,'09:00:00','12:00:00',15,1),(7,4,'13:00:00','16:00:00',15,1),
(7,5,'09:00:00','12:00:00',15,1),(7,5,'13:00:00','16:00:00',15,1);

-- ข้อมูลตัวอย่างการจองที่ตรงกับวันให้บริการจริงในตาราง
INSERT INTO `bookings` (`booking_code`, `user_id`, `service_id`, `schedule_id`, `booking_date`, `time_slot`, `queue_number`, `status`, `notes`) VALUES
('SK-2026-0001', 5, 2, 31, DATE_SUB(CURDATE(), INTERVAL ((WEEKDAY(CURDATE()) + 7) % 7 + 7) DAY), '09:00 - 12:00 น.', 1, 'completed', 'ปวดบ่าและสะโพกด้านขวา'),
('SK-2026-0002', 6, 3, 33, DATE_SUB(CURDATE(), INTERVAL ((WEEKDAY(CURDATE()) + 6) % 7 + 7) DAY), '09:00 - 12:00 น.', 1, 'completed', 'มีอาการชาปลายเท้า'),
('SK-2026-0003', 7, 4, 35, DATE_SUB(CURDATE(), INTERVAL ((WEEKDAY(CURDATE()) + 5) % 7 + 7) DAY), '09:00 - 12:00 น.', 1, 'completed', 'รพ.พิมาย นัดฟื้นฟูต่อเนื่อง'),
('SK-2026-0004', 8, 6, 40, DATE_SUB(CURDATE(), INTERVAL ((WEEKDAY(CURDATE()) + 4) % 7 + 7) DAY), '09:00 - 12:00 น.', 1, 'completed', 'อบสมุนไพรเพื่อผ่อนคลาย'),
('SK-2026-0005', 5, 1, 1, DATE_SUB(CURDATE(), INTERVAL 3 DAY), '09:00 - 10:00 น.', 1, 'completed', 'ออกกำลังกายสร้างกล้ามเนื้อขา'),
('SK-2026-0006', 6, 7, 44, DATE_SUB(CURDATE(), INTERVAL ((WEEKDAY(CURDATE()) + 3) % 7 + 7) DAY), '09:00 - 12:00 น.', 1, 'cancelled', 'ติดธุระเร่งด่วน'),
('SK-2026-0007', 5, 2, 31, DATE_ADD(CURDATE(), INTERVAL ((7 - WEEKDAY(CURDATE())) % 7) DAY), '09:00 - 12:00 น.', 1, 'waiting', 'นัดนวดคลายเส้นเขาควายวันจันทร์'),
('SK-2026-0008', 6, 3, 33, DATE_ADD(CURDATE(), INTERVAL ((8 - WEEKDAY(CURDATE())) % 7) DAY), '09:00 - 12:00 น.', 1, 'confirmed', 'นวดฝ่าเท้าวันอังคาร'),
('SK-2026-0009', 7, 6, 40, DATE_ADD(CURDATE(), INTERVAL ((10 - WEEKDAY(CURDATE())) % 7) DAY), '09:00 - 12:00 น.', 1, 'confirmed', 'อบสมุนไพรวันพฤหัสบดี'),
('SK-2026-0010', 8, 5, 38, DATE_ADD(CURDATE(), INTERVAL ((11 - WEEKDAY(CURDATE())) % 7) DAY), '13:00 - 16:00 น.', 1, 'confirmed', 'ประคบร้อน-เย็นวันศุกร์');

-- ข้อมูลคัดกรองสุขภาพตัวอย่าง (สำหรับรายการอบสมุนไพร)
INSERT INTO `health_screenings` (`booking_id`, `user_id`, `has_fever`, `has_high_bp`, `has_heart_disease`, `has_respiratory_issue`, `has_dizziness`, `has_open_wound`, `is_pregnant`, `blood_pressure`, `temperature`, `chronic_diseases`, `allergies_or_precautions`, `screening_result`, `screened_by_staff_id`, `staff_note`) VALUES
(4, 8, 0, 0, 0, 0, 0, 0, 0, '118/76', 36.5, 'ไม่มี', 'ไม่มีอาการแพ้สมุนไพร', 'pass', 3, 'สัญญาณชีพปกติ สามารถเข้าตู้อบสมุนไพรได้'),
(9, 7, 0, 1, 0, 0, 0, 0, 0, '132/82', 36.6, 'ความดันโลหิตควบคุมด้วยยา', 'สังเกตอาการหน้ามืดระหว่างอบสมุนไพร', 'caution', 3, 'ผ่านเกณฑ์แบบเฝ้าระวัง อนุญาตให้อบรอบสั้น 15 นาที');

-- ข้อมูลบันทึกการให้บริการและผลการรักษาตัวอย่าง (ใช้ 5 ประเภทผู้รับบริการตามบันทึกข้อความ)
INSERT INTO `service_records` (`booking_id`, `user_id`, `staff_id`, `service_id`, `service_date`, `patient_type`, `activities_performed`, `treatment_result`, `next_appointment_date`, `next_appointment_note`) VALUES
(1, 5, 3, 2, DATE_SUB(CURDATE(), INTERVAL ((WEEKDAY(CURDATE()) + 7) % 7 + 7) DAY), 'กลุ่มผู้สูงอายุ', 'นวดคลายเส้นด้วยเขาควายบริเวณคอ บ่า ไหล่ และหลัง', 'อาการตึงกล้ามเนื้อลดลง ผู้รับบริการเคลื่อนไหวได้คล่องขึ้น', DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'ติดตามอาการวันจันทร์ถัดไป'),
(2, 6, 4, 3, DATE_SUB(CURDATE(), INTERVAL ((WEEKDAY(CURDATE()) + 6) % 7 + 7) DAY), 'กลุ่มผู้สูงอายุ', 'นวดกดจุดสะท้อนฝ่าเท้าทั้ง 2 ข้าง', 'อาการชาปลายเท้าทุเลาลง รู้สึกเบาสบายเท้า', DATE_ADD(CURDATE(), INTERVAL 8 DAY), 'นัดนวดฝ่าเท้าวันอังคารถัดไป'),
(3, 7, 4, 4, DATE_SUB(CURDATE(), INTERVAL ((WEEKDAY(CURDATE()) + 5) % 7 + 7) DAY), 'กลุ่มผู้ป่วยที่อยู่ในระยะกึ่งเฉียบพลัน', 'ฟื้นฟูการเคลื่อนไหวข้อไหล่และฝึกทรงตัวตามแผน รพ.พิมาย', 'องศาการเคลื่อนไหวดีขึ้นต่อเนื่อง', DATE_ADD(CURDATE(), INTERVAL 9 DAY), 'ติดตามอาการวันพุธเช้า'),
(4, 8, 3, 6, DATE_SUB(CURDATE(), INTERVAL ((WEEKDAY(CURDATE()) + 4) % 7 + 7) DAY), 'กลุ่มผู้สูงอายุ', 'อบไอน้ำสมุนไพรและพักดื่มน้ำอุ่นหลังรับบริการ', 'หายใจโล่ง ผ่อนคลาย ไม่มีอาการวิงเวียน', DATE_ADD(CURDATE(), INTERVAL 10 DAY), 'นัดอบสมุนไพรวันพฤหัสบดีหน้า'),
(5, 5, 4, 1, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'กลุ่มผู้สูงอายุ', 'ปั่นจักรยานกายภาพและออกกำลังกายด้วยตนเอง 45 นาที', 'ความทนทานร่างกายดี ชีพจรหลังพักปกติ', NULL, 'สามารถออกกำลังกายตามตารางปกติได้');

-- ข้อมูลแจ้งเตือนตัวอย่าง (Web & LINE)
INSERT INTO `notifications` (`user_id`, `booking_id`, `channel`, `title`, `message`, `is_read`) VALUES
(5, 7, 'line', '[LINE Notify] ยืนยันคิวนวดคลายเส้นด้วยเขาควาย', 'คุณสมศรี สุขใจ มีคิวรับบริการวันจันทร์ เวลา 09:00 - 12:00 น. รหัสคิว SK-2026-0007', 0),
(5, 1, 'web', 'บันทึกนัดหมายครั้งถัดไปเรียบร้อย', 'เจ้าหน้าที่บันทึกนัดหมายติดตามอาการเรียบร้อยแล้ว กรุณาตรวจสอบในเมนูประวัติบริการ', 0),
(7, 9, 'web', 'ยืนยันการจองคิวอบสมุนไพร', 'จองคิวสำเร็จ รหัส SK-2026-0009 (วันพฤหัสบดี เวลา 09:00 - 12:00 น.)', 0);

-- -----------------------------------------------------------------------------
-- 8. แฟ้มข้อมูลแชทติดต่อเจ้าหน้าที่โดยตรง (Support Chats & Messages)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `support_chats` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `visitor_key` VARCHAR(64) DEFAULT NULL,
  `sender_name` VARCHAR(150) NOT NULL,
  `sender_phone` VARCHAR(30) DEFAULT NULL,
  `status` ENUM('open', 'closed') NOT NULL DEFAULT 'open',
  `unread_by_staff` INT UNSIGNED NOT NULL DEFAULT 0,
  `unread_by_user` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_message_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_chat_visitor_key` (`visitor_key`),
  INDEX `idx_chat_user` (`user_id`),
  INDEX `idx_chat_last_msg` (`last_message_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `support_messages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `chat_id` INT UNSIGNED NOT NULL,
  `sender_role` ENUM('visitor', 'staff') NOT NULL,
  `staff_user_id` INT UNSIGNED DEFAULT NULL,
  `sender_display_name` VARCHAR(150) NOT NULL,
  `message` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_msg_chat_created` (`chat_id`, `created_at`),
  CONSTRAINT `fk_support_msg_chat` FOREIGN KEY (`chat_id`) REFERENCES `support_chats` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 9. แฟ้มข้อมูลใบตรวจรักษาผู้ป่วยนอก (OPD Records)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `patient_opd_records` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `hn` VARCHAR(40) DEFAULT NULL,
  `an_number` VARCHAR(40) DEFAULT 'NO',
  `visit_date` DATE DEFAULT NULL,
  `visit_time` VARCHAR(20) DEFAULT NULL,
  `first_visit_date` VARCHAR(80) DEFAULT NULL,
  `age_months` TINYINT UNSIGNED DEFAULT NULL,
  `insurance_right` VARCHAR(150) DEFAULT NULL,
  `main_hospital` VARCHAR(150) DEFAULT 'โรงพยาบาลพิมาย',
  `drug_allergy` VARCHAR(150) DEFAULT 'ปฏิเสธการแพ้ยา',
  `blood_group` VARCHAR(20) DEFAULT NULL,
  `occupation` VARCHAR(100) DEFAULT NULL,
  `religion` VARCHAR(60) DEFAULT 'พุทธ',
  `referred_by` VARCHAR(150) DEFAULT NULL,
  `relative_name` VARCHAR(150) DEFAULT NULL,
  `relative_relation` VARCHAR(80) DEFAULT NULL,
  `relative_address` TEXT DEFAULT NULL,
  `urgency` VARCHAR(60) DEFAULT 'ปกติ',
  `patient_condition` VARCHAR(80) DEFAULT 'เดินมา',
  `screener_name` VARCHAR(150) DEFAULT NULL,
  `temp_c` VARCHAR(20) DEFAULT NULL,
  `pulse_bpm` VARCHAR(20) DEFAULT NULL,
  `resp_rate` VARCHAR(20) DEFAULT NULL,
  `blood_pressure` VARCHAR(30) DEFAULT NULL,
  `waist_cm` VARCHAR(20) DEFAULT NULL,
  `weight_kg` VARCHAR(20) DEFAULT NULL,
  `height_cm` VARCHAR(20) DEFAULT NULL,
  `bmi` VARCHAR(20) DEFAULT NULL,
  `fbs` VARCHAR(30) DEFAULT NULL,
  `dtx` VARCHAR(30) DEFAULT NULL,
  `pain_score` VARCHAR(20) DEFAULT NULL,
  `cc` TEXT DEFAULT NULL,
  `hpi` TEXT DEFAULT NULL,
  `pt_note` TEXT DEFAULT NULL,
  `pmh` TEXT DEFAULT NULL,
  `past_illness` TEXT DEFAULT NULL,
  `family_history` TEXT DEFAULT NULL,
  `surgery_history` TEXT DEFAULT NULL,
  `substance_history` TEXT DEFAULT NULL,
  `allergy_med_history` TEXT DEFAULT NULL,
  `vaccine_history` TEXT DEFAULT NULL,
  `lmp_history` VARCHAR(150) DEFAULT NULL,
  `ud_note` TEXT DEFAULT NULL,
  `physical_exam` TEXT DEFAULT NULL,
  `diagnosis` TEXT DEFAULT NULL,
  `diagnosis_by` VARCHAR(150) DEFAULT NULL,
  `icd10_code` VARCHAR(255) DEFAULT NULL,
  `icd10_by` VARCHAR(150) DEFAULT NULL,
  `pt_ttm_items` TEXT DEFAULT NULL,
  `medications` TEXT DEFAULT NULL,
  `signer_name` VARCHAR(150) DEFAULT NULL,
  `signer_position` VARCHAR(150) DEFAULT NULL,
  `p2_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `p2_visit_date` DATE DEFAULT NULL,
  `p2_visit_time` VARCHAR(20) DEFAULT NULL,
  `p2_exam_text` TEXT DEFAULT NULL,
  `p2_pt_note` TEXT DEFAULT NULL,
  `p2_tx` TEXT DEFAULT NULL,
  `p2_assessment` TEXT DEFAULT NULL,
  `p2_plan` TEXT DEFAULT NULL,
  `p2_signer_name` VARCHAR(150) DEFAULT NULL,
  `p2_signer_position` VARCHAR(150) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_opd_user_date` (`user_id`, `visit_date`),
  INDEX `idx_opd_hn` (`hn`),
  CONSTRAINT `fk_opd_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 10. ตารางติดตามข้อมูลใหม่ที่เจ้าหน้าที่/ผู้ดูแลเปิดดูแล้ว (Highlight Alerts)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `staff_seen_markers` (
  `staff_id` INT UNSIGNED NOT NULL,
  `section_key` VARCHAR(40) NOT NULL,
  `last_seen_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_seen_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`staff_id`, `section_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 11. ตารางเก็บไอคอน 3D ของประเภทโซนบริการทั้ง 3 ประเภท (แท็บหน้าแรก)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `service_category_icons` (
  `category` VARCHAR(100) NOT NULL,
  `icon_image_path` VARCHAR(255) DEFAULT NULL,
  `updated_by` INT UNSIGNED DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 12. ตารางรหัสยืนยันการเชื่อมต่อบัญชี LINE Messaging API (หมดอายุอัตโนมัติ / ใช้ครั้งเดียว)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `line_link_tokens` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `link_code` VARCHAR(32) NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME DEFAULT NULL,
  `linked_line_user_id` VARCHAR(100) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_line_link_hash` (`token_hash`),
  KEY `idx_line_link_user` (`user_id`, `expires_at`),
  CONSTRAINT `fk_line_link_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 13. ตารางประวัติการส่งข้อความ LINE Messaging API และป้องกันการส่งซ้ำ
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `line_message_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `booking_id` INT UNSIGNED DEFAULT NULL,
  `line_user_id_masked` VARCHAR(40) DEFAULT NULL,
  `event_type` VARCHAR(50) NOT NULL,
  `dedupe_key` VARCHAR(128) DEFAULT NULL,
  `message_preview` VARCHAR(500) NOT NULL,
  `status` ENUM('pending', 'sent', 'failed', 'skipped') NOT NULL DEFAULT 'pending',
  `http_status` SMALLINT UNSIGNED DEFAULT NULL,
  `line_request_id` VARCHAR(100) DEFAULT NULL,
  `error_message` TEXT DEFAULT NULL,
  `created_by_user_id` INT UNSIGNED DEFAULT NULL,
  `sent_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_line_dedupe` (`dedupe_key`),
  KEY `idx_line_log_user` (`user_id`, `created_at`),
  KEY `idx_line_log_booking` (`booking_id`, `event_type`),
  KEY `idx_line_log_status` (`status`, `created_at`),
  CONSTRAINT `fk_line_log_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_line_log_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
