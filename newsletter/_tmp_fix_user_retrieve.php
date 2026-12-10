<?php
// Fix the remaining retrieve() call for user check in confirm.php
$f = 'confirm.php';
$c = file_get_contents($f);

$old = <<<'EOT'
// Check if user already exists (shouldn't happen, but safety check)
$existingUser = $sql->retrieve('user', '*', "user_email='" . $tp->toDB($email) . "'", true);
EOT;

$new = <<<'EOT'
// Check if user already exists using direct SQL query
$userQuery = "SELECT * FROM " . MPREFIX . "user WHERE user_email='" . $tp->toDB($email) . "' LIMIT 1";
$userResult = @$sql->db_Query($userQuery);
$existingUser = null;
if ($userResult && $row = @$sql->db_Fetch()) {
    $existingUser = $row;
}
EOT;

if (strpos($c, "\$sql->retrieve('user'") !== false) {
    $c = str_replace($old, $new, $c);
    file_put_contents($f, $c);
    echo "Fixed user retrieve() call\n";
} else {
    echo "Already fixed or pattern not found\n";
}

// Lint check
$out = shell_exec('php -l ' . escapeshellarg($f) . ' 2>&1');
echo trim($out) . "\n";