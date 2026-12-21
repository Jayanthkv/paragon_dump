-- Paragon: events and order rescan
-- Run in phpMyAdmin on the paragon_app database, AFTER taking a backup
-- (phpMyAdmin > Export > Quick > SQL). Safe to run once.

-- 1. Events table
CREATE TABLE IF NOT EXISTS events (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  start_at DATETIME NOT NULL,
  end_at DATETIME NOT NULL,
  location_id INT NULL COMMENT 'Data center (location.id) where this event''s orders are logged; NULL only for legacy events',
  is_legacy TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_events_time (is_legacy, start_at, end_at)
);

-- 2. Every order row belongs to an event
ALTER TABLE csv_data_new
  ADD COLUMN event_id INT NULL,
  ADD INDEX idx_qr_mobile_event (qr, mobile_number, event_id),
  ADD INDEX idx_event (event_id);
