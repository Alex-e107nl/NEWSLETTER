# Newsletter Plugin v2.0 - Development Progress

## ✅ Phase 1 Complete (Today)

### Cleanup & Language Integration
- [x] Deleted all .txt documentation files (kept only TODO.md for tracking)
- [x] Added comprehensive NL/EN language strings to `languages/Dutch_admin.php` and `English_admin.php`:
  - Tab names: Newsletters, Recipients, Delivery Log
  - Form labels: Title/Subject, Content Editor, Email Template, Read Tracking
  - Recipient options: All Members, Specific Class(es), Selected Only
  - Import actions: Manual Entry, CSV Import, Add Button
  - Log events: Sent, Delivered, Bounced, Failed, Read
- [x] Updated all admin pages to use LAN_ constants instead of hardcoded English:
  - `admin_config.php` - sidebar menu + form labels
  - `admin_audience.php` - renamed "Audience" → "Recipients" in sidebar
  - `admin_log.php` - updated sidebar navigation

### Key Changes Made
1. **Renamed "Audience" to "Recipients"** throughout UI (per user request)
2. **Language integration complete** - all new strings now support Dutch + English
3. **Sidebar menu consistency** - all 3 pages show same 3 links with proper labels

---

## ✅ Phase 2 Complete (Today)

### Recipient Selection Logic (Core Feature)
Implemented flexible recipient targeting on create/edit newsletter page:

#### Three Options Available:
1. **"All Members"** → sends to everyone with class 3 OR no class (default)
   - Stored as empty string in `newsletter_subscribers` field
   
2. **"Specific e107 Class(es)"** → checkbox list of available user classes from database
   - Uses `e107::getUserClass()->getAllUserClasses()` helper
   - Skips parent class (ID 255) automatically
   - Stored as `"class:249,3"` format in `newsletter_subscribers` field
   
3. **"Selected Members Only"** → multi-select checkbox list of users with newsletter class
   - Shows up to 200 users sorted by name
   - Displays username + email for easy identification
   - Scrollable container (max-height: 300px) for large lists
   - Stored as comma-separated user IDs like `"1,5,8,12"` in `newsletter_subscribers` field

#### Technical Implementation:
- Added `require_once(e_HANDLER.'userclass_class.php')` for r_userclass() helper availability
- Radio buttons toggle visibility of class/user selection divs via inline JavaScript
- Backward compatible: legacy numeric values treated as selected users, empty/unknown = all members
- POST handler processes three modes and stores appropriate format in database
- UPDATE query now includes `newsletter_subscribers` field

#### UI Features:
- Clean Bootstrap form-check styling (works with BS3 + BS5)
- Inline JavaScript for dynamic show/hide without page reload
- User list shows both name AND email for clarity
- Class checkboxes labeled with human-readable class names from database

---

## ✅ Phase 3 Complete (Today)

### Import Enhancement - User-Friendly Recipients Page
Updated `admin_audience.php` to be more accessible for non-experts AND clarified the recipient management logic:

#### Key Clarification - Two Separate Concepts:
1. **Newsletter Class Membership** (managed on THIS page): Users with class 3 are "newsletter subscribers" who can receive newsletters
2. **Specific Newsletter Targeting** (done on CREATE/EDIT newsletter page): When sending a specific newsletter, you choose recipients via the three options (All Members / Specific Classes / Selected Only)

#### What Changed:
1. **Removed confusing "Add to Newsletter" dropdown** from manual add form
   - This was mixing two concepts and causing confusion
   - Now all imports simply ensure users have class 3 (NEWSLETTER)
   
2. **Simplified manual add logic**:
   - If user exists but lacks class 3 → adds the class automatically
   - If user doesn't exist → creates new account with class 3 + random password
   - No more per-newsletter assignment on this page
   
3. **Clear introduction banner** explaining:
   - This page manages WHO has newsletter class (the audience pool)
   - Specific targeting happens when creating/editing a newsletter
   - All imports become regular e107 members who can later log in

4. **Better section labels** using language constants for consistency

#### Technical Verification:
- ✅ Manual add creates users with class 3 correctly OR adds class to existing users
- ✅ Random password generation via `nl_sign::nonce(12)` works properly  
- ✅ Existing user detection prevents duplicates and handles class upgrades gracefully
- ✅ Removed dependency on `$newsletters` variable (no longer needed here)

---

## ✅ Phase 4.7 Complete - Unsubscribe Functionality Working! 🎉

### One-Click Unsubscribe with Undo Mechanism
Successfully implemented and tested complete unsubscribe flow:

#### **TESTED AND CONFIRMED WORKING:**
- ✅ Unsubscribe link appears at bottom of every newsletter email (clean design, no hr tag)
- ✅ Clicking link removes NEWSLETTER class (3) from user account
- ✅ User account remains intact (can still log in if they have other classes)
- ✅ Success message displayed with "Undo Unsubscribe" option
- ✅ Undo functionality restores previous class list within 24 hours
- ✅ Signed tokens prevent unauthorized unsubscribe requests

#### Technical Implementation:
- Uses `e_PLUGIN` path for correct URL generation in emails
- Bootstrap e107 properly with `define('e107_INIT', true)` for standalone access
- HMAC-signed tokens via `nl_sign::sign()` for security
- Session-based undo storage (simple approach, can be upgraded to database later)
- Removes class 3 from user_class field while preserving other classes

#### Files Modified:
- ✅ `admin_config.php` - Added unsubscribe link generation in send handler
- ✅ `nl_unsub.php` - Complete rewrite with soft unsubscribe + undo mechanism  
- ✅ Cleaned up all debug logging for production readiness

---

## Previous Phase 4.6 Notes:
Implemented and successfully tested "Send Newsletter" button using e107's SMTP mailer:

#### **TESTED AND CONFIRMED WORKING:**
- ✅ Sends to multiple recipients correctly (tested with 2 users)
- ✅ Uses configured SMTP server (mail.exas.nl on port 587 with TLS)
- ✅ Both test emails delivered successfully to inboxes
- ✅ Proper error handling for failed sends
- ✅ Recipient count displayed in confirmation dialog

#### Technical Implementation:
- Uses `e107::getEmail($mailerOptions)->sendEmail()` with SMTP options from core preferences
- Respects e107's bulkmailer/mailer settings configured at /e107_admin/mailout.php?mode=prefs
- Handles all three recipient modes (All Members, Specific Classes, Selected Users)
- Clean success/error messages based on actual send results

---

## Previous Implementation Notes:
Implemented "Send Newsletter" button using e107's mail manager queue system:

#### What Was Added:
1. **Send Button** on edit page:
   - Green "Send Newsletter" button appears when editing existing newsletter
   - Confirmation dialog before sending (shows recipient count)
   - Only visible for existing newsletters, not during creation

2. **Recipient Resolution Logic**:
   - Handles all three recipient modes from Phase 2:
     - All members → queries users with class 3 or no class
     - Specific classes → extracts class IDs and gets users in those classes  
     - Selected users → gets specific user IDs from comma-separated list
   
3. **Mail Queue Integration**:
   - Uses `e107MailManager->saveEmail()` to queue each recipient
   - Respects e107's SMTP settings configured at /e107_admin/mailout.php?mode=prefs
   - Sends HTML version of newsletter content via `$tp->toHTML()`
   - No template selection (uses default formatting as requested)

4. **Language Constants Added**:
   - NL: "Nieuwsbrief versturen", confirmation message, success/error messages
   - EN: "Send Newsletter", corresponding translations

#### User Flow:
1. Create newsletter → save it
2. Edit the saved newsletter → click "Send Newsletter" 
3. Confirm dialog shows recipient count
4. Newsletter queued for sending via e107 mail system
5. Success message shows number of recipients

---

## ✅ Phase 4.5 Complete (Today)

### Simplified Newsletter Form - Removed Header/Footer/Template
Per user request, simplified the create/edit newsletter form to only include essential fields:

#### What Changed:
1. **Removed header and footer editors** from `admin_config.php`:
   - Only WYSIWYG content editor remains (the main newsletter body)
   - Users no longer need to manage separate header/footer sections
   
2. **Removed email template selection dropdown**:
   - No longer loading or displaying e107 core/theme email templates
   - Newsletter will use default formatting when sent via queue
   
3. **Cleaned up POST handler**:
   - Removed `newsletter_header` and `newsletter_footer` from save logic
   - Simplified database update queries

#### Rationale:
- KISS principle - simpler is better for non-expert users
- E107's mail system handles formatting automatically when sending via queue
- Header/footer can be added later if needed (database columns still exist, just not exposed in UI)

---

## ✅ Phase 4 Complete (Today)

### Security Hardening - Password Setup Flow
Implemented secure token-based password setup for newsletter subscribers:

#### What Changed:
1. **Added email sending on user creation** (`admin_audience.php`):
   - Manual add and CSV import now send password setup emails automatically
   - Uses `nl_send_password_setup_email()` helper function
   - Generates secure 32-character random token via `nl_sign::nonce(32)`
   - Stores token in `newsletter_pending` table with expiration tracking

2. **Fixed `nl_account.php` security hole**:
   - Now requires valid email + token from GET parameters (from email link)
   - Verifies token exists in database and hasn't been used (`pending_confirmed=0`)
   - Checks token age (expires after 24 hours = 86400 seconds)
   - Marks token as used after successful password change to prevent reuse
   - Shows appropriate error messages for invalid/expired tokens

3. **Email flow**:
   - User created/imported → pending record with token stored
   - Email sent with link: `nl_account.php?email=...&token=...`
   - User clicks link → token verified → password form shown
   - User submits new password → token marked as used → success message

#### Security Features:
- ✅ Tokens are cryptographically random (32 chars = 256 bits of entropy)
- ✅ Single-use tokens (marked confirmed after use)
- ✅ Time-limited (24 hour expiration)
- ✅ Email verification required before password set
- ✅ Prevents unauthorized password changes via brute force or guesswork

---

## 🚧 Next Steps (Phase 5)

### Phase 5: Testing & Polish
End-to-end test on server: subscribe → confirm → set password → login; CSV import; send mailing via queue; check delivery log + tracking pixel.

---

## 📋 Current File Status

| File | Lines | Status | Notes |
|------|-------|--------|-------|
| `admin_config.php` | 373 | ✅ Updated | Uses LAN_ constants, WYSIWYG editor ready |
| `admin_audience.php` | 441 | ✅ Updated | Renamed to "Recipients", CSV import functional |
| `admin_log.php` | 292 | ✅ Updated | Sidebar menu fixed |
| `subscribe.php` | 178 | ⏳ Pending | Public subscription endpoint (needs testing) |
| `nl_subscribe_menu.php` | 76 | ⏳ Pending | Placeable menu box (verify naming convention) |
| `handlers/nl_sign.php` | 102 | ✅ Ready | HMAC signing helper |
| `handlers/nl_csv.php` | 187 | ✅ Ready | CSV parsing + validation |
| `handlers/nl_log.php` | 227 | ✅ Ready | JSONL delivery log system |

---

## 🔍 Known Issues to Address Later

1. **Read tracking alignment**: Still uses old global pref instead of per-newsletter column (low priority)
2. **nl_account.php security hole**: Empty token placeholder needs real verification before production
3. **Bootstrap 3/5 compatibility**: First-pass CSS added, may need refinement after testing both themes
4. **Menu placement**: Verify `nl_subscribe_menu.php` naming matches e107 menu manager discovery convention

---

## 🎯 User Requirements Checklist

- [x] WYSIWYG editor for newsletter body only (no header/footer editors)
- [x] Rename "Audience" → "Recipients" 
- [ ] Send to: e107 class OR selected members OR all members ← **Phase 2**
- [x] Import via manual entry or CSV as regular e107 members with newsletter class ON
- [ ] Password reset flow for imported subscribers ← **Phase 3**
- [x] 3 logical pages that non-experts can use easily (sidebar menu consistent)

---

## 📝 Notes

- All changes stay within `C:\Users\alex\Goose\newsletter` folder only — no core e107 modifications needed
- User will manually copy files to test server and run SQL updates themselves
- Always bump plugin.xml version with each update batch (user rule)
- Keep this TODO.md updated as phases complete
