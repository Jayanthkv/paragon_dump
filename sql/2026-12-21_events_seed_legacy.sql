-- Paragon: put existing orders into one legacy event per month.
-- Run in phpMyAdmin AFTER 2026-12-21_events_migration.sql. Safe to re-run:
-- it only creates missing legacy months and only fills rows with no event.

INSERT INTO events (name, start_at, end_at, location_id, is_legacy)
SELECT CONCAT('Legacy ', DATE_FORMAT(m.month_start, '%b %Y')),
       m.month_start,
       DATE_ADD(m.month_start, INTERVAL 1 MONTH),
       NULL,
       1
  FROM (SELECT DISTINCT STR_TO_DATE(DATE_FORMAT(acutal_date, '%Y-%m-01'), '%Y-%m-%d') AS month_start
          FROM csv_data_new
         WHERE event_id IS NULL AND acutal_date IS NOT NULL AND acutal_date >= '1000-01-01') m
 WHERE NOT EXISTS (SELECT 1 FROM events e WHERE e.is_legacy = 1 AND e.start_at = m.month_start);

UPDATE csv_data_new c
  JOIN events e
    ON e.is_legacy = 1
   AND e.start_at = STR_TO_DATE(DATE_FORMAT(c.acutal_date, '%Y-%m-01'), '%Y-%m-%d')
   SET c.event_id = e.id
 WHERE c.event_id IS NULL;

-- Check: should return 0 (rows with no date or an empty 0000-00-00 date stay without an event)
SELECT COUNT(*) AS rows_without_event FROM csv_data_new WHERE event_id IS NULL AND acutal_date IS NOT NULL AND acutal_date >= '1000-01-01';
