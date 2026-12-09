<?php
/**
 * e107 Newsletter Plugin v2.0 - Read Tracking Pixel
 * 
 * Serves a 1x1 transparent GIF and logs the "read" event.
 * This file should be referenced in HTML emails as: <img src=".../read.php?..." />
 */

// Bootstrap e107 for standalone access (must come BEFORE requiring class2.php)
define('e107_INIT', true);

require_once(__DIR__.'/../../class2.php');
require_once(__DIR__.'/handlers/nl_log.php');
require_once(__DIR__.'/../../class2.php');

$sql = e107::getDb();

// Get parameters from URL
$email = varset($_GET['e'], '');
$newsletterId = intval(varset($_GET['nl'], 0));
$userId = intval(varset($_GET['u'], 0));

// Check if tracking is enabled for THIS specific newsletter (per-newsletter setting)
if ($newsletterId > 0) {
    $newsletter = $sql->createQueryBuilder()->select('newsletter_tracking')->from('newsletter')
        ->where('newsletter_id', $newsletterId)->fetchRow();
    
    $trackingEnabled = !empty($newsletter['newsletter_tracking']);
} else {
    // No newsletter ID - check global pref as fallback (legacy support)
    $prefRow = $sql->createQueryBuilder()->select('*')->from('newsletter_prefs')
        ->where('pref_name', 'tracking_enabled')->fetchRow();
    $trackingEnabled = !empty($prefRow['pref_value']);
}

if (!$trackingEnabled) {
    // Tracking disabled - serve blank pixel without logging
    header('Content-Type: image/gif');
    echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
    exit;
}

// Log the read event (tracking is enabled for this newsletter)

if (!empty($email)) {
    nl_log::write('read', [
        'email'         => $email,
        'user_id'       => $userId ?: null,
        'newsletter_id' => $newsletterId ?: null,
        'ip'            => e107::getIPHandler()->getIP(),
        'user_agent'    => varset($_SERVER['HTTP_USER_AGENT'], ''),
    ]);
}

// Serve 1x1 transparent GIF
header('Content-Type: image/gif');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Minimal 1x1 transparent GIF (43 bytes)
$gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
echo $gif;
exit;