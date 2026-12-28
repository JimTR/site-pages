<?php
/***************************************************************
 * Home Pages
 * Copyright © 2026 PhpOryx, All Rights Reserved
 *
 * Website: http://www.phporyx.co.uk/
 * License: http://creativecommons.org/licenses/by-nc-sa/3.0/
 ***************************************************************/
define('IN_MYBB', 1);
define('THIS_SCRIPT', 'home.php');

$templatelist = 'sitepages_main,sitepages_block,sitepages_fullblock';

$doc_root = __DIR__;

if (!is_file($doc_root.'/global.php')){
	die('Cannot find required resources.');
}

require_once $doc_root.'/global.php';
$lang->load('sitepages');
if (!isset($parser)){
	require_once MYBB_ROOT.'inc/class_parser.php';
	$parser = new postParser();
}
if ((string)($mybb->settings['home_disable'] ?? '1') !== '0'){
	redirect('index.php');
}
$plugins->run_hooks("pages_start");
$load_page = $mybb->get_input('page');

if ($load_page === ''){
	$where = "is_default='1'";
}
else {
	$name = $db->escape_string($load_page);
	$where = "name='{$name}'";
}

$query = $db->simple_select('pages_pages', '*', $where);
$current_page = $db->fetch_array($query);
$db->free_result($query);
$query = $db->simple_select('pages_settings', '*');
while ($record = $db->fetch_array($query)){
		$home_settings[$record['name']] = $record['value'];
	}

if (!$current_page || (int)$current_page['enabled'] !== 1){
	redirect('index.php');
}
if ($load_page !== ''){
	add_breadcrumb(htmlspecialchars_uni($current_page['title']), 'home.php?page='.rawurlencode($current_page['name']));
}
if (!is_member($current_page['visible'])){
	error_no_permission();
}

$topblocks = '';
$leftblocks = '';
$rightblocks = '';
$bottomblocks = '';


require_once MYBB_ROOT.'inc/plugins/home/frontend.php';
$zones = home_render_blocks((int)$current_page['id']);

if ((int)$current_page['left_width'] === 0){
	$current_page['left_width'] = (int)$home_settings['home_default_left_width'];
}

if ((int)$current_page['right_width'] === 0){
	$current_page['right_width'] = (int)$home_settings['home_default_right_width'];
}


$main = home_render_page($current_page, $zones);

$plugins->run_hooks("home_end");

output_page($main);