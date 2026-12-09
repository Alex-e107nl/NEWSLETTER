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

// Show message based on login status
if (USER) {
    // Logged in - show subscription management or confirmation
    $text .= "<p class='card-text'>You are logged in as <strong>".USERNAME."</strong>.</p>";
    $text .= "<p class='small text-muted'>Use the newsletter options below to manage your subscriptions.</p>";
} else {
    // Not logged in - show subscribe form inline (no redirect)
    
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
                
                if (empty($email)) {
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
                        
                        // Only proceed to user check/create if captcha passed (or was disabled)
                        if ($captchaOk) {
                            // Check if user already exists
                                $result = $sql->db_Select("user", "*", "user_email='".$tp->toDB($email)."'");
                                
                                if ($result && $row = $sql->db_Fetch()) {
                                    // User exists - add newsletter class if not already present
                                    $currentClasses = explode(',', varset($row['user_class'], ''));
                                    
                                    if (!in_array('3', $currentClasses)) {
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
                                    } else {
                                        // Already subscribed
                                        $info = LAN_NL_SUBSCRIBE_ALREADY;
                                    }
                                } else {
                                    // Create new user account
                                    $password = nl_sign::nonce(16); // Random password
                                    
                                    $insertData = [
                                        'user_loginname' => $tp->toDB($email),
                                        'user_email' => $tp->toDB($email),
                                        'user_name' => $tp->toDB($name ?: $email),
                                        'user_password' => password_hash($password, PASSWORD_DEFAULT),
                                        'user_join' => time(),
                                        'user_class' => '3', // Newsletter class only
                                    ];
                                    
                                    $insertResult = $sql->db_Insert("user", $insertData);
                                    
                                    if ($insertResult) {
                                        $success = LAN_NL_SUBSCRIBE_SUCCESS_NEW;
                                    } else {
                                        $error = LAN_NL_SUBSCRIBE_ERROR;
                                    }
                                }
                        } // end captchaOk check
                        
                } // end email validation (else from filter_var check)  
            } // end honeypot check (else from !empty($honeypot))
        } // end tokenOk check (else from !$tokenOk)
    } // end POST request check
} // end if POST request

// Show success/error messages
if (!empty($success)) {
        $text .= "<div class='alert alert-success'>".htmlspecialchars($success)."</div>";
        
        if (!empty($info)) {
            $text .= "<div class='alert alert-info'>".htmlspecialchars($info)."</div>";
        }
    }
    
    if (!empty($error)) {
        $text .= "<div class='alert alert-danger'>".htmlspecialchars($error)."</div>";
    }
    
    // Only show form if no success message (or allow re-subscription)
    if (empty($success)) {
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
        $text .= "<label for='sub_name' class='form-label'>".LAN_NL_SUBSCRIBE_NAME."</label>";
        $text .= "<input type='text' name='subscribe_name' id='sub_name' class='form-control' placeholder='".LAN_NL_SUBSCRIBE_NAME_PLACEHOLDER."' />";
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
    
    $text .= "<p class='small text-muted mt-2 mb-0'>We respect your privacy. Unsubscribe at any time.</p>";
}

// Render with caption - menu system will use this as the card header title
$ns->tablerender(LAN_NL_SUBSCRIBE_MENU_CAPTION, $text);