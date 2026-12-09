<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2025 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Plugin - Newsletter 
 *
*/

//define("NLLAN_01", "Newsletter");
//define("NLLAN_02", "Provides a quick and easy way to configure and send newsletters");
//define("NLLAN_03", "Configure Newsletters");

return [
    'NLLAN_04' => "The newsletter plugin has been successfully installed. To configure, return to your main admin page and click on \"Newsletter\" in the plugin section.",
    'NLLAN_05' => "No newsletters defined yet",
    'NLLAN_07' => "Subscribers",
    'NLLAN_10' => "Existing Newsletters",
    'NLLAN_11' => "No newsletter issues yet.",
    'NLLAN_12' => "Issue",
    'NLLAN_13' => "[ Parent ID ] Subject/Title",
    'NLLAN_14' => "Mailed?",
    'NLLAN_17' => "Not sent out - click to send",
    'NLLAN_18' => "Are you sure you want to mail this issue to subscribers?",
    'NLLAN_19' => "Are you sure you want to delete this newsletter issue?",
    'NLLAN_20' => "Existing Issues",
    'NLLAN_23' => "Header",
    'NLLAN_24' => "Footer",
    'NLLAN_30' => "Newsletter",
    'NLLAN_31' => "Subject / Title",
    'NLLAN_32' => "Issue Number",
    'NLLAN_33' => "Text",
    'NLLAN_36' => "Update Newsletter Issue",
    'NLLAN_37' => "Create Newsletter Issue",
    'NLLAN_39' => "Newsletter issue saved in database - to send out, click the \"Release Issue\" button in the Options menu.",
    'NLLAN_40' => "Mailout added to mailout queue - issue sent to [x] subscriber(s).",
    'NLLAN_41' => "No subscribers found - email cancelled",
    'NLLAN_44' => "Newsletter Front Page",
    'NLLAN_45' => "Create Newsletter",
    'NLLAN_46' => "Create Mailing",
    'NLLAN_47' => "Newsletter Options",
    'NLLAN_54' => "Sending",
    'NLLAN_56' => "Newsletter ID not available",
    'NLLAN_62' => "User is banned! (or not fully signed up)",
    'NLLAN_63' => "Total subscribers",
    'NLLAN_64' => "Return to Newsletter frontpage",
    'NLLAN_65' => "Subscribers overview newsletter ID",
    'NLLAN_66' => "Your news letter subscriber list has been sanitised.",
    'NLLAN_REFUSED_TOKEN_MISSING' => "The subscriber was not removed, because the link carried no security token. Use the delete button on the subscribers list rather than a bookmark or a link on another site.",
    'NLLAN_DELETE_REFUSED_ISSUES_REMAIN' => "The newsletter was not deleted, because it still has issues. Issues remaining: [x]. Delete them first, then the newsletter.",
    
    // v2.0 - New UI strings for modern newsletter plugin
    'NLLAN_TAB_NEWSLETTER' => "Newsletters",
    'NLLAN_TAB_RECIPIENTS' => "Recipients",
    'NLLAN_TAB_LOG' => "Delivery Log",
    
    'NLLAN_CREATE_NEW' => "Create New Newsletter",
    'NLLAN_EDIT_NEWSLETTER' => "Edit Newsletter",
    'NLLAN_TITLE_FIELD' => "Title / Subject",
    'NLLAN_BODY_EDITOR' => "Content (WYSIWYG editor)",
    'NLLAN_TEMPLATE_SELECT' => "Email Template",
    'NLLAN_TRACKING_TOGGLE' => "Track Read Status",
    'NLLAN_TRACKING_HELP' => "Enable to see when readers opened the email (off by default for GDPR compliance)",
    
    'NLLAN_RECIPIENTS_ALL_MEMBERS' => "All Members",
    'NLLAN_RECIPIENTS_CLASS' => "Specific User Class(es)",
    'NLLAN_RECIPIENTS_SELECTED' => "Selected Members Only",
    'NLLAN_RECIPIENT_COUNT' => "[x] recipient(s)",
    'NLLAN_SEARCH_MEMBERS' => "Search member by name or email...",
    'NLLAN_SELECTED_MEMBERS' => "Selected",
    
    'NLLAN_IMPORT_MANUAL' => "Manual Entry",
    'NLLAN_IMPORT_CSV' => "Import CSV File",
    'NLLAN_EMAIL_FIELD' => "Email Address",
    'NLLAN_NAME_FIELD' => "Name (optional)",
    'NLLAN_ADD_BUTTON' => "Add",
    
    'NLLAN_LOG_SENT' => "Sent",
    'NLLAN_LOG_DELIVERED' => "Delivered",
    'NLLAN_LOG_BOUNCED' => "Bounced",
    'NLLAN_LOG_FAILED' => "Failed",
    'NLLAN_LOG_READ' => "Read",
    
    'NLLAN_UPGRADE_SUCCESS' => "Database update completed!",
    'NLLAN_INSTALL_SUCCESS' => "Plugin successfully installed!",
    
    // v2.0 - Send functionality
    'NLLAN_SEND_NEWSLETTER' => "Send Newsletter",
    'NLLAN_CONFIRM_SEND' => "Are you sure you want to send this newsletter to [x] recipients?",
    'NLLAN_SENT_SUCCESS' => "Newsletter added to mail queue - sent to [x] recipient(s).",
    'NLLAN_NO_RECIPIENTS' => "No recipients found - sending cancelled.",
    
    // v2.x - Public subscription form (front-end)
    'LAN_NL_SUBSCRIBE_TITLE' => "Subscribe to our newsletter",
    'LAN_NL_SUBSCRIBE_NAME' => "Name",
    'LAN_NL_SUBSCRIBE_EMAIL' => "Email address",
    'LAN_NL_SUBSCRIBE_BUTTON' => "Subscribe",
    'LAN_NL_SUBSCRIBE_REQUIRED' => "Please fill in all required fields.",
    'LAN_NL_SUBSCRIBE_INVALID_EMAIL' => "Please enter a valid email address.",
    'LAN_NL_SUBSCRIBE_GDPR_CONSENT' => "I agree to my data being stored and processed for receiving the newsletter.",
    'LAN_NL_SUBSCRIBE_GDPR_HELP' => "You can find our privacy policy here: [x]",
    'LAN_NL_SUBSCRIBE_PRIVACY_POLICY' => "Privacy Policy",
    'LAN_NL_SUBSCRIBE_GDPR_REQUIRED' => "You must agree to the privacy policy to subscribe.",
    'LAN_NL_SUBSCRIBE_SUCCESS_NEW' => "Thank you for subscribing! You will receive our newsletter soon.",
    'LAN_NL_SUBSCRIBE_SUCCESS_EXISTING' => "Thank you! You are now subscribed to our newsletter.",
    'LAN_NL_SUBSCRIBE_ALREADY' => "You are already subscribed to our newsletter.",
    'LAN_NL_SUBSCRIBE_ERROR' => "An error occurred while processing your subscription. Please try again later.",
    'LAN_NL_SUBSCRIBE_TOKEN_ERROR' => "Invalid request. Refresh the page and try again.",
    // v2.x - Captcha toggle for public subscription
    'LAN_NL_PREFERENCES_TITLE' => "Preferences",
    'NLLAN_PREFERENCES_TITLE' => "General Preferences",
    'NLLAN_CAPTCHA_TOGGLE' => "Captcha protection",
    'NLLAN_CAPTCHA_HELP' => "Enable captcha to prevent spam on the public subscription form.",
    // v2.x - Include site logo in emails
    'NLLAN_INCLUDE_LOGO_TOGGLE' => "Add logo to emails",
    'NLLAN_INCLUDE_LOGO_HELP' => "Automatically add the site logo at the top of each newsletter email (if set in Site Information).",
    // v2.x - Include latest news in emails
    'NLLAN_INCLUDE_NEWS_TOGGLE' => "Add latest news items",
    'NLLAN_INCLUDE_NEWS_HELP' => "Add the most recent news items from your website at the bottom of each newsletter email (if News plugin is active).",
    'NLLAN_NEWS_COUNT' => "Number of news items"
];




