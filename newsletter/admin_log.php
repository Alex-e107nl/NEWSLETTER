<?php
/**
 * e107 Newsletter Plugin v2.0 - Delivery Log Viewer
 * 
 * View sent/failed/read events with filtering and export.
 */

require_once(__DIR__.'/../../class2.php');

if (!getperms('P')) {
    e107::redirect('admin');
    exit;
}

e107::lan('newsletter', true);

$e_sub_cat = 'newsletter';
require_once(e_ADMIN.'auth.php');
require_once(__DIR__.'/handlers/nl_log.php');

$mes = e107::getMessage();
$sql = e107::getDb();
$ns = e107::getRender();
$frm = e107::getForm();

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Clear log
    if (isset($_POST['clear_log'])) {
        nl_log::clear();
        $mes->addSuccess(NLLAN_LOG_CLEARED);
        $mes->moveToSession(); // persist messages across the redirect
        e107::redirect(e_SELF);
        exit;
    }
    
    // Export CSV
    if (isset($_POST['export_csv'])) {
        $filters = [];
        
        if (!empty($_POST['filter_event'])) {
            $filters['event'] = $_POST['filter_event'];
        }
        
        nl_log::exportCsv($filters);
        exit;
    }
}

// Get filter parameters from GET
$filters = [];
if (!empty($_GET['event'])) {
    $filters['event'] = $_GET['event'];
}

if (!empty($_GET['from'])) {
    $filters['from'] = strtotime($_GET['from']);
}

if (!empty($_GET['to'])) {
    $filters['to'] = strtotime($_GET['to']) + 86399; // End of day
}

// Read log entries
$entries = nl_log::read($filters, 500); // Limit to 500 most recent

// Get stats for summary cards
$stats = nl_log::getStats();

$text = '';

// Admin left sidebar menu - auto-detected by {ADMIN_MENU} shortcode
function admin_log_adminmenu()
{
    $var = array();
    
    // Main newsletter page
    $var['main']['text'] = NLLAN_TAB_NEWSLETTER;
    $var['main']['link'] = e_PLUGIN.'newsletter/admin_config.php';
    
    // Recipients management page - renamed from Audience
    $var['recipients']['text'] = NLLAN_TAB_RECIPIENTS;
    $var['recipients']['link'] = e_PLUGIN.'newsletter/admin_audience.php';
    
    // Delivery log page (current)
    $var['log']['text'] = NLLAN_TAB_LOG;
    $var['log']['link'] = e_SELF;
    
    // Preferences page
    $var['preferences']['text'] = LAN_NL_PREFERENCES_TITLE;
    $var['preferences']['link'] = e_PLUGIN.'newsletter/admin_preferences.php';
    
    $icon = '<img src="'.e_PLUGIN.'newsletter/images/nl_32.png" alt="Newsletter" class="icon S32" />';
    $caption = '<span>'.LAN_PLUGIN_NEWSLETTER_NAME.'</span>';
    $var['_extras_']['icon'] = $icon;
    
    e107::getNav()->admin($caption, 'log', $var);
}

// Summary statistics cards
$text .= "<div class='row mb-4'>";

$cardClasses = [
    'sent'      => 'primary',
    'failed'    => 'danger',
    'read'      => 'info',
];

foreach ($stats as $event => $count) {
    $color = varset($cardClasses[$event], 'secondary');
    $text .= "<div class='col-md-2'>";
    $text .= "<div class='card text-center mb-3'>";
    $text .= "<div class='card-body'>";
    $text .= "<h5 class='card-title text-{$color}'>".constant('NLLAN_LOG_' . strtoupper($event))."</h5>";
    $text .= "<p class='card-text display-4'>{$count}</p>";
    $text .= "</div></div></div>";
}

$text .= "</div>";

// Filter form
$text .= "<form action='".e_SELF."' method='get' class='mb-4'>";
$text .= "<div class='row'>";

$text .= "<div class='col-md-2'>";
$text .= "<label>".NLLAN_LOG_EVENT_TYPE."</label>";
$text .= "<select name='event' class='form-control'>";
$text .= "<option value=''>".NLLAN_LOG_ALL_EVENTS."</option>";
foreach (['sent', 'failed', 'read'] as $evt) {
    $selected = ($filters['event'] ?? '') === $evt ? ' selected' : '';
    $text .= "<option value='{$evt}'{$selected}>".ucfirst($evt)."</option>";
}
$text .= "</select>";
$text .= "</div>";

$text .= "<div class='col-md-2'>";
$text .= "<label>".NLLAN_LOG_FROM_DATE."</label>";
$text .= "<input type='date' name='from' value='".htmlspecialchars($_GET['from'] ?? '')."' class='form-control' />";
$text .= "</div>";

$text .= "<div class='col-md-2'>";
$text .= "<label>".NLLAN_LOG_TO_DATE."</label>";
$text .= "<input type='date' name='to' value='".htmlspecialchars($_GET['to'] ?? '')."' class='form-control' />";
$text .= "</div>";

// Filter and Reset buttons - aligned with form fields using d-flex align-items-end
$text .= "<div class='col-md-3 d-flex align-items-end'>";
$text .= "<div style='padding-bottom: 0rem;'>";
$text .= "<input type='submit' value='" . NLLAN_LOG_FILTER . "' class='btn btn-primary mr-2' /> ";
$text .= "<a href='".e_SELF."' class='btn btn-secondary'>" . NLLAN_LOG_RESET . "</a>";
$text .= "</div>";
$text .= "</div>";

$text .= "</div></form>";

// Action buttons
$text .= "<div class='buttons-bar mb-3'>";
$text .= "<form action='".e_SELF."' method='post' style='display:inline;'>";
$text .= "<input type='hidden' name='export_csv' value='1' />";
$text .= "<input type='submit' value='" . NLLAN_LOG_EXPORT_CSV . "' class='btn btn-outline-primary' />";
$text .= "</form> ";

$text .= "<form action='".e_SELF."' method='post' style='display:inline;' onsubmit=\"return confirm('" . NLLAN_LOG_CONFIRM_CLEAR . "');\">";
$text .= "<input type='hidden' name='clear_log' value='1' />";
$text .= "<input type='submit' value='" . NLLAN_LOG_CLEAR_LOG . "' class='btn btn-outline-danger' />";
$text .= "</form>";
$text .= "</div>";

// Log table
if (empty($entries)) {
    $text .= "<div class='alert alert-info'>".NLLAN_LOG_NO_ENTRIES."</div>";
} else {
    // Search input for filtering log entries
    $text .= "<div class='mb-3'><input type='text' id='logSearch' class='form-control' placeholder='" . NLLAN_SEARCH_LOG . "' onkeyup='filterLogList()' /></div>";
    
    $text .= "<table class='table adminlist table-sm' id='logTable'>";
    $text .= "<thead><tr>";
    $text .= "<th>" . NLLAN_LOG_DATE_TIME . "</th>";
    $text .= "<th>" . NLLAN_LOG_EVENT . "</th>";
    $text .= "<th>" . NLLAN_LOG_EMAIL . "</th>";
    $text .= "<th>" . NLLAN_LOG_USER_ID . "</th>";
    $text .= "<th>" . NLLAN_LOG_NEWSLETTER . "</th>";
    $text .= "<th>" . NLLAN_LOG_DETAILS . "</th>";
    $text .= "</tr></thead><tbody>";
    
    foreach ($entries as $entry) {
        $eventClass = [
            'sent'      => 'table-primary',
            
            'failed'    => 'table-danger',
            'read'      => 'table-info',
        ][$entry['event']] ?? '';
        
        $text .= "<tr class='{$eventClass}'>";
        $text .= "<td><small>".htmlspecialchars($entry['datetime'])."</small></td>";
        $text .= "<td><span class='badge badge-".strtolower($entry['event'])."'>".ucfirst($entry['event'])."</span></td>";
        $text .= "<td>".htmlspecialchars(varset($entry['email'], '-'))."</td>";
        $text .= "<td>".varset($entry['user_id'], '-')."</td>";
        $text .= "<td>".varset($entry['newsletter_id'], '-')."</td>";
        
        // Show additional details as JSON (truncated)
        $details = array_diff_key($entry, array_flip(['timestamp', 'datetime', 'event']));
        $detailStr = json_encode($details);
        if (strlen($detailStr) > 100) {
            $detailStr = substr($detailStr, 0, 97).'...';
        }
        $text .= "<td><small><code>".htmlspecialchars($detailStr)."</code></small></td>";
        
        $text .= "</tr>";
    }
    
    $text .= "</tbody></table>";
    
    if (count($entries) >= 500) {
        $text .= "<p class='text-muted'><em>".NLLAN_LOG_SHOWING_500."</em></p>";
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

$text .= "<script>function filterLogList() { var input = document.getElementById('logSearch'); var filter = input.value.toLowerCase(); var table = document.getElementById('logTable'); var tr = table.getElementsByTagName('tr'); for (var i = 1; i < tr.length; i++) { var tdEmail = tr[i].getElementsByTagName('td')[2]; var tdNewsletter = tr[i].getElementsByTagName('td')[4]; var tdDetails = tr[i].getElementsByTagName('td')[5]; if (tdEmail || tdNewsletter || tdDetails) { var emailText = tdEmail ? (tdEmail.textContent || tdEmail.innerText) : ''; var nlText = tdNewsletter ? (tdNewsletter.textContent || tdNewsletter.innerText) : ''; var detailsText = tdDetails ? (tdDetails.textContent || tdDetails.innerText) : ''; if (emailText.toLowerCase().indexOf(filter) > -1 || nlText.toLowerCase().indexOf(filter) > -1 || detailsText.toLowerCase().indexOf(filter) > -1) { tr[i].style.display = ''; } else { tr[i].style.display = 'none'; } } } }</script>";

$ns->tablerender(NLLAN_LOG_TITLE, $mes->render() . $text);

require_once(e_ADMIN.'footer.php');