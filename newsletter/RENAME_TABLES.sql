-- E107 Newsletter Plugin v2.0 - Table Rename Migration Script
-- Run this in phpMyAdmin or MySQL client to rename tables for consistency

-- Rename nl_pending to newsletter_pending
ALTER TABLE e107_nl_pending RENAME TO e107_newsletter_pending;

-- Rename nl_prefs to newsletter_prefs  
ALTER TABLE e107_nl_prefs RENAME TO e107_newsletter_prefs;

-- Verify the changes
SELECT TABLE_NAME, TABLE_COLLATION 
FROM information_schema.TABLES 
WHERE TABLE_SCHEMA = DATABASE() 
AND TABLE_NAME LIKE 'e107_newsletter%'
ORDER BY TABLE_NAME;