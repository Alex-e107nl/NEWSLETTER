<?php
/**
 * e107 Newsletter Plugin v2.0 - Recipients Management
 * 
 * Import subscribers via CSV or manual entry, manage newsletter class membership.
 */

require_once(__DIR__.'/../../class2.php');

if (!getperms('P')) {
    e107::redirect('admin');
    exit;
}

e107::lan('newsletter', true);

$e_sub_cat = 'newsletter';
require_once(e_ADMIN.'auth.php');
require_once(__DIR__.'/handlers/nl_csv.php');
require_once(__DIR__.'/handlers/nl_sign.php'); // For password generation and tokens
require_once(__DIR__.'/handlers/newsletter_subscribers_class.php');
require_once(e_HANDLER.'mail_manager_class.php'); // For sending emails

$mes = e107::getMessage();
$sql = e107::getDb();
$ns = e107::getRender();
$frm = e107::getForm();
$tp = e107::getParser();



// Helper to convert plain text to simple HTML
function nl_convert_to_html($text) {
    return '<p>'.nl2br(htmlspecialchars($text)).'</p>';
}

// Determine active tab from URL query string
$activeTab = varset($_GET['tab'], '');

// Handle template download via GET (outside form submission)
if (isset($_GET['download_template'])) {
    nl_csv::generateTemplate();
    exit;
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Manual add single subscriber - simplified: just ensure they have class 3
    if (isset($_POST['add_manual'])) {
        
        $email = trim($_POST['manual_email']);
        $name = trim(varset($_POST['manual_name'], ''));
        
        if (empty($name)) {
            $mes->addError(NLLAN_NAME_REQUIRED);
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $mes->addError(NLLAN_INVALID_EMAIL);
        } else {
            // Check if already exists in user table with NEWSLETTER class
            $existing = false;
            if ($res = $sql->db_Select("user", "user_id, user_class", "user_email='".$tp->toDB($email)."'")) {
                $existing = $sql->db_Fetch();
            }
            
            if ($existing) {
                // User exists - check if they have newsletter class, add it if missing
                $currentClasses = explode(',', varset($existing['user_class'], ''));
                if (!in_array('3', $currentClasses)) {
                    $newClassList = implode(',', array_merge($currentClasses, ['3']));
                    
                    $sql->db_Update("user", array('user_class' => $newClassList, 'WHERE' => "user_id=".(int)$existing['user_id']));
                        
                    $mes->addSuccess(NLLAN_USER_EXISTS_CLASS_ADDED);
                } else {
                    $mes->addInfo(NLLAN_USER_HAS_CLASS);
                }
            } else {
                // Create new user with NEWSLETTER class (id 3)
                
                try {
                    $randomPass = nl_sign::nonce(12);
                    
                    // Build minimal required fields based on e107 user table structure
                    // Note: column is 'user_join' not 'user_joined', and there's no 'user_active' in this version
                    $userData = [
                        'user_loginname' => $tp->toDB($name),
                        'user_email'     => $tp->toDB($email),
                        'user_password'  => password_hash($randomPass, PASSWORD_DEFAULT),
                        'user_name'      => $tp->toDB($name),
                        'user_join'      => time(), // Correct column name!
                        'user_class'     => '3', // NEWSLETTER class
                    ];
                    
                    
                    // Use direct SQL - encode text fields but NOT the password hash
                    $columns = implode(', ', array_keys($userData));
                    
                    // Build values manually - using correct column names from sample user structure
                    $loginname = "'" . $tp->toDB($userData['user_loginname']) . "'";
                    $emailSql  = "'" . $tp->toDB($userData['user_email']) . "'";
                    $password = "'" . $userData['user_password'] . "'"; // Don't encode! Already hashed
                    $nameSql   = "'" . $tp->toDB($userData['user_name']) . "'";
                    $join = "'" . intval($userData['user_join']) . "'"; // Correct column name!
                    $class = "'" . $tp->toDB($userData['user_class']) . "'";
                    
                    $values = "{$loginname}, {$emailSql}, {$password}, {$nameSql}, {$join}, {$class}";
                    $insertQuery = "INSERT INTO ".MPREFIX."user ({$columns}) VALUES ({$values})";
                    
                    $result = @$sql->db_Query($insertQuery);
                    
                    if ($result) {
                        // Get the last inserted ID using MySQL's LAST_INSERT_ID() function
                        $idResult = @$sql->db_Query("SELECT LAST_INSERT_ID() as id");
                        $newUserId = 0;
                        if ($idResult) {
                            $row = $sql->db_Fetch();
                            $newUserId = intval($row['id']);
                        }
                        
                        $mes->addSuccess(sprintf(NLLAN_SUBSCRIBER_ADDED, $name, $email));
                    } else {
                        $mes->addError(NLLAN_USER_CREATE_FAILED);
                    }
                } catch (Exception $e) {
                    $mes->addError(sprintf(NLLAN_USER_CREATE_ERROR, $e->getMessage()));
                }
            }
        }
        
        // No redirect - let messages render on this page load
    }
    
    // CSV import preview/confirm
    if (isset($_POST['import_csv'])) {
        
        if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            $mes->addError(NLLAN_SELECT_CSV_FILE);
        } else {
            
            $error = nl_csv::validateUpload($_FILES['csv_file']);
            
            if ($error) {
                $mes->addError($error);
            } else {
                
                // Parse and show preview
                $result = nl_csv::parse($_FILES['csv_file']['tmp_name']);
                
                
                if (empty($result['rows'])) {
                    $mes->addError(NLLAN_NO_VALID_ROWS);
                } else {
                    $_SESSION['nl_import_preview'] = $result;
                    $mes->moveToSession(); // persist messages across the redirect
                    e107::redirect(e_SELF.'?tab=import_preview');
                    exit;
                }
            }
        }
    }
    
    // Confirm import from preview
    if (isset($_POST['confirm_import'])) {
        
        $preview = varset($_SESSION['nl_import_preview'], null);
        
        if (!$preview || empty($preview['rows'])) {
            $mes->addError(NLLAN_IMPORT_SESSION_EXPIRED);
        } else {
            
            $imported = 0;
            $skippedDuplicates = [];
            $skippedErrors = [];
            
            foreach ($preview['rows'] as $row) {
                $email = $row['email'];
                $name = $row['name'];
                
                // Skip rows without name (shouldn't happen after CSV validation, but safety check)
                if (empty($name)) {
                    $skippedErrors[] = "{$email} (missing name)";
                    continue;
                }
                
                // Check if email already exists
                $existing = false;
                if ($res = $sql->db_Select("user", "user_id", "user_email='".$tp->toDB($email)."'")) {
                    $existing = $sql->db_Fetch();
                }
                    
                if ($existing) {
                    $skippedDuplicates[] = $email;
                    continue;
                }
                
                // Create user - use correct column name 'user_join' not 'user_joined'
                $randomPass = nl_sign::nonce(12);
                
                $userData = [
                    'user_loginname' => $tp->toDB($name),
                    'user_email'     => $tp->toDB($email),
                    'user_password'  => password_hash($randomPass, PASSWORD_DEFAULT),
                    'user_name'      => $tp->toDB($name),
                    'user_join'      => time(), // Correct column name!
                    'user_class'     => '3', // NEWSLETTER class
                ];
                
                if ($sql->db_Insert("user", $userData)) {
                    $imported++;
                } else {
                    $skipped++;
                }
            }
            
            unset($_SESSION['nl_import_preview']);
            
            $skippedTotal = count($skippedDuplicates) + count($skippedErrors);
            $summaryMsg = sprintf(NLLAN_IMPORT_COMPLETE, $imported);
            if (!empty($skippedDuplicates)) {
                $summaryMsg .= ' ' . sprintf(NLLAN_SKIPPED_DUPLICATES, count($skippedDuplicates), implode(', ', array_slice($skippedDuplicates, 0, 10)));
                if (count($skippedDuplicates) > 10) { $summaryMsg .= ' ' . sprintf(NLLAN_AND_MORE, count($skippedDuplicates) - 10); }
            }
            if (!empty($skippedErrors)) {
                $summaryMsg .= ' ' . NLLAN_ERRORS_LABEL . ' ' . implode(', ', array_slice($skippedErrors, 0, 5));
                if (count($skippedErrors) > 5) { $summaryMsg .= ' ' . sprintf(NLLAN_AND_MORE, count($skippedErrors) - 5); }
            }
            
            if ($imported > 0) {
                $mes->addSuccess($summaryMsg);
            } else {
                $mes->addWarning(NLLAN_IMPORT_NONE . ' ' . $summaryMsg);
            }
            // No redirect - let messages render on this page load
        }
    }
    
    // Download template
    if (isset($_POST['download_template'])) {
        nl_csv::generateTemplate();
        exit;
    }
}

// Handle pending confirmation actions
if (isset($_POST['delete_pending_id'])) {
    $pendingId = intval($_POST['delete_pending_id']);
    $sql->db_Query("DELETE FROM ".MPREFIX."newsletter_pending WHERE pending_id=" . $pendingId);
    $mes->addSuccess(NLLAN_PENDING_DELETED);
    $mes->moveToSession(); // persist messages across the redirect
    e107::redirect(e_SELF);
    exit;
}

if (isset($_POST['clean_expired_pending'])) {
    // Plain server time - matches the timestamps written by nl_subscribe_menu.php and confirm.php
    $serverTime = time();

    // Count expired rows first so the message reports an accurate number
    $count = 0;
    $expiredResult = $sql->db_Select("newsletter_pending", "pending_id", "pending_expires_at < " . $serverTime);
    if ($expiredResult) {
        while ($row = $sql->db_Fetch()) {
            $count++;
        }
    }

    $sql->db_Query("DELETE FROM ".MPREFIX."newsletter_pending WHERE pending_expires_at < " . $serverTime);

    if ($count > 0) {
        $mes->addSuccess(sprintf(NLLAN_CLEANED_EXPIRED, $count));
    } else {
        $mes->addInfo(NLLAN_NOTHING_EXPIRED);
    }

    $mes->moveToSession(); // persist messages across the redirect
    e107::redirect(e_SELF);
    exit;
}
// Get list of newsletters for dropdown
$newsletters = array();
if ($res = $sql->db_Select("newsletter", "newsletter_id, newsletter_title", "newsletter_parent=0")) {
    while ($nlRow = $sql->db_Fetch()) {
        $newsletters[] = $nlRow;
    }
}

$text = '';

// Admin left sidebar menu - auto-detected by {ADMIN_MENU} shortcode
function admin_audience_adminmenu()
{
    $var = array();
    
    // Main newsletter page
    $var['main']['text'] = NLLAN_TAB_NEWSLETTER;
    $var['main']['link'] = e_PLUGIN.'newsletter/admin_config.php';
    
    // Recipients management page (current) - renamed from Audience
    $var['recipients']['text'] = NLLAN_TAB_RECIPIENTS;
    $var['recipients']['link'] = e_SELF;
    
    // Delivery log page  
    $var['log']['text'] = NLLAN_TAB_LOG;
    $var['log']['link'] = e_PLUGIN.'newsletter/admin_log.php';
    
            // Preferences page
    $var['preferences']['text'] = LAN_NL_PREFERENCES_TITLE;
    $var['preferences']['link'] = e_PLUGIN.'newsletter/admin_preferences.php';
    
    $icon = '<img src="'.e_PLUGIN.'newsletter/images/nl_32.png" alt="Newsletter" class="icon S32" />';
    $caption = '<span>'.LAN_PLUGIN_NEWSLETTER_NAME.'</span>';
    $var['_extras_']['icon'] = $icon;
    
    e107::getNav()->admin($caption, 'recipients', $var);
}

switch ($activeTab) {
    case 'import_preview':
        // Show preview of CSV import
        $preview = varset($_SESSION['nl_import_preview'], null);
        
        if (!$preview) {
            $mes->addWarning(NLLAN_NO_IMPORT_DATA);
            $mes->moveToSession(); // persist messages across the redirect
            e107::redirect(e_SELF);
            exit;
        }
        
        $text .= "<h3>".NLLAN_CSV_PREVIEW_HEADING."</h3>";
        $text .= "<p>".sprintf(NLLAN_FOUND_VALID_ROWS, count($preview['rows']), count($preview['errors']))."</p>";
        
        if (!empty($preview['errors'])) {
            $text .= "<div class='alert alert-warning'><strong>".NLLAN_WARNINGS_LABEL."</strong><ul>";
            foreach (array_slice($preview['errors'], 0, 10) as $err) {
                $text .= "<li>".htmlspecialchars($err)."</li>";
            }
            if (count($preview['errors']) > 10) {
                $text .= "<li>".sprintf(NLLAN_AND_MORE, count($preview['errors'])-10)."</li>";
            }
            $text .= "</ul></div>";
        }
        
        $text .= "<table class='table adminlist'>";
        $text .= "<tr><th>".NLLAN_LOG_EMAIL."</th><th>".NLLAN_NAME."</th><th>".NLLAN_LINE."</th></tr>";
        
        foreach (array_slice($preview['rows'], 0, 20) as $row) {
            $text .= "<tr>";
            $text .= "<td>".htmlspecialchars($row['email'])."</td>";
            $text .= "<td>".htmlspecialchars($row['name'])."</td>";
            $text .= "<td>".$row['line']."</td>";
            $text .= "</tr>";
        }
        
        if (count($preview['rows']) > 20) {
            $text .= "<tr><td colspan='3'><em>".sprintf(NLLAN_MORE_ROWS, count($preview['rows'])-20)."</em></td></tr>";
        }
        
        $text .= "</table>";
        
        $text .= "<form action='".e_SELF."' method='post'>";
        $text .= "<div class='buttons-bar center'>";
        $text .= "<input type='submit' name='confirm_import' value='" . sprintf(NLLAN_CONFIRM_IMPORT, count($preview['rows'])) . "' class='btn btn-primary' /> ";
        $text .= "<a href='".e_SELF."' class='btn btn-secondary'>".NLLAN_CANCEL."</a>";
        $text .= "</div></form>";
        break;
        
    default:
        // Main recipients page - enhanced for non-experts
        
                // Pending confirmations section (integrated, collapsible)
        // Clean expired entries on page load - plain server time, matching the timestamps
        // written by nl_subscribe_menu.php and validated in confirm.php
        $serverTime = time();
        $sql->db_Query("DELETE FROM ".MPREFIX."newsletter_pending WHERE pending_expires_at < " . $serverTime);

        // Single fetch used for both the counter and the list (was: two identical queries)
        $pendingList = [];
        // NOTE: db_Select() 5th param is $debug (NOT orderBy) - ORDER BY must go in $arg with $noWhere=true
$pendingResult = $sql->db_Select("newsletter_pending", "*", "ORDER BY pending_expires_at ASC", true);
        if ($pendingResult) {
            while ($row = $sql->db_Fetch()) {
                $pendingList[] = $row;
            }
        }
        $pendingCount = count($pendingList);
        
        if ($pendingCount > 0) {
        $text .= "<div class='card mt-4' id='pendingFormAccordion'>";
        $text .= "<div class='card-header d-flex justify-content-between align-items-center' style='cursor: pointer;' onclick='togglePendingSection()'>";
        $text .= "<h3 class='mb-0' style='margin: 0;'>" . NLLAN_PENDING_TITLE . " (" . $pendingCount . ")</h3>";
        $text .= "<span id='pendingToggleIcon' style='font-size: 1.5em; font-weight: bold;'>+</span>";
        $text .= "</div>";
            $text .= "<div id='pendingSection' class='accordion-content' style='display:none;'>";
            $text .= "<div class='card-body'>";
            
            // List already fetched and cleaned above - render directly
            $text .= "<table class='table adminlist'>";
                $text .= "<tr><th>" . NLLAN_EMAIL_FIELD . "</th><th>" . NLLAN_NAME_FIELD . "</th><th>" . NLLAN_SUBMITTED . "</th><th>" . NLLAN_EXPIRES_IN . "</th><th>" . NLLAN_ACTIONS . "</th></tr>";
                
                foreach ($pendingList as $item) {
                    // Use server time directly (should match database timestamps)
                    $expiresIn = $item['pending_expires_at'] - time();
                    $hoursLeft = floor($expiresIn / 3600);
                    $minutesLeft = floor(($expiresIn % 3600) / 60);
                    
                    $text .= "<tr>";
                    $text .= "<td>" . htmlspecialchars($item['pending_email']) . "</td>";
                    $text .= "<td>" . htmlspecialchars($item['pending_name']) . "</td>";
                    $text .= "<td>" . date('Y-m-d H:i', $item['pending_created_at']) . "</td>";
                    $text .= "<td>" . sprintf(NLLAN_TIME_LEFT, $hoursLeft, $minutesLeft) . "</td>";
                    $text .= "<td>";
                    $text .= "<form action='" . e_SELF . "' method='post' style='display:inline;' onsubmit=\"return confirm('" . NLLAN_CONFIRM_DELETE_PENDING . "');\">";
                    $text .= "<input type='hidden' name='delete_pending_id' value='" . intval($item['pending_id']) . "' />";
                    $text .= "<button type='submit' class='btn btn-sm btn-outline-danger'>" . NLLAN_DELETE . "</button>";
                    $text .= "</form>";
                    $text .= "</td>";
                    $text .= "</tr>";
                }
                
                $text .= "</table>";
                
                // Bulk action
                $text .= "<div class='mt-3'>";
                $text .= "<form action='" . e_SELF . "' method='post' style='display:inline;'>";
                $text .= "<input type='hidden' name='clean_expired_pending' value='1' />";
                $text .= "<button type='submit' class='btn btn-secondary'>" . NLLAN_CLEAN_EXPIRED . "</button>";
                $text .= "</form>";
                $text .= "</div>";

            $text .= "</div></div></div>";
        }
        // Introduction text (plain, no alert box)
        $text .= "<p class='text-muted'>".NLLAN_RECIPIENTS_INTRO."</p>";
        
        // Manual add form - clearly labeled
        $text .= "<h3>".NLLAN_IMPORT_MANUAL."</h3>";
        $text .= "<form action='".e_SELF."' method='post'>";
        $text .= "<input type='hidden' name='e-token' value='".defset('e_TOKEN')."' />";
        $text .= "<table class='table adminform'>";
        $text .= "<colgroup><col class='col-label' /><col class='col-control' /></colgroup>";
        
        $text .= "<tr><td>".NLLAN_EMAIL_FIELD." *</td><td>";
        $text .= $frm->email('manual_email', '', 255, ['class' => 'form-control', 'required' => true]);
        $text .= "</td></tr>";
        
        $text .= "<tr><td>".NLLAN_NAME_FIELD."</td><td>";
        $text .= $frm->text('manual_name', '', 100, ['class' => 'form-control', 'required' => true]);
        $text .= "</td></tr>";
        
        // Removed "Add to Newsletter" dropdown - recipients are managed via class 3 only
        // Specific newsletter targeting is done on the create/edit newsletter page using recipient selection
        
        $text .= "</table>";
        $text .= "<div class='buttons-bar center'>";
        $text .= $frm->admin_button('add_manual', NLLAN_ADD_SUBSCRIBER, 'submit');
        $text .= "</div></form>";
        
        // CSV import section - clearly labeled
        $text .= "<hr /><h3>".NLLAN_IMPORT_CSV."</h3>";
        $text .= "<p>".NLLAN_CSV_IMPORT_HELP."</p>";
        $text .= "<p><strong>".NLLAN_CSV_TIP."</strong></p>";
        
        $text .= "<form action='".e_SELF."' method='post' enctype='multipart/form-data'>";
        $text .= "<div class='row'>";
        $text .= "<div class='col-md-6'>";
        // Use form-control class that works in both Bootstrap 3 and 5
        $text .= "<input type='file' name='csv_file' accept='.csv,text/csv' class='form-control' required />";
        $text .= "</div>";
        $text .= "<div class='col-md-6'>";
        $text .= "<input type='submit' name='import_csv' value='" . NLLAN_UPLOAD_PREVIEW . "' class='btn btn-primary' /> ";
        $text .= "</div>";
        $text .= "</div>";
        $text .= "</form>";
        
        // Download template button - OUTSIDE the form so it doesn't require file selection
        $text .= "<div class='mt-2'>";
        $text .= "<a href='".e_SELF."?download_template=1' class='btn btn-secondary'>".NLLAN_DOWNLOAD_TEMPLATE."</a>";
        $text .= "</div>";
        
        // List current newsletter-class users - renamed to match new terminology
        $text .= "<hr /><h3>".NLLAN_TAB_RECIPIENTS."</h3>";
        
        // Fetch ALL users and filter in PHP (more reliable than SQL FIND_IN_SET which seems to have issues)
        // Use simpler query without user_joined to avoid potential column issues
        // v2.20: no LIMIT - the old LIMIT 200 truncated the list BEFORE class filtering,
        // so subscribers with higher user_ids were never shown at all
        $query = "SELECT user_id, user_name, user_email, user_join, user_class FROM ".MPREFIX."user ORDER BY user_id";
        
        $result = $sql->db_Query($query);
        
        // Filter users who have class 3 in their user_class field
        $users = [];
        if ($result) {
            while ($row = $sql->db_Fetch()) {
                $classString = varset($row['user_class'], '');
                
                // Check if '3' exists as a complete value in the comma-separated list
                $classes = array_map('trim', explode(',', $classString));
                if (in_array('3', $classes)) {
                    $users[] = $row;
                }
            }
        }
        
        // If no results from FIND_IN_SET, try approach 2: LIKE pattern matching (more flexible)
        if (empty($users)) {
            $result = $sql->db_Query("SELECT user_id, user_name, user_email, user_join, user_class FROM ".MPREFIX."user WHERE user_class LIKE '%,3,' OR user_class LIKE '3,%' OR user_class LIKE '%,3' OR user_class = '3' ORDER BY user_join DESC");
            
            if ($result) {
                while ($row = $sql->db_Fetch()) {
                    $users[] = $row;
                }
            }
        }
        
        if (empty($users)) {
            $countResult = $sql->db_Query("SELECT COUNT(*) as total FROM ".MPREFIX."user");
            $totalUsers = 0;
            if ($countResult) {
                $row = $sql->db_Fetch();
                $totalUsers = intval($row['total']);
            }
            
            $text .= "<div class='alert alert-warning'>";
            $text .= "<p><strong>".NLLAN_NO_SUBSCRIBERS_FOUND."</strong></p>";
            $text .= "<p>".sprintf(NLLAN_TOTAL_USERS, $totalUsers)."</p>";
            $text .= "<p>".NLLAN_NO_SUBSCRIBERS_HELP."</p>";
            $text .= "</div>";
        } else {
            // Search input for filtering recipients
            $text .= "<div class='mb-3'><input type='text' id='recipientSearch' class='form-control' placeholder='" . NLLAN_SEARCH_RECIPIENTS . "' onkeyup='filterRecipientList()' /></div>";
            
            $text .= "<table class='table adminlist' id='recipientTable'>";
            $text .= "<thead><tr>";
            $text .= "<th style='cursor:pointer' onclick='sortRecipientTable(0)'>".NLLAN_ID." <span class='sort-arrow'></span></th>";
            $text .= "<th style='cursor:pointer' onclick='sortRecipientTable(1)'>".NLLAN_NAME." <span class='sort-arrow'></span></th>";
            $text .= "<th style='cursor:pointer' onclick='sortRecipientTable(2)'>".NLLAN_LOG_EMAIL." <span class='sort-arrow'></span></th>";
            $text .= "<th style='cursor:pointer' onclick='sortRecipientTable(3)'>".NLLAN_JOINED." <span class='sort-arrow'></span></th>";
            $text .= "</tr></thead><tbody>";
            
            foreach ($users as $user) {
                $text .= "<tr>";
                $text .= "<td>".$user['user_id']."</td>";
                $text .= "<td>".htmlspecialchars($user['user_name'])."</td>";
                $text .= "<td>".htmlspecialchars($user['user_email'])."</td>";
                $text .= "<td>".date('Y-m-d', (int)varset($user['user_join'], 0))."</td>";
                $text .= "</tr>";
            }
            
            $text .= "</tbody></table>";
            $text .= "<div class='d-flex justify-content-between align-items-center mt-2\">";
            $text .= "<span class='text-muted' id='recipientPageInfo'></span>";
            $text .= "<span>";
            $text .= "<button type='button' class='btn btn-secondary' id='recipPrev' onclick='recipientPage(-1)'>&laquo;</button> ";
            $text .= "<button type='button' class='btn btn-secondary' id='recipNext' onclick='recipientPage(1)'>&raquo;</button>";
            $text .= "</span></div>";
        }
        

}


        
// Add responsive CSS for both Bootstrap 3 and 5 - echo directly into text output
$text .= "
<style>
/* Newsletter Plugin - Responsive Styles for BS3/BS5 */
.newsletter-editor-container {
    width: 100%;
    max-width: 100%;
}

.newsletter-editor-container .bbarea,
.newsletter-editor-container textarea {
    width: 100% !important;
    max-width: 100%;
    box-sizing: border-box;
}

.table-responsive > .table {
    margin-bottom: 0;
}

.card {
    margin-bottom: 1rem;
}

.form-control {
    width: 100%;
}

.btn-group {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.adminlist {
    width: 100%;
    table-layout: auto;
}

.adminlist td, .adminlist th {
    vertical-align: middle;
    word-wrap: break-word;
}

#newsletterCreateForm .form-group,
#newsletterCreateForm .mb-3 {
    margin-bottom: 1rem;
}

.form-check-label {
    cursor: pointer;
    user-select: none;
}

.newsletter-editor-container img {
    max-width: 100%;
    height: auto;
}

@media (max-width: 768px) {
    .adminlist {
        font-size: 0.9rem;
    }
    
    .btn-group {
        flex-direction: column;
    }
    
    .btn-group .btn {
        width: 100%;
        margin-bottom: 0.5rem;
    }
}

/* Accordion animation for pending section */
.accordion-content {
    overflow: hidden;
    transition: max-height 0.3s ease-out, opacity 0.3s ease-out;
}

#pendingToggleIcon {
    transition: transform 0.2s ease;
    display: inline-block;
}

.card-header:hover #pendingToggleIcon {
    transform: scale(1.1);
}
</style>
";



// Add toggle script for pending section
// Add toggle script for pending section with smooth animation like admin_config.php
$text .= "<script>
function togglePendingSection() {
    var content = document.getElementById('pendingSection');
    var icon = document.getElementById('pendingToggleIcon');
    if (!content) { return; }
    
    if (content.style.display === 'none') {
        // Show with animation
        content.style.display = '';
        content.style.maxHeight = '0';
        content.style.opacity = '0';
        
        setTimeout(function() {
            content.style.maxHeight = content.scrollHeight + 'px';
            content.style.opacity = '1';
        }, 10);
        
        if (icon) { icon.innerHTML = '\u2212'; } // minus sign
        
        // Remove max-height after animation to allow dynamic content
        setTimeout(function() {
            content.style.maxHeight = '';
        }, 300);
    } else {
        // Hide with animation
        content.style.maxHeight = '0';
        content.style.opacity = '0';
        
        if (icon) { icon.innerHTML = '+'; }
        
        setTimeout(function() {
            content.style.display = 'none';
        }, 300);
    }
}

// Recipient list: search, sort & pagination (v2.20)
var recipState = { page: 1, perPage: 50, sortCol: -1, sortAsc: true };

function filterRecipientList()
{
    recipState.page = 1;
    renderRecipients();
}

function sortRecipientTable(col)
{
    if (recipState.sortCol === col) {
        recipState.sortAsc = !recipState.sortAsc;
    } else {
        recipState.sortCol = col;
        recipState.sortAsc = true;
    }
    renderRecipients();
}

function recipientPage(dir)
{
    recipState.page += dir;
    renderRecipients();
}

function renderRecipients()
{
    var table = document.getElementById('recipientTable');
    var searchEl = document.getElementById('recipientSearch');
    if (!table || !searchEl) return;

    var rows = Array.prototype.slice.call(table.tBodies[0].rows);
    var search = (searchEl.value || '').toLowerCase();

    // Filter by search text (all columns)
    var visible = rows.filter(function(tr) {
        return tr.textContent.toLowerCase().indexOf(search) !== -1;
    });

    // Sort (numeric-aware; dates are Y-m-d so they sort correctly as strings too)
    if (recipState.sortCol >= 0) {
        var col = recipState.sortCol;
        var asc = recipState.sortAsc ? 1 : -1;
        visible.sort(function(a, b) {
            var av = a.cells[col] ? a.cells[col].textContent.trim() : '';
            var bv = b.cells[col] ? b.cells[col].textContent.trim() : '';
            var an = parseFloat(av), bn = parseFloat(bv);
            if (!isNaN(an) && !isNaN(bn)) return (an - bn) * asc;
            return av.localeCompare(bv) * asc;
        });
    }

    // Re-append rows in sorted order
    visible.forEach(function(tr) { table.tBodies[0].appendChild(tr); });

    // Paginate
    var total = visible.length;
    var pages = Math.max(1, Math.ceil(total / recipState.perPage));
    if (recipState.page > pages) recipState.page = pages;
    if (recipState.page < 1) recipState.page = 1;
    var start = (recipState.page - 1) * recipState.perPage;
    rows.forEach(function(tr) { tr.style.display = 'none'; });
    visible.forEach(function(tr, i) {
        tr.style.display = (i >= start && i < start + recipState.perPage) ? '' : 'none';
    });

    // Page info + button states
    var info = document.getElementById('recipientPageInfo');
    if (info) {
        var from = total === 0 ? 0 : start + 1;
        var to = Math.min(start + recipState.perPage, total);
        info.textContent = from + '-' + to + ' / ' + total;
    }
    var prev = document.getElementById('recipPrev');
    var next = document.getElementById('recipNext');
    if (prev) prev.disabled = (recipState.page <= 1);
    if (next) next.disabled = (recipState.page >= pages);

    // Sort arrows in headers
    var ths = table.tHead.rows[0].cells;
    for (var c = 0; c < ths.length; c++) {
        var arrow = ths[c].querySelector('.sort-arrow');
        if (arrow) arrow.textContent = (c === recipState.sortCol) ? (recipState.sortAsc ? '\u25B2' : '\u25BC') : '';
    }
}

document.addEventListener('DOMContentLoaded', renderRecipients);
</script>";
$ns->tablerender(NLLAN_TAB_RECIPIENTS, $mes->render() . $text);

require_once(e_ADMIN.'footer.php');
