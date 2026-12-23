<?php
/**
 * e107 Newsletter Plugin v2.x - Global Preferences Page
 * 
 * Manage plugin-wide settings like captcha protection.
 */

require_once(__DIR__.'/../../class2.php');

if (!getperms('P')) {
    e107::redirect('admin');
    exit;
}

e107::lan('newsletter', true);

$e_sub_cat = 'newsletter';
require_once(e_ADMIN.'auth.php');

$sql = e107::getDb();
$ns = e107::getRender();
$frm = e107::getForm();
$tp = e107::getParser();
$mes = e107::getMessage();

// Handle POST - save preferences
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_prefs'])) {
    // For checkboxes: if not set in POST, it means unchecked (value = 0)
    $captcha_enabled = isset($_POST['nl_captcha']) ? 1 : 0;
    $include_logo = isset($_POST['nl_include_logo']) ? 1 : 0;
    $include_news = isset($_POST['nl_include_news']) ? 1 : 0; // Will be 0 if unchecked
    $news_count = intval(varset($_POST['nl_news_count'], 3));
    $news_category = intval(varset($_POST['nl_news_category'], 0)); // v2.24: 0 = all categories
    $logo_alignment = varset($_POST['nl_logo_alignment'], 'center');
    if (!in_array($logo_alignment, array('left', 'center', 'right'), true)) {
        $logo_alignment = 'center';
    }
    
    // Save each preference with REPLACE so existing rows are updated, not duplicated.
    // NOTE: insert()->execute(true) does NOT replace - execute() takes no argument;
    // the dedicated replace() method must be used instead.
    $prefsToSave = [
        'captcha_enabled' => (string) $captcha_enabled,
        'include_logo'    => (string) $include_logo,
        'include_news'    => (string) $include_news,
        'news_count'      => (string) $news_count,
        'news_category'   => (string) $news_category, // v2.24
        'logo_alignment'  => $logo_alignment,
    ];
    
    foreach ($prefsToSave as $prefName => $prefValue) {
        e107::getDb()->db_Replace("newsletter_prefs", array('pref_name' => $prefName, 'pref_value' => $prefValue));
    }
        
    $mes->addSuccess(LAN_UPDATED);
}

// Load current preferences
$captchaPrefRow = false;
if ($res = $sql->db_Select("newsletter_prefs", "*", "pref_name='captcha_enabled'")) {
    $captchaPrefRow = $sql->db_Fetch();
}
$captchaEnabled = !empty($captchaPrefRow['pref_value']);

$text = '';

// Preferences form
$text .= "<div class='card'>";
$text .= "<div class='card-header'><h5 class='mb-0'>".NLLAN_PREFERENCES_TITLE."</h5></div>";
$text .= "<div class='card-body'>";

$text .= "<form action='".e_SELF."' method='post'>";
$text .= "<input type='hidden' name='save_prefs' value='1' />";

// Captcha preference
$text .= "<div class='form-check mb-3'>";
$text .= "<input class='form-check-input' type='checkbox' id='nl_captcha' name='nl_captcha' value='1' ".($captchaEnabled ? 'checked' : '')." />";
$text .= "<label class='form-check-label' for='nl_captcha'>".NLLAN_CAPTCHA_TOGGLE."</label>";
$text .= "<div class='form-text text-muted small'>".NLLAN_CAPTCHA_HELP."</div>";
$text .= "</div>";

// Site logo in emails preference
$logoPrefRow = false;
if ($res = $sql->db_Select("newsletter_prefs", "*", "pref_name='include_logo'")) {
    $logoPrefRow = $sql->db_Fetch();
}
$includeLogo = !empty($logoPrefRow['pref_value']);

$text .= "<div class='form-check mb-3'>";
$text .= "<input class='form-check-input' type='checkbox' id='nl_include_logo' name='nl_include_logo' value='1' ".($includeLogo ? 'checked' : '')." />";
$text .= "<label class='form-check-label' for='nl_include_logo'>".NLLAN_INCLUDE_LOGO_TOGGLE."</label>";
$text .= "<div class='form-text text-muted small'>".NLLAN_INCLUDE_LOGO_HELP."</div>";
$text .= "</div>";

// Logo alignment preference (left / center / right)
$alignPrefRow = false;
if ($res = $sql->db_Select("newsletter_prefs", "*", "pref_name='logo_alignment'")) {
    $alignPrefRow = $sql->db_Fetch();
}
$logoAlignment = !empty($alignPrefRow['pref_value']) && in_array($alignPrefRow['pref_value'], array('left', 'center', 'right'), true) ? $alignPrefRow['pref_value'] : 'center';

$text .= "<div class='mb-3'>";
$text .= "<label for='nl_logo_alignment' class='form-label'>".NLLAN_LOGO_ALIGNMENT."</label>";
$text .= "<select class='form-select' id='nl_logo_alignment' name='nl_logo_alignment' style='max-width: 200px;'>";
$text .= "<option value='left' ".($logoAlignment === 'left' ? 'selected' : '').">".NLLAN_ALIGN_LEFT."</option>";
$text .= "<option value='center' ".($logoAlignment === 'center' ? 'selected' : '').">".NLLAN_ALIGN_CENTER."</option>";
$text .= "<option value='right' ".($logoAlignment === 'right' ? 'selected' : '').">".NLLAN_ALIGN_RIGHT."</option>";
$text .= "</select>";
$text .= "</div>";

// Latest news in emails preference
$newsPrefRow = false;
if ($res = $sql->db_Select("newsletter_prefs", "*", "pref_name='include_news'")) {
    $newsPrefRow = $sql->db_Fetch();
}
$includeNews = !empty($newsPrefRow['pref_value']);

$text .= "<div class='form-check mb-3'>";
$text .= "<input class='form-check-input' type='checkbox' id='nl_include_news' name='nl_include_news' value='1' ".($includeNews ? 'checked' : '')." />";
$text .= "<label class='form-check-label' for='nl_include_news'>".NLLAN_INCLUDE_NEWS_TOGGLE."</label>";
$text .= "<div class='form-text text-muted small'>".NLLAN_INCLUDE_NEWS_HELP."</div>";
$text .= "</div>";

// Number of news items to show (only if include_news is enabled)
$newsCountPrefRow = false;
if ($res = $sql->db_Select("newsletter_prefs", "*", "pref_name='news_count'")) {
    $newsCountPrefRow = $sql->db_Fetch();
}
$newsCount = !empty($newsCountPrefRow['pref_value']) ? intval($newsCountPrefRow['pref_value']) : 3;

$text .= "<div class='mb-3' id='news-count-field' style='".($includeNews ? '' : 'display:none;')."'>";
$text .= "<label for='nl_news_count' class='form-label'>".NLLAN_NEWS_COUNT."</label>";
$text .= "<input type='number' class='form-control' id='nl_news_count' name='nl_news_count' value='".$newsCount."' min='1' max='10' style='max-width: 150px;' />";
$text .= "</div>";

// v2.24: News category filter (0/All = no filter). Scheduled news items are
// never included regardless of this setting (see nl_send_chunk() in admin_config.php).
$newsCatPrefRow = false;
if ($res = $sql->db_Select("newsletter_prefs", "*", "pref_name='news_category'")) {
    $newsCatPrefRow = $sql->db_Fetch();
}
$newsCategory = !empty($newsCatPrefRow['pref_value']) ? intval($newsCatPrefRow['pref_value']) : 0;

$text .= "<div class='mb-3' id='news-category-field' style='".($includeNews ? '' : 'display:none;')."'>";
$text .= "<label for='nl_news_category' class='form-label'>".NLLAN_NEWS_CATEGORY."</label>";
$text .= "<select class='form-select' id='nl_news_category' name='nl_news_category' style='max-width: 300px;'>";
$text .= "<option value='0' ".($newsCategory === 0 ? 'selected' : '').">".NLLAN_NEWS_CATEGORY_ALL."</option>";
// NOTE: the e107 news_category table uses category_id/category_name (no "news_" prefix)
$catRes = $sql->db_Select("news_category", "category_id, category_name", "ORDER BY category_name", true);
if ($catRes) {
    while ($catRow = $sql->db_Fetch()) {
        $catId = intval($catRow['category_id']);
        $text .= "<option value='".$catId."' ".($newsCategory === $catId ? 'selected' : '').">".htmlspecialchars($catRow['category_name'])."</option>";
    }
}
$text .= "</select>";
$text .= "<div class='form-text text-muted small'>".NLLAN_NEWS_CATEGORY_HELP."</div>";
$text .= "</div>";

// JavaScript to toggle news count/category field visibility
$text .= "<script>
document.getElementById('nl_include_news').addEventListener('change', function() {
    document.getElementById('news-count-field').style.display = this.checked ? '' : 'none';
    document.getElementById('news-category-field').style.display = this.checked ? '' : 'none';
});
</script>";

$text .= "<button type='submit' class='btn btn-primary'>".LAN_SAVE."</button>";
$text .= "</form>";

$text .= "</div></div>";

// Admin left sidebar menu - auto-detected by {ADMIN_MENU} shortcode
function admin_preferences_adminmenu()
{
    $var = array();
    
    // Main newsletter page
    $var['main']['text'] = NLLAN_TAB_NEWSLETTER;
    $var['main']['link'] = e_PLUGIN.'newsletter/admin_config.php';
    
    // Recipients management page
    $var['recipients']['text'] = NLLAN_TAB_RECIPIENTS;
    $var['recipients']['link'] = e_PLUGIN.'newsletter/admin_audience.php';
    
    // Delivery log page  
    $var['log']['text'] = NLLAN_TAB_LOG;
    $var['log']['link'] = e_PLUGIN.'newsletter/admin_log.php';
    
    // Preferences page (current)
    $var['preferences']['text'] = LAN_NL_PREFERENCES_TITLE;
    $var['preferences']['link'] = e_SELF;
    
    $icon = '<img src="'.e_PLUGIN.'newsletter/images/nl_32.png" alt="Newsletter" class="icon S32" />';
    $caption = '<span>'.LAN_PLUGIN_NEWSLETTER_NAME.'</span>';
    $var['_extras_']['icon'] = $icon;
    
    e107::getNav()->admin($caption, 'preferences', $var);
}

$ns->tablerender(NLLAN_PREFERENCES_TITLE, $mes->render() . $text);

require_once(e_ADMIN.'footer.php');
?>
