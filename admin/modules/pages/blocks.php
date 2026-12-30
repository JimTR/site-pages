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
$return_url = 'index.php?module=pages/blocks';

switch ($action){
	case '':
		$plugins->run_hooks('admin_pages_info_start');
		home_view_tab_blocks_list($sub_tabs);
		break;

	case 'addblock':
	case 'editblock':
		if ($action === 'addblock'){
			$id = 0;
		}
		elseif ($id < 1){
			flash_message($lang->pages_blocks_invalidid, 'error');
			admin_redirect($return_url);
		}

		if ($mybb->request_method === 'post'){
			home_module_require_post($return_url);
			$expected = $action === 'addblock' ? 'newblock' : 'editblock';
			if ($do !== $expected){
				flash_message($lang->pages_invalid_block_action, 'error');
				admin_redirect($return_url);
			}
			home_save_object($mybb->input);
		}

		home_action_block_form($id);
		break;

	case 'enableblock':
	case 'disableblock':
		home_module_require_post($return_url);
		home_action_set_status('pages_blocks', $action === 'enableblock' ? 1 : 0, 'blocks');
		break;

	case 'deleteblock':
		home_module_require_post($return_url);
		home_action_delete_object('pages_blocks', 'blocks');
		break;

	default:
		admin_redirect($return_url);
}

function home_view_tab_blocks_list($sub_tabs) {
	global $page, $db, $lang, $cache, $mybb, $plugins, $templates;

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
	$page->add_breadcrumb_item($lang->pages_block_management, "");
	$page->output_header($lang->pages_block_management);
	$page->output_nav_tabs($sub_tabs, 'blocks');

	$plugins->run_hooks("admin_pages_blocks_start");

	$table = new Table();
	$table->construct_header($lang->pages_blocks_title, array('width' => '25%'));
	$table->construct_header($lang->pages_blocks_enabled_in, array('width' => '25%'));
	$table->construct_header($lang->pages_blocks_enabled, array('width' => '10%'));
	$table->construct_header($lang->pages_blocks_visible_s, array('width' => '20%'));
	$table->construct_header($lang->pages_blocks_options, array('width' => '20%'));

	// Fetch all blocks.
	$query = $db->simple_select('pages_blocks', 'id, title, enabled, visible', '', array('order_by' => 'title', 'order_dir' => 'ASC'));

	$blocks = home_fetch_all($query);

	if (empty($blocks)) {
		$table->construct_cell($lang->pages_blocks_noblock, array('colspan' => 5));
		$table->construct_row();
	} else {
		// Build a list of pages using each block.
		$used_on = array();

		$sql = "
			SELECT DISTINCT l.block_id, p.id, p.title
			FROM " . TABLE_PREFIX . "pages_layout l
			INNER JOIN " . TABLE_PREFIX . "pages_pages p ON p.id = l.page_id
			ORDER BY p.title ASC
		";
		$query = $db->query($sql);

		$page_rows = home_fetch_all($query);

		foreach ($page_rows as $page_row) {
			$block_id = (int)$page_row['block_id'];
			$page_id = (int)$page_row['id'];
			$page_title = htmlspecialchars_uni($page_row['title']);

			$used_on[$block_id][] = "<a href=\"index.php?module=pages/pages&amp;action=editpage&amp;id={$page_id}\">{$page_title}</a>";
		}

		// Read usergroups once for the visibility display.
		$groupscache = $cache->read("usergroups");

		foreach ($blocks as $block) {
			$block_id = (int)$block['id'];
			$block_title = htmlspecialchars_uni($block['title']);

			// Block title links to the edit form.
			$title = "<a href=\"index.php?module=pages/blocks&amp;action=editblock&amp;id={$block_id}\">{$block_title}</a>";

			// Show pages using this block.
			if (!empty($used_on[$block_id])) {
				$used_pages = implode(', ', $used_on[$block_id]);
			} else {
				$used_pages = "<em>{$lang->pages_blocks_unused}</em>";
			}

			// Enabled status.
			$enabled = ((int)$block['enabled'] === 1);

			if ($enabled) {
				$status = "<span class='green'>{$lang->pages_pages_yes}</span>";
				$action = 'disableblock';
				$action_label = $lang->pages_disable;
				$button_class = 'button-disable';
			} else {
				$status = "<span class='red'>{$lang->pages_pages_no}</span>";
				$action = 'enableblock';
				$action_label = $lang->pages_enable;
				$button_class = 'button-enable';
			}

			// Build visibility display.
			$groups_array = explode(',', $block['visible']);
			$valid_groups = array();

			foreach ($groups_array as $usergroup_id) {
				$usergroup_id = (int)$usergroup_id;

				if (isset($groupscache[$usergroup_id])) {
					$valid_groups[] = $groupscache[$usergroup_id]['title'];
				}
			}

			if (!empty($valid_groups)) {
				$groups_select = "<select class=\"text_input\">";
				$groups_select .= "<option selected>".$lang->sprintf($lang->pages_groups_count, count($valid_groups))."</option>";

				foreach ($valid_groups as $group_title) {
					$groups_select .= "<option>" . htmlspecialchars_uni($group_title) . "</option>";
				}

				$groups_select .= "</select>";
			} else {
				$groups_select = "<span class='red'>{$lang->pages_groups_none}</span>";
			}

			// Build action controls.
			$buttons = "<form method=\"post\" action=\"index.php?module=pages/blocks\">";
			$buttons .= "<input type=\"hidden\" name=\"my_post_key\" value=\"{$mybb->post_code}\">";
			$buttons .= "<input type=\"hidden\" name=\"id\" value=\"{$block_id}\">";
			$buttons .= "<input type=\"hidden\" name=\"action\" value=\"\">";

			$buttons .= "<button class=\"popup_button {$button_class}\" type=\"submit\" onclick=\"this.form.elements['action'].value='{$action}';\">{$action_label}</button>";

			$delete_prompt = home_delete_prompt($lang->pages_delete_block_title, $lang->pages_delete_block_confirm, 'deleteblock');
			$buttons .= "<button class=\"popup_button button-delete\" type=\"button\" onclick=\"{$delete_prompt}\">{$lang->pages_delete}</button>";

			$buttons .= "</form>";

			// Build block row.
			$table->construct_cell($title);
			$table->construct_cell($used_pages);
			$table->construct_cell($status);
			$table->construct_cell($groups_select);
			$table->construct_cell($buttons);
			$table->construct_row();
		}
	}

	$table->output($lang->pages_block_management);

	$page->output_footer();
}

function home_action_block_form(int $id = 0) {
	global $db, $mybb, $page, $lang, $sub_tabs, $plugins;
	$page->extra_header = '<link rel="stylesheet" href="modules/pages/sitepages.css" />';
	$page->extra_header .= '<script type="text/javascript" src="modules/pages/sitepages.js"></script>';
	home_load_codemirror();
	$is_new = ($id < 1); // ready for combined form
	if ($is_new) {
		$block_data = array(
			'name' => '',
			'title' => '',
			'show_title' => 1,
			'content' => '',
			'block' => '',
			'enabled' => 0,
			'php_enabled' => 0,
			'visible' => '2,3,4,5,6'
		);

	}
	else {
		$query = $db->simple_select('pages_blocks', '*', "id='{$id}'");
		$block_data = $db->fetch_array($query);
		if (!$block_data) {
			flash_message($lang->pages_blocks_invalidid, 'error');
			admin_redirect("index.php?module=pages/blocks");
		}

}



	$query = $db->simple_select('usergroups', 'gid, title');
	$usergroup_rows = home_fetch_all($query);
	$usergroups = array();
	foreach ($usergroup_rows as $usergroup) {
		$usergroups[$usergroup['gid']] = $usergroup['title'];
	}
	$blockenabled_no = array();
	$blockenabled_yes = array();
	$titleenabled_no = array();
	$titleenabled_yes = array();
	$php_yes = ($block_data['php_enabled'] == 1);
	$php_no = !$php_yes;
	if ($block_data['enabled'] == "0") {
		$blockenabled_no['checked'] = true;
	}
	else {
		$blockenabled_yes['checked'] = true;
	}
	if($block_data['show_title'] == "0"){
		$titleenabled_no['checked'] = true;
	}
	else {
		$titleenabled_yes['checked'] = true;
	}
	$visible = $block_data['visible'];

	if (!is_array($visible)) {
		$visible = explode(',', $visible);
	}
	$visible = array_filter(array_map('intval', $visible));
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
	// find blocks in pages
	$sql = "
		SELECT DISTINCT p.id, p.title
		FROM ".TABLE_PREFIX."pages_pages p
		INNER JOIN ".TABLE_PREFIX."pages_layout l
		ON l.page_id = p.id
		WHERE l.block_id = '{$id}'
		ORDER BY p.title";
	$query = $db->query($sql);
	$pages = home_fetch_all($query);
	if (count($pages) > 0) {
		$page_select = "<b>{$lang->pages_blocks_enabled_in}</b>&nbsp;&nbsp;<select class='text_input' id='page_select'>";
		$page_select .= "<option selected>{$lang->pages_select_page}</option>";

		foreach ($pages as $row) {
			$page_select .= '<option value="'.(int) $row['id'].'">'
				.htmlspecialchars_uni($row['title']).'</option>';
		}
		$page_select .= '</select>';
	}
	else {
		$page_select = "<div class='block-field-offset'>{$lang->pages_block_currently_unused}</div>";
	}
	$do = $is_new ? 'newblock' : 'editblock';
	$form_action = $is_new ? 'addblock' : 'editblock';
	$plugins->run_hooks("admin_pages_blocks_$do"); // hook needs to run after we have valid data
	home_load_codemirror();
	$heading_key = $is_new ? 'pages_blocks_addblock' : 'pages_blocks_editblock';
	//echo "$heading_key";
	$heading = $lang->$heading_key;
	//die($heading);
	$page->add_breadcrumb_item($heading);
	$page->output_header($heading);
	$page->output_nav_tabs($sub_tabs, 'blocks');
	$form = new Form("index.php?module=pages/blocks&action={$form_action}", "post");
	$name = "<span style='padding-right:7%;'><b>{$lang->pages_block_name}</b></span>";
	$name .= $is_new ? $form->generate_text_box('name', $block_data['name'], array('id' => 'name','class' => 'name-input')) : htmlspecialchars_uni($block_data['name']);
	$html_content = "<div style='width:50%;float:left;box-sizing:border-box;padding-right:8px;'><b>{$lang->pages_block_html_markup}</b><div style='font-weight:normal; font-size: 11px; color:#555; padding-bottom:4px;'>{$lang->pages_block_html_markup_desc}</div>" . home_generate_code_text_area($form, 'content', $block_data['content'], array('id' => 'page_html', 'style' => 'width: 90%; height: 250px;'))."</div>";
	$php_enabled_field = $form->generate_radio_button('php_enabled', '1', $lang->pages_pages_yes, array('checked' => $php_yes));
	$php_enabled_field .= $form->generate_radio_button('php_enabled', '0', $lang->pages_pages_no, array('checked' => $php_no));
	$php_field =  "<div style='width:50%;float:left;box-sizing:border-box;padding-right:8px;'><b>{$lang->pages_php_enabled}</b>$php_enabled_field<div style='font-weight:normal; font-size: 11px; color:#555; padding-bottom:4px;'>{$lang->pages_php_desc}</div>".home_generate_code_text_area($form, 'block', $block_data['block'], array('id' => 'page_php','style' => 'width: 90%; height: 250px;'))."</div>";
	echo $form->generate_hidden_field('my_post_key', $mybb->post_code);
	echo $form->generate_hidden_field('return_url',$_SERVER['QUERY_STRING']);
	echo $form->generate_hidden_field('do',$do);
	echo  $form->generate_hidden_field('id',$id); // this will be 0 on add
	$form_container = new FormContainer($heading); // conditional
	$title = "<span><b>{$lang->pages_blocks_title}</b> <em class='red'>*</em></span><span style='padding-left:10px'>".$form->generate_text_box('title', $block_data['title'], array('id' => 'title','style' => 'width:fit-content;'), 'title')."</span>";
	$enabled = "<span><b>{$lang->pages_blocks_enabled}</b></span><span style='padding-left:10px'>". $form->generate_radio_button('enabled', '1', $lang->pages_pages_yes, $blockenabled_yes)."&nbsp;&nbsp;&nbsp;&nbsp;".$form->generate_radio_button('enabled', '0', $lang->pages_pages_no, $blockenabled_no)."</span>";
	$title_enabled = "<span><b>{$lang->pages_title_enabled}</b></span><span style='padding-left:10px'>". $form->generate_radio_button('show_title', '1', $lang->pages_pages_yes, $titleenabled_yes)."&nbsp;&nbsp;&nbsp;&nbsp;".$form->generate_radio_button('show_title', '0', $lang->pages_pages_no, $titleenabled_no)."</span>";
	
	$row ="<div class='block-form-details'>
	<div class='block-field'>
		$title
	</div>";
	if($do == "newblock"){
		$row .="<div class='block-field' >
		$name
		</div>";
	}

	$row.= "<div class='block-field'>
		$page_select
	</div>

	<div class='block-field block-field-offset'>
		$enabled
	</div>

	<div class='block-field block-field-offset'>
		$title_enabled
	</div>

	<div class='block-field'>
	   $visible_field
	</div>
</div>";
	//$form_container->output_row("", "", "<div style='float:left;width:15%'>$title</div><div style='float:left;width:15%'>$name</div><div style='float:left;width:10%'><div style='float:left;width:10%'> $page_select</div><div style='float:left;width:15%;padding-top:7px;'>$enabled</div><div style='float:left;width:15%;padding-top:7px;'>$title_enabled</div><div style='float:left;padding-left:2%;'>$visible_field</div> ", '');
	$form_container->output_row("","",$row,'');
	$form_container->output_row("","","$html_content $php_field");
	$form_container->end();
	//$reset_url = "index.php?module=portal/blocks&amp;action=reset&amp;id={$block_data['id']}"; // needs changing
	$buttons[] = $form->generate_submit_button($is_new ? $lang->pages_blocks_addblock : $lang->pages_save_block); // conditional
	//$buttons[] = "<a href=\"{$reset_url}\" title='reset the current block to default'><input type=\"button\" class='submit_button' value=\"Reset Block Code \" /></a>"; // don't think we need this
	$form->output_submit_wrapper($buttons);
	$form->end();


	$page->output_footer();
	exit;
}
