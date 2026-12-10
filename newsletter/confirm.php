<?php
/**
 * Newsletter Double Opt-In Confirmation Handler
 * 
 * Validates token, creates user account with class 3 (Newsletter),
 * marks as confirmed in newsletter table, deletes from pending.
 */

// Bootstrap e107 - go up 2 levels from plugins/newsletter/ to root
require_once dirname(dirname(__DIR__)) . '/class2.php';

// Load required handler classes
require_once __DIR__ . '/handlers/nl_sign.php';

// Load language files using e107's includeLan method (same as newsfeed plugin)
e107::includeLan(e_PLUGIN.'newsletter/languages/'.e_LANGUAGE.'.php');

$mes = e107::getMessage();
$mes->reset(); // Clear any messages from previous requests
$sql = e107::getDb();
$tp = e107::getParser();
$ns = e107::getRender();

// Get token and email from query string (URL uses 'token' and 'email')
$token = varset($_GET['token'], '');
$email = varset($_GET['email'], '');

if (empty($token) || empty($email)) {
    $mes->addError(LAN_NL_CONFIRM_INVALID_LINK);
    
    $messagesHtml = $mes->render();
    $mes->reset(); // Reset so e107 doesn't auto-render above page title
    require_once(HEADERF);
    $ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME . ' - Confirm Subscription', $messagesHtml);
    require_once(FOOTERF);
    exit;
}

// Look up pending record using direct SQL query
$query = "SELECT * FROM " . MPREFIX . "newsletter_pending WHERE pending_email='" . $tp->toDB($email) . "' AND pending_token='" . $tp->toDB($token) . "' LIMIT 1";
$result = $sql->db_Query($query);
$pending = null;
if ($result && $row = $sql->db_Fetch()) {
    $pending = $row;
}

if (!$pending) {
    $mes->addError(LAN_NL_CONFIRM_INVALID_LINK);
    
    $messagesHtml = $mes->render();
    $mes->reset(); // Reset so e107 doesn't auto-render above page title
    require_once(HEADERF);
    $ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME . ' - Confirm Subscription', $messagesHtml);
    require_once(FOOTERF);
    exit;
}



// Check expiry
if ($pending['pending_expires_at'] < time()) {
    // Delete expired record
    $sql->db_Query("DELETE FROM " . MPREFIX . "newsletter_pending WHERE pending_id=" . intval($pending['pending_id']));
    $mes->addError(LAN_NL_CONFIRM_EXPIRED);
    
    $messagesHtml = $mes->render();
    $mes->reset(); // Reset so e107 doesn't auto-render above page title
    require_once(HEADERF);
    $ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME . ' - Confirm Subscription', $messagesHtml);
    require_once(FOOTERF);
    exit;
}

// Check if user already exists using direct SQL query
$userQuery = "SELECT * FROM " . MPREFIX . "user WHERE user_email='" . $tp->toDB($email) . "' LIMIT 1";
$userResult = $sql->db_Query($userQuery);
$existingUser = null;
if ($userResult && $row = $sql->db_Fetch()) {
    $existingUser = $row;
}

if ($existingUser) {
    // User already exists - just delete from pending and show message
    $sql->db_Query("DELETE FROM " . MPREFIX . "newsletter_pending WHERE pending_id=" . intval($pending['pending_id']));
    $mes->addInfo(LAN_NL_CONFIRM_ALREADY_SUBSCRIBED);
    
    $messagesHtml = $mes->render();
    $mes->reset(); // Reset so e107 doesn't auto-render above page title
    require_once(HEADERF);
    $ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME . ' - Confirm Subscription', $messagesHtml);
    require_once(FOOTERF);
    exit;
}

// Create user account with random password, class 3 (Newsletter)
try {
    $randomPass = nl_sign::nonce(12);
    
    $userData = [
        'user_loginname' => $tp->toDB($pending['pending_name']),
        'user_email'     => $tp->toDB($email),
        'user_password'  => password_hash($randomPass, PASSWORD_DEFAULT),
        'user_name'      => $tp->toDB($pending['pending_name']),
        'user_join'      => time(),
        'user_class'     => '3', // NEWSLETTER class
    ];
    
    $columns = implode(', ', array_keys($userData));
    $loginname = "'" . $tp->toDB($userData['user_loginname']) . "'";
    $emailSql  = "'" . $tp->toDB($userData['user_email']) . "'";
    $password = "'" . $userData['user_password'] . "'"; // Don't encode! Already hashed
    $nameSql   = "'" . $tp->toDB($userData['user_name']) . "'";
    $join = "'" . intval($userData['user_join']) . "'";
    $class = "'" . $tp->toDB($userData['user_class']) . "'";
    
    $values = "{$loginname}, {$emailSql}, {$password}, {$nameSql}, {$join}, {$class}";
    $insertQuery = "INSERT INTO ".MPREFIX."user ({$columns}) VALUES ({$values})";
    
    $result = $sql->db_Query($insertQuery);
    
    if ($result) {
        // Get the last inserted ID
        $idResult = $sql->db_Query("SELECT LAST_INSERT_ID() as id");
        $newUserId = 0;
        if ($idResult) {
            $row = $sql->db_Fetch();
            $newUserId = intval($row['id']);
        }
        
        // Mark as confirmed in newsletter table (if tracking exists for this email)
        // Note: We don't create a newsletter record here - that happens when admin sends first newsletter
        // But we can log the confirmation if needed
        
        // Delete from pending
        $sql->db_Query("DELETE FROM " . MPREFIX . "newsletter_pending WHERE pending_id=" . intval($pending['pending_id']));
        
        $mes->addSuccess(sprintf(LAN_NL_CONFIRM_SUCCESS, $email));
        
    } else {
        $mes->addError(LAN_NL_CONFIRM_ERROR);
    }
    
} catch (Exception $e) {
    $mes->addError(LAN_NL_CONFIRM_ERROR . ': ' . $e->getMessage());
}

// Show result page
$messagesHtml = $mes->render();
    $mes->reset(); // Prevent auto-output above caption
    require_once(HEADERF);
    $ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME . ' - Confirm Subscription', $messagesHtml);
require_once(FOOTERF);
exit;