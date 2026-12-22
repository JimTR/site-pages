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

$query = $db->simple_select('pages_settings', '*', "name!='home_disable'", array('order_by' => 'disporder, id', 'order_dir' => 'ASC'));

$settings = home_fetch_all($query);
$db->free_result($query);

$form = new Form('index.php?module=pages/settings', 'post');
$form_container = new FormContainer($lang->pages_settings);

foreach ($settings as $setting){
	$name = "settings[{$setting['id']}]";
	$value = $setting['value'];

	switch ($setting['optionscode']){
		case 'text':
			$field = $form->generate_text_box($name, $value);
			break;

		case 'yesno':
			$field = $form->generate_yes_no_radio($name, $value);
			break;

		default:
			$field = 'Unsupported setting type';
			break;
	}
	if ($mybb->request_method === 'post'){
		home_module_require_post('index.php?module=pages/settings');
		home_save_settings($settings, $mybb->get_input('settings', MyBB::INPUT_ARRAY));
	}
	$form_container->output_row(htmlspecialchars_uni($setting['title']), htmlspecialchars_uni(strip_tags($setting['description'])), $field);
}

$form_container->end();
$buttons = array($form->generate_submit_button($lang->pages_settings_update));
$form->output_submit_wrapper($buttons);
$form->end();
$page->output_footer();

function home_save_settings(array $settings, array $submitted): void {
	global $db, $lang;

	$return_url = 'index.php?module=pages/settings';
	$changes = array();
	$allowed = array();

	foreach ($settings as $setting){
		if ($setting['name'] === 'home_disable'){
			continue;
		}

		$type = $setting['optionscode'];

		if (!in_array($type, array('text', 'yesno'), true)){
			continue;
		}

		$id = (int)$setting['id'];
		$allowed[$id] = true;

		if (!array_key_exists($id, $submitted) || !is_string($submitted[$id])){
			flash_message('Invalid or missing setting value.', 'error');
			admin_redirect($return_url);
		}

		$value = $submitted[$id];

		if ($type === 'yesno' && !in_array($value, array('0', '1'), true)){
			flash_message('Invalid Yes/No setting value.', 'error');
			admin_redirect($return_url);
		}

		if ($value !== (string)$setting['value']){
			$changes[$id] = $value;
		}
	}

	if (array_diff_key($submitted, $allowed)){
		flash_message('Unrecognised setting submitted.', 'error');
		admin_redirect($return_url);
	}

	// All submitted settings have now been validated.
	if (!empty($changes)){
		$db->write_query('BEGIN');

		foreach ($changes as $id => $value){
			$data = array(
				'value' => $db->escape_string($value)
			);

			if ($db->update_query('pages_settings', $data, "id='{$id}' AND name!='home_disable'") === false){
				$db->write_query('ROLLBACK');
				flash_message('Unable to save Site Pages settings.', 'error');
				admin_redirect($return_url);
			}
		}

		$db->write_query('COMMIT');
	}

	home_get_settings(true);

	flash_message($lang->pages_settings_updated, 'success');
	admin_redirect($return_url);
}
