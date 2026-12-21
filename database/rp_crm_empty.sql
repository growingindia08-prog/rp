-- ============================================================
-- RP Master CRM v2.3.0 — MySQL Database (phpMyAdmin / Hostinger compatible)
-- Generated: 2026-10-19
-- Import: phpMyAdmin > Import > Choose file > Go
--
-- v2.3 me naye tables: teams, tasks, announcements, activity_feed, mobile_registry
-- naye columns: users.department/team_id/team_leader_id/must_change_pass,
--               clients.source/last_contact_at, client_remarks.next_follow_at/follow_note
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';

DROP TABLE IF EXISTS `activity_feed`;
DROP TABLE IF EXISTS `announcements`;
DROP TABLE IF EXISTS `attendance`;
DROP TABLE IF EXISTS `attendance_permissions`;
DROP TABLE IF EXISTS `call_logs`;
DROP TABLE IF EXISTS `chat_group_members`;
DROP TABLE IF EXISTS `chat_group_reads`;
DROP TABLE IF EXISTS `chat_groups`;
DROP TABLE IF EXISTS `chats`;
DROP TABLE IF EXISTS `client_remarks`;
DROP TABLE IF EXISTS `clients`;
DROP TABLE IF EXISTS `collections`;
DROP TABLE IF EXISTS `daily_reports`;
DROP TABLE IF EXISTS `edit_logs`;
DROP TABLE IF EXISTS `eod_reports`;
DROP TABLE IF EXISTS `events`;
DROP TABLE IF EXISTS `login_attempts`;
DROP TABLE IF EXISTS `mobile_registry`;
DROP TABLE IF EXISTS `otps`;
DROP TABLE IF EXISTS `recycle_bin`;
DROP TABLE IF EXISTS `route_tokens`;
DROP TABLE IF EXISTS `settings`;
DROP TABLE IF EXISTS `status_reports`;
DROP TABLE IF EXISTS `statuses`;
DROP TABLE IF EXISTS `tasks`;
DROP TABLE IF EXISTS `teams`;
DROP TABLE IF EXISTS `users`;

CREATE TABLE `activity_feed` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `action` varchar(60) NOT NULL,
  `entity` varchar(30) NOT NULL DEFAULT '',
  `entity_id` int(11) NOT NULL DEFAULT 0,
  `detail` varchar(255) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `announcements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(190) NOT NULL,
  `body` text NOT NULL,
  `audience` varchar(20) NOT NULL DEFAULT 'all',
  `team_id` int(11) NOT NULL DEFAULT 0,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `pinned` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attendance` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `att_date` date NOT NULL,
  `day_name` varchar(10) NOT NULL,
  `in_time` varchar(8) DEFAULT NULL,
  `out_time` varchar(8) DEFAULT NULL,
  `in_cutoff` varchar(8) DEFAULT NULL,
  `out_cutoff` varchar(8) DEFAULT NULL,
  `perm_note` varchar(190) NOT NULL DEFAULT '',
  `in_by` int(11) NOT NULL DEFAULT 0,
  `out_by` int(11) NOT NULL DEFAULT 0,
  `in_ip` varchar(45) NOT NULL DEFAULT '',
  `out_ip` varchar(45) NOT NULL DEFAULT '',
  `status` varchar(20) NOT NULL DEFAULT 'Present',
  `note` varchar(255) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`,`att_date`),
  KEY `idx_attendance_user_date` (`user_id`,`att_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attendance_permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `from_date` date NOT NULL,
  `to_date` date NOT NULL,
  `in_cutoff` varchar(8) NOT NULL DEFAULT '',
  `out_cutoff` varchar(8) NOT NULL DEFAULT '',
  `reason` varchar(190) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_att_perm_user` (`user_id`,`from_date`,`to_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `call_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `phone` varchar(24) NOT NULL DEFAULT '',
  `contact_name` varchar(120) NOT NULL DEFAULT '',
  `direction` varchar(12) NOT NULL DEFAULT 'outgoing',
  `call_at` datetime NOT NULL,
  `duration` int(11) NOT NULL DEFAULT 0,
  `source` varchar(12) NOT NULL DEFAULT 'manual',
  `note` varchar(255) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `chat_group_members` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `group_id` int(11) NOT NULL DEFAULT 0,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `added_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `group_id` (`group_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `chat_group_reads` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `group_id` int(11) NOT NULL DEFAULT 0,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `last_read_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `group_id` (`group_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `chat_groups` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `description` varchar(190) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `chats` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sender_id` int(11) NOT NULL,
  `receiver_id` int(11) NOT NULL,
  `message` text NOT NULL,
  `is_read` int(11) NOT NULL DEFAULT 0,
  `group_id` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_chats_pair` (`sender_id`,`receiver_id`,`id`),
  KEY `idx_chats_unread` (`receiver_id`,`is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `client_remarks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) NOT NULL,
  `status` varchar(60) NOT NULL,
  `remark` text NOT NULL,
  `remark_date` date NOT NULL,
  `remark_time` varchar(8) NOT NULL,
  `next_follow_at` datetime DEFAULT NULL,
  `follow_note` varchar(255) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_remarks_client` (`client_id`,`remark_date`,`remark_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `clients` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `client_name` varchar(120) NOT NULL,
  `company_name` varchar(160) NOT NULL,
  `mobile` varchar(15) NOT NULL,
  `email` varchar(150) NOT NULL,
  `state` varchar(80) NOT NULL,
  `city` varchar(80) NOT NULL,
  `plan` varchar(190) NOT NULL,
  `assigned_user_id` int(11) NOT NULL,
  `portal_userid` varchar(80) NOT NULL DEFAULT '',
  `portal_password` varchar(120) NOT NULL DEFAULT '',
  `status` varchar(60) NOT NULL DEFAULT 'New',
  `status_unlocked` int(11) NOT NULL DEFAULT 0,
  `source` varchar(40) NOT NULL DEFAULT '',
  `last_contact_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_clients_status` (`status`),
  KEY `idx_clients_assigned` (`assigned_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `collections` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) DEFAULT NULL,
  `company_name` varchar(160) NOT NULL,
  `client_name` varchar(120) NOT NULL,
  `mobile` varchar(15) NOT NULL,
  `plan` varchar(190) NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `collection_date` date NOT NULL,
  `user_id` int(11) NOT NULL,
  `assigned_user_id` int(11) NOT NULL DEFAULT 0,
  `created_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_collections_date` (`collection_date`),
  KEY `idx_collections_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `daily_reports` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `report_date` date NOT NULL,
  `calls_total` int(11) NOT NULL DEFAULT 0,
  `calls_incoming` int(11) NOT NULL DEFAULT 0,
  `calls_outgoing` int(11) NOT NULL DEFAULT 0,
  `talk_seconds` int(11) NOT NULL DEFAULT 0,
  `prospect` int(11) NOT NULL DEFAULT 0,
  `completed` int(11) NOT NULL DEFAULT 0,
  `note` text NOT NULL,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`,`report_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `edit_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `batch_id` varchar(40) NOT NULL,
  `entity_type` varchar(30) NOT NULL,
  `entity_id` int(11) NOT NULL DEFAULT 0,
  `entity_label` varchar(190) NOT NULL DEFAULT '',
  `client_id` int(11) DEFAULT NULL,
  `field_name` varchar(60) NOT NULL,
  `old_value` text DEFAULT NULL,
  `new_value` text DEFAULT NULL,
  `changed_by` int(11) NOT NULL DEFAULT 0,
  `changed_at` datetime NOT NULL,
  `ip` varchar(45) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_editlog_batch` (`batch_id`),
  KEY `idx_editlog_client` (`client_id`,`changed_at`),
  KEY `idx_editlog_when` (`changed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `eod_reports` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `report_date` varchar(10) NOT NULL,
  `clients_new` int(11) NOT NULL DEFAULT 0,
  `clients_updated` int(11) NOT NULL DEFAULT 0,
  `calls_total` int(11) NOT NULL DEFAULT 0,
  `requirement` text NOT NULL,
  `notes` text NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`,`report_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `events` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(160) NOT NULL,
  `event_date` date NOT NULL,
  `event_time` varchar(8) DEFAULT NULL,
  `note` text NOT NULL,
  `color` varchar(20) NOT NULL DEFAULT '#6366f1',
  `created_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL,
  `visibility` varchar(12) NOT NULL DEFAULT 'all',
  `audience` text DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_events_date` (`event_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `identifier` varchar(80) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `success` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `mobile_registry` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `mobile` varchar(15) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `note` varchar(190) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `mobile` (`mobile`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `otps` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `otp_hash` varchar(255) NOT NULL,
  `email` varchar(150) NOT NULL,
  `expires_at` datetime NOT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `consumed` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `recycle_bin` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `entity_type` varchar(30) NOT NULL,
  `entity_id` int(11) NOT NULL DEFAULT 0,
  `title` varchar(190) NOT NULL DEFAULT '',
  `subtitle` varchar(190) NOT NULL DEFAULT '',
  `payload` mediumtext DEFAULT NULL,
  `deleted_by` int(11) NOT NULL DEFAULT 0,
  `deleted_at` datetime NOT NULL,
  `restored_by` int(11) NOT NULL DEFAULT 0,
  `restored_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `route_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `token` varchar(24) NOT NULL,
  `query_sig` char(40) NOT NULL,
  `query_str` text NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token` (`token`),
  UNIQUE KEY `query_sig` (`query_sig`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `settings` (
  `key_name` varchar(80) NOT NULL,
  `value` text NOT NULL,
  PRIMARY KEY (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `status_reports` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `report_date` date NOT NULL,
  `status` varchar(60) NOT NULL,
  `qty` int(11) NOT NULL DEFAULT 0,
  `note` varchar(250) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`,`report_date`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `statuses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(60) NOT NULL,
  `color` varchar(20) NOT NULL DEFAULT '#64748b',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tasks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(190) NOT NULL,
  `details` text NOT NULL,
  `assigned_to` int(11) NOT NULL DEFAULT 0,
  `assigned_by` int(11) NOT NULL DEFAULT 0,
  `team_id` int(11) NOT NULL DEFAULT 0,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `priority` varchar(10) NOT NULL DEFAULT 'Normal',
  `status` varchar(20) NOT NULL DEFAULT 'Open',
  `due_date` date DEFAULT NULL,
  `due_time` varchar(8) NOT NULL DEFAULT '',
  `completed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `teams` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `team_name` varchar(100) NOT NULL,
  `leader_id` int(11) NOT NULL DEFAULT 0,
  `description` varchar(255) NOT NULL DEFAULT '',
  `status` varchar(20) NOT NULL DEFAULT 'Active',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(80) NOT NULL,
  `mobile` varchar(15) NOT NULL,
  `email` varchar(150) NOT NULL,
  `userid` varchar(60) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` varchar(20) NOT NULL DEFAULT 'Team Member',
  `department` varchar(60) NOT NULL DEFAULT '',
  `team_id` int(11) NOT NULL DEFAULT 0,
  `team_leader_id` int(11) NOT NULL DEFAULT 0,
  `must_change_pass` int(11) NOT NULL DEFAULT 0,
  `status` varchar(20) NOT NULL DEFAULT 'Active',
  `last_seen` datetime DEFAULT NULL,
  `att_in_cutoff` varchar(8) DEFAULT NULL,
  `att_out_cutoff` varchar(8) DEFAULT NULL,
  `att_perm_note` varchar(190) NOT NULL DEFAULT '',
  `att_perm_until` date DEFAULT NULL,
  `att_self_mark` varchar(10) NOT NULL DEFAULT '',
  `chat_last_id` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `userid` (`userid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Indexes ----------



-- ---------- Default statuses ----------
INSERT INTO `statuses` (`id`,`name`,`color`,`sort_order`) VALUES
(1,'New','#6366f1',1),
(2,'Cold','#0ea5e9',2),
(3,'Warm','#f59e0b',3),
(4,'Hot','#ef4444',4),
(5,'Prospect','#8b5cf6',5),
(6,'Expected Closing','#14b8a6',6),
(7,'Closed','#64748b',7),
(8,'Active','#22c55e',8),
(9,'Completed','#10b981',9);

-- ---------- Default admin (admin / Admin@123 — login ke baad turant badlein) ----------
INSERT INTO `users` (`id`,`username`,`mobile`,`email`,`userid`,`password_hash`,`role`,`status`,`last_seen`,`created_at`) VALUES
(1,'Rahul Patel','9825012345','admin@rpmaster.com','admin','$2y$12$QLj9z..X7M9WBmkY1BjaueQnlVyi57.9lq1YDtZNoFmt05tWeZZKe','Admin','Offline',NULL,NOW());

-- ---------- Settings (v2.3 role + module defaults) ----------
INSERT INTO `settings` (`key_name`,`value`) VALUES
('app_name','RP Master CRM'),
('demo_mode','1'),   -- OTP screen par demo code dikhe (live par Admin se off karein)
('network_allowed_prefixes','192.168.,10.,172.16.,172.17.,172.18.,172.19.,172.2,127.,::1'),
('network_lock_enabled','0'),
('editor_all_clients','1'),
('final_status','Completed'),
('smtp_enabled','0'),
('smtp_from','no-reply@rpmaster.local'),
('smtp_from_name','RP Master CRM'),
('smtp_host',''),
('smtp_password',''),
('smtp_port','587'),
('smtp_secure','tls'),
('smtp_username',''),
('rp_admin_roles','Manager,Technical,HR'),
('rp_tl_scope','team'),
('rp_global_mobile_lock','1'),
('rp_show_owner_on_dupe','1'),
('rp_dup_mask_owner','0'),
('rp_follow_hide_until','1'),
('rp_follow_require_time','1'),
('rp_follow_sort_top','1'),
('rp_follow_grace_hours','0'),
('rp_status_datetime_lock','1'),
('rp_search_by_mobile','1'),
('rp_search_scope','all'),
('rp_tasks_enabled','1'),
('rp_announce_enabled','1'),
('rp_activity_feed','1'),
('rp_lead_auto_assign','round_robin'),
('rp_hr_can_users','1'),
('rp_tech_can_users','0'),
('rp_manager_can_settings','1'),
('rp_leave_approval','1'),
('rp_leave_max_days','15'),
('rp_probation_reminder','1'),
('rp_client_stale_days','7'),
('rp_export_require_perm','1');

SET FOREIGN_KEY_CHECKS = 1;
