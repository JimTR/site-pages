<?php
// Disallow direct access to this file.
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')){
	die('Direct initialization of this file is not allowed.');
}

require_once __DIR__.'/functions.php';

$sub_tabs = home_module_init();

// The settings UI will be implemented separately, after testing the new routing.
$page->add_breadcrumb_item($lang->pages_settings, '');
$page->output_header($lang->pages_settings);
$page->output_nav_tabs($sub_tabs, 'settings');
$page->output_inline_message($lang->pages_settings_pending);
$page->output_footer();
