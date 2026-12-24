-- Paragon: article delete/restore, kept copies of deleted orders, activity log
-- Run in phpMyAdmin on the app database BEFORE deploying the matching code,
-- after taking a backup (phpMyAdmin > Export > Quick > SQL). Run it once.
-- It only adds things; the code that is live now keeps working after it.

-- 1. Articles can be deleted and restored (hidden, not erased)
ALTER TABLE dumpv2
  ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL,
  ADD COLUMN deleted_by VARCHAR(150) NULL DEFAULT NULL,
  ADD INDEX idx_dumpv2_article_deleted (article, deleted_at);

-- 2. Deleted orders are moved here, whole, instead of being erased.
--    Same columns as csv_data_new, plus who deleted them and when.
CREATE TABLE IF NOT EXISTS csv_data_new_deleted LIKE csv_data_new;
ALTER TABLE csv_data_new_deleted
  MODIFY id INT NOT NULL,
  DROP PRIMARY KEY,
  ADD COLUMN archive_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST,
  ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL,
  ADD COLUMN deleted_by VARCHAR(150) NULL DEFAULT NULL,
  ADD COLUMN delete_log_id INT NULL DEFAULT NULL,
  ADD INDEX idx_deleted_order_id (id),
  ADD INDEX idx_deleted_log (delete_log_id);

-- 3. Activity log
CREATE TABLE IF NOT EXISTS activity_log (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  created_at DATETIME NOT NULL,
  actor_type VARCHAR(10) NOT NULL COMMENT 'admin, app or system',
  actor_id INT NULL,
  actor_name VARCHAR(150) NULL,
  actor_mobile VARCHAR(20) NULL,
  action VARCHAR(50) NOT NULL,
  entity VARCHAR(30) NOT NULL,
  entity_key VARCHAR(150) NULL,
  summary VARCHAR(255) NULL,
  details MEDIUMTEXT NULL COMMENT 'JSON: values before and after',
  ip VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  KEY idx_activity_time (created_at),
  KEY idx_activity_action (action, created_at),
  KEY idx_activity_entity (entity, entity_key),
  KEY idx_activity_mobile (actor_mobile)
) DEFAULT CHARSET=utf8mb4;
