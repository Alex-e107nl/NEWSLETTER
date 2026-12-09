<?php
/**
 * e107 Newsletter Plugin v2.0 - Account Password Setup
 * 
 * Allows newsletter subscribers to set their password and become full members.
 */

if (!defined('e107_INIT')) { exit; }

require_once(__DIR__.'/../../class2.php');
require_once(__DIR__.'/handlers/nl_sign.php');

$mes = e107::getMessage();
$sql = e107::getDb();
$tp = e107::getParser();
$ns = e107::getRender();
$frm = e107::getForm();

// Handle POST (password submission)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_password'])) {
    
    $email = trim($_POST['account_email']);
    $token = trim(varset($_POST['account_token'], ''));
    $password1 = $_POST['password'];
    $password2 = $_POST['password_confirm'];
    
    // Validate inputs
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $mes->addError('Invalid email address');
    } elseif (empty($token)) {
        $mes->addError('Missing security token');
    } elseif ($password1 !== $password2) {
        $mes->addError('Passwords do not match');
    } elseif (strlen($password1) < 6) {
        $mes->addError('Password must be at least 6 characters');
    } else {
        // Find user by email with NEWSLETTER class
        $user = $sql->createQueryBuilder()
            ->select('*')->from('user')
            ->where('user_email', $tp->toDB($email))
            ->fetchRow();
            
        if (!$user) {
            $mes->addError('Account not found');
        } else {
            // Verify this is a newsletter-class user (class 3)
            $classes = explode(',', varset($user['user_class'], ''));
            if (!in_array('3', $classes)) {
                $mes->addError('This account is not a newsletter subscriber');
            } else {
                // Verify token is valid before allowing password change
                $pending = $sql->createQueryBuilder()
                    ->select('*')->from('newsletter_pending')
                    ->where('pending_email', $tp->toDB($email))
                    ->where('pending_token', $tp->toDB($token))
                    ->where('pending_confirmed', 0)
                    ->fetchRow();
                
                if (!$pending) {
                    $mes->addError('Invalid or expired security token. Please use the link from your email.');
                } elseif ((time() - $pending['pending_datestamp']) > 86400) {
                    $mes->addError('This password setup link has expired (24 hours). Please request a new one.');
                } else {
                    // Update password using e107's hashing method
                    require_once(e_HANDLER.'user_handler.php');
                    
                    $hashedPass = e107::getUser()->HashPassword($password1, $email);
                    
                    $sql->createQueryBuilder()
                        ->update('user')
                        ->set('user_password', $tp->toDB($hashedPass))
                        ->where('user_id', $user['user_id'])
                        ->execute();
                    
                    // Mark token as used so it can't be reused
                    $sql->createQueryBuilder()
                        ->update('newsletter_pending')
                        ->set('pending_confirmed', 1)
                        ->where('pending_id', $pending['pending_id'])
                        ->execute();
                        
                    $mes->addSuccess('Password set successfully! You can now <a href="'.e_BASE.'login.php">log in</a> with your new password.');
                }
            }
        }
    }
    
    require_once(HEADERF);
    $ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME.' - Set Password', $mes->render());
    require_once(FOOTERF);
    exit;
}

// Show form (GET request) - verify token first
$email = varset($_GET['email'], '');
$token = varset($_GET['token'], '');

if (empty($email) || empty($token)) {
    e107::redirect(e_BASE);
    exit;
}

// Verify token exists and hasn't been used
$pending = $sql->createQueryBuilder()
    ->select('*')->from('newsletter_pending')
    ->where('pending_email', $tp->toDB($email))
    ->where('pending_token', $tp->toDB($token))
    ->where('pending_confirmed', 0)
    ->fetchRow();

if (!$pending) {
    $mes->addError('Invalid or expired password setup link. Please request a new one.');
    // Still show the form but with error message
} else {
    // Check if token is not too old (24 hours = 86400 seconds)
    if ((time() - $pending['pending_datestamp']) > 86400) {
        $mes->addError('This password setup link has expired. Please request a new one.');
        // Don't delete it yet, just show error
    }
}

$text = "<div class='row justify-content-center'>";
$text .= "<div class='col-md-6'>";
$text .= "<div class='card'>";
$text .= "<div class='card-header'><h4 class='mb-0'>Set Your Password</h4></div>";
$text .= "<div class='card-body'>";

$text .= "<p class='text-muted'>Welcome! Set a password to activate your full member account.</p>";

$text .= "<form action='".e_SELF."' method='post'>";

$text .= "<input type='hidden' name='account_email' value='".htmlspecialchars($email)."' />";
$text .= "<input type='hidden' name='account_token' value='".htmlspecialchars($token)."' />";

$text .= "<div class='form-group'>";
$text .= "<label>Email Address</label>";
$text .= "<input type='email' class='form-control' value='".htmlspecialchars($email)."' disabled />";
$text .= "</div>";

$text .= "<div class='form-group'>";
$text .= "<label>New Password *</label>";
$text .= "<input type='password' name='password' class='form-control' required minlength='6' placeholder='At least 6 characters' />";
$text .= "</div>";

$text .= "<div class='form-group'>";
$text .= "<label>Confirm Password *</label>";
$text .= "<input type='password' name='password_confirm' class='form-control' required minlength='6' />";
$text .= "</div>";

$text .= "<input type='hidden' name='set_password' value='1' />";
$text .= "<button type='submit' class='btn btn-primary btn-block'>Set Password & Activate Account</button>";
$text .= "</form>";

$text .= "</div></div></div></div>";

require_once(HEADERF);
$ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME.' - Set Password', $text);
require_once(FOOTERF);