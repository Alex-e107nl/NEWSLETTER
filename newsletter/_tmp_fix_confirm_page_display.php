<?php
// Update confirm.php to show proper page with caption and messages like nl_unsub.php
$f = 'confirm.php';
$c = file_get_contents($f);

// Add render object after getting other e107 objects
$oldInit = <<<'EOT'
$mes = e107::getMessage();
$sql = e107::getDb();
$tp = e107::getParser();
EOT;

$newInit = <<<'EOT'
$mes = e107::getMessage();
$sql = e107::getDb();
$tp = e107::getParser();
$ns = e107::getRender();
EOT;

if (strpos($c, '$ns = e107::getRender()') === false && strpos($c, $oldInit) !== false) {
    $c = str_replace($oldInit, $newInit, $c);
    echo "Added render object\n";
}

// Replace all redirects with proper page rendering
// Pattern 1: Empty token/email error
$oldEmptyRedirect = <<<'EOT'
if (empty($token) || empty($email)) {
    $mes->addError(LAN_NL_CONFIRM_INVALID_LINK);
    e107::redirect(e_BASE);
    exit;
}
EOT;

$newEmptyPage = <<<'EOT'
if (empty($token) || empty($email)) {
    $mes->addError(LAN_NL_CONFIRM_INVALID_LINK);
    
    require_once(HEADERF);
    $ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME . ' - Confirm Subscription', $mes->render());
    require_once(FOOTERF);
    exit;
}
EOT;

if (strpos($c, $oldEmptyRedirect) !== false) {
    $c = str_replace($oldEmptyRedirect, $newEmptyPage, $c);
    echo "Fixed empty token/email error page\n";
}

// Pattern 2: No pending record found
$oldNoPending = <<<'EOT'
if (!$pending) {
    $mes->addError(LAN_NL_CONFIRM_INVALID_LINK);
    e107::redirect(e_BASE);
    exit;
}
EOT;

$newNoPendingPage = <<<'EOT'
if (!$pending) {
    $mes->addError(LAN_NL_CONFIRM_INVALID_LINK);
    
    require_once(HEADERF);
    $ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME . ' - Confirm Subscription', $mes->render());
    require_once(FOOTERF);
    exit;
}
EOT;

if (strpos($c, $oldNoPending) !== false) {
    $c = str_replace($oldNoPending, $newNoPendingPage, $c);
    echo "Fixed no pending record error page\n";
}

// Pattern 3: Expired link
$oldExpired = <<<'EOT'
if ($pending['pending_expires_at'] < time()) {
    // Delete expired record
    $sql->db_Query("DELETE FROM " . MPREFIX . "newsletter_pending WHERE pending_id=" . intval($pending['pending_id']));
    $mes->addError(LAN_NL_CONFIRM_EXPIRED);
    e107::redirect(e_BASE);
    exit;
}
EOT;

$newExpiredPage = <<<'EOT'
if ($pending['pending_expires_at'] < time()) {
    // Delete expired record
    $sql->db_Query("DELETE FROM " . MPREFIX . "newsletter_pending WHERE pending_id=" . intval($pending['pending_id']));
    $mes->addError(LAN_NL_CONFIRM_EXPIRED);
    
    require_once(HEADERF);
    $ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME . ' - Confirm Subscription', $mes->render());
    require_once(FOOTERF);
    exit;
}
EOT;

if (strpos($c, $oldExpired) !== false) {
    $c = str_replace($oldExpired, $newExpiredPage, $c);
    echo "Fixed expired link error page\n";
}

// Pattern 4: User already exists
$oldAlreadyExists = <<<'EOT'
if ($existingUser) {
    // User already exists - just delete from pending and show message
    $sql->db_Query("DELETE FROM " . MPREFIX . "newsletter_pending WHERE pending_id=" . intval($pending['pending_id']));
    $mes->addInfo(LAN_NL_CONFIRM_ALREADY_SUBSCRIBED);
    e107::redirect(e_BASE);
    exit;
}
EOT;

$newAlreadyExistsPage = <<<'EOT'
if ($existingUser) {
    // User already exists - just delete from pending and show message
    $sql->db_Query("DELETE FROM " . MPREFIX . "newsletter_pending WHERE pending_id=" . intval($pending['pending_id']));
    $mes->addInfo(LAN_NL_CONFIRM_ALREADY_SUBSCRIBED);
    
    require_once(HEADERF);
    $ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME . ' - Confirm Subscription', $mes->render());
    require_once(FOOTERF);
    exit;
}
EOT;

if (strpos($c, $oldAlreadyExists) !== false) {
    $c = str_replace($oldAlreadyExists, $newAlreadyExistsPage, $c);
    echo "Fixed user already exists page\n";
}

// Pattern 5: Success or error after user creation - replace final redirect with page render
$oldFinalRedirect = <<<'EOT'
// Redirect back to newsletter page or home
e107::redirect(e_BASE);
exit;
EOT;

$newFinalPage = <<<'EOT'
// Show result page
require_once(HEADERF);
$ns->tablerender(LAN_PLUGIN_NEWSLETTER_NAME . ' - Confirm Subscription', $mes->render());
require_once(FOOTERF);
exit;
EOT;

if (strpos($c, $oldFinalRedirect) !== false) {
    $c = str_replace($oldFinalRedirect, $newFinalPage, $c);
    echo "Fixed final redirect to show result page\n";
}

file_put_contents($f, $c);
echo "\nUpdated confirm.php with proper page display\n";

// Lint check
$out = shell_exec('php -l ' . escapeshellarg($f) . ' 2>&1');
echo trim($out) . "\n";