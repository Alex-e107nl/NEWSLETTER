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
  PRIMARY KEY  (newsletter_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Pending subscriptions (unverified email signups)
CREATE TABLE newsletter_pending (
  pending_id int(10) unsigned NOT NULL auto_increment,
  pending_email varchar(255) NOT NULL,
  pending_name varchar(100) DEFAULT '',
  pending_token varchar(64) NOT NULL,
  pending_ip varchar(45) DEFAULT '',
  pending_datestamp int(10) unsigned NOT NULL,
  pending_confirmed tinyint(1) unsigned NOT NULL default '0',
  PRIMARY KEY  (pending_id),
  UNIQUE KEY email_token (pending_email, pending_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Newsletter preferences (per-plugin settings)
CREATE TABLE newsletter_prefs (
  pref_name varchar(50) NOT NULL,
  pref_value text,
  PRIMARY KEY  (pref_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;