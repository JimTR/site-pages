<?php

namespace SitePages\Migrations;

if (!defined('IN_MYBB')){
	die('Direct initialization of this file is not allowed.');
}
define ("HOME_UPDATE_VERSION" , '1.0.0');

function migrate_control(int $resource_id, array $status): array {


$migrations = array();
	if (!isset($status['000']) || !is_array($status['000'])){
		throw new \RuntimeException(HOME_LANG->pages_error_migration_baseline_invalid);
	}	

	if (($status['000']['status'] ?? '') !== 'installed'){
		throw new \RuntimeException(HOME_LANG->pages_error_migration_status_invalid);
	}

	if (!isset($status['000']['version']) || !is_string($status['000']['version']) || trim($status['000']['version']) === ''){
		throw new \RuntimeException(HOME_LANG->pages_error_migration_version_invalid);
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
			throw new \RuntimeException(HOME_LANG->sprintf(HOME_LANG->pages_error_migration_function_missing, $id, $function));
		}

		if ($function() !== true){
			throw new \RuntimeException(HOME_LANG->sprintf(HOME_LANG->pages_error_migration_failed, $id));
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

