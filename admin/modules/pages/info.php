<?php
// Disallow direct access to this file.
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')){
	die('Direct initialization of this file is not allowed.');
}

require_once __DIR__.'/functions.php';

$sub_tabs = home_module_init();

$plugins->run_hooks('admin_pages_info_start');
home_view_tab_overview($sub_tabs);

function home_view_tab_overview($sub_tabs) {
	global $page, $db, $lang;

	$page->output_header($lang->pages_title);
	$page->output_nav_tabs($sub_tabs, 'pages_info');

	$query = $db->simple_select("pages_blocks", "COUNT(id) AS numblocks");
	$blocksnum = (int)$db->fetch_field($query, "numblocks");

	$query = $db->simple_select("pages_blocks", "COUNT(id) AS numblocks", "enabled='1'");
	$activeblocksnum = (int)$db->fetch_field($query, "numblocks");

	$passiveblocksnum = $blocksnum - $activeblocksnum;

	$query = $db->simple_select("pages_pages", "COUNT(id) AS numpages");
	$numpages = (int)$db->fetch_field($query, "numpages");

	$query = $db->simple_select("pages_pages", "COUNT(id) AS numpages", "enabled='1'");
	$numenabledpages = (int)$db->fetch_field($query, "numpages");

	$query = $db->simple_select("pages_layout", "COUNT(id) AS numassignments");
	$numassignments = (int)$db->fetch_field($query, "numassignments");

	$query = $db->simple_select("pages_layout", "COUNT(id) AS numassignments", "zone='0'");
	$topblocksnum = (int)$db->fetch_field($query, "numassignments");

	$query = $db->simple_select("pages_layout", "COUNT(id) AS numassignments", "zone='1'");
	$leftblocksnum = (int)$db->fetch_field($query, "numassignments");

	$query = $db->simple_select("pages_layout", "COUNT(id) AS numassignments", "zone='2'");
	$rightblocksnum = (int)$db->fetch_field($query, "numassignments");

	$query = $db->simple_select("pages_layout", "COUNT(id) AS numassignments", "zone='3'");
	$bottomblocksnum = (int)$db->fetch_field($query, "numassignments");
	$query = $db->simple_select('pages_layout', 'COUNT(DISTINCT page_id) AS numpages');
	$numblockpages = (int)$db->fetch_field($query, 'numpages');
	$query = $db->simple_select("pages_pages", "COUNT(id) AS numpages", "php_enabled='1'");
	$numphppages = (int)$db->fetch_field($query, "numpages");
	$numdisabledpages = $numpages - $numenabledpages;
	$blocksnum = my_number_format($blocksnum);
	$activeblocksnum = my_number_format($activeblocksnum);
	$passiveblocksnum = my_number_format($passiveblocksnum);
	$numpages = my_number_format($numpages);
	$numenabledpages = my_number_format($numenabledpages);
	$numassignments = my_number_format($numassignments);
	$topblocksnum = my_number_format($topblocksnum);
	$leftblocksnum = my_number_format($leftblocksnum);
	$rightblocksnum = my_number_format($rightblocksnum);
	$bottomblocksnum = my_number_format($bottomblocksnum);
	$numblockpages = my_number_format($numblockpages);
	$numphppages = my_number_format($numphppages);
	$numdisabledpages = my_number_format($numdisabledpages);
	$blocks_label = $lang->pages_blocksnum;
	$pages_label = $lang->pages_page_management;

	if (check_admin_permissions(array('module' => 'pages', 'action' => 'blocks'), false)){
		$blocks_label = "<a href='index.php?module=pages/blocks'>{$blocks_label}</a>";
	}

if (check_admin_permissions(array('module' => 'pages', 'action' => 'pages'), false)){
	$pages_label = "<a href='index.php?module=pages/pages'>{$pages_label}</a>";
}
	$table = new Table();
	$table->construct_cell($blocks_label, array('width' => '25%'));
	$table->construct_cell("{$blocksnum}", array('colspan' => 3));
	$table->construct_row();
	$table->construct_cell("<strong>{$lang->pages_activeblocksnum}</strong>", array('width' => '25%'));
	$table->construct_cell("{$activeblocksnum}", array('width' => '25%'));
	$table->construct_cell("<strong>{$lang->pages_passiveblocksnum}</strong>", array('width' => '25%'));
	$table->construct_cell("{$passiveblocksnum}", array('width' => '25%'));
	$table->construct_row();
	$table->construct_cell("<strong>{$lang->pages_leftsidenum}</strong>", array('width' => '25%'));
	$table->construct_cell("{$leftblocksnum}", array('width' => '25%'));
	//$table->construct_row();
	$table->construct_cell("<strong>{$lang->pages_rightsidenum}</strong>", array('width' => '25%'));
	$table->construct_cell("{$rightblocksnum}");
	$table->construct_row();
	$table->construct_cell("<strong>{$lang->pages_topblocksnum}</strong>", array('width' => '25%'));
	$table->construct_cell("{$topblocksnum }");
	$table->construct_cell("<strong>{$lang->pages_bottomblocksnum}</strong>", array('width' => '25%'));
	$table->construct_cell("{$bottomblocksnum }");
	$table->construct_row();
	ob_start();
	$table->output($lang->pages_block_management);
	$table_html = ob_get_clean();
	$table = new Table();
	$query = $db->simple_select("pages_pages", "title", "is_default='1'", array("limit" => 1));

	$default_page = $db->fetch_field($query, "title");
	$table->construct_cell($pages_label, array('width' => '25%'));
	$table->construct_cell("{$numpages}", array('colspan' => 3));
	$table->construct_row();

	$table->construct_cell("<strong>{$lang->pages_enabled_pages}</strong>", array('width' => '25%'));
	$table->construct_cell("{$numenabledpages}", array('width' => '25%'));
	$table->construct_cell("<strong>{$lang->pages_disabled_pages}</strong>", array('width' => '25%'));
	$table->construct_cell("{$numdisabledpages}", array('width' => '25%'));
	$table->construct_row();

	$table->construct_cell("<strong>{$lang->pages_home_page_menu}</strong>");
	$table->construct_cell(htmlspecialchars_uni($default_page ?: $lang->pages_none));
	$table->construct_cell("<strong>{$lang->pages_php_pages}</strong>");
	$table->construct_cell("{$numphppages}");
	$table->construct_row();
	$table->construct_cell("<strong>{$lang->pages_block_pages}</strong>", array('width' => '25%'));
	$table->construct_cell("{$numblockpages}", array('width' => '25%'));
	$table->construct_cell("<strong>{$lang->pages_block_assignments}</strong>", array('width' => '25%'));
	$table->construct_cell("{$numassignments}", array('width' => '25%'));
	$table->construct_row();
	ob_start();

	$table->output($lang->pages_page_management);
	$table2_html = ob_get_clean();

	echo "<div style='float:left;width:46%;padding-left:2%;'>$table2_html</div><div style='width:2%;float:left'>&nbsp;</div><div style='float:left;width:46%;'>$table_html</div>";
	$page->output_footer();
}
