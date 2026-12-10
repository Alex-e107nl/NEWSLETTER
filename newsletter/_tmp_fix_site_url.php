<?php
// Fix site_url handling in nl_subscribe_menu.php to remove trailing slashes AND dots
$f = 'nl_subscribe_menu.php';
$c = file_get_contents($f);

$old = <<<'EOT'
                                    // Send confirmation email - use absolute URL from site preferences
                                    $siteUrl = rtrim(e107::getPref('site_url'), '/');
                                    if (empty($siteUrl)) {
                                        // Fallback to HTTP_HOST if site_url not set
                                        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                                        $siteUrl = $protocol . '://' . $_SERVER['HTTP_HOST'];
                                    }
EOT;

$new = <<<'EOT'
                                    // Send confirmation email - use absolute URL from site preferences
                                    $siteUrl = trim(e107::getPref('site_url'), '/.');
                                    if (empty($siteUrl)) {
                                        // Fallback to HTTP_HOST if site_url not set
                                        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                                        $siteUrl = $protocol . '://' . $_SERVER['HTTP_HOST'];
                                    }
EOT;

if (strpos($c, "trim(e107::getPref('site_url'), '/.')") !== false) {
    echo "Already fixed\n";
} elseif (strpos($c, $old) !== false) {
    $c = str_replace($old, $new, $c);
    file_put_contents($f, $c);
    echo "Fixed site_url to trim both slashes and dots\n";
} else {
    echo "Could not find pattern!\n";
}

// Lint check
$out = shell_exec('php -l ' . escapeshellarg($f) . ' 2>&1');
echo trim($out) . "\n";