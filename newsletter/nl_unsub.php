<?php
/**
 * e107 Newsletter Plugin v2.0 - One-Click Unsubscribe
 * 
 * Handles unsubscribe requests via signed links in emails.
 */

// Bootstrap e107 for standalone access
define('e107_INIT', true);
require_once(__DIR__.'/../../class2.php');

// Check if nl_sign handler exists and load it
$nlSignPath = __DIR__.'/handlers/nl_sign.php';
if (!file_exists($nlSignPath)) {
    die("ERROR: nl_sign.php handler not found at: " . $nlSignPath);
}
require_once($nlSignPath);

$mes = e107::getMessage();
$sql = e107::getDb();
$tp = e107::getParser();
$ns = e107::getRender();

// Get parameters from URL
$email = varset($_GET['email'], '');
$token = varset($_GET['token'], '');
$newsletterId = intval(varset($_GET['nl'], 0));

if (empty($email) || empty($token)) {
    e107::redirect(e_BASE);
    exit;
}

// --- Undo flow: stateless signed token with expiry (no session needed) ---
if (varset($_GET['action'], '') === 'undo') {
    $exp = intval(varset($_GET['exp'], 0));

    if ($exp > time() && nl_sign::verify($email.'|undo', $token, $exp)) {
        $user = $sql->createQueryBuilder()
            ->select('user_id', 'user_class')->from('user')
            ->where('user_email', $tp->toDB($email))
            ->fetchRow();

        if ($user) {
            $currentClasses = explode(',', varset($user['user_class'], ''));
            if (!in_array('3', $currentClasses)) {
                $newClassString = implode(',', array_merge($currentClasses, ['3']));
                $sql->createQueryBuilder()
                    ->update('user')
                    ->set('user_class', $tp->toDB($newClassString))
                    ->where('user_id', (int)$user['user_id'])
                    ->execute();
            }
            $mes->addSuccess("Your newsletter subscription has been restored!");
        } else {
            $mes->addError("Account not found.");
        }
    } else {
        $mes->addError("Invalid or expired undo link. Please contact us to resubscribe.");
    }

    $messagesHtml = $mes->render();
    $mes->reset();
    require_once(HEADERF);
    $ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME.' - Unsubscribe', $messagesHtml);
    require_once(FOOTERF);
    exit;
}

$undoText = '';

// Verify token (in production, this would be an HMAC signature)
$validToken = nl_sign::verify($email.'|'.$newsletterId, $token);

if (!$validToken) {
    $mes->addError('Invalid or expired unsubscribe link');
    
    require_once(HEADERF);
    $ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME.' - Unsubscribe', $mes->render());
    require_once(FOOTERF);
    exit;
}

// Find user and unsubscribe (remove class 3 but keep account)
$user = $sql->createQueryBuilder()
    ->select('*')->from('user')
    ->where('user_email', $tp->toDB($email))
    ->fetchRow();
    
if (!$user) {
    $mes->addError('Account not found');
} else {
    // Check if user has newsletter class (3)
    $currentClasses = explode(',', varset($user['user_class'], ''));
    $hasNewsletterClass = in_array('3', $currentClasses);
    
    if (!$hasNewsletterClass) {
        $mes->addInfo("You are already unsubscribed from our newsletters.");
    } else {
        // Remove class 3 from user's classes
        $newClasses = array_diff($currentClasses, ['3']);
        $newClassString = implode(',', $newClasses);
        
        // Update user record
        $sql->createQueryBuilder()
            ->update('user')
            ->set('user_class', $tp->toDB($newClassString))
            ->where('user_id', (int)$user['user_id'])
            ->execute();
        
        // Build a stateless, expiring undo link (signed token with 24h expiry)
        $undoExpiry = time() + 86400;
        $undoToken = nl_sign::sign($email.'|undo', $undoExpiry);
        $siteUrl = rtrim(e107::getPref('site_url'), '/');
        if (empty($siteUrl)) {
            $siteUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'];
        }
        $undoUrl = $siteUrl.'/e107_plugins/newsletter/nl_unsub.php?email='.urlencode($email).'&token='.$undoToken.'&exp='.$undoExpiry.'&action=undo';
        
        // Also remove from specific newsletter lists if applicable
        if ($newsletterId > 0) {
            $nlRow = $sql->createQueryBuilder()->select('*')->from('newsletter')
                ->where('newsletter_id', $newsletterId)->fetchRow();
                
            if ($nlRow) {
                require_once(__DIR__.'/handlers/newsletter_subscribers_class.php');
                
                $subs = new newsletter_subscribers($nlRow['newsletter_subscribers']);
                if ($subs->has($user['user_id'])) {
                    $subs->remove($user['user_id']);
                    
                    $sql->createQueryBuilder()
                        ->update('newsletter')
                        ->set('newsletter_subscribers', $subs->toStoredString())
                        ->where('newsletter_id', $newsletterId)
                        ->execute();
                }
            }
        }
        
        // Show success message with undo option
        $mes->addSuccess("You have been unsubscribed from our newsletters.");
        $undoText = "<p>If you clicked this link by mistake, you can restore your subscription within 24 hours:</p>";
        $undoText .= "<p><a href='".$undoUrl."' class='btn btn-warning'>Undo Unsubscribe</a></p>";
    }
}

// Capture messages (plus the undo button block) and reset them so e107 doesn't auto-render above page title
$messagesHtml = $mes->render() . $undoText;
$mes->reset(); // Reset so they don't get auto-output

require_once(HEADERF);
$ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME.' - Unsubscribe', $messagesHtml);
require_once(FOOTERF);