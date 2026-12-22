<?php

namespace SitePages\Migrations;

if (!defined('IN_MYBB')){
	die('Direct initialization of this file is not allowed.');
}
define ("HOME_UPDATE_VERSION" , '1.06.4');

function migrate_control(int $resource_id, array $status): array {

	$migrations = array(
	'001' => array(
		'function' => __NAMESPACE__.'\\migrate_001',
		'version' => '1.06.3',
		'description' => 'Add Breadcrumb control setting'
	),
	'002' => array(
		'function' => __NAMESPACE__.'\\migrate_002',
		'version' => '1.06.4',
		'description' => 'Add block PHP control field'
	)
);

//$migrations = array();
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

	$setting = array(
		'name' => HOME_DB->escape_string('home_mangle_breadcrumb'),
		'title' => HOME_DB->escape_string('Modify MyBB breadcrumbs'),
		'description' => HOME_DB->escape_string('Allow Site Pages to modify the MyBB breadcrumb navigation.'),
		'optionscode' => HOME_DB->escape_string('yesno'),
		'value' => '1',
		'disporder' => 6
	);

	$query = HOME_DB->simple_select('pages_settings', 'name', "name='{$setting['name']}'");

	if (HOME_DB->num_rows($query) == 0){
		HOME_DB->insert_query('pages_settings', $setting);
		home_debug("Migration 001: Setting {$setting['name']} inserted.");
	}
	else {
		home_debug("Migration 001: Setting {$setting['name']} already exists.");
	}
	home_get_settings(true);
	return true;
}
function migrate_002(): bool {
	if (!HOME_DB->table_exists('pages_blocks')){
		throw new \RuntimeException('Migration 002: pages_blocks table does not exist.');
	}

	if (!HOME_DB->field_exists('php_enabled', 'pages_blocks')){
		$definition = match (HOME_DB->type){
			'mysql', 'mysqli' => 'TINYINT(1) NOT NULL DEFAULT 0',
			'pgsql' => 'SMALLINT NOT NULL DEFAULT 0',
			'sqlite' => 'INTEGER NOT NULL DEFAULT 0',
			default => throw new \RuntimeException('Migration 002: Unsupported database driver.')
		};

		HOME_DB->add_column('pages_blocks', 'php_enabled', $definition);
	}

	if (!HOME_DB->field_exists('php_enabled', 'pages_blocks')){
		throw new \RuntimeException('Migration 002: Failed to create php_enabled field.');
	}

	$updates = array();
	$query = HOME_DB->simple_select('pages_blocks', 'id, block, php_enabled');

	while ($block = HOME_DB->fetch_array($query)){
		$enabled = trim($block['block']) !== '' ? 1 : 0;

		if ((int)$block['php_enabled'] !== $enabled){
			$updates[(int)$block['id']] = $enabled;
		}
	}

	HOME_DB->free_result($query);

	foreach ($updates as $id => $enabled){
		HOME_DB->update_query('pages_blocks', array('php_enabled' => $enabled), "id='{$id}'");
	}

	home_debug('Migration 002: Block PHP control field added and populated.');

	return true;
}