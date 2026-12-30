<?php
// Disallow direct access to this file.
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')){
	die('Direct initialization of this file is not allowed.');
}

// Initialize the common Site Pages ACP interface.
function home_module_init(): array {
	global $mybb, $page, $lang, $plugins, $db;

	$query = $db->simple_select('settings','value',"name='home_disable'");

        $disabled = $db->fetch_field($query, 'value');

        if ($disabled !== '0') {
                return false;
        }

	// MyBB automatically loads a language file named after the active action.
	// All of our module actions share the existing pages_info language file.
	if ($page->active_action !== 'info'){
		$lang->load('pages_info');
	}

	//$page->add_breadcrumb_item($lang->pages_plugin, 'index.php?module=pages/info');
	//$plugins->run_hooks('admin_pages_info_begin');

	$sub_tabs = array(
		'pages_info' => array(
			'title' => $lang->pages_overview,
			'link' => 'index.php?module=pages/info',
			'description' => $lang->pages_info_description
		),
		'pages' => array(
			'title' => $lang->pages_page_management,
			'link' => 'index.php?module=pages/pages',
			'description' => $lang->pages_manage_pages
		),
		'blocks' => array(
			'title' => $lang->pages_block_management,
			'link' => 'index.php?module=pages/blocks',
			'description' => $lang->pages_manage_blocks
		),
		'settings' => array(
			'title' => $lang->pages_settings,
			'link' => 'index.php?module=pages/settings',
			'description' => $lang->pages_settings_info
		)
	);
	foreach ($sub_tabs as $key => $tab){
		$action = $key === 'pages_info' ? 'info' : $key;

		if (!check_admin_permissions(array('module' => 'pages', 'action' => $action), false)){
			unset($sub_tabs[$key]);
		}
	}

	$first_tab = reset($sub_tabs);

	if ($first_tab !== false){
		$page->add_breadcrumb_item($lang->pages_plugin, $first_tab['link']);
	}

	$plugins->run_hooks('admin_pages_info_begin');

	return $sub_tabs;
}

// A valid post key alone is not sufficient: changes must be submitted by POST.
function home_module_require_post(string $return_url): void {
	global $mybb;

	if ($mybb->request_method !== 'post'){
		admin_redirect($return_url);
	}

	verify_post_check($mybb->get_input('my_post_key'));
}

function home_action_set_status($table, $enabled, $tab){
	global $mybb, $db;
	$id = (int) $mybb->input['id'];
	$enabled = (int) $enabled;
	$allowed_tables = array('pages_pages', 'pages_blocks');
	if($id > 0 && in_array($table, $allowed_tables, true) && in_array($enabled, array(0, 1), true)){
		$db->update_query($table,array('enabled' => $enabled),"id='{$id}'");
	}
	admin_redirect("index.php?module=pages/$tab");
}

function home_action_delete_object($table, $tab){
	global $mybb, $db;

	$id = (int) $mybb->input['id'];
	$allowed_tables = array('pages_pages', 'pages_blocks');
	$allowed_tabs = array('pages', 'blocks');
	if($id > 0 && in_array($table, $allowed_tables, true) && in_array($tab, $allowed_tabs, true)){
		/* Delete database records
		 * check if this a page or block
		*/
		switch ($table){
			case "pages_pages":
				$db->delete_query('pages_layout', "page_id='{$id}'");
				$db->delete_query('pages_pages', "id='{$id}'");
				break;
			case "pages_blocks":
				$db->delete_query('pages_layout', "block_id='{$id}'");
				$db->delete_query('pages_blocks', "id='{$id}'");
				break;
		}
	}

	admin_redirect("index.php?module=pages/$tab");
}

function home_save_object($data) {
	//die('<pre>' . print_r($data, true) . '</pre>');
	global $db, $mybb, $lang;
	$db_type = $mybb->config['database']['type']; // get the database type, ready for transactions
	$id = isset($data['id']) ? (int)$data['id'] : 0;
	$visible = isset($data['visible']) && is_array($data['visible']) ? implode(",", array_map('intval', $data['visible'])) : '';
	// using the mybb default 'do'  this is set in the form
	switch ($data['do']) {
		case "newpage":
			$return_url = "index.php?module=pages/pages";
			$title = isset($data['title']) ? trim($data['title']) : '';
			$name = isset($data['name']) ? trim($data['name']) : '';
			if ($title === '' || $name === '') {
				flash_message($lang->pages_require_page_title_name, 'error');
				admin_redirect("index.php?module=pages/pages&action=addpage");
			}
			if (!$db->table_exists('pages_pages')) {
				flash_message($lang->pages_missing_table, 'error');
				admin_redirect($return_url);
			}
			$left_width = $mybb->get_input('left_width', MyBB::INPUT_INT);
			$right_width = $mybb->get_input('right_width', MyBB::INPUT_INT);

			if ($left_width < 0 || $left_width > 1000 || $right_width < 0 || $right_width > 1000){
				flash_message($lang->pages_invalid_width, 'error');
				admin_redirect($return_url);
			}
			$name_sql = $db->escape_string($name);
			$query = $db->simple_select('pages_pages', 'name', "name='{$name_sql}'");
			$dup = $db->fetch_field($query, 'name');
			if(!empty($dup)){
				flash_message($lang->sprintf($lang->pages_duplicate_page_name, htmlspecialchars_uni($dup)), 'error');
				admin_redirect("index.php?module=pages/pages&action=addpage");
			}
			$insert_data = array(
				'name'  => $db->escape_string($name),
				'title' => $db->escape_string($title),
				'content'     => $db->escape_string($data['content']),
				'php'         => $db->escape_string($data['php']),
				'enabled'     => (int) $data['enabled'],
				'visible'     => $db->escape_string($visible),
				'php_enabled' => ((int)($data['php_enabled'] ?? 0) === 1) ? 1 : 0,
				'is_default'  => (int) $data['is_default'],
				'left_width' => max(0, (int)($data['left_width'] ?? 0)),
				'right_width' => max(0, (int)($data['right_width'] ?? 0)),
			);
			if ((int) $data['is_default'] === 1) {
				$db->update_query('pages_pages', array('is_default' => 0), "is_default='1'");
			}
			$db->insert_query('pages_pages', $insert_data);
			$id = (int) $db->insert_id();
			if ($id < 1) {
				flash_message($lang->pages_create_page_failed, 'error');
				admin_redirect($return_url);
			}
			if (isset($data['manage_layout'])) {
				$redirect_url = "index.php?module=pages/pages&action=editpage&id={$id}&open_layout=1";
				admin_redirect($redirect_url);
			}
			flash_message($lang->sprintf($lang->pages_object_saved, htmlspecialchars_uni($data['title'])), 'success');
			$redirect_url = "index.php?module=pages/pages&action=editpage&id={$id}";
			admin_redirect($redirect_url);
			break;

		case "savepage":
			$return_url = "index.php?module=pages/pages&action=editpage&id={$id}";
			$title = trim($data['title'] ?? '');

			if ($title === ''){
				flash_message($lang->pages_require_page_title, 'error');
				admin_redirect($return_url);
			}
			$update_data = array(
				'title' => $db->escape_string($title),
				'content'     => $db->escape_string($data['content']),
				'php'         => $db->escape_string($data['php']),
				'enabled'     => (int) $data['enabled'],
				'visible'     => $db->escape_string($visible),
				'php_enabled' => ((int)($data['php_enabled'] ?? 0) === 1) ? 1 : 0,
				'is_default'  => (int) $data['is_default'],
				'left_width' => max(0, (int)($data['left_width'] ?? 0)),
				'right_width' => max(0, (int)($data['right_width'] ?? 0)),
			);
			if ($id < 1) {
				flash_message($lang->pages_pages_invalidid, 'error');
				admin_redirect($return_url);
			}
			if (!$db->table_exists('pages_pages')) {
				flash_message($lang->pages_missing_table, 'error');
				admin_redirect($return_url);
			}
			$left_width = $mybb->get_input('left_width', MyBB::INPUT_INT);
			$right_width = $mybb->get_input('right_width', MyBB::INPUT_INT);

			if ($left_width < 0 || $left_width > 1000 || $right_width < 0 || $right_width > 1000){
				flash_message($lang->pages_invalid_width, 'error');
				admin_redirect($return_url);
			}
			if ((int) $data['is_default'] === 1) {
				$db->update_query('pages_pages', array('is_default' => 0), "is_default='1'");
			}
			$db->update_query('pages_pages', $update_data, "id='{$id}'");
			if (isset($data['manage_layout'])) {
				$redirect_url = "index.php?module=pages/pages&action=editpage&id={$id}&open_layout=1";
				//flash_message("Page saved successfully", 'success');
				admin_redirect($redirect_url);
			}
			flash_message($lang->sprintf($lang->pages_object_saved, htmlspecialchars_uni($data['title'])), 'success');
			admin_redirect("index.php?module=pages/pages&action=editpage&id={$id}");

			break;

		case "savelayout":
			//die(print_r($data));
			$return_url = "index.php?module=pages/pages&action=editpage&id=$id";
			$blocks = isset($data['blocks']) && is_array($data['blocks'])	? $data['blocks']: array();
			$zones = isset($data['zones']) && is_array($data['zones'])? $data['zones']: array();
			$title_modes = isset($data['title_modes']) && is_array($data['title_modes']) ? array_values($data['title_modes']) : array();
			$blocks = array_values($blocks);
			$zones = array_values($zones);
			if ($id < 1 || !$db->table_exists('pages_layout')) {
				flash_message($lang->pages_invalid_layout_page, 'error');
				admin_redirect($return_url);
			}
			if (!$db->fetch_field($db->simple_select('pages_pages', 'id', "id='{$id}'"),'id')) {
				flash_message($lang->pages_pages_invalidid, 'error');
				admin_redirect($return_url);
			}
			if (count($blocks) !== count($zones) || count($blocks) !== count($title_modes)){
				flash_message($lang->pages_layout_corrupt, 'error');
				admin_redirect($return_url);
			}
			$valid_zones = array(0, 1, 2, 3);
			foreach ($zones as $zone) {
				if (filter_var($zone, FILTER_VALIDATE_INT) === false || !in_array((int) $zone, $valid_zones, true)) {
					flash_message($lang->pages_layout_invalid_zone, 'error');
					admin_redirect($return_url);
				}
			}
			foreach ($title_modes as $mode){
				if (filter_var($mode, FILTER_VALIDATE_INT) === false || !in_array((int)$mode, array(-1, 0, 1), true)){
					flash_message($lang->pages_layout_invalid_title_mode, 'error');
					admin_redirect($return_url);
				}
			}

			$query = $db->simple_select('pages_blocks', 'id');
			$valid_blocks = array_map('intval',	array_column(home_fetch_all($query), 'id'));
			foreach ($blocks as $block) {
				if (filter_var($block, FILTER_VALIDATE_INT) === false || !in_array((int) $block, $valid_blocks, true)) {
					flash_message($lang->pages_layout_invalid_block, 'error');
					admin_redirect($return_url);
				}
			}
			$assignments = array();
			foreach ($blocks as $key => $block) {
				$assignment = (int) $block . ':' . (int) $zones[$key];
				if (in_array($assignment, $assignments, true)) {
					flash_message($lang->pages_layout_duplicate_block, 'error');
					admin_redirect($return_url);
				}
				$assignments[] = $assignment;
			}
			// Delete existing layout and insert submitted assignments here.
			$db->write_query("BEGIN"); // start db transaction
			$db->delete_query('pages_layout', "page_id='{$id}'"); // remove all data
			$display_order = array(0, 0, 0, 0);
			$inserted_layout = array();
			foreach ($blocks as $key => $block) {
				$zone = (int) $zones[$key];
				$insert_data = array(
					'page_id' => $id,
					'block_id' => (int) $block,
					'zone' => $zone,
					'display_order' => $display_order[$zone],
					'title_mode' => (int)$title_modes[$key]
				);
				$db->insert_query('pages_layout', $insert_data);
				unset($insert_data['page_id']);
				$inserted_layout[] = $insert_data;
				$display_order[$zone]++;
			}
			$query = $db->simple_select('pages_layout', 'block_id, zone, display_order, title_mode', "page_id='{$id}'", array('order_by' => 'zone, display_order'));

			$saved_layout = home_fetch_all($query);
			$normalize_layout = function($row) {
				return array(
					'block_id' => (int) $row['block_id'],
					'zone' => (int) $row['zone'],
					'display_order' => (int) $row['display_order'],
					'title_mode' => (int)$row['title_mode']
				);
			};
			$saved_layout = array_map($normalize_layout, $saved_layout);

			$compare_layout = function($a, $b) {
				return [$a['zone'], $a['display_order']] <=> [$b['zone'], $b['display_order']];
			};
			usort($inserted_layout, $compare_layout);

		if ($saved_layout !== $inserted_layout) {
			$db->write_query("ROLLBACK");
			flash_message($lang->pages_layout_verify_failed, 'error');
			admin_redirect($return_url);
		}
		$db->write_query("COMMIT");
			flash_message($lang->pages_layout_saved, 'success');
			admin_redirect($return_url);
			break;
		case "newblock":
			$return_url = "index.php?module=pages/blocks";

			$title = isset($data['title']) ? trim($data['title']) : '';
			$name = isset($data['name']) ? trim($data['name']) : '';
			if ($title === '' || $name === '') {
				flash_message($lang->pages_require_block_title_name, 'error');
				admin_redirect("index.php?module=pages/blocks&action=addblock");
			}
			if (!$db->table_exists('pages_blocks')) {
				flash_message($lang->pages_missing_table, 'error');
				admin_redirect($return_url);
			}
			$name_sql = $db->escape_string($name);
			$query = $db->simple_select('pages_blocks', 'name', "name='{$name_sql}'");
			$dup = $db->fetch_field($query, 'name');
			if (!empty($dup)) {
				flash_message($lang->sprintf($lang->pages_duplicate_block_name, htmlspecialchars_uni($dup)), 'error');
				admin_redirect("index.php?module=pages/blocks&action=addblock");
			}
			$insert_data = array(
				'name' => $db->escape_string($name),
				'title' => $db->escape_string($title),
				'show_title' => isset($data['show_title']) ? (int) $data['show_title'] : 0,
				'content' => $db->escape_string($data['content']),
				'block' => $db->escape_string($data['block']),
				'enabled' => isset($data['enabled']) ? (int) $data['enabled'] : 0,
				'php_enabled' => isset($data['php_enabled']) ? (int) $data['php_enabled'] : 0,
				'visible' => $db->escape_string($visible)
			);
			$db->insert_query('pages_blocks', $insert_data);
			$id = (int) $db->insert_id();
			if ($id < 1) {
				flash_message($lang->pages_create_block_failed, 'error');
				admin_redirect("index.php?module=pages/blocks&action=addblock");
			}
			flash_message($lang->sprintf($lang->pages_object_saved, htmlspecialchars_uni($title)), 'success');
			$redirect_url = "index.php?module=pages/blocks&action=editblock&id={$id}";
			admin_redirect($redirect_url);
			break;
		case "editblock":
			$return_url = "index.php?module=pages/blocks";
			if ($id < 1) {
				flash_message($lang->pages_blocks_invalidid, 'error');
				admin_redirect("index.php?module=pages/blocks");
			}

			if (!$db->table_exists('pages_blocks')) {
				flash_message($lang->pages_missing_table, 'error');
				admin_redirect($return_url);
			}
			$title = isset($data['title']) ? trim($data['title']) : '';

			if ($title === '') {
				flash_message($lang->pages_require_block_title, 'error');
				admin_redirect("index.php?module=pages/blocks&action=editblock&id={$id}");
			}

			$query = $db->simple_select('pages_blocks', 'id', "id='{$id}'");
			if (!$db->fetch_field($query, 'id')) {
				flash_message($lang->pages_blocks_not_found, 'error');
				admin_redirect("index.php?module=pages/blocks");
			}
			$update_data = array(
				'title' => $db->escape_string($title),
				'show_title' => isset($data['show_title']) ? (int) $data['show_title'] : 0,
				'content' => $db->escape_string($data['content'] ?? ''),
				'block' => $db->escape_string($data['block'] ?? ''),
				'enabled' => isset($data['enabled']) ? (int) $data['enabled'] : 0,
				'php_enabled' => isset($data['php_enabled']) ? (int) $data['php_enabled'] : 0,
				'visible' => $db->escape_string($visible)
			);
			$db->update_query('pages_blocks', $update_data, "id='{$id}'");
			flash_message($lang->sprintf($lang->pages_object_saved, htmlspecialchars_uni($title)), 'success');
			admin_redirect("index.php?module=pages/blocks&action=editblock&id={$id}");
			break;

		default:
	}
}

function home_fetch_all($query) {
	global $db;
	$rows = array();
	while ($row = $db->fetch_array($query)) {
		$rows[] = $row;
	}

	return $rows;
}

function home_load_codemirror() {
	global $page;
	static $loaded = false;
	if ($loaded) {
		return;
	}
	$loaded = true;

	$codemirror = '
		<link href="./jscripts/codemirror/lib/codemirror.css" rel="stylesheet">
		<link href="./jscripts/codemirror/theme/mybb.css?ver=1804" rel="stylesheet">

		<script src="./jscripts/codemirror/lib/codemirror.js"></script>
		<script src="./jscripts/codemirror/mode/xml/xml.js"></script>
		<script src="./jscripts/codemirror/mode/javascript/javascript.js"></script>
		<script src="./jscripts/codemirror/mode/css/css.js"></script>
		<script src="./jscripts/codemirror/mode/htmlmixed/htmlmixed.js"></script>
		<script src="./jscripts/codemirror/mode/clike/clike.js"></script>
		<script src="./jscripts/codemirror/mode/php/php.js"></script>

		<link href="./jscripts/codemirror/addon/dialog/dialog-mybb.css" rel="stylesheet">
		<script src="./jscripts/codemirror/addon/dialog/dialog.js"></script>
		<script src="./jscripts/codemirror/addon/search/searchcursor.js"></script>
		<script src="./jscripts/codemirror/addon/search/search.js?ver=1808"></script>
		<script src="./jscripts/codemirror/addon/fold/foldcode.js"></script>
		<script src="./jscripts/codemirror/addon/fold/xml-fold.js"></script>
		<script src="./jscripts/codemirror/addon/edit/matchbrackets.js"></script>
		<script src="./jscripts/codemirror/addon/edit/matchtags.js"></script>
		<script src="./jscripts/codemirror/addon/edit/closetag.js"></script>
		<script src="./jscripts/codemirror/addon/fold/foldgutter.js"></script>

		<link href="./jscripts/codemirror/addon/fold/foldgutter.css" rel="stylesheet">
	';
	if (empty($page->extra_header)) {
		$page->extra_header = $codemirror;
	} else {
		$page->extra_header .= $codemirror;
	}

}

// The page editor and AJAX layout editor use the same language strings.
function home_layout_language_js(): string {
	global $lang;

	$strings = array(
		'zones' => array($lang->pages_blocks_zonetop, $lang->pages_blocks_zoneleft, $lang->pages_blocks_zoneright, $lang->pages_blocks_zonebottom),
		'no_blocks' => $lang->pages_layout_no_blocks,
		'load_error' => $lang->pages_layout_load_error,
		'select_zone' => $lang->pages_layout_zone_first
	);

	return '<script>window.sitePagesLang = '.json_encode($strings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE).';</script>';
}

// Return an HTML-safe onclick handler for MyBB's confirmation prompt.
function home_delete_prompt(string $title, string $message, string $action): string {
	global $lang;

	// MyBB.prompt substitutes text into HTML with JavaScript String.replace().
	$escape = static fn(string $value): string => str_replace(array('$', '_'), array('&#36;', '&#95;'), htmlspecialchars_uni($value));
	$prompt = json_encode(array($escape($title), $escape($message)), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
	$buttons = json_encode(array(array('title' => $escape($lang->pages_pages_yes), 'value' => true), array('title' => $escape($lang->pages_pages_no), 'value' => false)), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
	$action = json_encode($action, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

	return htmlspecialchars_uni("var objectForm = this.form; MyBB.prompt($prompt, {buttons:$buttons, submit:function(e,v){if(v === true){objectForm.elements['action'].value=$action;objectForm.submit();}}}); return false;");
}

function home_generate_code_text_area($form, $name, $value, $options = array()){
	return preg_replace('/&#([0-9]+);/', '&amp;#$1;', $form->generate_text_area($name, $value, $options));
}