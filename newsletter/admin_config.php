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

/**
 * Count the recipients for a newsletter's stored recipient selection.
 * Handles all three storage formats:
 *   '' or '0'   -> all users
 *   'class:X,Y' -> users in one or more user classes (deduplicated per user)
 *   '1,2,3'     -> list of selected user IDs
 */
function nl_count_recipients($stored, $sql)
{
    $stored = (string) $stored;

    if ($stored === '' || $stored === '0') {
        // All users
        $res = $sql->db_Query("SELECT COUNT(*) as cnt FROM ".MPREFIX."user");
        if ($res && $row = $sql->db_Fetch()) {
            return intval($row['cnt']);
        }
        return 0;
    }

    if (strpos($stored, 'class:') === 0) {
        $classes = array_filter(array_map('intval', explode(',', substr($stored, 6))));
        if (empty($classes)) {
            return 0;
        }
        $ors = array();
        foreach ($classes as $classId) {
            $ors[] = "FIND_IN_SET('".$classId."', user_class)";
        }
        // COUNT over the user table with OR conditions deduplicates users in multiple classes automatically
        $res = $sql->db_Query("SELECT COUNT(*) as cnt FROM ".MPREFIX."user WHERE ".implode(' OR ', $ors));
        if ($res && $row = $sql->db_Fetch()) {
            return intval($row['cnt']);
        }
        return 0;
    }

    // Selected user IDs (comma-separated list)
    $userIds = array_filter(array_map('intval', explode(',', $stored)));
    return count($userIds);
}

/**
 * v2.23: Resolve a newsletter's stored recipient selection to a flat list of
 * email addresses. The order is deterministic (ORDER BY user_name) because
 * chunked sending resumes from a stored position offset.
 * Handles all three storage formats:
 *   '' or '0'   -> all users
 *   'class:X,Y' -> users in one or more user classes (deduplicated)
 *   '1,2,3'     -> list of selected user IDs
 */
function nl_resolve_recipients($stored, $sql)
{
    $stored = (string) $stored;
    $recipients = array();

    if ($stored === '' || $stored === '0') {
        // All users
        $res = $sql->db_Query("SELECT user_email FROM ".MPREFIX."user ORDER BY user_name");
        if ($res) {
            while ($row = $sql->db_Fetch()) {
                $recipients[] = $row['user_email'];
            }
        }
    } elseif (strpos($stored, 'class:') === 0) {
        // User classes - deduplicate users that are in multiple classes
        $classes = array_filter(array_map('intval', explode(',', substr($stored, 6))));
        $seenEmails = array();
        foreach ($classes as $classId) {
            $res = $sql->db_Query("SELECT user_email FROM ".MPREFIX."user WHERE FIND_IN_SET('".$classId."', user_class) ORDER BY user_name");
            if ($res) {
                while ($row = $sql->db_Fetch()) {
                    $key = strtolower(trim($row['user_email']));
                    if ($key !== '' && !in_array($key, $seenEmails)) {
                        $recipients[] = $row['user_email'];
                        $seenEmails[] = $key;
                    }
                }
            }
        }
    } else {
        // Selected user IDs
        $userIds = array_filter(array_map('intval', explode(',', $stored)));
        if (!empty($userIds)) {
            $res = $sql->db_Query("SELECT user_email FROM ".MPREFIX."user WHERE user_id IN (".implode(',', $userIds).") ORDER BY user_name");
            if ($res) {
                while ($row = $sql->db_Fetch()) {
                    $recipients[] = $row['user_email'];
                }
            }
        }
    }

    return array_values(array_unique(array_filter($recipients)));
}

/**
 * v2.23: Chunked-send progress state, stored in the existing newsletter_prefs
 * table (pref_name = nl_send_state_<id>) so NO schema change is needed.
 * State: array(nid, pos, total, sent, failed, status, started)
 * status: running | done | stopped
 */
function nl_load_send_state($newsletterId)
{
    $newsletterId = (int) $newsletterId;
    $sql = e107::getDb();
    $prefName = "nl_send_state_".$newsletterId;

    if ($res = $sql->db_Select("newsletter_prefs", "pref_value", "pref_name='".$prefName."'")) {
        if ($row = $sql->db_Fetch()) {
            $state = json_decode($row['pref_value'], true);
            if (is_array($state)) {
                return $state;
            }
        }
    }
    return null;
}

function nl_save_send_state($newsletterId, $state)
{
    $newsletterId = (int) $newsletterId;
    $sql = e107::getDb();
    $sql->db_Replace("newsletter_prefs", array(
        "pref_name"  => "nl_send_state_".$newsletterId,
        "pref_value" => json_encode($state),
    ));
}

/**
 * v2.23: Send the next chunk (default 25 emails) of a running mailing.
 * The ?ns.<id> send page calls this once per page load and auto-refreshes
 * until the mailing is complete, so no single request runs long enough to
 * hit PHP/proxy timeouts (this is what makes 700+ recipients reliable).
 * Returns the updated state array, or null when there is no state.
 */
function nl_send_chunk($newsletterId, $chunkSize = 25)
{
    $newsletterId = (int) $newsletterId;
    $state = nl_load_send_state($newsletterId);

    if (!$state || varset($state['status']) !== 'running') {
        return $state;
    }

    $sql = e107::getDb();
    $parser = e107::getParser();

    // The newsletter must still exist
    if (!$res = $sql->db_Select("newsletter", "*", "newsletter_id=".$newsletterId)) {
        $state['status'] = 'stopped';
        nl_save_send_state($newsletterId, $state);
        return $state;
    }
    $newsletter = $sql->db_Fetch();

    $recipients = nl_resolve_recipients(varset($newsletter['newsletter_subscribers'], ''), $sql);
    $state['total'] = count($recipients);
    $batch = array_slice($recipients, (int) $state['pos'], (int) $chunkSize);

    if (empty($batch)) {
        $state['status'] = 'done';
        nl_save_send_state($newsletterId, $state);
        return $state;
    }

    require_once(e_HANDLER.'mail_manager_class.php');
    require_once(__DIR__.'/handlers/nl_sign.php');
    require_once(__DIR__.'/handlers/nl_log.php');

    // Mailer options from e107 preferences
    $pref = e107::getPref();
    $mailerOptions = array();
    if (!empty($pref['bulkmailer'])) {
        $mailerOptions['mailer'] = $pref['bulkmailer'];
    } elseif (!empty($pref['mailer'])) {
        $mailerOptions['mailer'] = $pref['mailer'];
    }

    // Absolute site URL for links inside emails
    $siteUrl = rtrim(varset($pref['site_url'], ''), '/');
    if (empty($siteUrl)) {
        $siteUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http")."://".varset($_SERVER['HTTP_HOST'], 'localhost');
    }

    $templateName = varset($newsletter['newsletter_template'], '');

    // Newsletter plugin preferences (logo/news options)
    $prefs = array();
    if ($prefRes = $sql->db_Select("newsletter_prefs", "pref_name, pref_value", "")) {
        while ($pRow = $sql->db_Fetch()) {
            $prefs[$pRow['pref_name']] = $pRow['pref_value'];
        }
    }
    $includeLogo = !empty($prefs['include_logo']);
    $includeNews = !empty($prefs['include_news']);
    $newsCount = !empty($prefs['news_count']) ? intval($prefs['news_count']) : 3;
    $logoAlignment = !empty($prefs['logo_alignment']) && in_array($prefs['logo_alignment'], array('left', 'center', 'right'), true) ? $prefs['logo_alignment'] : 'center';

    // Build logo HTML once per chunk (identical for every recipient)
    $logoHtml = '';
    if ($includeLogo) {
        $siteLogo = varset(e107::getPref('sitelogo'), '');
        if (!empty($siteLogo)) {
            if (strpos($siteLogo, '{e_MEDIA') !== false) {
                $logoUrl = $parser->thumbUrl($siteLogo, 'w=200', false, true);
            } else {
                $logoUrl = $parser->replaceConstants($siteLogo, 'full');
            }

            // Fallback for plain relative paths: SITEURL includes the install path
            if (!preg_match('#^(https?:)?//#i', $logoUrl)) {
                $logoUrl = preg_replace('#^(\.\./)+#', '', $logoUrl);
                $logoUrl = rtrim(SITEURL, '/') . '/' . ltrim($logoUrl, '/');
            }

            $logoHtml = "<div style='text-align: " . $logoAlignment . "; margin-bottom: 20px;'>";
            $logoHtml .= "<img src='" . htmlspecialchars($logoUrl) . "' alt='" . htmlspecialchars(varset(e107::getPref('site_name'), '')) . "' style='max-width: 200px; height: auto;' />";
            $logoHtml .= "</div>";
        }
    }

    // Build news HTML once per chunk (if enabled and news plugin is active)
            // v2.24: only currently-visible news - skip scheduled items with a future
            // news_start or expired news_end (same rule as e107's own news.php), so
            // emailed links never point at hidden pages. Optionally restrict to one
            // category via the news_category preference (0/empty = all categories).
            $nowTs = time();
            $newsWhere = "WHERE n.news_start <= ".$nowTs." AND (n.news_end = 0 OR n.news_end >= ".$nowTs.")";
            $newsCatPref = !empty($prefs['news_category']) ? intval($prefs['news_category']) : 0;
            if ($newsCatPref > 0) {
                $newsWhere .= " AND n.news_category = ".$newsCatPref;
            }
    $newsHtml = '';
    if ($includeNews) {
        try {
            $result = $sql->db_Query(
                "SELECT n.news_id, n.news_title, n.news_datestamp, n.news_author, n.news_summary, u.user_name
                 FROM ".MPREFIX."news n
                 LEFT JOIN ".MPREFIX."user u ON n.news_author = u.user_id
                 ".$newsWhere."
                 ORDER BY n.news_datestamp DESC
                 LIMIT ".$newsCount
            );

            if ($result) {
                $newsItems = array();
                while ($row = $sql->db_Fetch()) {
                    $newsUrl = $siteUrl.'/news.php?extend.'.intval($row['news_id']);
                    // v2.23: was hardcoded English "Unknown"
                    $authorName = !empty($row['user_name']) ? $row['user_name'] : NLLAN_UNKNOWN_AUTHOR;

                    $summary = strip_tags(varset($row['news_summary'], ''));
                    $summary = htmlspecialchars(trim($summary));
                    if (strlen($summary) > 150) {
                        $summary = substr($summary, 0, 147).'...';
                    }

                    $newsItems[] = array(
                        'title'   => htmlspecialchars($row['news_title']),
                        'url'     => $newsUrl,
                        'date'    => date('d-m-Y', intval($row['news_datestamp'])),
                        'author'  => $authorName,
                        'summary' => $summary,
                    );
                }

                if (!empty($newsItems)) {
                    $newsHtml = "<div style='margin-top: 30px; padding-top: 25px; border-top: 2px solid #e5e5e5;'>";
                    // v2.23: was hardcoded Dutch "Laatste nieuws" - now translated EN/NL/FR
                    $newsHtml .= "<h4 style='font-size: 18px; margin-bottom: 20px; color: #333; font-weight: bold;'>".NLLAN_LATEST_NEWS."</h4>";

                    foreach ($newsItems as $item) {
                        $newsHtml .= "<div style='margin-bottom: 20px; padding-bottom: 15px; border-bottom: 1px solid #e5e5e5;'>";
                        $newsHtml .= "<a href='".$item['url']."' style='color: #428BCA; text-decoration: none; font-weight: bold; font-size: 15px;'>".$item['title']."</a>";
                        if (!empty($item['summary'])) {
                            $newsHtml .= "<p style='margin: 8px 0; color: #555; font-size: 13px; line-height: 1.5;'>".$item['summary']."</p>";
                        }
                        $newsHtml .= "<p style='margin: 0; color: #999; font-size: 12px;'>".$item['date']." &bull; ".$item['author']."</p>";
                        $newsHtml .= "</div>";
                    }

                    $newsHtml .= "</div>";
                }
            }
        } catch (Exception $e) {
            // News plugin missing or query failed - silently skip the news block
        }
    }

    // v2.23: keep ONE SMTP connection for the whole chunk instead of reconnecting
    // for every email. bulkmail=true (below) also enables e107's built-in gentle
    // pause every 10 emails; our old sleep(8) between batches is gone because the
    // chunked page loads pace themselves.
    $mailer = e107::getEmail($mailerOptions);
    try {
        $mailer->SMTPKeepAlive = true;
    } catch (Throwable $e) {
        // Mailer without this property - per-email reconnect is fine
    }

    $batchSent = 0;
    $batchFailed = 0;

    foreach ($batch as $email) {
        // Signed unsubscribe token for this email + newsletter combination
        $tokenData = $email.'|'.$newsletterId;
        $unsubToken = nl_sign::sign($tokenData);
        $unsubUrl = $siteUrl.'/e107_plugins/newsletter/nl_unsub.php?email='.urlencode($email).'&token='.$unsubToken.'&nl='.$newsletterId;

        // Unsubscribe footer (v2.23: translated EN/NL/FR)
        $unsubscribeHtml = "<p style='font-size: 12px; color: #666; text-align: center; margin-top: 30px;'>";
        $unsubscribeHtml .= NLLAN_EMAIL_UNSUB_NOTE."<br/>";
        $unsubscribeHtml .= "<a href='".$unsubUrl."' style='color: #666; text-decoration: underline;'>".NLLAN_EMAIL_UNSUB_LINK."</a> ".NLLAN_EMAIL_UNSUB_TAIL;
        $unsubscribeHtml .= "</p>";

        // Read tracking pixel if enabled for this newsletter (GDPR: off by default)
        $trackingPixel = '';
        if (!empty($newsletter['newsletter_tracking'])) {
            $pixelUrl = $siteUrl.'/e107_plugins/newsletter/read.php?e='.urlencode($email).'&nl='.$newsletterId;
            $trackingPixel = "<img src='".$pixelUrl."' width='1' height='1' alt='' style='display:block;border:none;' />";
        }

        $emailBody = "<div style='font-family: Arial, Helvetica, sans-serif; font-size: 14px; line-height: 1.6; color: #333;'>";
        $emailBody .= $logoHtml;
        $emailBody .= $parser->toHTML($newsletter['newsletter_text']);
        $emailBody .= $newsHtml;
        $emailBody .= $unsubscribeHtml;
        $emailBody .= "</div>";

        if (!empty($trackingPixel)) {
            $emailBody .= $trackingPixel;
        }

        $eml = array(
            'subject'      => $newsletter['newsletter_title'],
            'body'         => $emailBody,
            'html_message' => true,
        );

        if (!empty($templateName)) {
            $eml['template'] = $templateName;
        }

        // v2.23: $bulkmail=true keeps the SMTP connection open across the chunk
        $result = $mailer->sendEmail($email, $newsletter['newsletter_title'], $eml, true);

        if ($result === true) {
            $batchSent++;
            nl_log::write('sent', array(
                'email'            => $email,
                'newsletter_id'    => $newsletterId,
                'newsletter_title' => $newsletter['newsletter_title'],
                'template'         => $templateName ?: 'default',
            ));
        } else {
            $batchFailed++;
            nl_log::write('failed', array(
                'email'            => $email,
                'newsletter_id'    => $newsletterId,
                'newsletter_title' => $newsletter['newsletter_title'],
                'error'            => is_string($result) ? $result : 'Unknown error',
            ));
        }
    }

    $state['pos'] += count($batch);
    $state['sent'] += $batchSent;
    $state['failed'] += $batchFailed;
    if ($state['pos'] >= $state['total']) {
        $state['status'] = 'done';
    }
    nl_save_send_state($newsletterId, $state);

    return $state;
}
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
        
        // v2.23: chunked sending. Resolve recipients once to store the total,
        // then persist progress in newsletter_prefs and continue batch-by-batch
        // on the send page (?ns.<id>), so large mailings survive PHP/proxy timeouts.
        $existingState = nl_load_send_state($newsletterId);
        if ($existingState && $existingState['status'] === 'running') {
            // A send is already running - continue it instead of starting over (no duplicates)
            e107::redirect(e_SELF."?ns.".(int) $newsletterId);
            exit;
        }

        $recipients = nl_resolve_recipients(varset($newsletter['newsletter_subscribers'], ''), $sql);

        if (empty($recipients)) {
            $mes->addError(NLLAN_NO_RECIPIENTS);
            $mes->moveToSession(); // persist messages across the redirect
            e107::redirect(e_SELF);
            exit;
        }

        nl_save_send_state($newsletterId, array(
            "nid"     => (int) $newsletterId,
            "pos"     => 0,
            "total"   => count($recipients),
            "sent"    => 0,
            "failed"  => 0,
            "status"  => "running",
            "started" => time(),
        ));

        e107::redirect(e_SELF."?ns.".(int) $newsletterId);
        exit;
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

// v2.21: ?vs.<id> = recipient overview page for one newsletter.
// Rendered early (before the tab switch) and exited, so no edit-form/editor JS is loaded.
if (e_QUERY && strpos(e_QUERY, 'vs.') === 0) {
    $vsId = intval(substr(e_QUERY, 3));
    $vsRow = false;
    if ($vsId > 0 && $res = $sql->db_Select("newsletter", "*", "newsletter_id=".(int)$vsId)) {
        $vsRow = $sql->db_Fetch();
    }

    $vsText = "<p><a href='".e_SELF."' class='btn btn-secondary'>&laquo; ".NLLAN_BACK_TO_NEWSLETTERS."</a></p>";

    if (!$vsRow) {
        $vsText .= "<div class='alert alert-danger'>".NLLAN_56."</div>"; // Newsletter ID not available
    } else {
        $vsStored = varset($vsRow['newsletter_subscribers'], '');
        $vsUsers = array();
        $vsRes = false;

        if ($vsStored === '' || $vsStored === '0') {
            // All users
            $vsRes = $sql->db_Query("SELECT user_id, user_name, user_email FROM ".MPREFIX."user ORDER BY user_name");
        } elseif (strpos($vsStored, 'class:') === 0) {
            // Specific user classes - OR-conditions deduplicate users that are in multiple classes
            $vsClasses = array_filter(array_map('intval', explode(',', substr($vsStored, 6))));
            if (!empty($vsClasses)) {
                $vsOrs = array();
                foreach ($vsClasses as $vsClassId) {
                    $vsOrs[] = "FIND_IN_SET('".$vsClassId."', user_class)";
                }
                $vsRes = $sql->db_Query("SELECT user_id, user_name, user_email FROM ".MPREFIX."user WHERE ".implode(' OR ', $vsOrs)." ORDER BY user_name");
            }
        } else {
            // Selected user IDs
            $vsIds = array_filter(array_map('intval', explode(',', $vsStored)));
            if (!empty($vsIds)) {
                $vsRes = $sql->db_Query("SELECT user_id, user_name, user_email FROM ".MPREFIX."user WHERE user_id IN (".implode(',', $vsIds).") ORDER BY user_name");
            }
        }

        if ($vsRes) {
            while ($vsUser = $sql->db_Fetch()) {
                $vsUsers[] = $vsUser;
            }
        }

        $vsText .= "<h4>".e107::getParser()->lanVars(NLLAN_RECIPIENTS_OF, array('x' => htmlspecialchars($vsRow['newsletter_title'])))."</h4>";
        $vsText .= "<p class='text-muted'>".e107::getParser()->lanVars(NLLAN_RECIPIENTS_TOTAL, array('x' => count($vsUsers)))."</p>";

        if (empty($vsUsers)) {
            $vsText .= "<div class='alert alert-warning'>".NLLAN_NO_SUBSCRIBERS_FOUND."</div>";
        } else {
            $vsText .= "<div class='mb-3'><input type='text' id='recipientSearch' class='form-control' placeholder='".NLLAN_SEARCH_RECIPIENTS."' onkeyup='filterRecipientList()' /></div>";
            $vsText .= "<table class='table adminlist' id='recipientTable'>";
            $vsText .= "<thead><tr>";
            $vsText .= "<th style='cursor:pointer' onclick='sortRecipientTable(0)'>".NLLAN_ID." <span class='sort-arrow'></span></th>";
            $vsText .= "<th style='cursor:pointer' onclick='sortRecipientTable(1)'>".NLLAN_NAME." <span class='sort-arrow'></span></th>";
            $vsText .= "<th style='cursor:pointer' onclick='sortRecipientTable(2)'>".NLLAN_LOG_EMAIL." <span class='sort-arrow'></span></th>";
            $vsText .= "</tr></thead><tbody>";
            foreach ($vsUsers as $vsUser) {
                $vsText .= "<tr>";
                $vsText .= "<td>".intval($vsUser['user_id'])."</td>";
                $vsText .= "<td>".htmlspecialchars($vsUser['user_name'])."</td>";
                $vsText .= "<td>".htmlspecialchars($vsUser['user_email'])."</td>";
                $vsText .= "</tr>";
            }
            $vsText .= "</tbody></table>";
            $vsText .= "<div class='d-flex justify-content-between align-items-center mt-2'>";
            $vsText .= "<span class='text-muted' id='recipientPageInfo'></span>";
            $vsText .= "<span>";
            $vsText .= "<button type='button' class='btn btn-secondary' id='recipPrev' onclick='recipientPage(-1)'>&laquo;</button> ";
            $vsText .= "<button type='button' class='btn btn-secondary' id='recipNext' onclick='recipientPage(1)'>&raquo;</button>";
            $vsText .= "</span></div>";

            // Search / sort / pagination JS (same behaviour as the recipients list in admin_audience.php)
            $vsText .= "<script>
var recipState = { page: 1, perPage: 50, sortCol: -1, sortAsc: true };

function filterRecipientList()
{
    recipState.page = 1;
    renderRecipients();
}

function sortRecipientTable(col)
{
    if (recipState.sortCol === col) {
        recipState.sortAsc = !recipState.sortAsc;
    } else {
        recipState.sortCol = col;
        recipState.sortAsc = true;
    }
    renderRecipients();
}

function recipientPage(dir)
{
    recipState.page += dir;
    renderRecipients();
}

function renderRecipients()
{
    var table = document.getElementById('recipientTable');
    var searchEl = document.getElementById('recipientSearch');
    if (!table || !searchEl) return;

    var rows = Array.prototype.slice.call(table.tBodies[0].rows);
    var search = (searchEl.value || '').toLowerCase();

    var visible = rows.filter(function(tr) {
        return tr.textContent.toLowerCase().indexOf(search) !== -1;
    });

    if (recipState.sortCol >= 0) {
        var col = recipState.sortCol;
        var asc = recipState.sortAsc ? 1 : -1;
        visible.sort(function(a, b) {
            var av = a.cells[col] ? a.cells[col].textContent.trim() : '';
            var bv = b.cells[col] ? b.cells[col].textContent.trim() : '';
            var an = parseFloat(av), bn = parseFloat(bv);
            if (!isNaN(an) && !isNaN(bn)) return (an - bn) * asc;
            return av.localeCompare(bv) * asc;
        });
    }

    visible.forEach(function(tr) { table.tBodies[0].appendChild(tr); });

    var total = visible.length;
    var pages = Math.max(1, Math.ceil(total / recipState.perPage));
    if (recipState.page > pages) recipState.page = pages;
    if (recipState.page < 1) recipState.page = 1;
    var start = (recipState.page - 1) * recipState.perPage;
    rows.forEach(function(tr) { tr.style.display = 'none'; });
    visible.forEach(function(tr, i) {
        tr.style.display = (i >= start && i < start + recipState.perPage) ? '' : 'none';
    });

    var info = document.getElementById('recipientPageInfo');
    if (info) {
        var from = total === 0 ? 0 : start + 1;
        var to = Math.min(start + recipState.perPage, total);
        info.textContent = from + '-' + to + ' / ' + total;
    }
    var prev = document.getElementById('recipPrev');
    var next = document.getElementById('recipNext');
    if (prev) prev.disabled = (recipState.page <= 1);
    if (next) next.disabled = (recipState.page >= pages);

    var ths = table.tHead.rows[0].cells;
    for (var c = 0; c < ths.length; c++) {
        var arrow = ths[c].querySelector('.sort-arrow');
        if (arrow) arrow.textContent = (c === recipState.sortCol) ? (recipState.sortAsc ? '\u25B2' : '\u25BC') : '';
    }
}

document.addEventListener('DOMContentLoaded', renderRecipients);
</script>";
        }
    }

    $ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME, $mes->render() . $vsText);
    require_once(e_ADMIN.'footer.php');
    exit;
}
// v2.23: ?nsstop.<id> = stop a running chunked send
if (e_QUERY && strpos(e_QUERY, 'nsstop.') === 0) {
    $stopId = intval(substr(e_QUERY, 7));
    $stopState = nl_load_send_state($stopId);
    if ($stopState && $stopState['status'] === 'running') {
        $stopState['status'] = 'stopped';
        nl_save_send_state($stopId, $stopState);
    }
    e107::redirect(e_SELF.'?ns.'.$stopId);
    exit;
}

// v2.23: ?ns.<id> = chunked send progress page. Each visit sends the next
// chunk (25 emails) and auto-refreshes until the mailing is complete or stopped.
if (e_QUERY && strpos(e_QUERY, 'ns.') === 0) {
    $nsId = intval(substr(e_QUERY, 3));
    $nsState = nl_load_send_state($nsId);

    if ($nsState && $nsState['status'] === 'running') {
        $nsState = nl_send_chunk($nsId);
    }

    $nsTitle = '';
    if ($res = $sql->db_Select("newsletter", "newsletter_title", "newsletter_id=".$nsId)) {
        if ($nsRow = $sql->db_Fetch()) {
            $nsTitle = $nsRow['newsletter_title'];
        }
    }

    $nsText = "<p><a href='".e_SELF."' class='btn btn-secondary'>&laquo; ".NLLAN_BACK_TO_NEWSLETTERS."</a></p>";

    if (!$nsState) {
        $nsText .= "<div class='alert alert-warning'>".NLLAN_NL_SEND_NO_SESSION."</div>";
    } else {
        $nsTotal  = intval($nsState['total']);
        $nsSent   = intval($nsState['sent']);
        $nsFailed = intval($nsState['failed']);
        $nsPos    = intval($nsState['pos']);
        $nsPct    = ($nsTotal > 0) ? min(100, round(($nsPos / $nsTotal) * 100)) : 0;

        $nsText .= "<h4>".e107::getParser()->lanVars(NLLAN_NL_SENDING_OF, array('x' => htmlspecialchars($nsTitle)))."</h4>";

        if ($nsState['status'] === 'running') {
            $nsText .= "<p class='text-muted'>".NLLAN_NL_SEND_KEEP_OPEN."</p>";
            $nsText .= "<div class='progress mb-3' style='height: 24px;'><div class='progress-bar bg-success' role='progressbar' style='width: ".$nsPct."%; min-width: 3em; line-height: 24px;'>".$nsPct."%</div></div>";
            $nsText .= "<p class='mb-3'>".e107::getParser()->lanVars(NLLAN_NL_SEND_PROGRESS, array('x' => $nsSent, 'y' => $nsFailed, 'z' => $nsTotal))."</p>";
            $nsText .= "<p><a href='".e_SELF."?nsstop.".$nsId."' class='btn btn-danger'>".NLLAN_NL_SEND_STOP."</a></p>";
            // Auto-continue: revisit this page to send the next chunk
            $nsText .= "<script>
setTimeout(function() { window.location.reload(); }, 2000);
</script>";
        } elseif ($nsState['status'] === 'stopped') {
            $nsText .= "<div class='alert alert-info'>".NLLAN_NL_SEND_STOPPED."</div>";
            $nsText .= "<div class='progress mb-3' style='height: 24px;'><div class='progress-bar bg-warning' role='progressbar' style='width: ".$nsPct."%; min-width: 3em; line-height: 24px;'>".$nsPct."%</div></div>";
            $nsText .= "<p>".e107::getParser()->lanVars(NLLAN_NL_SEND_PROGRESS, array('x' => $nsSent, 'y' => $nsFailed, 'z' => $nsTotal))."</p>";
        } else {
            $nsText .= "<div class='alert alert-success'>".NLLAN_NL_SEND_DONE."</div>";
            $nsText .= "<div class='progress mb-3' style='height: 24px;'><div class='progress-bar bg-success' role='progressbar' style='width: 100%; min-width: 3em; line-height: 24px;'>100%</div></div>";
            $nsText .= "<p>".e107::getParser()->lanVars(NLLAN_NL_SEND_PROGRESS, array('x' => $nsSent, 'y' => $nsFailed, 'z' => $nsTotal))."</p>";
        }
    }

    $ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME, $mes->render() . $nsText);
    require_once(e_ADMIN.'footer.php');
    exit;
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
                // v2.19: format-aware count - the old newsletter_subscribers class only understands
                // its own \x01-separated format, so 'class:X' showed 0 and comma-lists showed 1
                $subscriberCount = nl_count_recipients($data['newsletter_subscribers'], $sql);
                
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
        
        // v2.19: ALL users are selectable - removed the class-3/empty filter (regular members
        // were hidden from the list and from search) and the LIMIT 500 (large sites were truncated)
        $sql = e107::getDb();
        $result = $sql->db_Query("SELECT user_id, user_name, user_email FROM ".MPREFIX."user ORDER BY user_name");
        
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
            
            // v2.19: format-aware count via helper (was inline logic with a too-narrow "all" filter)
            $recipientCount = nl_count_recipients($subscriberData, $sql);
            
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
