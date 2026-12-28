<?php
// Disallow direct access to this file.
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')){
	die('Direct initialization of this file is not allowed.');
}

require_once __DIR__.'/functions.php';

$sub_tabs = home_module_init();

// The settings UI will be implemented separately, after testing the new routing.
$page->add_breadcrumb_item($lang->pages_settings, '');
$page->extra_header .= '<link rel="stylesheet" href="modules/pages/sitepages.css" />';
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
	$lines = explode("\n", $setting['optionscode']);
	$type = trim(array_shift($lines));
	$options = array();
	foreach ($lines as $line){
		$parts = explode('=', $line, 2);
		if (count($parts) !== 2){
			continue;
		}

		$key = trim($parts[0]);
		$val = trim($parts[1]);

		if (in_array($key, array('min', 'max', 'step'), true)){
			if (is_numeric($val) || ($key === 'step' && $val === 'any')){
			$options[$key] = $val;
			}
		}	
	}
	switch ($type){
		case 'text':
			$field = $form->generate_text_box($name, $value);
			break;

		case 'yesno':
			$field = $form->generate_yes_no_radio($name, $value);
			break;
		case 'numeric':
			$options['class'] = 'sp-setting-numeric';
			$field = $form->generate_numeric_field($name, $value, $options);
			break;
			
		default:
			$field = $lang->pages_setting_unsupported;
			break;
	}
	if ($mybb->request_method === 'post'){
		home_module_require_post('index.php?module=pages/settings');
		home_save_settings($settings, $mybb->get_input('settings', MyBB::INPUT_ARRAY));
	}
	$title_key = 'pages_setting_'.$setting['name'].'_title';
	$description_key = 'pages_setting_'.$setting['name'].'_description';
	$title = $lang->$title_key ?? $setting['title'];
	$description = $lang->$description_key ?? $setting['description'];
	$form_container->output_row(htmlspecialchars_uni($title), htmlspecialchars_uni(strip_tags($description)), $field);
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
		$field = home_parse_setting_options($setting);
				
		if (!in_array($field['type'], array('text', 'yesno', 'numeric'), true)){
			continue;
		}
		
		$id = (int)$setting['id'];
		$allowed[$id] = true;

		if (!array_key_exists($id, $submitted) || !is_string($submitted[$id])){
			flash_message($lang->pages_setting_missing_value, 'error');
			admin_redirect($return_url);
		}

		$value = $submitted[$id];
		
		if ($field['type'] === 'yesno' && !in_array($value, array('0', '1'), true)){
			flash_message($lang->pages_setting_invalid_yesno, 'error');
			admin_redirect($return_url);
		}
		if ($field['type'] === 'numeric'){
			if (!is_numeric($value) || !is_finite((float)$value)){
				flash_message($lang->pages_setting_invalid_numeric, 'error');
				admin_redirect($return_url);
			}

		$number = (float)$value;

			if (
				(isset($field['options']['min']) && $number < (float)$field['options']['min']) ||
				(isset($field['options']['max']) && $number > (float)$field['options']['max'])
			){
				flash_message($lang->pages_setting_numeric_range, 'error');
				admin_redirect($return_url);
			}
		}
		if ($value !== (string)$setting['value']){
			$changes[$id] = $value;
		}
	}

	if (array_diff_key($submitted, $allowed)){
		flash_message($lang->pages_setting_unrecognised, 'error');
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
				flash_message($lang->pages_setting_save_failed, 'error');
				admin_redirect($return_url);
			}
		}

		$db->write_query('COMMIT');
	}

	home_get_settings(true);

	flash_message($lang->pages_settings_updated, 'success');
	admin_redirect($return_url);
}

function home_parse_setting_options($setting){
	$lines = explode("\n", $setting['optionscode']);
	$type = trim(explode("\n", $setting['optionscode'], 2)[0]);
	$options = array();
	foreach ($lines as $line){
		$parts = explode('=', $line, 2);
		if (count($parts) !== 2){
			continue;
		}

		$key = trim($parts[0]);
		$val = trim($parts[1]);

		if (in_array($key, array('min', 'max', 'step'), true)){
			if (is_numeric($val) || ($key === 'step' && $val === 'any')){
			$options[$key] = $val;
			}
		}	
	}
	 
	$setting_return['type'] = $type;
	$setting_return['options'] = $options;
	return $setting_return;
}