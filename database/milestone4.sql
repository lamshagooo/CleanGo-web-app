-- CLEANGO - Milestone 4 update for an existing cleango_db database.
-- Run this once if you imported cleango.sql before Milestone 4.
-- A fresh import of cleango.sql already contains these changes.
--
-- Safe to run: it deletes nothing, and running it a second time
-- changes nothing (the column is only added when it is missing).

USE cleango_db;

-- 1. The booking form saves the address chosen with the Nominatim search.
--    Add the column only if it does not exist yet (works on MySQL and MariaDB).
SET @column_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = 'cleango_db'
      AND TABLE_NAME = 'bookings'
      AND COLUMN_NAME = 'address'
);

SET @sql = IF(@column_exists = 0,
    'ALTER TABLE bookings ADD COLUMN address VARCHAR(255) NULL',
    'SELECT ''address column already exists'' AS info');

PREPARE statement FROM @sql;
EXECUTE statement;
DEALLOCATE PREPARE statement;

-- 2. Give the four sample users a real password hash so they can log in.
--    Demo password for all four: Password123!
--    Only these four sample accounts are changed. Running it again sets the same value.
UPDATE users
SET password = '$2y$10$/cPQMM28wD3l2MQALRBC8e1GKM0WVgWHMLe.fuJhcLH0VCSUptoc.'
WHERE email IN ('amila@example.com', 'sara@example.com', 'ema@example.com', 'admin@example.com');
