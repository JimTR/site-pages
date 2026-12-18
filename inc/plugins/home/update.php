<?php

namespace SitePages\Migrations;

if (!defined('IN_MYBB')){
	die('Direct initialization of this file is not allowed.');
}
define ("HOME_UPDATE_VERSION" , '1.06.3');

function migrate_control(int $resource_id, array $status): array {

	/*$migrations = array(
	'001' => array(
		'function' => __NAMESPACE__.'\\migrate_001',
		'version' => '1.06.4',
		'description' => 'Transfer Site Pages settings to pages_settings'
	)
);*/

$migrations = array();
	if (!isset($status['000']) || !is_array($status['000'])){
		throw new \RuntimeException('Site Pages: Migration installation baseline is missing or invalid.');
	}	

	if (($status['000']['status'] ?? '') !== 'installed'){
		throw new \RuntimeException('Site Pages: Invalid migration installation status.');
	}

	if (!isset($status['000']['version']) || !is_string($status['000']['version']) || trim($status['000']['version']) === ''){
		throw new \RuntimeException('Site Pages: Invalid migration installation version.');
	}
	$installed_version = $status['000']['version'];
	$current_version = home_info()['version'];
	
	foreach ($migrations as $id => $migration){
		if (($status[$id]['status'] ?? '') === 'completed'){
			home_debug("Migration {$id} already completed. Skipping.");
			continue;
		}
		if (version_compare($installed_version, $migration['version'], '>=')){
			home_debug("Migration {$id} incorporated into original installation. Skipping.");
			continue;
		}

		if (version_compare($current_version, $migration['version'], '<')){
			home_debug("Migration {$id} not yet applicable. Skipping.");
			continue;
		}

		$function = $migration['function'];

		if (!function_exists($function)){
			throw new \RuntimeException("Migration {$id}: Function {$function} does not exist.");
		}

		if ($function() !== true){
			throw new \RuntimeException("Migration {$id} failed.");
		}
		$status[$id] = array(
			'status' => 'completed',
			'dateline' => TIME_NOW
		);
		home_save_migration_status($resource_id, $status);
		home_debug("Migration {$id} completed successfully.");
	}

	return $status;
}

function upgrade_installation(){
	$current_data = home_load_resources(false);
	$migration = home_load_migration_status();

	$migration_status = migrate_control($migration['id'], $migration['status']);

	$json = json_encode($current_data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

	home_store_resource_snapshot($json, home_info()['version'], $migration_status);
}

function migrate_001(): bool {
	if (!HOME_DB->table_exists('pages_settings')){
		throw new \RuntimeException('Migration 001: pages_settings table does not exist.');
	}

	$names = array(
		'home_home_title',
		'home_home_page',
		'home_forum_title',
		'home_home_hide_breadcrumb',
		'home_files'
	);

	foreach ($names as $name){
		$query = HOME_DB->simple_select('settings', 'name, title, description, optionscode, value, disporder', "name='{$name}'");
		$settings = array();

		while ($record = HOME_DB->fetch_array($query)){
			$settings[] = $record;
		}

		HOME_DB->free_result($query);

		if (count($settings) !== 1){
			throw new \RuntimeException("Migration 001: Missing or duplicate source setting: {$name}");
		}

		$setting = $settings[0];

		$data = array(
			'name' => HOME_DB->escape_string($setting['name']),
			'title' => HOME_DB->escape_string($setting['title']),
			'description' => HOME_DB->escape_string($setting['description']),
			'optionscode' => HOME_DB->escape_string($setting['optionscode']),
			'value' => HOME_DB->escape_string($setting['value']),
			'disporder' => (int)$setting['disporder']
		);

		$query = HOME_DB->simple_select('pages_settings', 'id', "name='{$name}'");
		$id = (int)HOME_DB->fetch_field($query, 'id');
		HOME_DB->free_result($query);

		if ($id){
			HOME_DB->update_query('pages_settings', $data, "id='{$id}'");
		}
		else {
			HOME_DB->insert_query('pages_settings', $data);
		}

		$query = HOME_DB->simple_select('pages_settings', 'name, title, description, optionscode, value, disporder', "name='{$name}'");
		$saved = HOME_DB->fetch_array($query);
		HOME_DB->free_result($query);

		foreach ($setting as $field => $value){
			if (!isset($saved[$field]) || (string)$saved[$field] !== (string)$value){
				throw new \RuntimeException("Migration 001: Verification failed for {$name}, field {$field}.");
			}
		}
		
		home_debug("Migration 001: Setting {$name} transferred and verified.");
		/*if ($name === 'home_home_title'){
	throw new \RuntimeException('Migration 001: Deliberate interruption.');
}*/
	}

	return true;
}