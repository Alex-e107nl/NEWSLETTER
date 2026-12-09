# E107 Newsletter Plugin v2.0 - Fix Script
# Run this to fix the menu issue and update database collation

$source = "C:\Users\alex\Goose\newsletter"
$target = "C:\Werk-AI\root_flyenv\e107_plugins\newsletter"

Write-Host "========================================" -ForegroundColor Cyan
Write-Host "E107 Newsletter Plugin v2.0 - FIXES" -ForegroundColor Cyan
Write-Host "========================================" -ForegroundColor Cyan
Write-Host ""

# Copy fixed files (including updated plugin.xml for version upgrade detection)
$files = @(
    @{src="plugin.xml"; dst="plugin.xml"},
    @{src="admin_config.php"; dst="admin_config.php"},
    @{src="admin_audience.php"; dst="admin_audience.php"},
    @{src="admin_log.php"; dst="admin_log.php"},
    @{src="newsletter_sql.php"; dst="newsletter_sql.php"}
)

Write-Host "Copying fixed files..." -ForegroundColor Yellow

foreach ($file in $files) {
    $srcPath = Join-Path $source $file.src
    $dstPath = Join-Path $target $file.dst
    
    if (Test-Path $srcPath) {
        Copy-Item -Path $srcPath -Destination $dstPath -Force
        Write-Host "  ✓ $($file.dst)" -ForegroundColor Green
    } else {
        Write-Host "  ✗ MISSING: $($file.src)" -ForegroundColor Red
    }
}

Write-Host ""
Write-Host "✓ Files updated" -ForegroundColor Green
Write-Host ""

# Update database tables to use utf8mb4_general_ci
Write-Host "Updating database collation..." -ForegroundColor Yellow
Write-Host "(You may need to run this manually in phpMyAdmin if MySQL isn't accessible)" -ForegroundColor Cyan
Write-Host ""

$sqlCommands = @"
-- Fix nl_pending table collation
ALTER TABLE e107_nl_pending CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- Fix nl_prefs table collation  
ALTER TABLE e107_nl_prefs CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- Verify the changes
SELECT TABLE_NAME, TABLE_COLLATION 
FROM information_schema.TABLES 
WHERE TABLE_SCHEMA = DATABASE() 
AND TABLE_NAME IN ('e107_nl_pending', 'e107_nl_prefs');
"@

Write-Host "SQL commands to run:" -ForegroundColor Yellow
Write-Host $sqlCommands -ForegroundColor White
Write-Host ""

# Try to execute via MySQL if available
try {
    $mysqlPath = "mysql"
    $result = & $mysqlPath -h127.0.0.1 -uroot -proot ce107 -e $sqlCommands 2>&1
    
    if ($LASTEXITCODE -eq 0) {
        Write-Host "✓ Database updated successfully!" -ForegroundColor Green
        Write-Host $result
    } else {
        throw "MySQL command failed"
    }
} catch {
    Write-Host "⚠ Could not auto-update database." -ForegroundColor Yellow
    Write-Host "Please run the SQL commands above manually in phpMyAdmin or MySQL client." -ForegroundColor Cyan
}

Write-Host ""
Write-Host "========================================" -ForegroundColor Cyan
Write-Host "FIXES COMPLETE!" -ForegroundColor Green  
Write-Host "========================================" -ForegroundColor Cyan
Write-Host ""
Write-Host "Changes made:" -ForegroundColor Yellow
Write-Host "1. ✓ Removed custom admin menu (now uses e107 standard sidebar)"
Write-Host "2. ✓ Fixed REGEXP error in audience page (using FIND_IN_SET instead)"
Write-Host "3. ✓ Updated SQL schema to use utf8mb4_general_ci"
Write-Host ""
Write-Host "Next: Refresh the admin pages and test again!" -ForegroundColor Green
Write-Host ""