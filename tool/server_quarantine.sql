-- ============================================================================
-- Server Quarantine - Database schema
-- ============================================================================
-- Version:  2.2.0
-- Repo:     https://github.com/<your-org>/phpipam-quarantine
-- License:  GPL-3.0-or-later (see LICENSE in repository root)
--
-- This file is idempotent — safe to run multiple times against the same
-- database. New installs and upgrades from any previous version can use the
-- same file.
--
-- Usage:
--   mysql -u phpipam -p phpipam < server_quarantine.sql
-- ============================================================================

-- Table for quarantined server names
CREATE TABLE IF NOT EXISTS `server_quarantine` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `server_name` VARCHAR(128) NOT NULL,
  `registered_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  `registered_by` VARCHAR(64) DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_server_name` (`server_name`),
  KEY `idx_expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Simple key/value settings table
CREATE TABLE IF NOT EXISTS `server_quarantine_settings` (
  `setting_key`   VARCHAR(64)  NOT NULL,
  `setting_value` VARCHAR(255) NOT NULL,
  `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default quarantine period: 7 months. INSERT IGNORE preserves existing value on re-runs.
INSERT IGNORE INTO `server_quarantine_settings` (`setting_key`, `setting_value`)
VALUES ('quarantine_months', '7');
