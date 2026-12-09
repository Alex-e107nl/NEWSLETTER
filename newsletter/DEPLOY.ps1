# E107 Newsletter Plugin v2.0 - Deployment Script
# Run this PowerShell script to deploy all new/updated files to your test server

$source = "C:\Users\alex\Goose\newsletter"
$target = "C:\Werk-AI\root_flyenv\e107_plugins\newsletter"

Write-Host "========================================" -ForegroundColor Cyan
Write-Host "E107 Newsletter Plugin v2.0 Deployment" -ForegroundColor Cyan
Write-Host "========================================" -ForegroundColor Cyan
Write-Host ""
Write-Host "Source: $source" -ForegroundColor Yellow
Write-Host "Target: $target" -ForegroundColor Yellow
Write-Host ""

# Create backup first
$backupDir = "$target.backup_$(Get-Date -Format 'yyyyMMdd_HHmmss')"
Write-Host "Creating backup at: $backupDir" -ForegroundColor Green
Copy-Item -Path $target -Destination $backupDir -Recurse -Force
Write-Host "✓ Backup created" -ForegroundColor Green
Write-Host ""

# Files to copy (new and updated)
$files = @(
    # New handler files
    @{src="handlers\nl_sign.php"; dst="handlers\nl_sign.php"},
    @{src="handlers\nl_log.php"; dst="handlers\nl_log.php"},
    @{src="handlers\nl_csv.php"; dst="handlers\nl_csv.php"},
    
    # New admin pages
    @{src="admin_audience.php"; dst="admin_audience.php"},
    @{src="admin_log.php"; dst="admin_log.php"},
    
    # New public endpoints
    @{src="subscribe.php"; dst="subscribe.php"},
    @{src="nl_subscribe_menu.php"; dst="nl_subscribe_menu.php"},
    @{src="nl_account.php"; dst="nl_account.php"},
    @{src="nl_unsub.php"; dst="nl_unsub.php"},
    @{src="read.php"; dst="read.php"},
    
    # Updated files
    @{src="admin_config.php"; dst="admin_config.php"},
    @{src="e_mailout.php"; dst="e_mailout.php"},
    @{src="newsletter_sql.php"; dst="newsletter_sql.php"},
    
    # Images
    @{src="images\blank.gif"; dst="images\blank.gif"}
)

Write-Host "Copying files..." -ForegroundColor Yellow

$copied = 0
foreach ($file in $files) {
    $srcPath = Join-Path $source $file.src
    $dstPath = Join-Path $target $file.dst
    
    if (Test-Path $srcPath) {
        # Ensure destination directory exists
        $dstDir = Split-Path $dstPath -Parent
        if (!(Test-Path $dstDir)) {
            New-Item -ItemType Directory -Path $dstDir -Force | Out-Null
        }
        
        Copy-Item -Path $srcPath -Destination $dstPath -Force
        Write-Host "  ✓ $($file.dst)" -ForegroundColor Green
        $copied++
    } else {
        Write-Host "  ✗ MISSING: $($file.src)" -ForegroundColor Red
    }
}

Write-Host ""
Write-Host "✓ Copied $copied files" -ForegroundColor Green
Write-Host ""

# Create logs directory if it doesn't exist
$logsDir = Join-Path $target "logs"
if (!(Test-Path $logsDir)) {
    New-Item -ItemType Directory -Path $logsDir -Force | Out-Null
    Write-Host "✓ Created logs/ directory" -ForegroundColor Green
    
    # Set writable permissions (for Windows/IIS)
    try {
        $acl = Get-Acl $logsDir
        $rule = New-Object System.Security.AccessControl.FileSystemAccessRule("IUSR", "Modify", "ContainerInherit,ObjectInherit", "None", "Allow")
        $acl.AddAccessRule($rule)
        Set-Acl -Path $logsDir -AclObject $acl
        Write-Host "✓ Set write permissions on logs/" -ForegroundColor Green
    } catch {
        Write-Host "  ⚠ Could not set ACL (may need manual chmod)" -ForegroundColor Yellow
    }
} else {
    Write-Host "✓ logs/ directory already exists" -ForegroundColor Green
}

Write-Host ""
Write-Host "========================================" -ForegroundColor Cyan
Write-Host "DEPLOYMENT COMPLETE!" -ForegroundColor Green
Write-Host "========================================" -ForegroundColor Cyan
Write-Host ""
Write-Host "Next steps:" -ForegroundColor Yellow
Write-Host "1. Go to: https://flyenv-test-xx1lovtm.exas/e107_admin/plugin.php"
Write-Host "2. Find 'Newsletter' plugin and click 'Upgrade'"
Write-Host "3. Test the subscription flow and CSV import"
Write-Host ""
Write-Host "Backup location: $backupDir" -ForegroundColor Cyan
Write-Host ""