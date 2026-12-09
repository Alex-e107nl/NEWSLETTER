<?php
/**
 * e107 Newsletter Plugin v2.x - Public Subscription Form
 * 
 * Allows visitors to subscribe to the newsletter with GDPR compliance.
 */

define('e107_INIT', true);
require_once(__DIR__.'/../../class2.php');

// Load language files
e107::lan('newsletter', false, true); // Front-end language file

$ns = e107::getRenderer();
$sql = e107::getDb();
$frm = e107::getForm();
$tp = e107::getParser();

// Check if form was submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tokenOk = !e_session::modeUsesToken() || !empty($_POST['e-token']);
    
    if (!$tokenOk) {
        $error = LAN_NL_SUBSCRIBE_TOKEN_ERROR;
    } else {
        $name = trim($_POST['nl_name'] ?? '');
        $email = trim($_POST['nl_email'] ?? '');
        $gdprConsent = !empty($_POST['nl_gdpr']);
        
        // Validate inputs
        if (empty($name) || empty($email)) {
            $error = LAN_NL_SUBSCRIBE_REQUIRED;
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = LAN_NL_SUBSCRIBE_INVALID_EMAIL;
        } elseif (!$gdprConsent && e107::getPref('gdpr_privacypolicy')) {
            // GDPR required if privacy policy is set in core prefs
            $error = LAN_NL_SUBSCRIBE_GDPR_REQUIRED;
        } else {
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
                $password = nl_sign::nonce(16); // Random password (user will set their own later)
                
                $insertData = [
                    'user_loginname' => $tp->toDB($email),
                    'user_email' => $tp->toDB($email),
                    'user_name' => $tp->toDB($name),
                    'user_password' => password_hash($password, PASSWORD_DEFAULT),
                    'user_join' => time(),
                    'user_class' => '3', // Newsletter class only
                ];
                
                $insertResult = $sql->db_Insert("user", $insertData);
                
                if ($insertResult) {
                    $success = LAN_NL_SUBSCRIBE_SUCCESS_NEW;
                    
                    // Send welcome email with password setup link (optional - can be disabled)
                    // For now, just show success message
                } else {
                    $error = LAN_NL_SUBSCRIBE_ERROR;
                }
            }
        }
    }
}

// Render the form
$text = '';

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
    $text .= "<form action='".e_SELF."' method='post' class='newsletter-subscribe-form'>";
    $text .= "<input type='hidden' name='e-token' value='".defset('e_TOKEN')."' />";
    
    // Name field
    $text .= "<div class='mb-3'>";
    $text .= "<label for='nl_name' class='form-label'>".LAN_NL_SUBSCRIBE_NAME." <span class='text-danger'>*</span></label>";
    $text .= "<input type='text' id='nl_name' name='nl_name' class='form-control' required maxlength='100' />";
    $text .= "</div>";
    
    // Email field
    $text .= "<div class='mb-3'>";
    $text .= "<label for='nl_email' class='form-label'>".LAN_NL_SUBSCRIBE_EMAIL." <span class='text-danger'>*</span></label>";
    $text .= "<input type='email' id='nl_email' name='nl_email' class='form-control' required maxlength='100' />";
    $text .= "</div>";
    
    // GDPR consent checkbox (only if privacy policy is configured in core prefs)
    $gdprPolicy = e107::getPref('gdpr_privacypolicy', '');
    if (!empty($gdprPolicy)) {
        $ppUrl = $tp->replaceConstants($gdprPolicy, 'full');
        
        $text .= "<div class='mb-3'>";
        $text .= "<div class='form-check'>";
        $text .= "<input class='form-check-input' type='checkbox' id='nl_gdpr' name='nl_gdpr' value='1' required />";
        $text .= "<label class='form-check-label' for='nl_gdpr'>".LAN_NL_SUBSCRIBE_GDPR_CONSENT."</label>";
        $text .= "<div class='form-text text-muted small'>".str_replace('[x]', "<a href='".htmlspecialchars($ppUrl)."' target='_blank'>".LAN_NL_SUBSCRIBE_PRIVACY_POLICY."</a>", LAN_NL_SUBSCRIBE_GDPR_HELP)."</div>";
        $text .= "</div>";
        $text .= "</div>";
    }
    
    // Submit button
    $text .= "<button type='submit' class='btn btn-primary'>".LAN_NL_SUBSCRIBE_BUTTON."</button>";
    
    $text .= "</form>";
}

// Add some basic styling for both Bootstrap 3 and 5
$text .= "
<style>
.newsletter-subscribe-form {
    max-width: 500px;
    margin: 2rem auto;
}

.newsletter-subscribe-form .form-label {
    font-weight: 600;
    margin-bottom: 0.5rem;
}

.newsletter-subscribe-form .btn {
    width: 100%;
    padding: 0.75rem;
    font-size: 1.1rem;
}

@media (max-width: 576px) {
    .newsletter-subscribe-form {
        margin: 1rem auto;
        padding: 0 1rem;
    }
}
</style>
";

$ns->tablerender(LAN_NL_SUBSCRIBE_TITLE, $text);

require_once(FOOTERF);
?>
