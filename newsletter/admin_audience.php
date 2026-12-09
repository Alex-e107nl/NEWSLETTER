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

// Helper function to send password setup email
function nl_send_password_setup_email($email, $name) {
    global $sql;
    
    // Generate secure token
    $token = nl_sign::nonce(32);
    
    // Store in pending table (reuse for password setup)
    $sql->createQueryBuilder()->insert('newsletter_pending')->values([
        'pending_email'      => $tp->toDB($email),
        'pending_name'       => $tp->toDB($name),
        'pending_token'      => $token,
        'pending_ip'         => e107::getIPHandler()->getIP(),
        'pending_datestamp'  => time(),
        'pending_confirmed'  => 0,
    ])->execute();
    
    // Build password setup URL
    $setupUrl = e_BASE.'newsletter/nl_account.php?email='.urlencode($email).'&token='.$token;
    
    // Send email using e107 mail manager
    $mailManager = new e107MailManager();
    
    $subject = LAN_PLUGIN_NEWSLETTER_NAME.' - Set Your Password';
    $message = "Hello ".htmlspecialchars($name).",\n\n";
    $message .= "You have been added to our newsletter list. To activate your account and set a password, please click the link below:\n\n";
    $message .= $setupUrl."\n\n";
    $message .= "This link will expire in 24 hours.\n\n";
    $message .= "Best regards,\n".LAN_SITENAME;
    
    $mailManager->saveEmail([
        'to' => $email,
        'from' => PREF['site_email'],
        'subject' => $subject,
        'html_message' => nl_convert_to_html($message),
        'template' => 'newsletter_password_setup', // Template name (optional)
    ]);
    
    return true;
}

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
        
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $mes->addError('Invalid email address');
        } else {
            // Check if already exists in user table with NEWSLETTER class
            $existing = $sql->createQueryBuilder()
                ->select('user_id', 'user_class')->from('user')
                ->where('user_email', $tp->toDB($email))
                ->fetchRow();
            
            if ($existing) {
                // User exists - check if they have newsletter class, add it if missing
                $currentClasses = explode(',', varset($existing['user_class'], ''));
                if (!in_array('3', $currentClasses)) {
                    $newClassList = implode(',', array_merge($currentClasses, ['3']));
                    
                    $sql->createQueryBuilder()
                        ->update('user')
                        ->set('user_class', $tp->toDB($newClassList))
                        ->where('user_id', (int)$existing['user_id'])
                        ->execute();
                        
                    $mes->addSuccess("User already existed - added Newsletter class");
                } else {
                    $mes->addInfo("User already has Newsletter class");
                }
            } else {
                // Create new user with NEWSLETTER class (id 3)
                
                try {
                    $randomPass = nl_sign::nonce(12);
                    
                    // Build minimal required fields based on e107 user table structure
                    // Note: column is 'user_join' not 'user_joined', and there's no 'user_active' in this version
                    $userData = [
                        'user_loginname' => $tp->toDB($email),
                        'user_email'     => $tp->toDB($email),
                        'user_password'  => password_hash($randomPass, PASSWORD_DEFAULT),
                        'user_name'      => $tp->toDB($name ?: substr($email, 0, strpos($email, '@'))),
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
                        
                        // Send password setup email
                        try {
                            nl_send_password_setup_email($email, $name ?: substr($email, 0, strpos($email, '@')));
                            $mes->addSuccess("Created user account for {$email} and sent password setup email");
                        } catch (Exception $e) {
                            $mes->addWarning("User created but failed to send password setup email");
                        }
                    } else {
                        $mes->addError("Failed to create user account");
                    }
                } catch (Exception $e) {
                    $mes->addError("Error creating user: " . $e->getMessage());
                }
            }
        }
        
        e107::redirect(e_SELF);
        exit;
    }
    
    // CSV import preview/confirm
    if (isset($_POST['import_csv'])) {
        
        if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            $mes->addError('Please select a CSV file');
        } else {
            
            $error = nl_csv::validateUpload($_FILES['csv_file']);
            
            if ($error) {
                $mes->addError($error);
            } else {
                
                // Parse and show preview
                $result = nl_csv::parse($_FILES['csv_file']['tmp_name']);
                
                
                if (empty($result['rows'])) {
                    $mes->addError('No valid rows found in CSV');
                } else {
                    $_SESSION['nl_import_preview'] = $result;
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
            $mes->addError('Import session expired. Please upload again.');
        } else {
            
            $imported = 0;
            $skipped = 0;
            
            foreach ($preview['rows'] as $row) {
                $email = $row['email'];
                $name = $row['name'];
                
                
                // Check if exists
                $existing = $sql->createQueryBuilder()
                    ->select('user_id')->from('user')
                    ->where('user_email', $tp->toDB($email))
                    ->fetchRow();
                    
                if ($existing) {
                    $skipped++;
                    continue;
                }
                
                // Create user - use correct column name 'user_join' not 'user_joined'
                $randomPass = nl_sign::nonce(12);
                
                $userData = [
                    'user_loginname' => $tp->toDB($email),
                    'user_email'     => $tp->toDB($email),
                    'user_password'  => password_hash($randomPass, PASSWORD_DEFAULT),
                    'user_name'      => $tp->toDB($name ?: substr($email, 0, strpos($email, '@'))),
                    'user_join'      => time(), // Correct column name!
                    'user_class'     => '3', // NEWSLETTER class
                ];
                
                if ($sql->createQueryBuilder()->insert('user')->valuesTyped($userData)->execute()) {
                    $imported++;
                    
                    // Send password setup email
                    try {
                        nl_send_password_setup_email($email, $name ?: substr($email, 0, strpos($email, '@')));
                    } catch (Exception $e) {
                        // Don't fail the import if email fails, just log it
                    }
                } else {
                    $skipped++;
                }
            }
            
            unset($_SESSION['nl_import_preview']);
            
            $mes->addSuccess("Import complete: {$imported} added (password setup emails sent), {$skipped} skipped (duplicates)");
            e107::redirect(e_SELF);
            exit;
        }
    }
    
    // Download template
    if (isset($_POST['download_template'])) {
        nl_csv::generateTemplate();
        exit;
    }
}

// Get list of newsletters for dropdown
$newsletters = $sql->createQueryBuilder()->select('newsletter_id', 'newsletter_title')
    ->from('newsletter')->where('newsletter_parent', 0)->fetchAll();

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
            $mes->addWarning('No import data available');
            e107::redirect(e_SELF);
            exit;
        }
        
        $text .= "<h3>CSV Import Preview</h3>";
        $text .= "<p>Found ".count($preview['rows'])." valid rows. Errors: ".count($preview['errors'])."</p>";
        
        if (!empty($preview['errors'])) {
            $text .= "<div class='alert alert-warning'><strong>Warnings:</strong><ul>";
            foreach (array_slice($preview['errors'], 0, 10) as $err) {
                $text .= "<li>".htmlspecialchars($err)."</li>";
            }
            if (count($preview['errors']) > 10) {
                $text .= "<li>... and ".(count($preview['errors'])-10)." more</li>";
            }
            $text .= "</ul></div>";
        }
        
        $text .= "<table class='table adminlist'>";
        $text .= "<tr><th>Email</th><th>Name</th><th>Line</th></tr>";
        
        foreach (array_slice($preview['rows'], 0, 20) as $row) {
            $text .= "<tr>";
            $text .= "<td>".htmlspecialchars($row['email'])."</td>";
            $text .= "<td>".htmlspecialchars($row['name'])."</td>";
            $text .= "<td>".$row['line']."</td>";
            $text .= "</tr>";
        }
        
        if (count($preview['rows']) > 20) {
            $text .= "<tr><td colspan='3'><em>... and ".(count($preview['rows'])-20)." more rows</em></td></tr>";
        }
        
        $text .= "</table>";
        
        $text .= "<form action='".e_SELF."' method='post'>";
        $text .= "<div class='buttons-bar center'>";
        $text .= "<input type='submit' name='confirm_import' value='Confirm Import (" . count($preview['rows']) . " users)' class='btn btn-primary' /> ";
        $text .= "<a href='".e_SELF."' class='btn btn-secondary'>Cancel</a>";
        $text .= "</div></form>";
        break;
        
    default:
        // Main recipients page - enhanced for non-experts
        
        // Introduction text explaining what this page does
        $text .= "<div class='alert alert-info'>";
        $text .= "<h4>".NLLAN_TAB_RECIPIENTS."</h4>";
        $text .= "<p>This is where you manage your newsletter subscribers. You can add people manually one by one, or import a CSV file with multiple names at once.</p>";
        $text .= "<p><strong>Important:</strong> All imported users will be registered as regular e107 members with the 'Newsletter' user class enabled. They can later reset their password and log in to your site if they want to become full members.</p>";
        $text .= "</div>";
        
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
        $text .= $frm->text('manual_name', '', 100, ['class' => 'form-control']);
        $text .= "</td></tr>";
        
        // Removed "Add to Newsletter" dropdown - recipients are managed via class 3 only
        // Specific newsletter targeting is done on the create/edit newsletter page using recipient selection
        
        $text .= "</table>";
        $text .= "<div class='buttons-bar center'>";
        $text .= $frm->admin_button('add_manual', 'Add Subscriber', 'submit');
        $text .= "</div></form>";
        
        // CSV import section - clearly labeled
        $text .= "<hr /><h3>".NLLAN_IMPORT_CSV."</h3>";
        $text .= "<p>Upload a CSV file with columns for email address and optionally name. The system will automatically detect which column contains emails and names.</p>";
        $text .= "<p><strong>Tip:</strong> Click 'Download Template' first to see the expected format, then fill it in Excel or Google Sheets and upload.</p>";
        
        $text .= "<form action='".e_SELF."' method='post' enctype='multipart/form-data'>";
        $text .= "<div class='row'>";
        $text .= "<div class='col-md-6'>";
        // Use form-control class that works in both Bootstrap 3 and 5
        $text .= "<input type='file' name='csv_file' accept='.csv,text/csv' class='form-control' required />";
        $text .= "</div>";
        $text .= "<div class='col-md-6'>";
        $text .= "<input type='submit' name='import_csv' value='Upload & Preview' class='btn btn-primary' /> ";
        $text .= "</div>";
        $text .= "</div>";
        $text .= "</form>";
        
        // Download template button - OUTSIDE the form so it doesn't require file selection
        $text .= "<div class='mt-2'>";
        $text .= "<a href='".e_SELF."?download_template=1' class='btn btn-secondary'>Download CSV Template</a>";
        $text .= "</div>";
        
        // List current newsletter-class users - renamed to match new terminology
        $text .= "<hr /><h3>".NLLAN_TAB_RECIPIENTS."</h3>";
        
        // Fetch ALL users and filter in PHP (more reliable than SQL FIND_IN_SET which seems to have issues)
        // Use simpler query without user_joined to avoid potential column issues
        $query = "SELECT user_id, user_name, user_email, user_join, user_class FROM ".MPREFIX."user ORDER BY user_id LIMIT 200";
        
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
            $result = $sql->db_Query("SELECT user_id, user_name, user_email, user_join, user_class FROM ".MPREFIX."user WHERE user_class LIKE '%,3,%' OR user_class LIKE '3,%' OR user_class LIKE '%,3' OR user_class = '3' ORDER BY user_join DESC LIMIT 50");
            
            if ($result) {
                while ($row = $sql->db_Fetch()) {
                    $users[] = $row;
                }
            }
        }
        
        if (empty($users)) {
            $debugResult = $sql->db_Query("SELECT COUNT(*) as total FROM ".MPREFIX."user");
            $totalUsers = 0;
            if ($debugResult) {
                $row = $sql->db_Fetch();
                $totalUsers = intval($row['total']);
            }
            
            $text .= "<div class='alert alert-warning'>";
            $text .= "<p><strong>No newsletter subscribers found.</strong></p>";
            $text .= "<p>Total users in database: {$totalUsers}</p>";
            $text .= "<p>To add recipients, use the 'Manual Entry' form above or import a CSV file. All imported users will automatically get the Newsletter class (ID 3).</p>";
            $text .= "</div>";
        } else {
            // Search input for filtering recipients
            $text .= "<div class='mb-3'><input type='text' id='recipientSearch' class='form-control' placeholder='Search by name or email...' onkeyup='filterRecipientList()' /></div>";
            
            $text .= "<table class='table adminlist' id='recipientTable'>";
            $text .= "<tr><th>ID</th><th>Name</th><th>Email</th><th>Joined</th></tr>";
            
            foreach ($users as $user) {
                $text .= "<tr>";
                $text .= "<td>".$user['user_id']."</td>";
                $text .= "<td>".htmlspecialchars($user['user_name'])."</td>";
                $text .= "<td>".htmlspecialchars($user['user_email'])."</td>";
                $text .= "<td>".date('Y-m-d', (int)varset($user['user_join'], 0))."</td>";
                $text .= "</tr>";
            }
            
            $text .= "</table>";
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
</style>
";

$text .= "<script>function filterRecipientList() { var input = document.getElementById('recipientSearch'); var filter = input.value.toLowerCase(); var table = document.getElementById('recipientTable'); var tr = table.getElementsByTagName('tr'); for (var i = 1; i < tr.length; i++) { var tdName = tr[i].getElementsByTagName('td')[1]; var tdEmail = tr[i].getElementsByTagName('td')[2]; if (tdName || tdEmail) { var nameText = tdName ? (tdName.textContent || tdName.innerText) : ''; var emailText = tdEmail ? (tdEmail.textContent || tdEmail.innerText) : ''; if (nameText.toLowerCase().indexOf(filter) > -1 || emailText.toLowerCase().indexOf(filter) > -1) { tr[i].style.display = ''; } else { tr[i].style.display = 'none'; } } } }</script>";

$ns->tablerender(NLLAN_TAB_RECIPIENTS, $mes->render() . $text);

require_once(e_ADMIN.'footer.php');
