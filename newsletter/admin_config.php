<?php
/**
 * e107 Newsletter Plugin v2.0 - Admin Configuration
 * 
 * Modern newsletter management with WYSIWYG editor, SMTP integration,
 * audience import, and delivery tracking.
 */

require_once(__DIR__.'/../../class2.php');

if (!getperms('P')) {
    e107::redirect('admin');
    exit;
}

e107::lan('newsletter', true);

$e_sub_cat = 'newsletter';
require_once(e_ADMIN.'auth.php');
require_once(e_HANDLER.'ren_help.php');
require_once(e_HANDLER.'userclass_class.php'); // For r_userclass() helper
require_once(__DIR__.'/handlers/newsletter_subscribers_class.php');
require_once(__DIR__.'/handlers/nl_log.php');
require_once(__DIR__.'/handlers/nl_csv.php');

$mes = e107::getMessage();
$sql = e107::getDb();

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // NOTE: global preferences are saved on admin_preferences.php
    
    // Create/Update newsletter
    if (isset($_POST['createNewsletter'])) {
        $tp = e107::getParser();
        
        // Process recipient selection (Phase 2)
        $recipientMode = varset($_POST['recipient_mode'], 'all');
        $newsletterSubscribers = '';
        
        if ($recipientMode === 'class') {
            // Store as "class:249,3" format
            $classes = array_map('intval', (array) varset($_POST['recipient_classes'], []));
            $newsletterSubscribers = 'class:' . implode(',', $classes);
        } elseif ($recipientMode === 'selected') {
            // Store as comma-separated user IDs
            $userIds = array_map('intval', (array) varset($_POST['recipient_users'], []));
            $newsletterSubscribers = implode(',', $userIds);
        } else {
            // All members - store empty or special marker
            $newsletterSubscribers = '';
        }
        
        // Convert relative image paths to absolute URLs BEFORE saving to database
        // This prevents e107 from converting them to cid: references during save
        $rawText = $_POST['newsletter_text'];
        
        
        // Convert any relative src paths (starting with / or ../) to absolute URLs using site URL
        
        // Get the actual site URL from e107 preferences (not e_BASE which may be relative)
        $siteUrl = rtrim(e107::getPref('site_url'), '/');
        if (empty($siteUrl)) {
            // Fallback: construct from HTTP_HOST if site_url not set
            $siteUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'];
        }
        
        $convertedText = preg_replace_callback(
            '/src=["\']((?:\/|\.\.\/)[^"\']+)["\']/i',
            function($matches) use ($siteUrl) {
                $relativePath = $matches[1];
                
                // Handle paths starting with ../ by removing the parent directory references
                if (strpos($relativePath, '../') === 0) {
                    // Remove all leading ../ sequences and get just the path part
                    $cleanPath = preg_replace('/^(\.\.\/)+/', '', $relativePath);
                    $absoluteUrl = $siteUrl . '/' . ltrim($cleanPath, '/');
                } else {
                    // For /media/... just prepend site URL
                    $absoluteUrl = $siteUrl . $relativePath;
                }
                
                return 'src="'.htmlspecialchars($absoluteUrl).'"';
            },
            $rawText
        );
        
        
        
        $letter = [
            'newsletter_title'     => $tp->toDB($_POST['newsletter_title']),
            'newsletter_text'      => $tp->toDB($convertedText), // Use converted text with absolute URLs
            'newsletter_template'  => $tp->toDB(varset($_POST['newsletter_template'], '')), // Email template selection
            'newsletter_tracking'  => isset($_POST['newsletter_tracking']) ? 1 : 0,
            'newsletter_captcha'   => isset($_POST['newsletter_captcha']) ? 1 : 0,
            'newsletter_subscribers' => $newsletterSubscribers, // Recipient selection storage
            'newsletter_datestamp' => time(),
            'newsletter_parent'    => 0,
            'newsletter_flag'      => 0,
            'newsletter_issue'     => '',
        ];
        
        if (isset($_POST['editid']) && $_POST['editid'] > 0) {
            // Update existing
            $newsletterId = (int) $_POST['editid'];
            
            $sql->db_Update("newsletter", array(
                'data' => array(
                    'newsletter_title'       => $letter['newsletter_title'],
                    'newsletter_text'        => $letter['newsletter_text'],
                    'newsletter_template'    => $letter['newsletter_template'], // Save template selection
                    'newsletter_tracking'    => $letter['newsletter_tracking'],
                    'newsletter_captcha'     => $letter['newsletter_captcha'],
                    'newsletter_subscribers' => $letter['newsletter_subscribers'], // Save recipient selection
                ),
                'WHERE' => "newsletter_id=".(int)$newsletterId,
            ));
            $mes->addSuccess(LAN_UPDATED);
            
            // Redirect back to the edit page for this newsletter
            $mes->moveToSession(); // persist messages across the redirect
            e107::redirect(e_SELF.'?edit.'.$newsletterId);
            exit;
        } else {
            // Create new
            $sql->db_Insert("newsletter", $letter);
            
            // Get the last inserted ID using a separate query (e107 db doesn't have insertId())
            $result = $sql->db_Query("SELECT LAST_INSERT_ID() as id");
            if ($result && $row = $sql->db_Fetch()) {
                $newId = intval($row['id']);
            } else {
                $newId = 0; // Fallback
            }
            
            $mes->addSuccess(LAN_CREATED);
            
            // Redirect to edit page for the newly created newsletter
            $mes->moveToSession(); // persist messages across the redirect
            e107::redirect(e_SELF.'?edit.'.$newId);
            exit;
        }
    }
    
    // Send newsletter via mail queue
    if (isset($_POST['sendNewsletter']) && isset($_POST['editid'])) {
        $newsletterId = intval($_POST['editid']);
        
        // Get the newsletter data
        $newsletter = false;
        if ($res = $sql->db_Select("newsletter", "*", "newsletter_id=".(int)$newsletterId)) {
            $newsletter = $sql->db_Fetch();
        }
            
        if (!$newsletter) {
            $mes->addError(NLLAN_56); // Newsletter ID not available
            $mes->moveToSession(); // persist messages across the redirect
            e107::redirect(e_SELF);
            exit;
        }
        
        // Determine recipients based on stored selection
        $recipients = [];
        $subscriberData = varset($newsletter['newsletter_subscribers'], '');
        
        if ($subscriberData === '' || $subscriberData === '0') {
            // All members - get users with class 3 or no class
            $result = $sql->db_Query("SELECT user_id, user_email FROM ".MPREFIX."user WHERE FIND_IN_SET('3', user_class) OR user_class = '' ORDER BY user_name");
            
            if ($result) {
                while ($row = $sql->db_Fetch()) {
                    $recipients[] = $row['user_email'];
                }
            }
        } elseif (strpos($subscriberData, 'class:') === 0) {
            // Specific classes - extract class IDs and get users in those classes with deduplication
            $classes = array_filter(explode(',', substr($subscriberData, 6)));
            $seenEmails = []; // Track emails to avoid duplicates
            
            foreach ($classes as $classId) {
                $result = $sql->db_Query("SELECT user_id, user_email FROM ".MPREFIX."user WHERE FIND_IN_SET('".intval($classId)."', user_class)");
                
                if ($result) {
                    while ($row = $sql->db_Fetch()) {
                        $email = strtolower(trim($row['user_email'])); // Normalize for comparison
                        if (!in_array($email, $seenEmails)) {
                            $recipients[] = $row['user_email'];
                            $seenEmails[] = $email;
                        }
                    }
                }
            }
        } else {
            // Selected users - get specific user IDs
            $userIds = array_map('intval', explode(',', $subscriberData));
            
            if (!empty($userIds)) {
                // Build IN clause manually with proper integer values (already sanitized by intval)
                $inClause = implode(',', $userIds);
                $result = $sql->db_Query("SELECT user_id, user_email FROM ".MPREFIX."user WHERE user_id IN ({$inClause})");
                
                if ($result) {
                    while ($row = $sql->db_Fetch()) {
                        $recipients[] = $row['user_email'];
                    }
                }
            }
        }
        
        // Remove duplicates and empty values
        $recipients = array_unique(array_filter($recipients));
        
        if (empty($recipients)) {
            $mes->addError(NLLAN_NO_RECIPIENTS);
            $mes->moveToSession(); // persist messages across the redirect
            e107::redirect(e_SELF);
            exit;
        }
        
        // Batch sending configuration: prevents SMTP rate limiting and PHP timeouts
        // for large recipient lists. Sends in chunks with a pause between batches.
        $batchSize = 25;      // emails per batch
        $batchDelay = 8;      // seconds to wait between batches
        
        // Send via e107 email handler with SMTP options
        require_once(e_HANDLER.'mail_manager_class.php');
        
        // Get site email and mailer settings from e107 preferences
        $pref = e107::getPref();
        $siteEmail = varset($pref['site_email'], varset($pref['siteadminemail'], 'noreply@'.parse_url(e_BASE, PHP_URL_HOST)));
        
        // Force SMTP if configured, otherwise use default mailer
        $mailerOptions = [];
        if (!empty($pref['bulkmailer'])) {
            $mailerOptions['mailer'] = $pref['bulkmailer'];
        } elseif (!empty($pref['mailer'])) {
            $mailerOptions['mailer'] = $pref['mailer'];
        }
        
        // Get selected template (if any)
        $templateName = varset($newsletter['newsletter_template'], '');
        
        // Generate unsubscribe link for each recipient
        require_once(__DIR__.'/handlers/nl_sign.php');
        
        // ---- One-time setup: identical for every recipient, so build it ONCE (performance fix C1) ----
        require_once(__DIR__.'/handlers/nl_log.php');

        // Get site URL for absolute links in emails
        $siteUrl = rtrim(e107::getPref('site_url'), '/');
        if (empty($siteUrl)) {
            $siteUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'];
        }

        // Load all newsletter preferences in a single query
        $prefs = [];
        $db = e107::getDb();
        $prefRows = array();
        if ($prefRes = $db->db_Select("newsletter_prefs", "pref_name, pref_value", "")) {
            while ($pRow = $db->db_Fetch()) {
                $prefRows[] = $pRow;
            }
        }
        if (is_array($prefRows)) {
            foreach ($prefRows as $pRow) {
                $prefs[$pRow['pref_name']] = $pRow['pref_value'];
            }
        }
        $includeLogo = !empty($prefs['include_logo']);
        $includeNews = !empty($prefs['include_news']);
        $newsCount = !empty($prefs['news_count']) ? intval($prefs['news_count']) : 3;
        $logoAlignment = !empty($prefs['logo_alignment']) && in_array($prefs['logo_alignment'], array('left', 'center', 'right'), true) ? $prefs['logo_alignment'] : 'center';

        // Build logo HTML once (if enabled and logo exists)
        $logoHtml = '';
        if ($includeLogo) {
            $siteLogo = varset(e107::getPref('sitelogo'), '');
            if (!empty($siteLogo)) {
                // Build a subdirectory-safe absolute URL using e107 core logic (same as e_event.php):
                // - values containing {e_MEDIA...} placeholders are resolved via thumbUrl()
                // - other values go through replaceConstants(..., 'full'), which prefixes the
                //   install path, so installations in a subdirectory work too
                if (strpos($siteLogo, '{e_MEDIA') !== false) {
                    $logoUrl = e107::getParser()->thumbUrl($siteLogo, 'w=200', false, true);
                } else {
                    $logoUrl = e107::getParser()->replaceConstants($siteLogo, 'full');
                }

                // Fallback for plain relative paths: SITEURL includes the install path
                // (e.g. https://example.com/sub), unlike a bare HTTP_HOST fallback which
                // would point at the domain root where the image does not exist
                if (!preg_match('#^(https?:)?//#i', $logoUrl)) {
                    $logoUrl = preg_replace('#^(\.\./)+#', '', $logoUrl);
                    $logoUrl = rtrim(SITEURL, '/') . '/' . ltrim($logoUrl, '/');
                }

                $logoHtml = "<div style='text-align: " . $logoAlignment . "; margin-bottom: 20px;'>";
                $logoHtml .= "<img src='" . htmlspecialchars($logoUrl) . "' alt='" . htmlspecialchars(varset(e107::getPref('site_name'), '')) . "' style='max-width: 200px; height: auto;' />";
                $logoHtml .= "</div>";
            }
        }

        // Build news HTML once (if enabled and news plugin is active)
        $newsHtml = '';
        if ($includeNews) {
            try {
                $result = e107::getDb()->db_Query(
                    "SELECT n.news_id, n.news_title, n.news_datestamp, n.news_author, n.news_summary, u.user_name 
                     FROM ".MPREFIX."news n 
                     LEFT JOIN ".MPREFIX."user u ON n.news_author = u.user_id 
                     ORDER BY n.news_datestamp DESC 
                     LIMIT ".$newsCount
                );

                if ($result) {
                    $newsItems = [];
                    while ($row = e107::getDb()->db_Fetch()) {
                        $newsUrl = $siteUrl.'/news.php?extend.'.intval($row['news_id']);
                        $authorName = !empty($row['user_name']) ? $row['user_name'] : 'Unknown';

                        // Clean summary: strip HTML, limit length for email readability
                        $summary = strip_tags(varset($row['news_summary'], ''));
                        $summary = htmlspecialchars(trim($summary));
                        if (strlen($summary) > 150) {
                            $summary = substr($summary, 0, 147).'...';
                        }

                        $newsItems[] = [
                            'title' => htmlspecialchars($row['news_title']),
                            'url' => $newsUrl,
                            'date' => date('d-m-Y', intval($row['news_datestamp'])),
                            'author' => htmlspecialchars($authorName),
                            'summary' => $summary,
                        ];
                    }

                    if (!empty($newsItems)) {
                        $newsHtml = "<div style='margin-top: 30px; padding-top: 25px; border-top: 2px solid #e5e5e5;'>";
                        $newsHtml .= "<h4 style='font-size: 18px; margin-bottom: 20px; color: #333; font-weight: bold;'>Laatste nieuws</h4>"; // "Latest News" in Dutch

                        foreach ($newsItems as $item) {
                            $newsHtml .= "<div style='margin-bottom: 20px; padding-bottom: 15px; border-bottom: 1px solid #f0f0f0;'>";
                            $newsHtml .= "<a href='".$item['url']."' style='color: #428BCA; text-decoration: none; font-weight: bold; font-size: 15px;'>".$item['title']."</a>";
                            if (!empty($item['summary'])) {
                                $newsHtml .= "<p style='margin: 8px 0; color: #555; font-size: 13px; line-height: 1.5;'>".$item['summary']."</p>";
                            }
                            $newsHtml .= "<p style='margin: 0; color: #888; font-size: 12px;'>".$item['date']." &bull; ".$item['author']."</p>";
                            $newsHtml .= "</div>";
                        }

                        $newsHtml .= "</div>";
                    }
                }
            } catch (Exception $e) {
                // News plugin missing or query failed - silently skip the news block
            }
        }

        $sentCount = 0;
        $failedCount = 0;
        $batchNum = 0;
        foreach ($recipients as $email) {

            // Pause between batches to avoid SMTP rate limiting
            if ($batchSize > 0 && $batchNum > 0 && $batchNum % $batchSize === 0) {
                sleep($batchDelay);
            }
            $batchNum++;

            // Create signed unsubscribe token for this email + newsletter combination
            // Use sign() directly to get a string token instead of array
            $tokenData = $email.'|'.$newsletterId;
            $unsubToken = nl_sign::sign($tokenData);
            // Build absolute URL using site_url (not e_PLUGIN which is relative)
            $unsubUrl = $siteUrl.'/e107_plugins/newsletter/nl_unsub.php?email='.urlencode($email).'&token='.$unsubToken.'&nl='.$newsletterId;
            
            // Add unsubscribe link to email body (without hr tag)
            $unsubscribeHtml = "<p style='font-size: 12px; color: #666; text-align: center; margin-top: 30px;'>";
            $unsubscribeHtml .= "You received this email because you are subscribed to our newsletter.<br/>";
            $unsubscribeHtml .= "<a href='".$unsubUrl."' style='color: #666; text-decoration: underline;'>Unsubscribe</a> from this mailing list.";
            $unsubscribeHtml .= "</p>";
            
            // Add read tracking pixel if enabled for this newsletter (GDPR: off by default)
            $trackingPixel = '';
            if (!empty($newsletter['newsletter_tracking'])) {
                // Build absolute URL using site_url (not e_BASE which may be relative)
                $pixelUrl = $siteUrl.'/e107_plugins/newsletter/read.php?e='.urlencode($email).'&nl='.$newsletterId;
                
                // Tracking pixel - some mail clients block remote images, which is expected behavior
                $trackingPixel = "<img src='".$pixelUrl."' width='1' height='1' alt='' style='display:block;border:none;' />";
            }
            
            // Build email body with optional logo at top, then content, then news, then unsubscribe link
            // Wrap content in a container with explicit font sizing to override template CSS
            $emailBody = "<div style='font-family: Arial, Helvetica, sans-serif; font-size: 14px; line-height: 1.6; color: #333;'>";
            $emailBody .= $logoHtml; // Logo at top (if enabled)
            $emailBody .= $tp->toHTML($newsletter['newsletter_text']); // Newsletter content
            $emailBody .= $newsHtml; // Latest news items (if enabled)
            $emailBody .= $unsubscribeHtml; // Unsubscribe link at bottom
            $emailBody .= "</div>";
            
            // Only add tracking pixel if enabled (and don't let e107 process it further)
            if (!empty($trackingPixel)) {
                $emailBody .= $trackingPixel;
            }
            
            $eml = [
                'subject' => $newsletter['newsletter_title'],
                'body' => $emailBody,
                'html_message' => true,
            ];
            
            // If template is selected, use it as the mail_send_style/template parameter
            if (!empty($templateName)) {
                $eml['template'] = $templateName;
            }
            
            // Use e107's direct email sending with mailer options
            $result = e107::getEmail($mailerOptions)->sendEmail($email, $newsletter['newsletter_title'], $eml);
            
            if ($result === true) {
                $sentCount++;
                
                // Log successful send
                require_once(__DIR__.'/handlers/nl_log.php');
                nl_log::write('sent', [
                    'email' => $email,
                    'newsletter_id' => $newsletterId,
                    'newsletter_title' => $newsletter['newsletter_title'],
                    'template' => $templateName ?: 'default',
                ]);
            } else {
                $failedCount++;
                // Log failed send
                require_once(__DIR__.'/handlers/nl_log.php');
                nl_log::write('failed', [
                    'email' => $email,
                    'newsletter_id' => $newsletterId,
                    'newsletter_title' => $newsletter['newsletter_title'],
                    'error' => is_string($result) ? $result : 'Unknown error',
                ]);
            }
        }
        
        $count = count($recipients);
        
        if ($sentCount > 0) {
            $successMsg = e107::getParser()->lanVars(NLLAN_SENT_SUCCESS, ['x' => $sentCount]);
            $mes->addSuccess($successMsg);
        } else {
            $mes->addError(NLLAN_SEND_ALL_FAILED);
        }
        
        if ($failedCount > 0) {
            $mes->addWarning(sprintf(NLLAN_SEND_PARTIAL, $failedCount));
        }
        
        // Don't redirect immediately - let the message render first
        // e107::redirect(e_SELF);
        // exit;
    }
    
    // Delete newsletter
    if (isset($_POST['delete']) && is_array($_POST['delete'])) {
        $id = intval(str_replace(array('newsletter_', 'issue_'), '', (string) key($_POST['delete'])));
        
        if ($id > 0) {
            $issues = $sql->db_Count("newsletter", "*", "newsletter_parent=".(int)$id);
            
            if ($issues > 0) {
                $mes->addError(e107::getParser()->lanVars(NLLAN_DELETE_REFUSED_ISSUES_REMAIN, ['x' => $issues]));
            } else {
                $sql->db_Delete("newsletter", "newsletter_id=".(int)$id);
                $mes->addSuccess(LAN_DELETED);
            }
        }
        
        $mes->moveToSession(); // persist messages across the redirect
        e107::redirect(e_SELF);
        exit;
    }

    // Save newsletter as news item (members-only, NOT public)
    if (isset($_POST['save_as_news']) && is_array($_POST['save_as_news'])) {
        $id = intval(str_replace('newsletter_', '', (string) key($_POST['save_as_news'])));

        if ($id > 0) {
            $nlRow = false;
            if ($res = $sql->db_Select("newsletter", "*", "newsletter_id=".(int)$id)) {
                $nlRow = $sql->db_Fetch();
            }

            if (!$nlRow) {
                $mes->addError(NLLAN_SAVE_AS_NEWS_FAILED);
            } else {
                require_once(e_HANDLER.'news_class.php');
                $parser = e107::getParser();

                // Find or create the dedicated "Newsletters" category for saved newsletters
                $catName = NLLAN_NEWS_CATEGORY_NAME;
                $catSef  = eHelper::title2sef($catName);
                $catRow = false;
                if ($res = $sql->db_Select("news_category", "*", "category_sef='".$parser->toDB($catSef)."'")) {
                    $catRow = $sql->db_Fetch();
                }

                if ($catRow) {
                    $catId = (int) $catRow['category_id'];
                } else {
                    // Create it: SEF from name, order after existing categories (same rules as newspost.php)
                    $catCount = $sql->db_Count("news_category");
                    $catId = (int) $sql->db_Insert('news_category', array(
                        'category_name'             => $parser->toDB($catName),
                        'category_sef'              => $parser->toDB($catSef),
                        'category_meta_description' => '',
                        'category_meta_keywords'    => '',
                        'category_manager'          => 254, // admin class (schema default)
                        'category_icon'             => '',
                        'category_order'            => (int) $catCount,
                    ));
                }

                if ($catId > 0) {
                    // Decode the stored (toDB-encoded) text back to clean HTML - same as email sending.
                    // submit_item() applies its own single toDB pass, so this avoids double-encoding
                    // (which would mangle img tags and strip their src attributes).
                    $newsBody = $parser->toHTML($nlRow['newsletter_text']);

                    // Plain-text summary from the newsletter content
                    $plainText = trim(strip_tags(str_replace(array('<br>', '<br/>', '<br />', '</p>', '</div>'), "\n", $newsBody)));
                    $summary   = $parser->text_truncate($plainText, 200, '...');

                    $newsItem = array(
                        'news_id'               => 0, // 0 = new item (submit_item updates when > 0)
                        'news_title'            => $nlRow['newsletter_title'],
                        'news_sef'              => '', // auto-generated; SEF dupe check prevents duplicates
                        'news_body'             => $newsBody,
                        'news_extended'         => '',
                        'news_datestamp'        => time(),
                        'news_author'           => USERID,
                        'news_category'         => $catId,
                        'news_allow_comments'   => 0,
                        'news_start'            => 0,
                        'news_end'              => 0,
                        'news_class'            => e_UC_MEMBER, // members-only (253), NOT public
                        'news_render_type'      => 0,
                        'news_summary'          => $summary,
                        'news_thumbnail'        => '',
                        'news_sticky'           => 0,
                        'news_meta_keywords'    => '',
                        'news_meta_description' => '',
                    );

                    // submit_item() validates title/SEF/category, clears the news cache and logs.
                    // Its own messages are queued and shown after the redirect below.
                    $result = (new news())->submit_item($newsItem, true);

                    if (empty($result['error'])) {
                        $mes->addSuccess($parser->lanVars(NLLAN_SAVED_AS_NEWS, array('x' => htmlspecialchars($nlRow['newsletter_title']))));
                    }
                } else {
                    $mes->addError(NLLAN_SAVE_AS_NEWS_FAILED);
                }
            }
        }

        $mes->moveToSession(); // persist messages across the redirect
        e107::redirect(e_SELF);
        exit;
    }
}

// Load current preferences
$prefRow = false;
if ($res = $sql->db_Select("newsletter_prefs", "*", "pref_name='tracking_enabled'")) {
    $prefRow = $sql->db_Fetch();
}
$trackingEnabled = !empty($prefRow['pref_value']);

$captchaPrefRow = false;
if ($res = $sql->db_Select("newsletter_prefs", "*", "pref_name='captcha_enabled'")) {
    $captchaPrefRow = $sql->db_Fetch();
}
$captchaEnabled = !empty($captchaPrefRow['pref_value']);

$ns = e107::getRender();
$frm = e107::getForm();
$tp = e107::getParser();

$text = '';

// Admin left sidebar menu - auto-detected by {ADMIN_MENU} shortcode
function admin_config_adminmenu()
{
    $var = array();
    
    // Main newsletter page
    $var['main']['text'] = NLLAN_TAB_NEWSLETTER;
    $var['main']['link'] = e_SELF;
    
    // Recipients management page (renamed from Audience)
    $var['recipients']['text'] = NLLAN_TAB_RECIPIENTS;
    $var['recipients']['link'] = e_PLUGIN.'newsletter/admin_audience.php';
    
    // Delivery log page  
    $var['log']['text'] = NLLAN_TAB_LOG;
    $var['log']['link'] = e_PLUGIN.'newsletter/admin_log.php';
    
    // Preferences page
    $var['preferences']['text'] = LAN_NL_PREFERENCES_TITLE;
    $var['preferences']['link'] = e_PLUGIN.'newsletter/admin_preferences.php';
    
    $icon = '<img src="'.e_PLUGIN.'newsletter/images/nl_32.png" alt="Newsletter" class="icon S32" />';
    $caption = '<span>'.LAN_PLUGIN_NEWSLETTER_NAME.'</span>';
    $var['_extras_']['icon'] = $icon;
    
    e107::getNav()->admin($caption, 'main', $var);
}

// Main content based on tab
switch ($activeTab) {
    case 'audience':
        // Redirect to separate page
        e107::redirect(e_PLUGIN.'newsletter/admin_audience.php');
        exit;
        
    case 'log':
        // Redirect to separate page  
        e107::redirect(e_PLUGIN.'newsletter/admin_log.php');
        exit;
        
    default:
        // Newsletter list + create/edit form
        
        // Show existing newsletters
        $nlArray = array();
        if ($res = $sql->db_Select("newsletter", "*", "newsletter_parent=0 ORDER BY newsletter_id DESC")) {
            while ($row = $sql->db_Fetch()) {
                $nlArray[] = $row;
            }
        }
            
        if (!$nlArray) {
            $text .= "<div class='alert alert-info'>".NLLAN_05."</div>";
        } else {
            $text .= "<form action='".e_SELF."' id='newsletterform' method='post'>";
            
            // Search input for filtering newsletters
            $text .= "<div class='mb-3'><input type='text' id='newsletterSearch' class='form-control' placeholder='" . NLLAN_SEARCH_NEWSLETTERS . "' onkeyup='filterNewsletterList()' /></div>";
            
            $text .= "<table class='table adminlist' id='newsletterTable'>";
            $text .= "<colgroup><col style='width: 5%; text-align: center;' /><col style='width: 52%;' /><col style='width: 13%; text-align: center;' /><col style='width: 30%; text-align: center;' /></colgroup>";
            $text .= "<tr><td>".LAN_ID."</td><td>".LAN_NAME."</td><td>".NLLAN_07."</td><td class='center options'>".LAN_OPTIONS."</td></tr>";
            
            foreach ($nlArray as $data) {
                $subscriberCount = count((new newsletter_subscribers($data['newsletter_subscribers']))->ids());
                
                $text .= "<tr>";
                $text .= "<td>".$data['newsletter_id']."</td>";
                $text .= "<td>".htmlspecialchars($data['newsletter_title'])."</td>";
                $text .= "<td>".($subscriberCount ? "<a href='".e_SELF."?vs.".$data['newsletter_id']."'>".$subscriberCount."</a>" : $subscriberCount)."</td>";
                $text .= "<td class='center'>";
                $text .= "<a class='btn btn-sm btn-primary' href='".e_SELF."?edit.".$data['newsletter_id']."'>".LAN_EDIT."</a> ";
                $text .= "<input class='btn btn-sm btn-secondary' type='submit' name='save_as_news[newsletter_".$data['newsletter_id']."]' value='".NLLAN_SAVE_AS_NEWS."' onclick=\"return confirm('".addslashes(NLLAN_CONFIRM_SAVE_AS_NEWS)."');\" /> ";
                $text .= "<input class='btn btn-sm btn-danger' type='submit' name='delete[newsletter_".$data['newsletter_id']."]' value='".LAN_DELETE."' onclick=\"return confirm('".addslashes(LAN_CONFIRMDEL)."');\" />";
                $text .= "</td></tr>";
            }
            
            $text .= "</table></form>";
        }
        
        // Create/Edit form
        $editData = null;
        if (e_QUERY && strpos(e_QUERY, 'edit.') === 0) {
            list($action, $id) = explode('.', e_QUERY);
            $id = intval($id);
            
            if ($id > 0) {
                $editData = false;
                if ($res = $sql->db_Select("newsletter", "*", "newsletter_id=".(int)$id)) {
                    $editData = $sql->db_Fetch();
                }
                    
                if (!$editData) {
                    $mes->addError(NLLAN_56);
                }
            }
        }
        
        // Accordion for Create/Edit form - collapsed when creating, expanded when editing
        $isEditing = !empty($editData);
        
        $text .= "<div class='card mt-4' id='newsletterFormAccordion'>";
        $text .= "<div class='card-header d-flex justify-content-between align-items-center' style='cursor: pointer;' onclick='toggleNewsletterForm()'>";
        $text .= "<h3 class='mb-0' style='margin: 0;'>".($isEditing ? NLLAN_HEADING_UPDATE_NEWSLETTER : NLLAN_HEADING_CREATE_NEWSLETTER)."</h3>";
        $text .= "<span id='newsletterToggleIcon' style='font-size: 1.5em; font-weight: bold;'>".($isEditing ? '-' : '+')."</span>";
        $text .= "</div>";
        
        // Content div - hidden by default when creating, shown when editing with smooth animation
        $contentStyle = $isEditing ? '' : 'display: none;';
        $text .= "<div id='newsletterFormContent' class='accordion-content' style='".$contentStyle."'>";
        $text .= "<div class='card-body'>";
        
        $text .= "<form action='".e_SELF."' id='newsletterCreateForm' method='post'>";
        $text .= "<table class='table adminform'>";
        $text .= "<colgroup><col class='col-label' /><col class='col-control' /></colgroup>";
        
        // Title field
        $text .= "<tr><td>".NLLAN_TITLE_FIELD."</td><td>";
        $text .= $frm->text('newsletter_title', varset($editData['newsletter_title'], ''), 200, ['class' => 'form-control']);
        $text .= "</td></tr>";
        
        // Recipient Selection Section (Phase 2)
        $currentRecipients = varset($editData['newsletter_subscribers'], '');
        
        // Determine current selection mode from stored value
        $selectionMode = 'all'; // default
        $selectedClasses = [];
        $selectedUsers = [];
        
        if ($currentRecipients === '' || $currentRecipients === '0') {
            $selectionMode = 'all';
        } elseif (strpos($currentRecipients, 'class:') === 0) {
            $selectionMode = 'class';
            $selectedClasses = array_filter(explode(',', substr($currentRecipients, 6)));
        } elseif (ctype_digit(str_replace(',', '', $currentRecipients))) {
            $selectionMode = 'selected';
            $selectedUsers = array_map('intval', explode(',', $currentRecipients));
        } else {
            // Legacy format or unknown - treat as selected users if numeric, otherwise all
            $selectionMode = is_numeric($currentRecipients) ? 'selected' : 'all';
            if ($selectionMode === 'selected') {
                $selectedUsers = array_map('intval', explode(',', $currentRecipients));
            }
        }
        
        // Get available user classes - use direct database query to avoid e107's uc_get_classlist() bug
        $sql = e107::getDb();
        $result = $sql->db_Query("SELECT userclass_id, userclass_name FROM ".MPREFIX."userclass_classes WHERE userclass_id != 255 ORDER BY userclass_name");
        
        $userClasses = [];
        if ($result) {
            while ($row = $sql->db_Fetch()) {
                $userClasses[$row['userclass_id']] = $row['userclass_name'];
            }
        }
        
        $text .= "<tr><td>".NLLAN_RECIPIENTS_ALL_MEMBERS."</td><td>";
        $text .= "<div class='form-check'>";
        $text .= "<input class='form-check-input' type='radio' name='recipient_mode' value='all' id='mode_all' ".($selectionMode === 'all' ? 'checked' : '')." /> ";
        $text .= "<label class='form-check-label' for='mode_all'>".NLLAN_RECIPIENTS_ALL_MEMBERS."</label>";
        $text .= "</div>";
        
        // Option B: Specific classes
        $text .= "<div class='form-check mt-2'>";
        $text .= "<input class='form-check-input' type='radio' name='recipient_mode' value='class' id='mode_class' ".($selectionMode === 'class' ? 'checked' : '')." /> ";
        $text .= "<label class='form-check-label' for='mode_class'>".NLLAN_RECIPIENTS_CLASS."</label>";
        $text .= "</div>";
        
        // Class selection dropdown (shown when mode=class)
        $text .= "<div id='class_selection' style='".($selectionMode === 'class' ? '' : 'display:none;')."margin-top: 0.5rem; padding-left: 1.5rem;'>";
        foreach ($userClasses as $classId => $className) {
            if ($classId == 255) continue; // Skip parent class
            $checked = in_array((string)$classId, $selectedClasses) ? 'checked' : '';
            $text .= "<div class='form-check'>";
            $text .= "<input class='form-check-input' type='checkbox' name='recipient_classes[]' value='{$classId}' id='class_{$classId}' {$checked} /> ";
            $text .= "<label class='form-check-label' for='class_{$classId}'>".htmlspecialchars($className)."</label>";
            $text .= "</div>";
        }
        $text .= "</div>";
        
        // Option C: Selected members only
        $text .= "<div class='form-check mt-2'>";
        $text .= "<input class='form-check-input' type='radio' name='recipient_mode' value='selected' id='mode_selected' ".($selectionMode === 'selected' ? 'checked' : '')." /> ";
        $text .= "<label class='form-check-label' for='mode_selected'>".NLLAN_RECIPIENTS_SELECTED."</label>";
        $text .= "</div>";
        
        // User selection list (shown when mode=selected) with search filter and scrollable container
        $text .= "<div id='user_selection' style='".($selectionMode === 'selected' ? '' : 'display:none;')."margin-top: 0.5rem; padding-left: 1.5rem;'>";
        
        // Search box for filtering members
        $text .= "<div class='mb-2'>";
        $text .= "<input type='text' id='memberSearchBox' class='form-control' placeholder='".NLLAN_SEARCH_MEMBERS."' onkeyup='filterMembers()' />";
        $text .= "</div>";
        
        // Scrollable member list container with fixed height and vertical scrollbar
        $text .= "<div id='memberListContainer' style='max-height: 400px; overflow-y: auto; border: 1px solid #ddd; padding: 0.5rem;'>";
        
        // Get all users with newsletter class (or no class) for selection list - increased limit to handle more members
        $sql = e107::getDb();
        $result = $sql->db_Query("SELECT user_id, user_name, user_email FROM ".MPREFIX."user WHERE FIND_IN_SET('3', user_class) OR user_class = '' ORDER BY user_name LIMIT 500");
        
        if ($result) {
            while ($row = $sql->db_Fetch()) {
                $userId = intval($row['user_id']);
                $checked = in_array($userId, $selectedUsers) ? 'checked' : '';
                $text .= "<div class='form-check member-item'>";
                $text .= "<input class='form-check-input' type='checkbox' name='recipient_users[]' value='{$userId}' id='user_{$userId}' {$checked} /> ";
                $text .= "<label class='form-check-label' for='user_{$userId}'>".htmlspecialchars($row['user_name'])." &lt;".htmlspecialchars($row['user_email'])."&gt;</label>";
                $text .= "</div>";
            }
        } else {
            $text .= "<p class='text-muted'>".NLLAN_NO_USERS_FOUND."</p>";
        }
        
        $text .= "</div>"; // end memberListContainer
        
        // Show count of selected members below the list
        $text .= "<p id='selectedCount' class='mt-2 text-success'><strong>".NLLAN_SELECTED_MEMBERS.":</strong> <span id='countValue'>".count($selectedUsers)."</span></p>";
        
        $text .= "</div>"; // end user_selection
        
        $text .= "</td></tr>";
        
        // JavaScript for toggling visibility and member search filter
        $text .= "<script>
        document.addEventListener('DOMContentLoaded', function() {
            const modeRadios = document.querySelectorAll('input[name=\"recipient_mode\"]');
            const classDiv = document.getElementById('class_selection');
            const userDiv = document.getElementById('user_selection');
            
            function updateVisibility() {
                const selected = document.querySelector('input[name=\"recipient_mode\"]:checked').value;
                classDiv.style.display = (selected === 'class') ? '' : 'none';
                userDiv.style.display = (selected === 'selected') ? '' : 'none';
            }
            
            modeRadios.forEach(radio => {
                radio.addEventListener('change', updateVisibility);
            });
        });
        
        // Filter members based on search input
        function filterMembers() {
            const searchTerm = document.getElementById('memberSearchBox').value.toLowerCase();
            const memberItems = document.querySelectorAll('.member-item');
            
            memberItems.forEach(item => {
                const text = item.textContent.toLowerCase();
                if (text.includes(searchTerm)) {
                    item.style.display = '';
                } else {
                    item.style.display = 'none';
                }
            });
        }
        
        // Update selected count when checkboxes change
        document.addEventListener('change', function(e) {
            if (e.target.name === 'recipient_users[]') {
                const checkedCount = document.querySelectorAll('input[name=\"recipient_users[]\"]:checked').length;
                document.getElementById('countValue').textContent = checkedCount;
            }
        });
        </script>";
        
        // WYSIWYG body editor (Hugerte) - responsive for BS3/BS5
        $text .= "<tr><td>".NLLAN_BODY_EDITOR."</td><td>";
        $text .= "<div class='newsletter-editor-container'>";
        $text .= $frm->bbarea('newsletter_text', varset($editData['newsletter_text'], ''), '', '_common', 'large');
        $text .= "</div>";
        $text .= "</td></tr>";
        
        // Email template selection (from e107 core templates)
        $emailTemplates = [];
        
        // Load from core - the file defines $EMAIL_TEMPLATE variable directly
        $coreTemplateFile = e_CORE.'templates/email_template.php';
        if (file_exists($coreTemplateFile)) {
            include $coreTemplateFile;
            if (isset($EMAIL_TEMPLATE) && is_array($EMAIL_TEMPLATE)) {
                foreach ($EMAIL_TEMPLATE as $key => $tpl) {
                    if (isset($tpl['name'])) {
                        $emailTemplates[$key] = $tpl['name'];
                    }
                }
            }
        }
        
        // Also check theme override
        $themeTemplateFile = THEME.'templates/email_template.php';
        if (file_exists($themeTemplateFile)) {
            include $themeTemplateFile;
            if (isset($EMAIL_TEMPLATE) && is_array($EMAIL_TEMPLATE)) {
                foreach ($EMAIL_TEMPLATE as $key => $tpl) {
                    if (isset($tpl['name'])) {
                        $emailTemplates[$key] = $tpl['name'];
                    }
                }
            }
        }
        
        if (!empty($emailTemplates)) {
            $text .= "<tr><td>".NLLAN_TEMPLATE_SELECT."</td><td>";
            $text .= "<select name='newsletter_template' class='form-control'>";
            $text .= "<option value=''>-- Default (no template) --</option>";
            foreach ($emailTemplates as $key => $name) {
                $selected = (varset($editData['newsletter_template'], '') === $key) ? ' selected' : '';
                $text .= "<option value='".htmlspecialchars($key)."'{$selected}>".htmlspecialchars($name)."</option>";
            }
            $text .= "</select>";
            $text .= "</td></tr>";
        }
        
        // Read tracking toggle (per newsletter)
        $trackingEnabled = isset($editData['newsletter_tracking']) ? (bool)$editData['newsletter_tracking'] : false;
        $text .= "<tr><td>".NLLAN_TRACKING_TOGGLE."</td><td>";
        $text .= "<label class='form-check-label'><input type='checkbox' name='newsletter_tracking' value='1' ".($trackingEnabled ? 'checked' : '')." /> ".NLLAN_TRACKING_HELP."</label>";
        $text .= "</td></tr>";
        

        
        // Hidden edit ID if editing
        if ($editData) {
            $text .= "<input type='hidden' name='editid' value='".$editData['newsletter_id']."' />";
        }
        
        $text .= "</table>";
        $text .= "<div class='buttons-bar center'>";
        $text .= $frm->admin_button('createNewsletter', ($editData ? LAN_UPDATE : LAN_CREATE), 'submit');
        
        // Add Send button if editing an existing newsletter
        if ($editData) {
            $text .= " ";
            
            // Calculate recipient count for confirmation message
            $recipientCount = 0;
            $subscriberData = varset($editData['newsletter_subscribers'], '');
            
            if ($subscriberData === '' || $subscriberData === '0') {
                // All members
                $result = @$sql->db_Query("SELECT COUNT(*) as cnt FROM ".MPREFIX."user WHERE FIND_IN_SET('3', user_class) OR user_class = ''");
                if ($result) {
                    $row = $sql->db_Fetch();
                    $recipientCount = intval($row['cnt']);
                }
            } elseif (strpos($subscriberData, 'class:') === 0) {
                // Specific classes - count unique recipients (deduplicated across classes)
                $classes = array_filter(explode(',', substr($subscriberData, 6)));
                $seenEmails = [];
                foreach ($classes as $classId) {
                    $result = @$sql->db_Query("SELECT user_email FROM ".MPREFIX."user WHERE FIND_IN_SET('".intval($classId)."', user_class)");
                    if ($result) {
                        while ($row = $sql->db_Fetch()) {
                            $email = strtolower(trim($row['user_email']));
                            if (!in_array($email, $seenEmails)) {
                                $seenEmails[] = $email;
                            }
                        }
                    }
                }
                $recipientCount = count($seenEmails);
            } else {
                // Selected users
                $userIds = array_filter(explode(',', $subscriberData));
                $recipientCount = count($userIds);
            }
            
            // Replace [x] with actual count in confirmation message
            $confirmMsg = str_replace('[x]', $recipientCount, NLLAN_CONFIRM_SEND);
            
            $text .= "<button type='submit' name='sendNewsletter' value='1' class='btn btn-success' onclick=\"return confirm('".addslashes($confirmMsg)."');\">".NLLAN_SEND_NEWSLETTER."</button>";
        }
        
        $text .= "</div></form>";
        
        // Close accordion card body and collapse div
        $text .= "</div>"; // end card-body
        $text .= "</div>"; // end collapse
        $text .= "</div>"; // end card
        
}

// Add responsive CSS for both Bootstrap 3 and 5 - echo directly into text output
$text .= "
<style>
/* Newsletter Plugin - Responsive Styles for BS3/BS5 */
.newsletter-editor-container {
    width: 100%;
    max-width: 100%;
}

.newsletter-editor-container .bbarea,
.newsletter-editor-container textarea {
    width: 100% !important;
    max-width: 100%;
    box-sizing: border-box;
}

/* Bootstrap 3 specific adjustments */
.table-responsive > .table {
    margin-bottom: 0;
}

/* Bootstrap 5 card styling */
.card {
    margin-bottom: 1rem;
}

/* Form controls responsive */
.form-control {
    width: 100%;
}

/* Button groups responsive */
.btn-group {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

/* Admin list table improvements */
.adminlist {
    width: 100%;
    table-layout: auto;
}

.adminlist td, .adminlist th {
    vertical-align: middle;
    word-wrap: break-word;
}

/* Newsletter form improvements */
#newsletterCreateForm .form-group,
#newsletterCreateForm .mb-3 {
    margin-bottom: 1rem;
}

/* Checkbox labels better spacing */
.form-check-label {
    cursor: pointer;
    user-select: none;
}

/* Responsive images in editor */
.newsletter-editor-container img {
    max-width: 100%;
    height: auto;
}

/* Mobile responsiveness */
@media (max-width: 768px) {
    .adminlist {
        font-size: 0.9rem;
    }
    
    .btn-group {
        flex-direction: column;
    }
    
    .btn-group .btn {
        width: 100%;
        margin-bottom: 0.5rem;
    }
}

/* Accordion animation */
.accordion-content {
    overflow: hidden;
    transition: max-height 0.3s ease-out, opacity 0.3s ease-out;
}

#newsletterToggleIcon {
    transition: transform 0.2s ease;
    display: inline-block;
}

.card-header:hover #newsletterToggleIcon {
    transform: scale(1.1);
}
</style>
<script>
function toggleNewsletterForm() {
    var content = document.getElementById('newsletterFormContent');
    var icon = document.getElementById('newsletterToggleIcon');
    if (!content) { return; }
    
    if (content.style.display === 'none') {
        // Show with animation
        content.style.display = '';
        content.style.maxHeight = '0';
        content.style.opacity = '0';
        
        setTimeout(function() {
            content.style.maxHeight = content.scrollHeight + 'px';
            content.style.opacity = '1';
        }, 10);
        
        if (icon) { icon.innerHTML = '\u2212'; } // minus sign
        
        // Remove max-height after animation to allow dynamic content
        setTimeout(function() {
            content.style.maxHeight = '';
        }, 300);
    } else {
        // Hide with animation
        content.style.maxHeight = '0';
        content.style.opacity = '0';
        
        if (icon) { icon.innerHTML = '+'; }
        
        setTimeout(function() {
            content.style.display = 'none';
        }, 300);
    }
}
</script>
";

$text .= "<script>function filterNewsletterList() { var input = document.getElementById('newsletterSearch'); var filter = input.value.toLowerCase(); var table = document.getElementById('newsletterTable'); var tr = table.getElementsByTagName('tr'); for (var i = 1; i < tr.length; i++) { var td = tr[i].getElementsByTagName('td')[1]; if (td) { var txtValue = td.textContent || td.innerText; if (txtValue.toLowerCase().indexOf(filter) > -1) { tr[i].style.display = ''; } else { tr[i].style.display = 'none'; } } } }</script>";


$ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME, $mes->render() . $text);

require_once(e_ADMIN.'footer.php');
