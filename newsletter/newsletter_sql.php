CREATE TABLE newsletter (
  newsletter_id int(10) unsigned NOT NULL auto_increment,
  newsletter_datestamp int(10) unsigned NOT NULL,
  newsletter_title varchar(200) NOT NULL,
  newsletter_text text NOT NULL,
  newsletter_template varchar(50) NOT NULL DEFAULT '',
  newsletter_header text NOT NULL,
  newsletter_footer text NOT NULL,
  newsletter_subscribers text NOT NULL,
  newsletter_parent int(11) NOT NULL,
  newsletter_flag tinyint(4) NOT NULL,
  newsletter_issue varchar(100) NOT NULL,
  newsletter_tracking tinyint(1) unsigned NOT NULL default '0',
  newsletter_captcha tinyint(1) unsigned NOT NULL default '0',
  newsletter_confirmed_at int(11) DEFAULT NULL,
  PRIMARY KEY  (newsletter_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Newsletter preferences (per-plugin settings)
CREATE TABLE newsletter_prefs (
  pref_name varchar(50) NOT NULL,
  pref_value text,
  PRIMARY KEY  (pref_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Pending confirmations (double opt-in)
CREATE TABLE IF NOT EXISTS newsletter_pending (
  pending_id int(11) NOT NULL AUTO_INCREMENT,
  pending_email varchar(255) NOT NULL,
  pending_name varchar(255) NOT NULL,
  pending_token varchar(64) NOT NULL,
  pending_expires_at int(11) NOT NULL,
  pending_created_at int(11) NOT NULL,
  pending_ip varchar(45) NOT NULL DEFAULT '',
  PRIMARY KEY (pending_id),
  UNIQUE KEY pending_email (pending_email),
  KEY pending_token (pending_token),
  KEY pending_expires_at (pending_expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
