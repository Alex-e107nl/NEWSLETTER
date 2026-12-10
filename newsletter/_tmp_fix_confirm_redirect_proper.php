<?php
// Fix confirm.php redirects - should go to homepage or a proper page, not plugin directory
$f = 'confirm.php';
$c = file_get_contents($f);

// Replace e_PLUGIN . 'newsletter/' with just the site root or homepage
$old = "e107::redirect(e_PLUGIN . 'newsletter/');";
$new = "e107::redirect(e_BASE);"; // Redirect to site homepage

$count = 0;
if (strpos($c, $old) !== false) {
    $c = str_replace($old, $new, $c);
    $count++;
}

file_put_contents($f, $c);
echo "Fixed $count redirect(s) to use e_BASE instead of plugin directory\n";

// Lint check
$out = shell_exec('php -l ' . escapeshellarg($f) . ' 2>&1');
echo trim($out) . "\n";