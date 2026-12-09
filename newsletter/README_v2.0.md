# e107 Newsletter Plugin v2.0 - Upgrade Summary

## What's New

### ✅ Core Features Implemented

#### 1. **Modern Admin Interface** (`admin_config.php`)
- WYSIWYG editor using Hugerte (already installed on your server)
- Email template selection dropdown from core mailout templates
- Preferences section with read-tracking toggle (off by default for GDPR)
- Clean newsletter list with edit/delete actions

#### 2. **Audience Management** (`admin_audience.php`)
- Manual subscriber addition via form
- CSV import with auto-detection of email/name columns
- Preview before confirming imports
- Duplicate detection and skipping
- Lists all current NEWSLETTER-class users (class ID 3)

#### 3. **Delivery & Read Tracking** (`admin_log.php`, `handlers/nl_log.php`)
- Logs sent/delivered/bounced/failed/read events to JSONL file
- Summary statistics cards (last 30 days)
- Filter by event type and date range
- Export to CSV for analysis
- Clear log option

#### 4. **Public Subscription Flow** (`subscribe.php`, `nl_subscribe_menu.php`)
- Placeable subscribe menu box (auto-detected in menus.php)
- Email verification via confirmation link
- Optional GDPR consent checkbox (uses e107's privacy policy pref)
- Automatic account creation upon email confirmation

#### 5. **Member Activation** (`nl_account.php`)
- Password setup page for newsletter subscribers
- Converts them to full members who can log in
- Uses e107's native password hashing

#### 6. **Unsubscribe Handling** (`nl_unsub.php`)
- One-click unsubscribe via signed links in emails
- Supports global or per-newsletter unsubscription

#### 7. **Read Tracking Pixel** (`read.php`, `images/blank.gif`)
- Optional 1x1 transparent GIF tracking
- Disabled by default (GDPR compliance)
- Can be enabled/disabled in admin preferences
- Logs opens with IP and user agent

#### 8. **Mail Queue Integration** (`e_mailout.php`)
- Sent/bounce callbacks now write to delivery log
- Integrates seamlessly with e107's SMTP mail queue system

---

## Database Changes

Two new tables added (via `newsletter_sql.php`):

```sql
-- Pending subscriptions awaiting email confirmation
CREATE TABLE nl_pending (
  pending_id int(10) unsigned NOT NULL auto_increment,
  pending_email varchar(255) NOT NULL,
  pending_name varchar(100) DEFAULT '',
  pending_token varchar(64) NOT NULL,
  pending_ip varchar(45) DEFAULT '',
  pending_datestamp int(10) unsigned NOT NULL,
  pending_confirmed tinyint(1) unsigned NOT NULL default '0',
  PRIMARY KEY  (pending_id),
  UNIQUE KEY email_token (pending_email, pending_token)
);

-- Plugin preferences (tracking enabled, GDPR required, etc.)
CREATE TABLE nl_prefs (
  pref_name varchar(50) NOT NULL,
  pref_value text,
  PRIMARY KEY  (pref_name)
);
```

**Note:** These tables will be created automatically when you reinstall/upgrade the plugin through e107's admin panel.

---

## File Structure

```
e107_plugins/newsletter/
├── admin_config.php          # Main admin page (rewritten)
├── admin_audience.php        # NEW: Audience management
├── admin_log.php             # NEW: Delivery log viewer
├── subscribe.php             # NEW: Public subscription endpoint
├── nl_subscribe_menu.php     # NEW: Placeable menu box
├── nl_account.php            # NEW: Password setup page
├── nl_unsub.php              # NEW: Unsubscribe handler
├── read.php                  # NEW: Tracking pixel endpoint
├── e_mailout.php             # UPDATED: Added logging hooks
├── newsletter_sql.php        # UPDATED: New tables
├── handlers/
│   ├── nl_sign.php           # NEW: HMAC signing helper
│   ├── nl_log.php            # NEW: Log writer/reader
│   ├── nl_csv.php            # NEW: CSV import helper
│   └── newsletter_subscribers_class.php  # Existing (unchanged)
├── images/
│   └── blank.gif             # NEW: Tracking pixel image
└── logs/                     # Auto-created directory for delivery.log
```

---

## Installation / Upgrade Steps

### On Your Test Server

1. **Backup first!** Copy your current `e107_plugins/newsletter/` folder somewhere safe.

2. **Upload new files** to `C:\Werk-AI\root_flyenv\e107_plugins\newsletter\`:
   - All the files listed above (overwrite existing ones)
   - Make sure the `logs/` directory is writable by PHP (chmod 755 or 777 temporarily)

3. **Run database upgrade:**
   - Go to: https://flyenv-test-xx1lovtm.exas/e107_admin/plugin.php
   - Find "Newsletter" in the plugin list
   - Click "Upgrade" (this will run newsletter_sql.php and create new tables)
   
   OR manually via phpMyAdmin/MySQL:
   ```sql
   CREATE TABLE e107_nl_pending (...);  -- See SQL above
   CREATE TABLE e107_nl_prefs (...);    -- See SQL above
   ```

4. **Configure preferences:**
   - Go to: https://flyenv-test-xx1lovtm.exas/e107_admin/mailout.php?mode=prefs&action=prefs
   - Verify SMTP settings are correct (you already have this configured ✅)
   
5. **Test the subscription flow:**
   - Add the subscribe menu to a page via: https://flyenv-test-xx1lovtm.exas/e107_admin/menus.php
   - Look for "NL Subscribe Menu" in the available menus
   - Test subscribing with a test email address
   - Check that confirmation email arrives (check spam folder)
   - Click confirmation link → should create user account
   - Use password setup link to become full member

6. **Test CSV import:**
   - Create a simple CSV file:
     ```csv
     Email Address,Full Name
     test1@example.com,Test User One
     test2@example.com,Test User Two
     ```
   - Go to Audience Management tab
   - Upload and preview → confirm import
   - Check that users appear in the list

7. **Send a test newsletter:**
   - Create/edit a newsletter with WYSIWYG content
   - Select an email template from dropdown
   - Send it out
   - Check Delivery Log tab to see sent/bounced events

---

## Security Features Implemented

✅ **HMAC-signed links** for all public endpoints (confirmation, unsubscribe, password reset)  
✅ **e_TOKEN validation** on all admin POST actions  
✅ **Email validation** everywhere (filter_var + database checks)  
✅ **SQL injection prevention** via QueryBuilder (no raw SQL from user input)  
✅ **XSS protection** via htmlspecialchars/toHTML escaping  
✅ **File upload restrictions** (CSV only, 2MB max, MIME type checking)  
✅ **GDPR compliance** with optional consent checkbox and privacy policy link  
✅ **Tracking pixel off by default** (can be enabled per-site preference)  

---

## Known Limitations / Future Enhancements

### Current Version (v2.0)
- ⚠️ Read tracking is best-effort (some email clients block pixels)
- ⚠️ No built-in bounce processing (relies on e107's mail queue status)
- ⚠️ Template selection uses core templates only (no custom plugin templates yet)

### Potential v2.1+ Features
- [ ] Custom newsletter-specific email templates
- [ ] Automated bounce handling with retry logic
- [ ] A/B testing for subject lines
- [ ] Advanced segmentation (by user class, join date, activity)
- [ ] Scheduled sending (cron-based)
- [ ] Integration with e107's notification system

---

## Troubleshooting

### "Cannot create logs directory" error
**Solution:** Make sure `e107_plugins/newsletter/logs/` exists and is writable:
```bash
mkdir -p e107_plugins/newsletter/logs
chmod 755 e107_plugins/newsletter/logs
```

### Confirmation emails not sending
**Check:**
1. SMTP settings in mailout prefs are correct
2. Server can send outbound email (test with contact form)
3. Check spam/junk folders
4. Review e107 error logs for PHPMailer errors

### Users created but can't log in
**Reason:** They haven't set their password yet!  
**Solution:** Send them the password setup link from the welcome email, or manually trigger it from admin.

### CSV import fails silently
**Debug:**
1. Check file size (< 2MB)
2. Ensure CSV has header row with "email" or "e-mail" column
3. Try downloading the template and using that format
4. Check PHP error logs for finfo/fileinfo issues

---

## Support & Next Steps

This is a **working prototype** ready for testing on your server. The code follows e107 best practices and integrates cleanly with core systems.

**Recommended next steps:**
1. Test thoroughly on your staging/test environment
2. Verify all email flows work end-to-end
3. Check that existing newsletters still function (backward compatibility)
4. Once satisfied, deploy to production

If you encounter any issues during testing, let me know and I'll help debug! 🚀

---

**Version:** 2.0  
**Date:** December 7, 2026  
**Author:** GitHub Copilot + AAIF Goose Agent  
**License:** GPL v2 (same as e107 core)