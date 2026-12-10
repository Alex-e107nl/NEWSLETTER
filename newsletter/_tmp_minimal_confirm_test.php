<?php
/**
 * Minimal test - just output something to verify confirm.php executes
 */

echo "<h1>CONFIRM.PHP IS EXECUTING!</h1>";
echo "<p>If you see this, the file is being run.</p>";

// Try to bootstrap e107
try {
    require_once dirname(dirname(__DIR__)) . '/class2.php';
    echo "<p>✓ class2.php loaded successfully</p>";
    
    // Check if we have access to basic functions
    if (function_exists('e107')) {
        echo "<p>✓ e107() function exists</p>";
        
        $sql = e107::getDb();
        echo "<p>✓ Got database object: " . get_class($sql) . "</p>";
    } else {
        echo "<p>✗ e107() function does NOT exist</p>";
    }
    
} catch (Exception $e) {
    echo "<p>✗ Error loading class2.php: " . $e->getMessage() . "</p>";
}

echo "<hr>";
echo "<p><a href='" . e_BASE . "'>Go to homepage</a></p>";
exit;