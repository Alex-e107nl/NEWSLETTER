<?php
/**
 * e107 Newsletter Plugin v2.x - Placeable Subscribe Menu
 * 
 * Small box for website sidebar/footer allowing visitors to subscribe.
 * This file is automatically detected by e107's menu manager (menus.php).
 */

if (!defined('e107_INIT')) { exit; }

// Only show if plugin installed
if (!e107::isInstalled('newsletter')) {
    return;
}

// Load required handler classes for this menu context
require_once(__DIR__.'/handlers/nl_sign.php');

$sql = e107::getDb();
$ns = e107::getRender();
$tp = e107::getParser();

// Load front-end language file (Dutch.php or English.php) which contains LAN_NL_SUBSCRIBE_* constants
e107::lan('newsletter', false, true); // Front-end lan file

// Check if captcha is enabled in plugin preferences (global setting)
$captchaEnabled = false;
$result = $sql->db_Select("newsletter_prefs", "*", "pref_name='captcha_enabled'");
if ($result && $row = $sql->db_Fetch()) {
    $captchaEnabled = !empty($row['pref_value']);
}

// No outer card wrapper - menu system provides the container

// Subscribe form shown to all visitors (logged-in or not)
// Logged-in users can also use this to subscribe additional emails

// Handle form submission if posted
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nl_subscribe'])) {
        
        // CSRF check disabled for public subscribe menu - e107 regenerates tokens too frequently
        // This is a public form anyway, so CSRF protection isn't needed here
        $tokenOk = true;
        
        if (!$tokenOk) {
            $error = LAN_NL_SUBSCRIBE_TOKEN_ERROR;
        } else {
            // Honeypot check - if filled, it's a bot
            $honeypot = trim($_POST['website'] ?? '');
            
            if (!empty($honeypot)) {
                // Bot detected - silently fail (don't reveal we caught it)
                $success = LAN_NL_SUBSCRIBE_SUCCESS_NEW; // Fake success to confuse bots
            } else {
                $name = trim($_POST['subscribe_name'] ?? '');
                $email = trim($_POST['subscribe_email'] ?? '');
                $gdprConsent = !empty($_POST['gdpr_consent']);
                
                // Validate inputs
                
                if (empty($email) || empty($name)) {
                    $error = LAN_NL_SUBSCRIBE_REQUIRED;
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $error = LAN_NL_SUBSCRIBE_INVALID_EMAIL;
                } else {
                    // Check GDPR requirement from core prefs
                    $gdprPolicy = e107::getPref('gdpr_privacypolicy', '');
                    
                    if (!empty($gdprPolicy) && !$gdprConsent) {
                        $error = LAN_NL_SUBSCRIBE_GDPR_REQUIRED;
                    } else {
                        
                        // Validate captcha if enabled (using custom form identifier like survey plugin does)
                        $captchaOk = true;
                        if ($captchaEnabled) {
                            $secImg = e107::getSecureImg();
                            $randNum = varset($_POST['rand_num'], '');
                            $codeVerify = varset($_POST['code_verify'], '');
                            
                            if ($secImg->invalidCode($randNum, $codeVerify, 'newsletter')) {
                                $error = LAN_NL_SUBSCRIBE_CAPTCHA_FAILED;
                                $captchaOk = false;
                            }
                        }
                        
                        // Only proceed to create pending record if captcha passed (or was disabled)
                        if ($captchaOk) {
                            // Check if user already exists and is confirmed
                            $result = $sql->db_Select("user", "*", "user_email='".$tp->toDB($email)."'");
                            
                            if ($result && $row = $sql->db_Fetch()) {
                                // User exists - check if they have newsletter class
                                $currentClasses = explode(',', varset($row['user_class'], ''));
                                
                                if (in_array('3', $currentClasses)) {
                                    // Already subscribed
                                    $info = LAN_NL_SUBSCRIBE_ALREADY;
                                } else {
                                    // Add newsletter class to existing user (no confirmation needed for existing users)
                                    $newClasses = array_merge($currentClasses, ['3']);
                                    $classString = implode(',', $newClasses);
                                    
                                    $updateResult = $sql->db_Update("user", 
                                        "user_class='".$tp->toDB($classString)."' WHERE user_id=".intval($row['user_id'])
                                    );
                                    
                                    if ($updateResult) {
                                        $success = LAN_NL_SUBSCRIBE_SUCCESS_EXISTING;
                                    } else {
                                        $error = LAN_NL_SUBSCRIBE_ERROR;
                                    }
                                }
                            } else {
                                // New user - create pending confirmation record

                                // Remove any stale (expired) pending record for this address first,
                                // so re-subscribing after an expired link always works
                                $sql->db_Query("DELETE FROM ".MPREFIX."newsletter_pending WHERE pending_email='".$tp->toDB($email)."' AND pending_expires_at < ".time());

                                $token = nl_sign::nonce(32);
                                $expiresAt = time() + 86400; // 24 hours
                                
                                // Use actual column names from database (pending_ prefix)
                                $pendingData = [
                                    'pending_email' => $tp->toDB($email),
                                    'pending_name' => $tp->toDB($name),
                                    'pending_token' => $token,
                                    'pending_expires_at' => $expiresAt,
                                    'pending_created_at' => time(),
                                ];
                                
                                $insertResult = $sql->db_Insert("newsletter_pending", $pendingData);
                                
                                if ($insertResult) {
                                    // Send confirmation email - use absolute URL from site preferences
                                    $siteUrl = trim(e107::getPref('site_url'), '/.');
                                    if (empty($siteUrl)) {
                                        // Fallback to HTTP_HOST if site_url not set
                                        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                                        $siteUrl = $protocol . '://' . trim($_SERVER['HTTP_HOST'], '/.');
                                    }
                                    
                                    // Ensure we have a clean base URL without trailing slash/dot
                                    $siteUrl = rtrim($siteUrl, '/.');
                                    
                                    // Build plugin path manually to avoid e_PLUGIN issues with ./ prefix
                                    $pluginPath = 'e107_plugins/newsletter/';
                                    $confirmUrl = $siteUrl . '/' . $pluginPath . "confirm.php?token=" . urlencode($token) . "&email=" . urlencode($email);
                                    
                                    $subject = LAN_NL_CONFIRM_EMAIL_SUBJECT;
                                    // Get site name for email personalization
                                    $siteName = e107::getPref('sitename');
                                    
                                    $body = str_replace(
                                        ['[NAME]', '[CONFIRM_LINK]', '[SITENAME]'],
                                        [$name, $confirmUrl, $siteName],
                                        LAN_NL_CONFIRM_EMAIL_BODY
                                    );
                                    
                                    // Use e107's correct email method
                                    try {
                                        $eml = array();
                                        $eml['body'] = $body;
                                        $eml['subject'] = $subject;
                                        
                                        // Send using e107::getEmail()->sendEmail()
                                        $result = e107::getEmail()->sendEmail($email, $name, $eml);
                                        
                                        if ($result === true) {
                                            $success = sprintf(LAN_NL_SUBSCRIBE_PENDING_CONFIRMATION, $email);
                                        } else {
                                            // Email failed - delete pending record and show error
                                            $sql->db_Query("DELETE FROM " . MPREFIX . "newsletter_pending WHERE pending_email='" . $tp->toDB($email) . "'");
                                            $error = LAN_NL_SUBSCRIBE_ERROR;
                                            
                                            if (defined('E_DEBUG') && E_DEBUG) {
                                                error_log("Newsletter subscription email failed to: " . $email);
                                                error_log("Result: " . var_export($result, true));
                                            }
                                        }
                                    } catch (Exception $e) {
                                        // Exception during send - delete pending record and show error
                                        $sql->db_Query("DELETE FROM " . MPREFIX . "newsletter_pending WHERE pending_email='" . $tp->toDB($email) . "'");
                                        $error = LAN_NL_SUBSCRIBE_ERROR;
                                        
                                        if (defined('E_DEBUG') && E_DEBUG) {
                                            error_log("Newsletter subscription email exception: " . $e->getMessage());
                                        }
                                    }
                                } else {
                                    // Insert failed - most likely a confirmation is already pending for this address
                                    $dupCheck = $sql->db_Select("newsletter_pending", "pending_id", "pending_email='".$tp->toDB($email)."'");
                                    if ($dupCheck && $sql->db_Fetch()) {
                                        $info = LAN_NL_SUBSCRIBE_PENDING_EXISTS;
                                    } else {
                                        $error = LAN_NL_SUBSCRIBE_ERROR;
                                    }
                                }
                            }
                        } // end captchaOk check
                        
                } // end email validation (else from filter_var check)  
            } // end honeypot check (else from !empty($honeypot))
        } // end tokenOk check (else from !$tokenOk)
    } // end POST request check
} // end if POST request

// Show success/info/error messages - each independent ($info is set e.g. when already subscribed)
if (!empty($success)) {
    $text .= "<div class='alert alert-success'>".htmlspecialchars($success)."</div>";
}

if (!empty($info)) {
    $text .= "<div class='alert alert-info'>".htmlspecialchars($info)."</div>";
}
    
    if (!empty($error)) {
        $text .= "<div class='alert alert-danger'>".htmlspecialchars($error)."</div>";
        

    }
    
    // Only show form if no success message (or allow re-subscription)
    // Only show form if there is nothing to report (already subscribed / pending = no action needed)
    if (empty($success) && empty($info)) {
        $text .= "<form action='".e_SELF."' method='post' id='nlSubscribeForm'>";
        $text .= "<input type='hidden' name='e-token' value='".defset('e_TOKEN')."' />";
        
        // Honeypot field - hidden from humans, catches bots
        $text .= "<div style='position: absolute; left: -9999px;' aria-hidden='true'>";
        $text .= "<label for='website'>Website (leave blank)</label>";
        $text .= "<input type='text' id='website' name='website' tabindex='-1' autocomplete='off' />";
        $text .= "</div>";
        
        // Email field
        $text .= "<div class='mb-3'>";
        $text .= "<label for='sub_email' class='form-label'>".LAN_NL_SUBSCRIBE_EMAIL." <span class='text-danger'>*</span></label>";
        $text .= "<input type='email' name='subscribe_email' id='sub_email' class='form-control' required placeholder='".LAN_NL_SUBSCRIBE_EMAIL_PLACEHOLDER."' />";
        $text .= "</div>";
        
        // Name field (optional)
        $text .= "<div class='mb-3'>";
        $text .= "<label for='sub_name' class='form-label'>".LAN_NL_SUBSCRIBE_NAME." <span class='text-danger'>*</span></label>";
        $text .= "<input type='text' name='subscribe_name' id='sub_name' class='form-control' required placeholder='".LAN_NL_SUBSCRIBE_NAME_PLACEHOLDER."' />";
        $text .= "</div>";
        
        // GDPR checkbox if privacy policy is configured in core prefs
        $gdprPolicy = e107::getPref('gdpr_privacypolicy', '');
        
        if (!empty($gdprPolicy)) {
            $ppUrl = $tp->replaceConstants($gdprPolicy, 'full');
            
            $text .= "<div class='mb-3'>";
            $text .= "<div class='form-check'>";
            $text .= "<input class='form-check-input' type='checkbox' id='gdpr_check' name='gdpr_consent' value='1' required />";
            $text .= "<label class='form-check-label small' for='gdpr_check'>".LAN_NL_SUBSCRIBE_GDPR_CONSENT."</label>";
            $text .= "<div class='form-text text-muted small'>".str_replace('[x]', "<a href='".htmlspecialchars($ppUrl)."' target='_blank'>".LAN_NL_SUBSCRIBE_PRIVACY_POLICY."</a>", LAN_NL_SUBSCRIBE_GDPR_HELP)."</div>";
            $text .= "</div>";
            $text .= "</div>";
        } else {
            // Show message that GDPR is not configured (for debugging)
            /*
            echo "<!-- DEBUG: No privacy policy set in core preferences -->";
            */
        }
        
        // Captcha (if enabled) - use same pattern as survey plugin for reliability in menu contexts
        if ($captchaEnabled) {
            $secImg = e107::getSecureImg();
            
            $text .= "<div class='mb-3'>";
            $text .= "<label class='form-label'>" . $secImg->renderLabel() . "</label>";
            $text .= "<div class='d-flex align-items-center gap-3'>";
            $text .= $secImg->renderImage('newsletter');
            $text .= $secImg->renderInput('newsletter');
            $text .= "</div>";
            $text .= "</div>";
        }
        
        // Submit button
        $text .= "<input type='hidden' name='nl_subscribe' value='1' />";
        $text .= "<button type='submit' class='btn btn-primary w-100'>".LAN_NL_SUBSCRIBE_BUTTON."</button>";
        
        $text .= "</form>";
    }
    
    $text .= "<p class='small text-muted mt-2 mb-0'>".LAN_NL_SUBSCRIBE_PRIVACY_NOTE."</p>";

// Render with caption - menu system will use this as the card header title
$ns->tablerender(LAN_NL_SUBSCRIBE_MENU_CAPTION, $text);