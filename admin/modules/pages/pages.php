<?php
// Disallow direct access to this file.
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')){
	die('Direct initialization of this file is not allowed.');
}

require_once __DIR__.'/functions.php';

$sub_tabs = home_module_init();

$action = $mybb->get_input('action');
$do = $mybb->get_input('do');
$id = $mybb->get_input('id', MyBB::INPUT_INT);
$return_url = 'index.php?module=pages/pages';

switch ($action){
	case '':
		$plugins->run_hooks('admin_pages_info_start');
		home_view_tab_pages_list($sub_tabs);
		break;

	case 'addpage':
	case 'editpage':
		if ($action === 'addpage'){
			$id = 0;
		}
		elseif ($id < 1){
			flash_message($lang->pages_pages_invalidid, 'error');
			admin_redirect($return_url);
		}

		if ($mybb->request_method === 'post'){
			home_module_require_post($return_url);
			$expected = $action === 'addpage' ? 'newpage' : 'savepage';
			if ($do !== $expected){
				flash_message($lang->pages_invalid_page_action, 'error');
				admin_redirect($return_url);
			}
			home_save_object($mybb->input);
		}

		if (home_action_page_form($id) === false){
			flash_message($lang->pages_pages_invalidid, 'error');
			admin_redirect($return_url);
		}
		break;

	case 'enablepage':
	case 'disablepage':
		home_module_require_post($return_url);
		home_action_set_status('pages_pages', $action === 'enablepage' ? 1 : 0, 'pages');
		break;

	case 'deletepage':
		home_module_require_post($return_url);
		home_action_delete_object('pages_pages', 'pages');
		break;

	case 'layout':
		home_module_require_post($return_url);
		if ($do === 'savelayout'){
			home_save_object($mybb->input);
		}
		elseif ($do !== ''){
			admin_redirect($return_url);
		}
		require_once __DIR__.'/layout.php';
		home_page_layout_modal();
		exit;

	default:
		admin_redirect($return_url);
}

function home_view_tab_pages_list($sub_tabs) {
	global $page, $db, $lang, $cache, $mybb, $templates;

	$page->extra_header = '<link rel="stylesheet" href="modules/pages/sitepages.css" />';
	$js_templates = array();

	foreach (array('modal', 'modal_button') as $template) {
		eval('$js_templates[$template] = "'.$templates->get($template, 1, 0).'";');
	}

	$page->extra_header .= "
<script type=\"text/javascript\">
var templates = {
	modal: ".json_encode($js_templates['modal']).",
	modal_button: ".json_encode($js_templates['modal_button'])."
};
</script>";
	$page->add_breadcrumb_item($lang->pages_page_management, "");
	$page->output_header($lang->pages_page_management);
	$page->output_nav_tabs($sub_tabs, 'pages');

	$table = new Table();
	$table->construct_header($lang->pages_pages_title, array('width' => '35%'));
	$table->construct_header($lang->pages_pages_name, array('width' => '20%'));
	$table->construct_header($lang->pages_pages_isenabled, array('width' => '15%'));
	$table->construct_header($lang->pages_pages_visible_s, array('width' => '15%'));
	$table->construct_header($lang->pages_pages_options, array('width' => '15%'));

	$query = $db->simple_select("pages_pages", "id, title, name, enabled, visible, is_default", "", array('order_by' => 'is_default DESC, title ASC, id ASC'));
	if ($db->num_rows($query) == 0) {
		$table->construct_cell($lang->pages_pages_nopages, array('colspan' => 5));
		$table->construct_row();
	}
	else {
		$has_default = false;
		$groupscache = $cache->read("usergroups");
		while ($mypage = $db->fetch_array($query)) {
			$is_default = ((int)$mypage['is_default'] === 1);
			if ($is_default) {
				$has_default = true;
				$default_indicator = " <em class='red'>*</em>";
			}
			else {
				$default_indicator = "";
			}
			$title = "<a href=\"index.php?module=pages/pages&amp;action=editpage&amp;id=".(int)$mypage['id']."\">" . htmlspecialchars_uni($mypage['title']) . "</a>" . $default_indicator;
			$title .= "<div style='padding-top:1%'><a href='{$mybb->settings['bburl']}/home.php?page={$mypage['name']}' target='_blank'>{$lang->pages_pages_viewpage}</a> {$mybb->settings['bburl']}/home.php?page={$mypage['name']}</div>";
			$enabled = ($mypage['enabled'] == "1") ? "<span class='green'>".$lang->pages_pages_yes."</span>" : "<span class='red'>".$lang->pages_pages_no."</span>";
			$delete_prompt = home_delete_prompt($lang->pages_delete_page_title, $lang->sprintf($lang->pages_delete_page_confirm, $mypage['title']), 'deletepage');
			$buttons = "<form method=\"post\" action=\"index.php?module=pages/pages\">";
			$buttons .= "<input type=\"hidden\" name=\"my_post_key\" value=\"" . $mybb->post_code . "\">";
			$buttons .= "<input type=\"hidden\" name=\"id\" value=\"" . (int)$mypage['id'] . "\">";
			$buttons .= "<input type=\"hidden\" name=\"action\" id=\"page_action\" value=\"\">";
			if ($mypage['enabled'] == "1") {
				$buttons .= "<button class='popup_button button-disable' type=\"submit\" onclick=\"this.form.elements['action'].value='disablepage';\">{$lang->pages_disable}</button>";
			}
			else {
				$buttons .= "<button class='popup_button button-enable' type=\"submit\" onclick=\"this.form.elements['action'].value='enablepage';\">{$lang->pages_enable}</button>";
			}
			$buttons .= "<button class='popup_button button-delete' type=\"button\" onclick=\"{$delete_prompt}\">";
			$buttons .= "{$lang->pages_delete}</button>";
			$buttons .= "</form>";
			$groups_array = explode(",", $mypage['visible']);
			$valid_groups = array();
			foreach ($groups_array as $usergroup_id) {
				$usergroup_id = (int)$usergroup_id;
				if (isset($groupscache[$usergroup_id])) {
					$valid_groups[] = $groupscache[$usergroup_id]['title'];
				}
			}
			if (count($valid_groups) > 0) {
				$groups_select = "<select class=\"text_input\">";
				$groups_select .= "<option selected>".$lang->sprintf($lang->pages_groups_count, count($valid_groups))."</option>";
				foreach ($valid_groups as $group_title) {
					$groups_select .= "<option>" . htmlspecialchars_uni($group_title) . "</option>";
				}
				$groups_select .= "</select>";
			}
			else {
				$groups_select = "<span class='red'>{$lang->pages_groups_none}</span>";
			}


			// Build page row
			$table->construct_cell($title);
			$table->construct_cell(htmlspecialchars_uni($mypage['name'])); // do we need the internal name here ?
			$table->construct_cell($enabled);
			$table->construct_cell($groups_select);
			$table->construct_cell($buttons);
			$table->construct_row();
		}
	}
	$table->output($lang->pages_page_management);
	echo  " <em class='red' style='padding-left:10px;'>*</em> &nbsp;{$lang->pages_default_indicator}";
	$page->output_footer();
}

function home_action_page_form(int $id = 0){
	global $db, $mybb, $page, $lang, $sub_tabs;
	 $page->extra_header = '<link rel="stylesheet" href="modules/pages/sitepages.css" />';
	$page->extra_header .= home_layout_language_js();
	 $page->extra_header .= '<script type="text/javascript" src="modules/pages/sitepages.js"></script>';
	 home_load_codemirror();
	$is_new = ($id < 1);

	if ($is_new) {
		$page_data = array(
			'id'          => 0,
			'title'       => '',
			'name'        => '',
			'content'     => '',
			'php'         => '',
			'enabled'     => 1,
			'php_enabled' => 0,
			'show_blocks' => 0,
			'visible'     => '1,2,3,4,5,6,7',
			'is_default'  => 0,
			'left_width' => 0,
			'right_width' => 0
		);
		$do = 'newpage';
		$button_text = $lang->pages_add_page;
		$page_title = $lang->pages_add_page;
	}
	else {
		$id = (int) $id;
		$query = $db->simple_select('pages_pages', '*', "id='{$id}'");
		$page_data = $db->fetch_array($query);

		if (!$page_data) {
			return false;
		}
		$do = 'savepage';
		$button_text = $lang->pages_save_page;
		$page_title = $lang->pages_pages_edit ." - {$page_data['title']}";
	}

	$action = $is_new ? 'addpage' : 'editpage';
	// Build the form using the page data
	$enabled_yes = ($page_data['enabled'] == 1);
	$enabled_no = !$enabled_yes;
	$php_yes = ($page_data['php_enabled'] == 1);
	$php_no = !$php_yes;
	$default_yes = ($page_data['is_default'] == 1);
	$default_no = !$default_yes;
	$query = $db->simple_select('usergroups', 'gid, title');
	$usergroup_rows = home_fetch_all($query);
	foreach ($usergroup_rows as $usergroup) {
		$usergroups[$usergroup['gid']] = $usergroup['title'];
	}
	//die(print_r($usergroups));
	$visible = trim((string) $page_data['visible']);
	if ($visible !== '') {
		$visible = array_map('intval', explode(',', $visible));
	}
	else {
		$visible = array();
	}
	$visible_field = '
		<div class="group-dropdown" id="visible_dropdown">
		<button type="button" class="group-dropdown-toggle"
			onclick="toggleGroupDropdown()">
			'.htmlspecialchars_uni($lang->pages_select_usergroups).' &#9662;
		</button>
		<div class="group-dropdown-content" id="visible_options">';

	foreach ($usergroups as $gid=>$usergroup) {
		$gid = (int) $gid;
		$title = $usergroup;
		$checked = in_array($gid, $visible, true) ? ' checked' : '';
		$visible_field .= '
			<label>
				<input type="checkbox" name="visible[]"
				value="'.$gid.'"'.$checked.'>
				'.htmlspecialchars_uni($title).'
			</label>';
	}
	$visible_field .= ' </div></div>';
	$width_options = array(
		'style' => 'width:60px;',
		'min' => 0,
		'max' => 1000,
		'step' => 5
	);
	$page->add_breadcrumb_item($page_title);
	$page->output_header($lang->pages_pages_edit);
	$page->output_nav_tabs($sub_tabs, 'pages');
	$form = new Form("index.php?module=pages/pages&action={$action}", "post");
	echo $form->generate_hidden_field('my_post_key', $mybb->post_code);
	echo $form->generate_hidden_field('return_url',$_SERVER['QUERY_STRING']);
	echo $form->generate_hidden_field('do',$do);
	echo  $form->generate_hidden_field('id',$id); // this will be 0 on add
	$form_container = new FormContainer($page_title);
	$title_field = "<div class='label'>{$lang->pages_pages_title} <em class='red'>*</em></div><div class='control'>" . $form->generate_text_box('title', $page_data['title'], array('id' => 'title', 'style'=>'width:90%;')) . "</div>";
	$slug_field = '';
	if ($is_new){
		$slug_field = "<div style='float:left;width:20%'><span class='label'>{$lang->pages_pages_name} <em class='red'>*</em></span><div class='control'>".$form->generate_text_box('name', $page_data['name'], array('id' => 'name', 'style'=>'width:60%;'))."</div></div>";
	}
	$enabled_field = "<span class='label-option'>{$lang->pages_pages_isenabled}</span><div class='control-option'>" . $form->generate_radio_button('enabled', '1', $lang->pages_pages_yes, array('checked' => $enabled_yes)) . "" . $form->generate_radio_button('enabled', '0', $lang->pages_pages_no, array('checked' => $enabled_no)) . "</div>";
	$default_field = "<span class='label-option'>{$lang->pages_default}</span><div class='control-option'>" . $form->generate_radio_button('is_default', '1', $lang->pages_pages_yes, array('checked' => $default_yes)) . "" . $form->generate_radio_button('is_default', '0', $lang->pages_pages_no, array('checked' => $default_no)) . "</div>";
	$left_width = "<span style='float:left;padding-left:5%;font-weight:bold;'>{$lang->pages_left_block}</span><div style='float:left;margin-top:-1%;padding-left:2%;'>".$form->generate_numeric_field('left_width', (int)$page_data['left_width'],$width_options)."</div>";
	$right_width = "<span style='float:left;padding-left:5%;font-weight:bold;'>{$lang->pages_right_block}</span><div style='float:left;margin-top:-1%;padding-left:2%;'>".$form->generate_numeric_field('right_width', (int)$page_data['right_width'],$width_options)."</div>";
	$php_enabled_field = $form->generate_radio_button('php_enabled', '1', $lang->pages_pages_yes, array('checked' => $php_yes));
	$php_enabled_field .= $form->generate_radio_button('php_enabled', '0', $lang->pages_pages_no, array('checked' => $php_no));
	$form_container->output_row("", "", "<div style='float:left;width:20%'>$title_field</div>$slug_field<div style='float:left;width:15%'>$enabled_field</div><div style='float:left;width:15%'>$default_field</div><div style='float:left;width:15%'>$visible_field</div>", '');
	$form_container->output_row("","","<div style='float:left;font-weight:bold;'>{$lang->pages_block_widths}</div><div style='float:left;width:50%;'>$left_width $right_width<span style='padding-left:4%;'>{$lang->pages_block_widths_desc}</span></div>");
	$html_content = "<div style='width:50%;float:left;box-sizing:border-box;padding-right:8px;'><b>{$lang->pages_html_markup}</b><div style='font-weight:normal; font-size: 11px; color:#555; padding-bottom:4px;'>{$lang->pages_html_markup_desc}</div>" . home_generate_code_text_area($form,'content', $page_data['content'], array('id' => 'page_html', 'style' => 'width: 90%; height: 250px;'))."</div>";
	$php_field =  "<div style='width:50%;float:left;box-sizing:border-box;padding-right:8px;'><b>{$lang->pages_php_enabled}</b>$php_enabled_field<div style='font-weight:normal; font-size: 11px; color:#555; padding-bottom:4px;'>{$lang->pages_php_desc}</div>".home_generate_code_text_area($form, 'php', $page_data['php'], array('id' => 'page_php','style' => 'width: 90%; height: 250px;'))."</div>";
	$form_container->output_row("","","$html_content $php_field");
	$form_container->end();
	$layout_button = "<button type='submit' class='button' name='manage_layout' value='1'>{$lang->pages_manage_layout}</button>";
	$buttons[] = $layout_button;
	$buttons[] = $form->generate_submit_button($button_text);
	$form->output_submit_wrapper($buttons);
	$form->end();
	echo '<div id="page_layout_modal" class="modal-container" style="display:none;">
				<div class="modal-content">
					<!-- AJAX content goes here -->
				</div>
			</div>';
	if ((int) $mybb->get_input('open_layout') === 1) {
		echo "<script>
			jQuery(function($) {
				home_page_layout({$id});
			});
		</script>";
	}
	 $page->output_footer();
}
