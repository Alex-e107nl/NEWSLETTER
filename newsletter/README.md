# e107 Newsletter Plugin

A complete newsletter solution for [e107 CMS](https://e107.org) **v2.3.13+** with double opt-in subscription management, CSV import, anti-spam protected subscribe form, and full Dutch/English/French support.

## ✨ Key Features

- **Newsletter creation & sending** — rich-text editor, custom headers/footers, chunked delivery (25 per chunk with a live progress bar) that safely handles 700+ recipients and can be stopped and resumed without duplicates
- **Save as News** — one click turns any newsletter into a members-only news item (not public), stored in a dedicated "Newsletters" category that is created automatically; images and HTML are preserved and duplicate protection is built in
- **Double opt-in subscriptions** — front-end subscribe menu sends a confirmation email with a signed token link; the user account is only created after clicking (auto-deletes pending entries after 24 hours)
- **Anti-spam protection** — double honeypot fields, time trap, per-IP rate limiting and optional captcha on the subscribe form; see the [Anti-spam protection](#-anti-spam-protection) section
- **Subscriber management** — add subscribers manually, bulk CSV import with preview & validation, view and manage all subscribers in the admin panel
- **Pending Subscribers accordion** — collapsible overview of unconfirmed sign-ups with countdown timers and one-click cleanup of expired entries
- **One-click unsubscribe** — signed, stateless unsubscribe links in every newsletter, plus a 24-hour "undo" option
- **Delivery log** — full audit trail of sent/failed emails with error details
- **Preferences** — optional captcha on subscribe forms, include site logo and latest news items in newsletters
- **Fully translated** — English, Dutch and French included; all UI text uses language constants (no hardcoded strings)
- **Requires e107 v2.3.13+** — built and tested against this stable release

## 🛠 Tech Stack

![PHP](https://img.shields.io/badge/PHP-%E2%89%A58.3-777BB4?logo=php&logoColor=white)
![e107 CMS](https://img.shields.io/badge/e107%20CMS-%E2%89%A52.3.13-orange)
![MySQL](https://img.shields.io/badge/MySQL%2FMariaDB-supported-4479A1?logo=mysql&logoColor=white)
![License](https://img.shields.io/badge/license-GPL%20v3-blue)

Built as a native e107 plugin — no external dependencies. Uses e107 core APIs (`e107::getDb()`, `e107::getEmail()->sendEmail()`, the language system, and `news::submit_item()` for the Save-as-News feature) and ships its own HMAC signing handler for tokens.

## 📋 Prerequisites

- e107 CMS **v2.3.13 or higher** installed and running (older versions are not supported)
- PHP 8.3 or higher
- MySQL / MariaDB database
- Working SMTP configuration (Admin → e107 Preferences → Email) — required for double opt-in confirmation emails
- Write access to the `e107_plugins/` directory

## 📦 Installation

1. **Copy the plugin files** to your server:
   ```
   e107_plugins/newsletter/
   ├── admin_audience.php        # Subscriber management (pending accordion, CSV import)
   ├── admin_config.php          # Newsletter creation & sending
   ├── admin_log.php             # Delivery log viewer
   ├── admin_preferences.php     # Plugin preferences
   ├── confirm.php               # Double opt-in confirmation handler
   ├── nl_subscribe_menu.php     # Front-end subscribe menu (auto-detected by menu manager)
   ├── nl_unsub.php              # One-click unsubscribe handler
   ├── read.php                  # Newsletter reader
   ├── newsletter_sql.php        # Database schema
   ├── plugin.xml                # Plugin metadata
   ├── handlers/                 # Helper classes (nl_sign, nl_csv, nl_log)
   ├── images/                   # Plugin icons
   └── languages/                # English, Dutch & French language files
   ```

2. **Install the plugin**: go to *Admin → Manage plugins* (or *Update/Install*) and install "Newsletter". This runs `newsletter_sql.php` and creates:
   - `e107_newsletter` — newsletter issues
   - `e107_newsletter_prefs` — per-plugin settings
   - `e107_newsletter_pending` — double opt-in pending confirmations

3. **Add the subscribe menu** to your site: *Admin → e107 handlers → Menu manager* (or place `{MENUAREA}` shortcode) — `nl_subscribe_menu.php` is auto-detected.

4. **Verify SMTP settings** under *Admin → Preferences → Email* so confirmation emails can be delivered.

> ⚠️ When upgrading from an older version, bump the `version` attribute in `plugin.xml` and run the update via *Admin → Manage plugins* to apply schema changes.

## ⚙️ Configuration

The plugin uses e107 core preferences — there are no separate environment files:

| Setting | Location | Purpose |
|---|---|---|
| `site_url` | Admin → Preferences → Site | Base URL used in confirmation emails (falls back to `HTTP_HOST`) |
| `sitename` | Admin → Preferences → Site | Site name inserted into confirmation email templates (`[SITENAME]`) |
| `admin_email` | Admin → Preferences → Email | Sender address for system emails |
| SMTP host/port/auth | Admin → Preferences → Email | Required for sending confirmation & newsletter emails |
| `gdpr_privacypolicy` | Admin → Preferences | When set, subscribe form requires GDPR consent checkbox |

Plugin-specific preferences (Admin → Newsletter → Preferences):

| Preference | Purpose |
|---|---|
| Captcha toggle | Enables captcha on the public subscribe form |
| Include logo | Adds site logo to newsletter header |
| Include news / count | Inserts the latest *visible* news items into newsletters (scheduled items with a future start date are always skipped, so emailed links never 404) |
| News category (v2.24) | Limits the latest-news block to one news category; "All categories" by default |

## 🛡 Anti-spam protection

The public subscribe form is protected by several independent layers, checked in this order:

| Layer | How it works | Bot response |
|---|---|---|
| **Double honeypot** | Two hidden fields (`website` and `url`) pushed off-screen; humans never see or fill them | Fake "success" message — no record, no email |
| **Time trap** | Hidden `nl_ts` timestamp; submissions that are missing/invalid or faster than 3 seconds are rejected | Fake "success" message |
| **Rate limiting** | Self-contained (no core flood-handler dependency): max **10 pending subscriptions per IP per 24h**, max **1 per 60 seconds**, counted via the `pending_ip` column | Visible generic error (so real humans on shared/office IPs know to wait) |
| **Captcha** (optional) | e107 secure-image captcha, enabled via the plugin preference | Error on wrong code |
| **Double opt-in** | Even if a bot slips through, the address stays *pending* until the confirmation link is clicked — unconfirmed addresses never become subscribers, and pending rows expire after 24h | — |

Design notes:

- Bot detections (honeypot/time trap) return a **fake success message** so bots can't tell they were caught; only rate limiting shows a real error, because a real human can legitimately hit it.
- Rate limiting **fails open**: if the `pending_ip` column is missing (e.g. an install that hasn't run the ALTER below yet), the checks are silently skipped and everything else keeps working. The column's existence is detected once per request.
- The honeypot check is array-safe (`website[]=x` would fatal on `trim()` in PHP 8 without the guard).

> **Upgrade note (v2.18):** existing installs need one column added to enable rate limiting:
>
> ```sql
> ALTER TABLE e107_newsletter_pending ADD COLUMN pending_ip varchar(45) NOT NULL DEFAULT '' AFTER pending_created_at;
> ```
>
> Fresh installs get the column automatically from `newsletter_sql.php`.

## 💡 Usage Examples

### Double opt-in flow (front-end)

```php
// nl_subscribe_menu.php — new email creates a pending record with signed token
$token = nl_sign::nonce(32);
$sql->db_Insert("newsletter_pending", [
    'pending_email'      => $tp->toDB($email),
    'pending_name'       => $tp->toDB($name),
    'pending_token'      => $token,
    'pending_expires_at' => time() + 86400, // 24 hours
    'pending_created_at' => time(),
]);

// Confirmation link sent by email:
$confirmUrl = $siteUrl . '/e107_plugins/newsletter/confirm.php?token=' . urlencode($token)
            . '&email=' . urlencode($email);
```

### Confirming a subscription (confirm.php)

```php
// Token validated → user account created with newsletter class, random password
$userData = [
    'user_loginname' => $tp->toDB($pending['pending_name']),
    'user_email'     => $tp->toDB($email),
    'user_password'  => password_hash(nl_sign::nonce(12), PASSWORD_DEFAULT),
    'user_class'     => '3', // Newsletter class
];
// Pending record deleted after successful confirmation.
```

### Sending a newsletter (admin_config.php)

```php
// Chunked delivery (v2.23): each load of the ?ns.<id> send page dispatches the
// next 25 recipients; progress is stored in newsletter_prefs, so large mailings
// never hit PHP/proxy timeouts. $bulkmail=true keeps ONE SMTP connection per chunk.
$result = e107::getEmail($mailerOptions)->sendEmail($email, $newsletter['newsletter_title'], $eml, true);
nl_log::write('sent', ['email' => $email, 'newsletter_id' => $newsletterId]);
```

### Chunked sending & resume (v2.23)

Sending a newsletter no longer runs as one long request:

1. Click **Send** — the recipient list is resolved once and the total is stored as send state (`nl_send_state_<id>` row in `newsletter_prefs`; no schema change needed).
2. You land on a progress page (`admin_config.php?ns.<id>`) that sends **25 emails per page load** and auto-continues every 2 seconds, showing a progress bar and *Sent / Failed / Total* counts.
3. **Stop sending** halts the mailing at a chunk boundary; closing the browser simply pauses it.
4. **Resume is duplicate-safe:** if a send is already running, clicking Send again continues the existing session instead of restarting — every recipient is delivered exactly once.
5. Each recipient is still logged as `sent`/`failed` (with the SMTP error) in the delivery log.

Because chunks are short requests, a 700-recipient mailing completes reliably even on shared hosting or behind proxies with aggressive timeouts.

### Save as News (admin_config.php)

```php
// "Save as News" button in the newsletter list — members-only, NOT public.
// The stored text is decoded with toHTML() first (it was saved via toDB()),
// so submit_item()'s own single toDB() pass produces clean, correctly rendered HTML.
$newsBody = $parser->toHTML($nlRow['newsletter_text']);

$newsItem = [
    'news_id'        => 0,          // 0 = new item
    'news_title'     => $nlRow['newsletter_title'],
    'news_sef'       => '',         // auto-generated; SEF dupe check prevents duplicates
    'news_body'      => $newsBody,
    'news_datestamp' => time(),
    'news_author'    => USERID,
    'news_category'  => $catId,     // dedicated "Newsletters" category (auto-created)
    'news_class'     => e_UC_MEMBER,// members-only visibility (253), not public
    // ...plus required defaults (comments off, no start/end date, etc.)
];

$result = (new news())->submit_item($newsItem, true);
```

The dedicated **"Newsletters"** category (`NLLAN_NEWS_CATEGORY_NAME`, translated) is found by SEF or created on first use — same rules as e107's own news category UI. Saving the same newsletter twice is blocked by `submit_item()`'s built-in SEF duplicate check.

### CSV import format

```csv
email,name
john.doe@example.com,John Doe
jane.smith@example.com,Jane Smith
```

Column headers are auto-detected (any header containing "mail"/"e-mail" and "name"/"naam"). A preview step is always shown before importing.

## 📚 API Reference

### `handlers/nl_sign.php` — token signing & verification

| Method | Description |
|---|---|
| `nl_sign::sign($data, $expiry = 0)` | Create an HMAC-signed token (used for unsubscribe/undo links) |
| `nl_sign::verify($data, $token, $expiry = 0)` | Verify a signed token using `hash_equals` |
| `nl_sign::nonce($length)` | Generate a cryptographically random string (tokens & passwords) |

### `handlers/nl_csv.php` — CSV import helper

| Method | Description |
|---|---|
| `nl_csv::validateUpload($file)` | Validate uploaded file (size ≤ 2MB, MIME check). Returns error string or `false` |
| `nl_csv::parse($filePath, $columnMap = [])` | Parse CSV into `['rows' => [['email','name','line']], 'errors' => []]` |
| `nl_csv::preview($filePath, $limit = 5)` | Preview first N rows without full parse |
| `nl_csv::generateTemplate()` | Output a downloadable CSV template |

### `handlers/nl_log.php` — delivery logging

| Method | Description |
|---|---|
| `nl_log::write($event, $data)` | Write an event (`sent`, `failed`, etc.) to the newsletter log table |

### Database: `e107_newsletter_pending`

| Column | Type | Notes |
|---|---|---|
| `pending_id` | int(11) AI | Primary key |
| `pending_email` | varchar(255) | UNIQUE |
| `pending_name` | varchar(255) | |
| `pending_token` | varchar(64) | Indexed |
| `pending_expires_at` | int(11) | Unix timestamp, indexed; expired rows cleaned on admin page load |
| `pending_created_at` | int(11) | Unix timestamp |
| `pending_ip` | varchar(45) | Visitor IP for rate limiting (v2.18+); empty on installs that haven't run the ALTER |

## 🤝 Contributing

Contributions are welcome! Please follow these guidelines:

1. **Fork** the repository and create a feature branch (`git checkout -b feature/my-feature`).
2. **Code style**:
   - All user-facing text must use language constants — never hardcode strings (`languages/English*.php`, `languages/Dutch*.php` and `languages/French*.php` must be updated together).
   - Database schema changes belong exclusively in `newsletter_sql.php`.
   - Never use Bootstrap `-sm` size classes (`btn-sm`, `form-control-sm`).
3. **Test** your changes on a test site before submitting — especially the full double opt-in flow (subscribe → email → confirm → user created).
4. **Version bumps**: update the `version` attribute in `plugin.xml` for every release so e107 detects updates.
5. Submit a pull request describing what changed and how it was tested.

## 📄 License

This project is licensed under the **GNU General Public License v3** — see the [GPL-3.0 license](https://www.gnu.org/licenses/gpl-3.0.html).

Copyright Alex-e107nl / e107.nl