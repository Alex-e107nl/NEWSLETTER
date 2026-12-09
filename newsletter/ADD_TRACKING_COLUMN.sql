-- E107 Newsletter Plugin v2.0 - Add Read Tracking Column
-- Run this in phpMyAdmin or MySQL client to add per-newsletter tracking support

ALTER TABLE e107_newsletter 
ADD COLUMN newsletter_tracking tinyint(1) unsigned NOT NULL default '0' AFTER newsletter_issue;

-- Verify the column was added
DESCRIBE e107_newsletter;