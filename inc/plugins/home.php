<?php
/*
 * home.php
 * 
 * Copyright 2026 Jim Richardson <jim@phporyx.co.uk>
 * 
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 * 
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * 
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston,
 * MA 02110-1301, USA.
 * 
 * 
 */

/*
 * SECTION INDEX
 *
 * 01 - INITIALISATION
 * 02 - PLUGIN LIFECYCLE
 * 03 - RESOURCE MANAGEMENT
 * 04 - UPDATE MANAGEMENT
 * 05 - DATABASE SCHEMA MANAGEMENT
 * 06 - MIGRATION MANAGEMENT
 * 07 - INSTALLATION INTEGRITY
 * 08 - SETTINGS MANAGEMENT
 * 09 - MYBB TOOLBOX
 * 10 - ACP INTEGRATION
 * 11 - FRONTEND AND ENDPOINT INTEGRATION
 * 12 - GENERAL UTILITIES
 */

/***********************************************************************
 *
 * 01 - INITIALISATION
 *
 * Constants, direct access guard and hook registration.
 *
 ***********************************************************************/
 ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
define('HOME_MIN_PHP', '8.3.0');
define('HOME_PHP_SUPPORTED', version_compare(
	PHP_VERSION,
	HOME_MIN_PHP,
	'>='
));
define('HOME_DISABLED', 1);
define('HOME_DAMAGED', 2);
if (HOME_PHP_SUPPORTED) {
	define('HOME_DB', $GLOBALS['db']);
	define('HOME_MYBB', $GLOBALS['mybb']);
	define('HOME_LANG', $GLOBALS['lang']);
	define('HOME_CACHE', $GLOBALS['cache']);
}
//error_reporting(E_ALL);
if(!defined("IN_MYBB")){die("You Cannot Access This File Directly. Please Make Sure IN_MYBB Is Defined.");}
$GLOBALS['home_codename'] = basename(__FILE__, '.php');
$calling_hook = pathinfo($_SERVER['SCRIPT_NAME'], PATHINFO_FILENAME)."_end";
if(defined("IN_ADMINCP")){
	$plugins->add_hook("admin_config_settings_change_commit", "home_reload");
	$plugins->add_hook("admin_config_plugins_plugin_list","home_update_check");
	$plugins->add_hook("admin_config_plugins_begin", "home_update", 10);
	$plugins->add_hook("admin_config_plugins_begin", "home_load_acp_assets", 20);
}
$plugins->add_hook("build_friendly_wol_location_end", "home_online_activity");
$plugins->add_hook($calling_hook, 'home_mangle_nav');

/***********************************************************************
 *
 * 02 - PLUGIN LIFECYCLE
 *
 * Plugin information, installation, activation and removal.
 *
 ***********************************************************************/

/*
 * 
 * name: home_info
 * purpose: return plugin information to mybb
 * @param none
 * @return array
 * 
 */
function home_info() {
	global $lang, $home_codename;
	//$codename = str_replace('.php', '', basename(__FILE__));
	return array(
		"name"			=> HOME_LANG->pages_plugin,
		"description"	=> "Build pages around a mybb forum",
		"website"		=> "https://phporyx.co.uk",
		"author"			=> 'JimR',
		"authorsite"	=> "https://community.mybb.com/user-37677.html",
		"version"		=> '1.06.2',
		"guid" 			=> '',
		"codename"	=> $home_codename,
		"compatibility" => '18*'
	);

}

/*
 * 
 * name: home_install
 * purpose: install plugin data into the database
 * @param none
 * @return none
 * 
 */
function home_install($data = array(), $current_data = array()){
	try {
		$db_type = rtrim(HOME_DB->type, 'i');
		if (!in_array($db_type, array('mysql', 'pgsql', 'sqlite'), true)){
			throw new RuntimeException("Site Pages: Unsupported database driver: {$db_type}");
		}

		$install = empty($data) && empty($current_data);

		if ($install){
			$data = home_load_resources();
		}
		elseif (empty($data) || empty($current_data)){
			throw new RuntimeException('Site Pages: Invalid resource data for installation or update.');
		}

		$required_sections = home_required_sections();
		$required_sections['settings'] = array('name', 'title', 'description', 'optionscode', 'value', 'disporder');
		home_validate_resources($data, $required_sections);

		$json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
		$plugin_info = home_info();

		if ($install){
			// Fresh installation only: create tables and populate default data.
			home_install_tables($data['tables']);
			home_install_blocks($data['blocks']);
			home_install_pages($data['pages']);
			home_install_layouts($data['layouts']);
			home_install_settings($data['settings']);
			rebuild_settings();

			$migration_status = array(
				'000' => array(
					'status' => 'installed',
					'dateline' => TIME_NOW,
					'version' => $plugin_info['version']
				)
			);
		}
		else {
			// Upgrades must not recreate sample pages, blocks or layouts.
			$migration_status = home_upgrade_installation($data, $current_data);
		}

		// Shared by fresh installations and upgrades.
		home_install_templates($data['templates']);
		home_install_css($data['css']);

		// Record resources only after all installation or upgrade work succeeds.
		home_store_resource_snapshot($json, $plugin_info['version'], $migration_status);
	}
	catch (Throwable $e){
		flash_message($e->getMessage(), 'error');
		admin_redirect('index.php?module=config-plugins');
		return;
	}
}

function home_upgrade_installation(array $data, array $current_data): array {
	// New tables must be handled by a migration, not by the fresh installer.
	// Until migration-led table creation and verification are implemented, stop
	// before applying any changes or recording an unsupported resource snapshot.
	$new_tables = array_diff_key($data['tables'], $current_data['tables']);
	if (!empty($new_tables)){
		$names = implode(', ', array_column($new_tables, 'name'));
		throw new RuntimeException("Site Pages: Migration-led table creation is not implemented yet: {$names}");
	}

	foreach ($current_data['tables'] as $key => $table){
		if (!isset($data['tables'][$key]) || $data['tables'][$key]['name'] !== $table['name']){
			throw new RuntimeException("Site Pages: Table removal or renaming requires a migration: {$table['name']}");
		}
	}

	home_validate_required_tables($data['tables'], $current_data['tables']);

	// Check unsupported changes before modifying the database.
	foreach (array('blocks', 'pages', 'layouts') as $section){
		if ($data[$section] !== $current_data[$section]){
			throw new RuntimeException("Site Pages: Sample resource updates are not implemented yet: {$section}");
		}
	}

	if (!isset($current_data['settings']) || !is_array($current_data['settings'])){
		throw new RuntimeException('Site Pages: Missing or invalid installed settings definitions.');
	}

	$old_settings = $current_data['settings'];
	$new_settings = $data['settings'];
	$settings_changed = ($old_settings !== $new_settings);
	unset($old_settings['home_disable'], $new_settings['home_disable']);

	if ($old_settings !== $new_settings){
		throw new RuntimeException('Site Pages: Settings updates are not implemented yet.');
	}

	if ($settings_changed && !isset($data['settings']['home_disable'])){
		throw new RuntimeException('Site Pages: Missing control setting definition.');
	}

	foreach ($data as $section => $resources){
		if (!array_key_exists($section, $current_data)){
			home_debug("New section: {$section}");
		}
		elseif ($current_data[$section] !== $resources){
			home_debug("Modified section: {$section}");
		}
		else {
			home_debug("Unchanged section: {$section}");
		}
	}

	$migration = home_load_migration_status();
	home_load_migrations();

	// Retain the existing schema updater for changes to previously installed
	// tables until the migration system takes over schema changes.
	if ($data['tables'] !== $current_data['tables']){
		home_update_tables($data['tables'], $current_data['tables']);
	}

	if ($settings_changed){
		home_install_settings(array($data['settings']['home_disable']));
		rebuild_settings();
	}

	return \SitePages\Migrations\migrate_control($migration['id'], $migration['status']);
}

function home_install_tables(array $tables){
	foreach ($tables as $table){
		if (!HOME_DB->table_exists($table['name'])){
			home_create_table($table);
		}
	}
}

function home_install_blocks(array $blocks){
	foreach ($blocks as $block){
		$name = HOME_DB->escape_string($block['name']);
		$insert_data = array(
			'name' => $name,
			'title' => HOME_DB->escape_string($block['title']),
			'show_title' => (int)$block['show_title'],
			'content' => HOME_DB->escape_string($block['content']),
			'block' => HOME_DB->escape_string($block['block']),
			'enabled' => (int)$block['enabled'],
			'visible' => HOME_DB->escape_string($block['visible'])
		);

		home_save_record(array('table' => 'pages_blocks', 'key' => 'id', 'where' => "name='{$name}'", 'data' => $insert_data));
	}
}

function home_install_pages(array $pages){
	foreach ($pages as $page){
		$name = HOME_DB->escape_string($page['name']);
		$insert_data = array(
			'name' => $name,
			'title' => HOME_DB->escape_string($page['title']),
			'content' => HOME_DB->escape_string($page['content']),
			'php' => HOME_DB->escape_string($page['php']),
			'enabled' => (int)$page['enabled'],
			'php_enabled' => (int)$page['php_enabled'],
			'show_blocks' => (int)$page['show_blocks'],
			'visible' => HOME_DB->escape_string($page['visible']),
			'is_default' => (int)$page['is_default']
		);

		home_save_record(array('table' => 'pages_pages', 'key' => 'id', 'where' => "name='{$name}'", 'data' => $insert_data));
	}
}

function home_install_layouts(array $layouts){
	foreach ($layouts as $layout){
		$page = HOME_DB->escape_string($layout['page']);
		$page_id = home_find_record_id('pages_pages', 'id', "name='{$page}'");

		if (!$page_id){
			throw new RuntimeException("Site Pages: Layout references a page that does not exist: {$page}");
		}

		$block = HOME_DB->escape_string($layout['block']);
		$block_id = home_find_record_id('pages_blocks', 'id', "name='{$block}'");

		if (!$block_id){
			throw new RuntimeException("Site Pages: Layout references a block that does not exist: {$block}");
		}

		$zone = (int)$layout['zone'];
		$insert_data = array(
			'page_id' => $page_id,
			'block_id' => $block_id,
			'zone' => $zone,
			'display_order' => (int)$layout['display_order']
		);

		home_save_record(array('table' => 'pages_layout', 'key' => 'id', 'where' => "page_id='{$page_id}' AND block_id='{$block_id}' AND zone='{$zone}'", 'data' => $insert_data));
	}
}

function home_install_templates(array $templates){
	$template_group = array(
		'prefix' => 'sitepages',
		'title' => 'Site Pages',
		'isdefault' => 1
	);

	home_save_record(array('table' => 'templategroups', 'key' => 'gid', 'where' => "prefix='sitepages'", 'data' => $template_group, 'update' => true));

	foreach ($templates as $template){
		$title = HOME_DB->escape_string($template['name']);
		$insert_data = array(
			'title' => $title,
			'template' => HOME_DB->escape_string($template['content']),
			'sid' => -2,
			'version' => '',
			'dateline' => TIME_NOW
		);

		home_save_record(array('table' => 'templates', 'key' => 'tid', 'where' => "title='{$title}' AND sid='-2'", 'data' => $insert_data, 'update' => true));
	}
}

function home_install_css(array $stylesheets){
	global $db, $mybb;

	require_once MYBB_ROOT . $mybb->config['admin_dir'] . '/inc/functions_themes.php';

	$tid = 1; // Master Style.
	foreach ($stylesheets as $css){
		$name = HOME_DB->escape_string($css['name']);
		$cachefile = str_replace('/', '', $css['name']);
		$insert_data = array(
			'tid' => $tid,
			'name' => $name,
			'attachedto' => '',
			'stylesheet' => HOME_DB->escape_string($css['content']),
			'cachefile' => HOME_DB->escape_string($cachefile),
			'lastmodified' => TIME_NOW
		);

		$sid = home_save_record(array('table' => 'themestylesheets', 'key' => 'sid', 'where' => "tid='{$tid}' AND name='{$name}'", 'data' => $insert_data, 'update' => true));

		if (!cache_stylesheet($tid, $cachefile, $css['content'])){
			HOME_DB->update_query('themestylesheets', array('cachefile' => "css.php?stylesheet={$sid}"), "sid='{$sid}'");
		}
	}

	update_theme_stylesheet_list($tid);
}

function home_store_resource_snapshot(string $json, string $version, array $migration_status){
	$migration_json = json_encode((object)$migration_status, JSON_THROW_ON_ERROR);
	$checksum = hash('sha256', $json);
	$insert_data = array(
		'data' => HOME_DB->escape_string($json),
		'checksum' => HOME_DB->escape_string($checksum),
		'version' => HOME_DB->escape_string($version),
		'dateline' => TIME_NOW,
		'active' => 1,
		'migrations' => HOME_DB->escape_string($migration_json)
	);

	HOME_DB->update_query('pages_resources', array('active' => 0), "active='1'");
	HOME_DB->insert_query('pages_resources', $insert_data);
}

function home_is_installed(){
	global $page;
		
	if (!home_has_installation()){
		return false;
	}
	
	home_recover_control_setting();
		
	$errors = array();

	if (!HOME_DB->table_exists('pages_resources')){
		$errors['missing_tables'][] = 'pages_resources';
	}
	else {
		try {
			$current_data = home_load_resources(false);
			$errors = home_check_integrity($current_data);
		}
		catch (Throwable $e){
			$errors['resource_errors'][] = $e->getMessage();
		}
	}

	if (!empty($errors)){
		$state = home_set_damage_state(true);

		if (empty(HOME_MYBB->input['action'])){
			home_install_failure($errors, $state);
			$page->output_alert('Site Pages: Installation integrity check failed. Please resolve the reported problems.');
		}
	}
	else {
		home_set_damage_state(false);
	}

	return true;
}
function home_activate(){
	try {
		$data = home_load_resources();

		if (!isset($data['settings']) || !is_array($data['settings'])){
			throw new RuntimeException('Site Pages: Missing or invalid settings resource section.');
		}
	}
	catch (Throwable $e){
		flash_message($e->getMessage(), 'error');
		admin_redirect('index.php?module=config-plugins');
		return;
	}

	$gid = home_create_settings_group();
	foreach ($data['settings'] as $setting){
		if ($setting['name'] === 'home_disable'){
			continue;
		}
		$name = HOME_DB->escape_string($setting['name']);
		HOME_DB->update_query('settings', array('gid' => $gid), "name='{$name}'");
	}

	// Enable the plugin.
	$state = (int)(HOME_MYBB->settings['home_disable'] ?? 0);
	$state &= ~HOME_DISABLED;
	HOME_DB->update_query('settings', array('value' => $state), "name='home_disable'");

	rebuild_settings();
}


function home_deactivate() {
	if (!empty(HOME_MYBB->input['uninstall'])) {
		return;
	}
	home_load_acp_assets();
	$state = (int)(HOME_MYBB->settings['home_disable'] ?? 0);
	$state |= HOME_DISABLED;
	HOME_DB->update_query('settings', array('value' => $state), "name='home_disable'");
	HOME_DB->delete_query('settinggroups', "name='home'");
	rebuild_settings();

}

function home_uninstall() {
	global $mybb, $db, $lang,$page;
	if ($mybb->request_method != 'post') {
		$page->output_confirm_action(
			'index.php?module=config-plugins&action=deactivate&uninstall=1&plugin=home',
			$lang->home_uninstall_message,
			$lang->home_uninstall
		);
	}
	if (isset($mybb->input['no'])) {
		admin_redirect('index.php?module=config-plugins');
	}

	// Verify the form submission.
	if (!verify_post_check($mybb->get_input('my_post_key'))) {
		flash_message("Security validation failed. Please try again.", 'error');
		admin_redirect('index.php?module=config-plugins');
		return;
	}

	// Load resource definitions.

	try {
		$data = home_load_resources();
		$required_sections = array('tables', 'templates', 'css');
		foreach ($required_sections as $section) {
			if (!isset($data[$section]) || !is_array($data[$section])) {
				throw new RuntimeException(
					"Site Pages: Missing or invalid resource section: {$section}"
				);
			}
		}
	} catch (Throwable $e) {
		flash_message($e->getMessage(), 'error');
		admin_redirect('index.php?module=config-plugins');
		return;
	}
	require_once MYBB_ROOT . $mybb->config['admin_dir'] . '/inc/functions_themes.php';
		
	// Remove CSS stylesheets.
	foreach ($data['css'] as $css) {

		if (empty($css['name'])) {
			continue;
		}

		$name = $db->escape_string($css['name']);

		$query = $db->simple_select(
			'themestylesheets',
			'sid, tid, cachefile',
			"tid='1' AND name='{$name}'"
		);

		while ($stylesheet = $db->fetch_array($query)) {

			$sid = (int) $stylesheet['sid'];
			$tid = (int) $stylesheet['tid'];
			$cachefile = $stylesheet['cachefile'];

			// Remove cached stylesheet.
			if ($cachefile && strpos($cachefile, '?') === false) {
				@unlink(MYBB_ROOT . "cache/themes/{$tid}_{$cachefile}");
			}

			// Remove stylesheet database entry.
			$db->delete_query('themestylesheets', "sid='{$sid}'");
		}
	}

	// Refresh Master Style and child theme stylesheet lists.
	update_theme_stylesheet_list(1);

	// Remove plugin-owned database tables.
	home_close_cursors();
	foreach ($data['tables'] as $table) {
		if (!empty($table['name']) && $db->table_exists($table['name'])) {
			$db->drop_table($table['name']);
		}
	}

	// Remove Site Pages templates.
	$db->delete_query('templates', "title LIKE 'sitepages_%'");

	// Remove Site Pages template group.
	$db->delete_query('templategroups', "prefix='sitepages'");

	// Remove plugin settings.
	$db->delete_query('settings', "name LIKE 'home!_%' ESCAPE '!'");

	// Remove plugin setting group.
	$db->delete_query('settinggroups', "name='home'");
	rebuild_settings();
	$admin_dir = rtrim(MYBB_ADMIN_DIR, '/\\') . DIRECTORY_SEPARATOR;
	$root_dir = rtrim(MYBB_ROOT, '/\\') . DIRECTORY_SEPARATOR;

	$module_path = $admin_dir . 'modules' . DIRECTORY_SEPARATOR . 'pages';
	$resource_path = $root_dir . 'inc' . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . 'home';

	error_log("Site Pages: MYBB_ROOT = " . MYBB_ROOT);
	error_log("Site Pages: MYBB_ADMIN_DIR = " . MYBB_ADMIN_DIR);
	error_log("Site Pages: Module path = " . $module_path);
	error_log("Site Pages: Module directory exists = " . (is_dir($module_path) ? 'YES' : 'NO'));
	error_log("Site Pages: Resource path = " . $resource_path);
	error_log("Site Pages: Resource directory exists = " . (is_dir($resource_path) ? 'YES' : 'NO'));

	//$module_result = home_recursive_rmdir($module_path);
	//$resource_result = home_recursive_rmdir($resource_path);

	error_log("Site Pages: Module deletion result = " . var_export($module_result, true));
	error_log("Site Pages: Resource deletion result = " . var_export($resource_result, true));
	// Remove main plugin file.
	//@unlink("{$root_dir}inc/plugins/home.php");
}



/***********************************************************************
 *
 * 03 - RESOURCE MANAGEMENT
 *
 * Resource loading and definition validation.
 *
 ***********************************************************************/

function home_load_resources($allow_fallback = true){
	global $db;

	$path = __DIR__ . '/home/install.dta';

	// Check for database resource storage.
	if ($db->table_exists('pages_resources')) {
		$query = $db->simple_select(
			'pages_resources',
			'data, checksum',
			"active='1'"
		);
		if ($db->num_rows($query) > 1){
			$db->free_result($query);
			throw new RuntimeException('Site Pages: Multiple active database resource snapshots detected.');
		}
		$record = $db->fetch_array($query);
		$db->free_result($query);
		if ($record) {
			// Verify the stored data.
			$checksum = hash('sha256', $record['data']);
			

			if (!hash_equals($record['checksum'], $checksum)) {
				throw new RuntimeException(
					'Site Pages: Database resource data failed checksum validation.'
				);
			}

			$data = json_decode($record['data'], true);

			if (!is_array($data) || empty($data)) {
				throw new RuntimeException(
					'Site Pages: Database resource data is invalid or empty. read'
				);
			}
			
			home_validate_resources($data, home_required_sections());
			return $data;
		}
	}
	if (!$allow_fallback){
		throw new RuntimeException("Site Pages: No active database resource snapshot could be loaded.");
	}
	
	
	// No database record exists; load the original resource file.
	if (!is_file($path) || !is_readable($path)) {
		throw new RuntimeException(
			"Site Pages: Data file missing or unreadable: {$path}"
		);
	}

	$data = include $path;

	if (!is_array($data) || empty($data)) {
		throw new RuntimeException(
			'Site Pages: Resource data is invalid or empty.fallback'
		);
	}

	return $data;
}

function home_load_file_resources() {
	$path = __DIR__ . '/home/install.dta';

	if (!is_file($path) || !is_readable($path)) {
		throw new RuntimeException(
			'Site Pages: Data file missing or unreadable.'
		);
	}

	$data = include $path;

	if (!is_array($data) || empty($data)) {
		throw new RuntimeException(
			'Site Pages: Resource data is invalid or empty.'
		);
	}

	return $data;
}
function home_required_sections(){
	// Existing required sections array returned here.
	 return array(
			'tables' => array('name', 'mysql', 'pgsql', 'sqlite'),
			'templates' => array('name', 'content'),
			'css' => array('name', 'content'),
			'blocks' => array('name', 'title', 'show_title', 'content', 'block'),
			'pages' => array('name', 'title', 'content', 'php', 'enabled', 'php_enabled', 'show_blocks', 'visible', 'is_default'),
			'layouts' => array('page', 'block', 'zone', 'display_order')
		);
}

function home_validate_resources($data, $required_sections) {
	
	if (!is_array($data) || empty($data)) {
		throw new RuntimeException(
			'Site Pages: Resource data is invalid or empty.'
		);
	}

	foreach ($required_sections as $section => $required_fields) {

		if (!isset($data[$section]) || !is_array($data[$section])) {
			throw new RuntimeException(
				"Site Pages: Missing or invalid resource section: {$section}"
			);
		}
		if ($section === 'tables' && empty($data[$section])){
			throw new RuntimeException('Site Pages: Resource table definitions are empty.');
		}

		foreach ($data[$section] as $key => $resource) {

			if (!is_array($resource)) {
				throw new RuntimeException(
					"Site Pages: Invalid resource entry in {$section}: {$key}"
				);
			}

			// Validate required fields.
			foreach ($required_fields as $field) {

				if (!array_key_exists($field, $resource)) {
					throw new RuntimeException(
						"Site Pages: Missing field '{$field}' in {$section}: {$key}"
					);
				}

				if ($section === 'tables' && in_array($field, array('mysql', 'pgsql', 'sqlite'), true)) {
					$schema = $resource[$field];

					if (!is_array($schema) ||
						!isset($schema['fields'], $schema['keys'], $schema['options']) ||
						!is_array($schema['fields']) || empty($schema['fields']) ||
						!is_array($schema['keys']) || !is_string($schema['options'])) {
						throw new RuntimeException(
							"Site Pages: Invalid schema for table {$key} ({$field})"
						);
					}

					foreach ($schema['fields'] as $column => $definition) {
						if (!is_string($column) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $column) ||
							!is_string($definition) || trim($definition) === '') {
							throw new RuntimeException(
								"Site Pages: Invalid column definition for table {$key} ({$field})"
							);
						}
					}

					foreach ($schema['keys'] as $definition) {
						if (!is_string($definition) || trim($definition) === '') {
							throw new RuntimeException(
								"Site Pages: Invalid key definition for table {$key} ({$field})"
							);
						}
					}
					continue;
				}

				if (!is_string($resource[$field]) &&
					!is_int($resource[$field])) {
					throw new RuntimeException(
						"Site Pages: Invalid field '{$field}' in {$section}: {$key}"
					);
				}
			}

			// Validate optional database indexes.
			if ($section === 'tables' && isset($resource['indexes'])) {

				if (!is_array($resource['indexes'])) {
					throw new RuntimeException(
						"Site Pages: Invalid indexes definition for table: {$key}"
					);
				}

				foreach ($resource['indexes'] as $engine => $indexes) {

					if (!in_array($engine, array('mysql', 'pgsql', 'sqlite'), true) ||
						!is_array($indexes)) {
						throw new RuntimeException(
							"Site Pages: Invalid index definition for table: {$key}"
						);
					}

					foreach ($indexes as $index_sql) {

						if (!is_string($index_sql) || trim($index_sql) === '') {
							throw new RuntimeException(
								"Site Pages: Invalid index SQL for table: {$key}"
							);
						}
					}
				}
			}
		}
	}
	home_validate_required_table_definitions($data['tables']);
	return true;
}

function home_validate_required_table_definitions(array $tables){
	$required_tables = array(
		'resources' => 'pages_resources',
		'pages' => 'pages_pages',
		'blocks' => 'pages_blocks',
		'layout' => 'pages_layout'
	);

	foreach ($required_tables as $key => $name){
		if (!isset($tables[$key])){
			throw new RuntimeException("Site Pages: Missing required table definition: {$name}");
		}

		if (($tables[$key]['name'] ?? '') !== $name){
			throw new RuntimeException("Site Pages: Incorrect table name for resource: {$key}");
		}
	}
	$table_names = array();

	foreach ($tables as $key => $table){
		$name = $table['name'];

		if (!is_string($name) || !preg_match('/^pages_[a-z0-9_]+$/D', $name)){
			throw new RuntimeException("Site Pages: Invalid table name for resource: {$key}");
		}

		if (isset($table_names[$name])){
			throw new RuntimeException("Site Pages: Duplicate table name: {$name}");
		}

		$table_names[$name] = true;
	}
}


/***********************************************************************
 *
 * 04 - UPDATE MANAGEMENT
 *
 * Update detection and execution.
 *
 ***********************************************************************/

function home_update_check() {
	global $db, $page;
	//HOME_DB->update_query('settings', array('value' => HOME_DAMAGED), "name='home_disable'");
	//rebuild_settings();
	$current_info = home_info();
	$current_version = $current_info['version'];

	if (!$db->table_exists('pages_resources')) {
		return;
	}

	$query = $db->simple_select(
		'pages_resources',
		'version',
		"active='1'"
	);

	if ($db->num_rows($query) == 0) {
		return;
	}

	$record = $db->fetch_array($query);
	$working_version = $record['version'];

	if ($working_version !== $current_version) {
		error_log('Site Pages: version mismatch detected');
		$page->output_alert(
			"Site Pages Plugin version differs from the installed resources. <a href='index.php?module=config-plugins&action=update_home'>Click here to update</a>"
		);
	}
}

function home_update() {
	global $db, $mybb;
	if ($mybb->get_input('action') != 'update_home') {
		return;
	}
	try {
		$current_data = home_load_resources();
		$new_data = home_load_file_resources();

		home_install($new_data, $current_data);
	}
	catch (Throwable $e) {
		flash_message($e->getMessage(), 'error');
		admin_redirect('index.php?module=config-plugins');
		return;
	}

	flash_message('Site Pages successfully Updated', 'success');
	admin_redirect('index.php?module=config-plugins');
}


/***********************************************************************
 *
 * 05 - DATABASE SCHEMA MANAGEMENT
 *
 * Site Pages schema comparison, validation and application.
 *
 ***********************************************************************/

function home_update_tables($section, $current_section){
	$db_type = rtrim(HOME_DB->type, "i");
	
	$changes = array();
	
	foreach ($section as $key => $table){
		if (!HOME_DB->table_exists($table['name'])){
			continue;
		}

		$table_data = $table[$db_type];
		$current_data = $current_section[$key][$db_type];
		$new_indexes = $table['indexes'][$db_type] ?? array();
		$current_indexes = $current_section[$key]['indexes'][$db_type] ?? array();
		$new_keys = $table_data['keys'];
		$current_keys = $current_data['keys'];
		$new_options = $table_data['options'];
		$current_options = $current_data['options'];
		if ($table['name'] === 'pages_blocks'){
			home_debug("Database type: {$db_type}");
			home_debug("Current title: ".$current_data['fields']['title']);
			home_debug("Proposed title: ".$table_data['fields']['title']);
		}
		if ($table_data === $current_data && $new_indexes === $current_indexes){
			continue;
		}
		home_validate_column_changes($table['name'],	$current_data['fields'],	$table_data['fields']);
		home_debug("Modified table: {$table['name']}");
		$added = array_diff_key(
			$table_data['fields'],
			$current_data['fields']
		);

		$removed = array_diff_key(
			$current_data['fields'],
			$table_data['fields']
		);

		$modified = array_diff_assoc(
			array_intersect_key(
				$table_data['fields'],
				$current_data['fields']
			),
			$current_data['fields']
		);
		
		$added_indexes = array_diff($new_indexes, $current_indexes);
		$removed_indexes = array_diff($current_indexes, $new_indexes);
		$added_keys = array_diff($new_keys, $current_keys);
		$removed_keys = array_diff($current_keys, $new_keys);
		$options_changed = ($new_options !== $current_options);	
		$changes[$table['name']] = array(
			'added' => $added,
			'removed' => $removed,
			'modified' => $modified,
			'added_indexes' => $added_indexes,
			'removed_indexes' => $removed_indexes,
			'added_keys' => $added_keys,
			'removed_keys' => $removed_keys,
			'options_changed' => $options_changed,
			'table_data' => $table_data,
			'indexes' => $new_indexes
		);
	}
	home_debug($changes);
	home_validate_table_changes($changes);
	home_apply_table_changes($changes);
	// no return required
}

function home_validate_table_changes($changes){
	switch (HOME_DB->type){
		case "mysql":
		case "mysqli":
			$key_pattern = '/^UNIQUE\s+KEY\s+`([^`]+)`\s*\(/i';
			break;

		case "pgsql":
			$key_pattern = '/^CONSTRAINT\s+(\w+)\s+UNIQUE\s*\(/i';
			break;

		case "sqlite":
			$key_pattern = '/^UNIQUE\s*\(/i';
			break;

		default:
			throw new RuntimeException(
				"Unsupported database type"
			);
	}

	foreach ($changes as $table => $change){
		// No primary key changes
		if (isset($change['removed']['id']) ||
			isset($change['modified']['id'])){
			throw new RuntimeException(
				"Changes to the primary key column in {$table} are not supported"
			);
		}

		$changed_keys = array_merge(
			$change['added_keys'],
			$change['removed_keys']
		);
		$changed_fields = array_merge(
			$change['added'],
			$change['modified']
		);
		foreach ($changed_keys as $key){
			if (preg_match('/\bPRIMARY\s+KEY\b/i', $key)){
				throw new RuntimeException(
					"Primary key changes in {$table} are not supported"
				);
			}
			if (!preg_match($key_pattern, $key)){
				throw new RuntimeException(
					"Unsupported key definition in {$table}: {$key}"
				);
			}
		}
		foreach ($changed_fields as $field => $definition){
			if (preg_match('/\bPRIMARY\s+KEY\b/i', $definition)){
				throw new RuntimeException(
					"Primary key definition changes in {$table}.{$field} are not supported"
				);
			}
		}
		// No table option changes
		if ($change['options_changed']){
			throw new RuntimeException(
				"Table option changes in {$table} are not supported"
			);
		}
	}
}
function home_validate_column_changes($table, $current_fields, $new_fields){
	// Validate column definition changes
	home_debug("entering  home_validate_column_changes {$table}");
	$protected_keywords = array(
		'UNIQUE',
		'PRIMARY\s+KEY',
		'AUTO_INCREMENT',
		'AUTOINCREMENT',
		'SERIAL',
		'BIGSERIAL',
		'SMALLSERIAL'
	);

	$unsupported_keywords = array(
		'CHECK',
		'REFERENCES',
		'FOREIGN\s+KEY',
		'CONSTRAINT',
		'GENERATED',
		'COLLATE',
		'CHARACTER\s+SET',
		'ON\s+UPDATE',
		'IDENTITY',
		'VIRTUAL',
		'STORED'
	);
	$fields = array_unique(array_merge(array_keys($current_fields), array_keys($new_fields)));

	foreach ($fields as $field){
		$current_definition = $current_fields[$field] ?? '';
		$new_definition = $new_fields[$field] ?? '';
	
		// Skip unchanged columns
		if ($current_definition === $new_definition){
			continue;
		}

		// Remove quoted string values before keyword validation
		$current_definition = preg_replace("/'(?:''|[^'])*'/", '', $current_definition);
		$new_definition = preg_replace("/'(?:''|[^'])*'/", '', $new_definition);
		// Check protected keywords
		foreach ($protected_keywords as $keyword){
			$pattern = '/\b'.$keyword.'\b/i';
			$current_match = (bool)preg_match($pattern, $current_definition);
			$new_match = (bool)preg_match($pattern, $new_definition);

			if ($current_match !== $new_match){
				throw new RuntimeException("Changes to {$keyword} in {$table}.{$field} are not supported");
			}
		}

		// Check unsupported keywords
		foreach ($unsupported_keywords as $keyword){
			$pattern = '/\b'.$keyword.'\b/i';

			if (preg_match($pattern, $current_definition) || preg_match($pattern, $new_definition)){
				throw new RuntimeException("Changes involving {$keyword} in {$table}.{$field} are not supported");
			}
		}
	}
}

function home_apply_table_changes($changes){
	// Validate all changes before modifying any tables.
	foreach ($changes as $table => $change){
		/*if (!empty($change['modified']) ||
			!empty($change['removed']) ||
			!empty($change['removed_indexes'])){
			throw new RuntimeException(
				"Unsupported schema changes to {$table}"
			);
		}*/
	}

	// Apply supported changes.
	foreach ($changes as $table => $change){
		if (HOME_DB->type === 'sqlite' &&
			(
				!empty($change['modified']) ||
				!empty($change['added_keys']) ||
				!empty($change['removed_keys']) ||
				$change['options_changed'])){
					home_sqlite_rebuild_table($table, $change);
					continue;
				}
				if (in_array(HOME_DB->type, array('mysql', 'mysqli'), true)){
					home_mysql_apply_keys($table, $change, 'remove');
				}
				elseif (HOME_DB->type === 'pgsql'){
					home_pgsql_apply_keys($table, $change, 'remove');
				}
				
		// 1. Remove obsolete indexes.
		foreach ($change['removed_indexes'] as $index_sql){
			// Remove index.
			if (!preg_match('/^CREATE INDEX\s+(\w+)\s+ON\s+/i', $index_sql, $matches)){
				throw new RuntimeException(
					"Invalid index definition: {$index_sql}"
				);
			}

			$index = $matches[1];
			
			if (home_index_exists($table, $index)){
				switch (HOME_DB->type){
					case "sqlite":
						home_close_cursors();
						HOME_DB->write_query("DROP INDEX {$index}");
						break;

					case "pgsql":
						HOME_DB->write_query("DROP INDEX {$index}");
						break;

					default:
						HOME_DB->drop_index($table, $index);
						break;
				}

				if (home_index_exists($table, $index)){
					throw new RuntimeException(
						"Failed to remove index {$index} from {$table}"
					);
				}

				home_debug("Removed index {$index} from {$table}");
			}
		}

		// 2. Remove columns.
		foreach ($change['removed'] as $field => $definition){
			// Remove column.
			if (HOME_DB->field_exists($field, $table)){
				switch (HOME_DB->type){
					case "sqlite":
						home_close_cursors();
						$query = HOME_DB->db->query(
							"ALTER TABLE ".TABLE_PREFIX."{$table} DROP COLUMN {$field}"
						);
						$query->closeCursor();
						break;

					default:
						HOME_DB->drop_column($table, $field);
						break;
				}
				home_debug("Removed column {$field} from {$table}");
			}
		}

		// 3. Modify existing columns.
		if (!empty($change['modified'])){
			switch (HOME_DB->type){

				case "pgsql":
					foreach ($change['modified'] as $field => $definition){
						home_pgsql_modify_column($table, $field, $definition);
					}
					break;

				default:
					foreach ($change['modified'] as $field => $definition){
						if (HOME_DB->field_exists($field, $table)){
							HOME_DB->modify_column($table, $field, $definition);
						}
					}
					break;
			}
		}



		// 4. Add new columns.
		foreach ($change['added'] as $field => $definition){
			if (!HOME_DB->field_exists($field, $table)){
				HOME_DB->add_column($table, $field, $definition);
				home_debug("Added column {$field} to {$table}");
			}
		}
		if (in_array(HOME_DB->type, array('mysql', 'mysqli'), true)){
			home_mysql_apply_keys($table, $change, 'add');
		}
		elseif (HOME_DB->type === 'pgsql'){
			home_pgsql_apply_keys($table, $change, 'add');
		}
		// 5. Create new indexes.
		foreach ($change['added_indexes'] as $index_sql){
			if (!preg_match('/^CREATE INDEX\s+(\w+)\s+ON\s+/i', $index_sql, $matches)){
				throw new RuntimeException(
					"Invalid index definition: {$index_sql}"
				);
			}

			$index = $matches[1];

			if (!home_index_exists($table, $index)){
				HOME_DB->write_query($index_sql);
				home_debug("Added index {$index} to {$table}");
			}
		}
	}
}

function home_create_table(array $table){
	$db_type = rtrim(HOME_DB->type, 'i');

	if (!in_array($db_type, array('mysql', 'pgsql', 'sqlite'), true)){
		throw new RuntimeException("Site Pages: Unsupported database driver: {$db_type}");
	}

	$schema = $table[$db_type];
	$definitions = array();
	$quote = $db_type === 'mysql' ? '`' : '"';

	foreach ($schema['fields'] as $field => $definition){
		$definitions[] = $quote . $field . $quote . ' ' . $definition;
	}

	foreach ($schema['keys'] as $key_definition){
		$definitions[] = $key_definition;
	}

	$sql = 'CREATE TABLE ' . $quote . TABLE_PREFIX . $table['name'] . $quote .
		" (\n" . implode(",\n", $definitions) . "\n)";

	if ($schema['options'] !== ''){
		$sql .= ' ' . $schema['options'];
	}

	$sql .= ';';

	HOME_DB->write_query($sql);

	if (isset($table['indexes'][$db_type])){
		foreach ($table['indexes'][$db_type] as $index_sql){
			HOME_DB->write_query($index_sql);
		}
	}
}

/***********************************************************************
 *
 * 06 - MIGRATION MANAGEMENT
 *
 * Loading version-specific migration routines.
 *
 ***********************************************************************/

function home_load_migrations(){
	$file = __DIR__.'/home/migrate.php';

	if (is_file($file)){
		require_once $file;
	}
}

function home_load_migration_status(): array {
	$query = HOME_DB->simple_select('pages_resources', 'id, migrations', "active='1'");

	if (HOME_DB->num_rows($query) !== 1){
		HOME_DB->free_result($query);
		throw new RuntimeException('Site Pages: Unable to identify active migration journal.');
	}

	$record = HOME_DB->fetch_array($query);
	HOME_DB->free_result($query);

	$status = array();

	if ($record['migrations'] !== null){
		$status = json_decode($record['migrations'], true, 512, JSON_THROW_ON_ERROR);

		if (!is_array($status)){
			throw new RuntimeException('Site Pages: Invalid migration journal.');
		}
	}

	return array(
		'id' => (int)$record['id'],
		'status' => $status
	);
}

function home_save_migration_status(int $resource_id, array $status): void {
	$json = json_encode((object)$status, JSON_THROW_ON_ERROR);
	$data = array(
		'migrations' => HOME_DB->escape_string($json)
	);
	HOME_DB->update_query('pages_resources', $data, "id='{$resource_id}' AND active='1'");

	$saved = home_load_migration_status();

	if ($saved['id'] !== $resource_id || $saved['status'] !== $status){
		throw new RuntimeException('Site Pages: Migration journal write verification failed.');
	}
}
/***********************************************************************
 *
 * 07 - INSTALLATION INTEGRITY
 *
 * Installation detection, integrity checks and damage reporting.
 *
 ***********************************************************************/

function home_has_installation(){
	$query = HOME_DB->simple_select('settings', 'sid', "name='home_disable'");
	$sid = (int) HOME_DB->fetch_field($query, 'sid');
	HOME_DB->free_result($query);

	if ($sid){
		return true;
	}

	$tables = array(
		'pages_resources',
		'pages_pages',
		'pages_blocks',
		'pages_layout',
		'pages_settings'
	);

	foreach ($tables as $table){
		if (HOME_DB->table_exists($table)){
			home_debug("Installation detected: {$table} exists.");
			return true;
		}
	}
	home_debug('No existing installation detected.');
	return false;
}

function home_validate_required_tables($section, $current_section){
	foreach ($section as $key => $table){
		if (isset($current_section[$key]) && !HOME_DB->table_exists($table['name'])){
			throw new RuntimeException("Required table {$table['name']} is missing. Please restore your Site Pages database tables from a known good backup.");
		}
	}
}

function home_check_integrity(array $current_data): array {
	$errors = array();

	foreach ($current_data['tables'] as $table){
		if (!HOME_DB->table_exists($table['name'])){
			$errors['missing_tables'][] = $table['name'];
		}
	}

	return $errors;
}

function home_set_damage_state(bool $damaged): int {
	if (isset(HOME_MYBB->settings['home_disable'])){
		$state = (int)HOME_MYBB->settings['home_disable'];
	}
	else {
		// Setting missing from cache, check the database.
		$query = HOME_DB->simple_select('settings', 'value', "name='home_disable'");
		$setting = HOME_DB->fetch_array($query);
		HOME_DB->free_result($query);
		if (!$setting){
			// Setting genuinely missing.
		}
		else {
			$state = (int)$setting['value'];
			rebuild_settings();
		}
	}
	$new_state = $state;
	if ($damaged){
		$new_state |= HOME_DAMAGED;
	}
	else {
		$new_state &= ~HOME_DAMAGED;
	}

	if ($new_state !== $state){
		HOME_DB->update_query('settings', array('value' => $new_state), "name='home_disable'");
		rebuild_settings();
	}

	return $new_state;
}
function home_install_failure(array $errors, int $state){
	//
	home_debug($errors);
	$content = '<p style="color:#C00;text-align:center;"><b>Site Pages has detected one or more problems with the integrity of its installation.</b></p>';
		if(isset($errors['missing_tables'])){
			$content .= '<p><strong>Missing Tables</strong></p><ul>';
			foreach ($errors['missing_tables'] as $missing){
				$content .= '<li>'.htmlspecialchars_uni(TABLE_PREFIX.$missing).'</li>';
			}
			$content .="</ul>";
		}
		if (isset($errors['resource_errors'])){
			$content .= '<p><strong>Resource Errors</strong></p><ul>';
			foreach ($errors['resource_errors'] as $error){
				$content .= '<li>'.htmlspecialchars_uni($error).'</li>';
			}
			$content .= '</ul>';
		}
		$content .= '<hr />';
		$content .= '<p><strong>Recommended Action</strong></p>';
		$content .= '<p>Please resolve the problems listed above before attempting to use or update Site Pages.</p>';
		$content .= '<p>Where database tables or data are missing, you should restore them from a known good backup.</p>';
		$content .= '<p>Once the problems have been resolved, refresh this page to repeat the installation integrity check.</p>';
		if ($state & HOME_DISABLED){
			echo '<link rel="stylesheet" href="modules/pages/sitepages.css" />';
			echo '<script type="text/javascript" src="modules/pages/sitepages.js"></script>';
		}
		echo '<div id="install_failure_modal" class="modal-container" style="display:block;">';
		echo '<div class="modal-content">';
		echo home_generate_modal('Site Pages Installation Failure', $content, 'home_close_failure_modal()');
		echo '</div></div>';
}
function home_is_operational(): bool {
	return isset(HOME_MYBB->settings['home_disable']) && (string)HOME_MYBB->settings['home_disable'] === '0';
}

function home_is_active(): bool {
	//die("active");
	$plugins_cache = HOME_CACHE->read('plugins');
	return isset($plugins_cache['active']['home']);
}


/***********************************************************************
 *
 * 08 - SETTINGS MANAGEMENT
 *
 * Settings installation, control recovery and settings change hook.
 *
 ***********************************************************************/

function home_create_settings_group(){
	$group_data = array(
		'name'			=> 'home',
		'title'			=> 'Site Pages',
		'description'	=> 'Settings for the Site Pages plugin.',
		'disporder'		=> 1,
		'isdefault'		=> 0
	);

	$query = HOME_DB->simple_select('settinggroups', 'gid', "name='home'");
	$gid = (int) HOME_DB->fetch_field($query, 'gid');
	HOME_DB->free_result($query);

	if (!$gid){
		$gid = (int) HOME_DB->insert_query('settinggroups', $group_data);
	}
	else {
		HOME_DB->update_query('settinggroups', $group_data, "gid='{$gid}'");
	}

	return $gid;
}

function home_install_settings(array $settings){
	foreach ($settings as $setting){
		$name = HOME_DB->escape_string($setting['name']);

		$table = 'pages_settings';
		$primary_key = 'id';

		// home_disable must remain in MyBB's settings table.
		if ($setting['name'] === 'home_disable'){
			$table = 'settings';
			$primary_key = 'sid';
			$setting['value'] = (string) HOME_DISABLED;
		}

		$insert_data = array(
			'name'			=> $name,
			'title'			=> HOME_DB->escape_string($setting['title']),
			'description'	=> HOME_DB->escape_string($setting['description']),
			'optionscode'	=> HOME_DB->escape_string($setting['optionscode']),
			'value'			=> HOME_DB->escape_string($setting['value']),
			'disporder'		=> (int) $setting['disporder']
		);

		if ($table === 'settings'){
			$insert_data['gid'] = 0;
		}

		$query = HOME_DB->simple_select($table, $primary_key, "name='{$name}'");
		$id = (int) HOME_DB->fetch_field($query, $primary_key);
		HOME_DB->free_result($query);

		if ($id){
			// Preserve the existing setting value.
			unset($insert_data['value']);
			HOME_DB->update_query($table, $insert_data, "{$primary_key}='{$id}'");
		}
		else {
			HOME_DB->insert_query($table, $insert_data);
		}
	}
}

function home_recover_control_setting(): int {
	$query = HOME_DB->simple_select('settings', 'sid, value', "name='home_disable'", array('order_by' => 'sid', 'order_dir' => 'ASC'));
	$settings = array();

	while ($record = HOME_DB->fetch_array($query)){
		$settings[] = $record;
	}

	HOME_DB->free_result($query);

	$setting = $settings[0] ?? false;

	if (count($settings) > 1){
		$sid = (int)$setting['sid'];
		$state = home_is_active() ? 0 : HOME_DISABLED;
		$state |= HOME_DAMAGED;
		HOME_DB->delete_query('settings', "name='home_disable' AND sid!={$sid}");
		HOME_DB->update_query('settings', array('value' => (string)$state), "sid={$sid}");
		rebuild_settings();
		return $state;
	}

	if ($setting){
		if (!in_array((string)$setting['value'], array('0', '1', '2', '3'), true)){
			// Reconstruct the invalid control state.
			$state = home_is_active() ? 0 : HOME_DISABLED;
			$state |= HOME_DAMAGED;
			HOME_DB->update_query('settings', array('value' => (string)$state), "name='home_disable'");
			rebuild_settings();
			return $state;
		}

		$state = (int)$setting['value'];
		$new_state = $state;
		if (home_is_active()){
			$new_state &= ~HOME_DISABLED;
		}
		else {
			$new_state |= HOME_DISABLED;
		}

		if ($new_state !== $state){
			HOME_DB->update_query('settings', array('value' => (string)$new_state), "name='home_disable'");
			rebuild_settings();
			return $new_state;
		}
		if (!isset(HOME_MYBB->settings['home_disable']) || (string)HOME_MYBB->settings['home_disable'] !== (string)$setting['value']){
			rebuild_settings();
		}

		return $state;
	}

	$state = home_is_active() ? 0 : HOME_DISABLED;
	$state |= HOME_DAMAGED;

	$setting = array(
		'name' => 'home_disable',
		'title' => 'Site Pages Control State',
		'description' => 'Internal Site Pages activation and integrity state.',
		'optionscode' => 'text',
		'value' => (string)$state,
		'disporder' => 0,
		'gid' => 0
	);

	HOME_DB->insert_query('settings', $setting);
	rebuild_settings();

	return $state;
}

function home_reload() {
	global $mybb,$db,$lang;
	$query = $db->simple_select('settinggroups', 'gid', "name='home'");
	$gid = $db->fetch_field($query, 'gid');
	if ($mybb->get_input('gid', MyBB::INPUT_INT) == $gid && $mybb->request_method == "post") {
		flash_message("Settings have been successfully updated.", 'success');
		admin_redirect("index.php?module=pages/info&update=true");
	}
}




/***********************************************************************
 *
 * 09 - MYBB TOOLBOX
 *
 * Cross-database compatibility helpers and schema operations.
 *
 ***********************************************************************/

// The caller supplies the record identity and already escaped field values.
function home_find_record_id(string $table, string $key, string $where): int {
	$query = HOME_DB->simple_select($table, $key, $where);
	$id = (int)HOME_DB->fetch_field($query, $key);
	HOME_DB->free_result($query);

	return $id;
}

function home_save_record(array $record): int {
	$table = $record['table'];
	$key = $record['key'];
	$where = $record['where'];
	$data = $record['data'];

	$id = home_find_record_id($table, $key, $where);

	if ($id){
		if ($record['update'] ?? false){
			HOME_DB->update_query($table, $data, "{$key}='{$id}'");
		}

		return $id;
	}

	HOME_DB->insert_query($table, $data);

	// Read the inserted ID using the record identity rather than relying on
	// database-driver-specific insert ID behaviour.
	$id = home_find_record_id($table, $key, $where);
	if (!$id){
		throw new RuntimeException("Site Pages: Unable to verify inserted record in {$table}.");
	}

	return $id;
}

function home_close_cursors (){
	global $db;
	if ($db instanceof DB_SQLite) {
		foreach ($db->query_objects as $query) {
			if ($query instanceof PDOStatement) {
				$query->closeCursor();
			}
		}
	}
}
function home_index_exists($table, $index){
	$table_sql = HOME_DB->escape_string(TABLE_PREFIX.$table);
	$index_sql = HOME_DB->escape_string($index);

	switch (HOME_DB->type){
		case "pgsql":
			$query = HOME_DB->write_query(
				"SELECT indexname FROM pg_indexes
				WHERE schemaname = current_schema()
				AND tablename = '{$table_sql}'
				AND indexname = '{$index_sql}'"
			);

			return HOME_DB->num_rows($query) > 0;

		case "sqlite":
			home_close_cursors();
			$query = HOME_DB->write_query(
				"SELECT name FROM sqlite_master
				WHERE type = 'index'
				AND tbl_name = '{$table_sql}'
				AND name = '{$index_sql}'"
			);

			$exists = (bool)HOME_DB->fetch_field($query, 'name');
			$query->closeCursor();

			return $exists;

		default:
			return HOME_DB->index_exists($table, $index);
	}

}
function home_pgsql_modify_column($table, $field, $definition){
	// PostgreSQL modify column.
	if (!HOME_DB->field_exists($field, $table)){
		throw new RuntimeException(
			"Column {$field} does not exist in {$table}"
		);
	}
	$default = false;

	if (preg_match('/\bDEFAULT\s+(.+)$/i', $definition, $matches)){
		$default = trim($matches[1]);
		$definition = trim(preg_replace('/\bDEFAULT\s+(.+)$/i', '', $definition));
	}
	$not_null = preg_match('/\bNOT NULL\b/i', $definition)
		? 'set'
		: 'drop';

	$type = trim(preg_replace('/\bNOT NULL\b/i', '', $definition));
	$type = trim(preg_replace('/\bUNIQUE\b/i', '', $type));
	if (!HOME_DB->modify_column($table, $field,	$type, $not_null, $default)){
		throw new RuntimeException("Failed to modify column {$field} in {$table}");
	}
}

function home_sqlite_rebuild_table($table, $change){
	// Reconstruct an existing SQLite table.
	static $calls = 0;
	$calls++;

home_debug("SQLite rebuild called {$calls} times for {$table}");
	$indexes = $change['indexes'];
	$schema = $change['table_data'];
	$definitions = array();
	$quote =  '"';
	foreach ($schema['fields'] as $field => $definition) {
		$definitions[] = $quote . $field . $quote . ' ' . $definition;
	}
	foreach ($schema['keys'] as $key_definition) {
		$definitions[] = $key_definition;
	}
	$original_table = TABLE_PREFIX.$table;
	$replacement_table = $original_table.'_rebuild';

	home_close_cursors();

	$transaction = false;

	try {
		if (HOME_DB->table_exists($table.'_rebuild')){
			throw new RuntimeException(
				"Replacement table {$replacement_table} already exists"
			);
		}
		home_debug("Creating replacement table: {$replacement_table}");
		HOME_DB->db->query("BEGIN IMMEDIATE")->closeCursor();
		$transaction = true;
		$sql = 'CREATE TABLE ' . $quote . $replacement_table . $quote .
			" (\n" . implode(",\n", $definitions) . "\n)";
		if ($schema['options'] !== '') {
			$sql .= ' ' . $schema['options'];
		}
		$sql .= ';';
		// Create replacement table.
		HOME_DB->db->query($sql)->closeCursor();
		home_debug("Replacement table successfully created");
		
		
		// Copy existing data.
		$original_fields = array();
		$sql = 'PRAGMA table_info("'.$original_table.'")';
		$query = HOME_DB->db->query($sql);

		while ($result = HOME_DB->fetch_array($query)){
			$original_fields[] = $result['name'];
		}

		$query->closeCursor();
		$new_fields = array_keys($schema['fields']);

		$common_fields = array_intersect(
			$new_fields,
			$original_fields
		);
		$copy_fields = array();

		foreach ($common_fields as $field){
			$copy_fields[] = $quote.$field.$quote;
		}

		$field_list = implode(', ', $copy_fields);

		$sql = 'INSERT INTO '.$quote.$replacement_table.$quote.
			' ('.$field_list.') SELECT '.$field_list.
	'		 FROM '.$quote.$original_table.$quote;
		$query = HOME_DB->db->query($sql);
		$copied_rows = $query->rowCount();
		$query->closeCursor();
		
		$sql = 'SELECT COUNT(*) FROM '.$quote.$original_table.$quote;
		$query = HOME_DB->db->query($sql);
		$original_count = (int)$query->fetchColumn();
		$query->closeCursor();

		$sql = 'SELECT COUNT(*) FROM '.$quote.$replacement_table.$quote;
		$query = HOME_DB->db->query($sql);
		$replacement_count = (int)$query->fetchColumn();
		$query->closeCursor();

		if ($original_count !== $replacement_count){
			throw new RuntimeException(
				"Record count mismatch whilst rebuilding {$table}"
			);
		}

		home_debug("Verified {$replacement_count} records in {$replacement_table}");
		//throw new RuntimeException("Record count verification passed");
		
		// Drop the original table.
		$sql = "SELECT seq FROM sqlite_sequence
			WHERE name = '{$original_table}'";
		$query = HOME_DB->db->query($sql);
		$original_sequence = $query->fetchColumn();
		$query->closeCursor();
		$sql = 'DROP TABLE '.$quote.$original_table.$quote;
		HOME_DB->db->query($sql)->closeCursor();
		home_debug("Dropped original table: {$original_table}");
// Rename the replacement table.
		$sql = 'ALTER TABLE '.$quote.$replacement_table.$quote.
		' RENAME TO '.$quote.$original_table.$quote;

		HOME_DB->db->query($sql)->closeCursor();
		// Restore the original AUTOINCREMENT sequence.
if ($original_sequence !== false){
	$original_sequence = (int)$original_sequence;

	$sql = "SELECT seq FROM sqlite_sequence
		WHERE name = '{$original_table}'";

	$query = HOME_DB->db->query($sql);
	$current_sequence = $query->fetchColumn();
	$query->closeCursor();

	if ($current_sequence === false){
		$sql = "INSERT INTO sqlite_sequence (name, seq)
			VALUES ('{$original_table}', {$original_sequence})";
	} else {
		$sql = "UPDATE sqlite_sequence
			SET seq = MAX(seq, {$original_sequence})
			WHERE name = '{$original_table}'";
	}

	HOME_DB->db->query($sql)->closeCursor();
}
		home_debug("Renamed replacement table to {$original_table}");
		home_debug(print_r($indexes, true));
		foreach ($indexes as $index_sql){
			HOME_DB->db->query($index_sql)->closeCursor();
			home_debug("Created index: {$index_sql}");
		}
		// Verify the restored AUTOINCREMENT sequence.
	if ($original_sequence !== false){
		$sql = "SELECT seq FROM sqlite_sequence
			WHERE name = '{$original_table}'";

		$query = HOME_DB->db->query($sql);
		$restored_sequence = $query->fetchColumn();
		$query->closeCursor();

		if ($restored_sequence === false ||	(int)$restored_sequence < (int)$original_sequence){
			throw new RuntimeException(
				"Failed to preserve AUTOINCREMENT sequence for {$table}"
			);
		}

		home_debug("Verified AUTOINCREMENT sequence: {$restored_sequence}");
	}
		// Rename replacement table.

		// Restore indexes and dependent schema objects.

		// Verify result.

		HOME_DB->db->query("COMMIT")->closeCursor();
		$transaction = false;

	} catch (Throwable $e){
		home_debug("SQLite rebuild exception: ".$e->getMessage());
		if ($transaction){
			home_debug("Rolling back SQLite transaction");
			HOME_DB->db->query("ROLLBACK")->closeCursor();
			home_debug("SQLite rollback completed");
		}

		throw $e;
	}
}

function home_mysql_apply_keys($table, $change, $type){
	switch ($type){
		case 'remove':
			foreach ($change['removed_keys'] as $key){
				if (!preg_match('/^UNIQUE\s+KEY\s+`([^`]+)`\s*\(/i', $key, $matches)){
					throw new RuntimeException(
						"Unsupported key definition: {$key}"
					);
				}

				$index_name = $matches[1];

				if (home_index_exists($table, $index_name)){
					HOME_DB->drop_index($table, $index_name);

					if (home_index_exists($table, $index_name)){
						throw new RuntimeException(
							"Failed to remove key {$index_name} from {$table}"
						);
					}

					home_debug("Removed key {$index_name} from {$table}");
				}
			}
			break;

		case 'add':
			foreach ($change['added_keys'] as $key){
				// Add key
				if (!preg_match('/^UNIQUE\s+KEY\s+`([^`]+)`\s*\(/i', $key, $matches)){
					throw new RuntimeException(
						"Unsupported key definition: {$key}"
					);
				}
			$index_name = $matches[1];
				if (!home_index_exists($table, $index_name)){
					$sql = "ALTER TABLE ".TABLE_PREFIX."{$table} ADD {$key}";
					HOME_DB->write_query($sql);
					if (!home_index_exists($table, $index_name)){
						throw new RuntimeException(
							"Failed to add key {$index_name} to {$table}"
						);
					}

				home_debug("Added key {$index_name} to {$table}");
				}
			}
			break;

		default:
			throw new InvalidArgumentException(
				"Invalid key operation: {$type}"
			);
	}
}
function home_pgsql_apply_keys($table, $change, $type){
	switch ($type){
		case 'remove':
			//remove key
			foreach ($change['removed_keys'] as $key){
				if (!preg_match('/^CONSTRAINT\s+(\w+)\s+UNIQUE\s*\(/i', $key, $matches)){
					throw new RuntimeException(
						"Unsupported key definition: {$key}"
					);
				}
				$constraint_name = $matches[1];
				if (home_pgsql_constraint_exists($table, $constraint_name)){
					$sql = "ALTER TABLE ".TABLE_PREFIX."{$table} DROP CONSTRAINT {$constraint_name}";
					HOME_DB->write_query($sql);

					if (home_pgsql_constraint_exists($table, $constraint_name)){
						throw new RuntimeException(
							"Failed to remove key {$constraint_name} from {$table}"
						);
					}
					home_debug("Removed key {$constraint_name} from {$table}");
				}
			}
			break;
		case 'add':
			//add key
			foreach ($change['added_keys'] as $key){
				if (!preg_match('/^CONSTRAINT\s+(\w+)\s+UNIQUE\s*\(/i', $key, $matches)){
					throw new RuntimeException(
						"Unsupported key definition: {$key}"
					);
				}
				$constraint_name = $matches[1];
				if (!home_pgsql_constraint_exists($table, $constraint_name)){
					$sql = "ALTER TABLE ".TABLE_PREFIX."{$table} ADD {$key}";
					HOME_DB->write_query($sql);

					if (!home_pgsql_constraint_exists($table, $constraint_name)){
						throw new RuntimeException(
							"Failed to Add key {$constraint_name} to {$table}"
						);
					}
					home_debug("added key {$constraint_name} to {$table}");
				}
			}
			break;
		default:
			throw new InvalidArgumentException(
				"Invalid key operation: {$type}"
			);	
	}	
}
function home_pgsql_constraint_exists($table, $constraint){
	$table_sql = HOME_DB->escape_string(TABLE_PREFIX.$table);
	$constraint_sql = HOME_DB->escape_string($constraint);

	$query = HOME_DB->write_query(
		"SELECT constraint_name
		FROM information_schema.table_constraints
		WHERE table_schema = current_schema()
		AND table_name = '{$table_sql}'
		AND constraint_name = '{$constraint_sql}'"
	);

	return HOME_DB->num_rows($query) > 0;
}

/***********************************************************************
 *
 * 10 - ACP INTEGRATION
 *
 * Administration assets and modal generation.
 *
 ***********************************************************************/

function home_load_acp_assets(){
	global $page;

	$page->extra_header .= '<link rel="stylesheet" href="modules/pages/sitepages.css" />';
	$page->extra_header .= '<script type="text/javascript" src="modules/pages/sitepages.js"></script>';
}

function home_generate_modal($title, $content, $close_function){
	return "
		<div class='modal'>
			<div class='thead'>
				$title
				<button type='button' class='modal-close' onclick='{$close_function}'>&times;</button>
			</div>
			<div class='tborder'>
				<div style='padding:15px;'>
					$content
				</div>
			</div>
		</div>
	";
}

/***********************************************************************
 *
 * 11 - FRONTEND AND ENDPOINT INTEGRATION
 *
 * Breadcrumb manipulation and online activity.
 *
 ***********************************************************************/

function home_mangle_nav() {
	global $mybb, $navbits, $home_codename;
	 if(home_is_navman_active()){
		  return;
	 }
	$home_url = trim($mybb->settings["{$home_codename}_home_page"]);

	if ($home_url === '') {
		$home_url = $mybb->settings['bburl'].'/index.php';
	}

	$home_hide_breadcrumb = (int) $mybb->settings["{$home_codename}_home_hide_breadcrumb"];
	$home_title = $mybb->settings["{$home_codename}_home_title"];
	$forum_title = $mybb->settings["{$home_codename}_forum_title"];

	$home_parts = parse_url($home_url);
	$home_path = $home_parts['path'] ?? '';
	$home_query = $home_parts['query'] ?? '';
	$home_script = basename($home_path);

	$home_host = $home_parts['host'] ?? '';
	$forum_host = parse_url($mybb->settings['bburl'], PHP_URL_HOST);

	$is_local_home = empty($home_host) || strcasecmp($home_host, $forum_host) === 0;
	$is_home = $is_local_home && $home_script === THIS_SCRIPT;

	$tmp_navbits = $navbits;

	$home_scripts = array_map(
		'trim',
		explode(',', $mybb->settings["{$home_codename}_files"])
	);

	array_splice($navbits, 0);

	if (
		$is_home &&
		$home_query === ($_SERVER['QUERY_STRING'] ?? '') &&
		$home_hide_breadcrumb
	) {
		return;
	}
	if ($is_home) {
	$navbits[0]['name'] = $home_title;
	$navbits[0]['url'] = $home_url;
	return;
}
	if (in_array(THIS_SCRIPT, $home_scripts, true)) {
		unset($tmp_navbits[0]);
	}
	else {
		$tmp_navbits[0]['name'] = $forum_title;
	}

	$navbits[0]['name'] = $home_title;
	$navbits[0]['url'] = $home_url;

	foreach ($tmp_navbits as $navbit) {
		$navbits[] = $navbit;
	}
}

function home_is_navman_active() {
	global $cache;
	$plugins = $cache->read('plugins');
	if (!empty($plugins['active']) &&	in_array('nav_man', $plugins['active'], true)	) {
		return true;
	}
	return false;
}
function home_online_activity(&$pluginargs) {
	global $lang;

	// 1. Safely capture the user's raw location string track
	$current_location = !empty($pluginargs['user_activity']['location']) ? $pluginargs['user_activity']['location'] : '';

	// 2. Check if the user is on home.php
	if (strpos($current_location, 'home.php') !== false) {
		// 3. Match 'page=some-text' dynamically using a regular expression
		if (preg_match('/page=([a-zA-Z0-9_\-]+)/', $current_location, $matches)) {
			$page_key = $matches[1]; // e.g., 'online-games' or 'some-text'

			// Convert 'some-text' or 'my_custom_page' into 'Some Text' or 'My Custom Page'
			$friendly_name = ucwords(str_replace(['-', '_'], ' ', $page_key));

			// Set the dynamic output string location cleanly
			$pluginargs['location_name'] = "Viewing <a href=\"home.php?page={$page_key}\">{$friendly_name}</a>";
		} else {
			// Default Fallback: Just plain home.php
			if (!isset($lang->viewing_home)) {
				$lang->viewing_home = "Viewing <a href=\"home.php\">Home</a>";
			}
			$pluginargs['location_name'] = $lang->viewing_home;
		}
	}
}



/***********************************************************************
 *
 * 12 - GENERAL UTILITIES
 *
 * Filesystem and debugging helpers.
 *
 ***********************************************************************/

function home_recursive_rmdir($dir) {
	if (is_link($dir)) {
		return unlink($dir);
	}

	if (!is_dir($dir)) {
		return !file_exists($dir);
	}

	$objects = scandir($dir);

	if ($objects === false) {
		error_log("Site Pages: Unable to scan directory: {$dir}");
		return false;
	}

	$success = true;

	foreach ($objects as $object) {
		if ($object === '.' || $object === '..') {
			continue;
		}

		$path = $dir . DIRECTORY_SEPARATOR . $object;

		if (is_dir($path) && !is_link($path)) {
			if (!home_recursive_rmdir($path)) {
				$success = false;
			}
		} else {
			if (!unlink($path)) {
				error_log("Site Pages: Unable to delete file: {$path}");
				$success = false;
			}
		}
	}

	if ($success && !rmdir($dir)) {
		error_log("Site Pages: Unable to remove directory: {$dir}");
		$success = false;
	}

	return $success;
}


 
function home_debug($message) {
	$trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);

	$caller = isset($trace[1]['function'])
		? $trace[1]['function']
		: 'Unknown';

	error_log(
		'Site Pages [' . $caller . ']: ' . print_r($message, true)
	);
}
