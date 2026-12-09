-- E107 Newsletter Plugin v2.0 - Fix Table Collation to utf8mb4_general_ci
-- Run this in phpMyAdmin or MySQL client

-- Convert newsletter_pending table to use utf8mb4_general_ci
ALTER TABLE e107_newsletter_pending 
CONVERT TO CHARACTER SET utf8mb4 
COLLATE utf8mb4_general_ci;

-- Convert newsletter_prefs table to use utf8mb4_general_ci  
ALTER TABLE e107_newsletter_prefs 
CONVERT TO CHARACTER SET utf8mb4 
COLLATE utf8mb4_general_ci;

-- Verify the changes
SELECT 
    TABLE_NAME, 
    TABLE_COLLATION,
    ENGINE
FROM information_schema.TABLES 
WHERE TABLE_SCHEMA = DATABASE() 
AND TABLE_NAME IN ('e107_newsletter_pending', 'e107_newsletter_prefs')
ORDER BY TABLE_NAME;