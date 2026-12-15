<?php

namespace SitePages\Migrations;

if (!defined('IN_MYBB')){
	die('Direct initialization of this file is not allowed.');
}

function migrate_control(int $resource_id, array $status): array {
	$migrations = array(
		'001' => array(
			'function' => __NAMESPACE__.'\\migrate_001',
			'version' => '1.06.3',
			'description' => 'Test migration'
		),
		'002' => array(
			'function' => __NAMESPACE__.'\\migrate_002',
			'version' => '1.06.4',
			'description' => 'Test future migration'
		),
		'003' => array(
			'function' => __NAMESPACE__.'\\migrate_003',
			'version' => '1.06.2',
			'description' => 'Test installation baseline'
		),
		'004' => array(
			'function' => __NAMESPACE__.'\\migrate_004',
			'version' => '1.06.15',
			'description' => 'Test failure'
		),
		'005' => array(
			'function' => __NAMESPACE__.'\\migrate_005',
			'version' => '1.06.04',
			'description' => 'Test failure'
		),
		'006' => array(
			'function' => __NAMESPACE__.'\\migrate_006',
			'version' => '1.06.03',
			'description' => 'Test failure'
		)
	);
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

function migrate_001(): bool {
	home_debug('Migration 001 called successfully.');
	return true;
}

function migrate_002(): bool {
	home_debug('Migration 002 called successfully.');
	return true;
}
function migrate_003(): bool {
	home_debug('Migration 003 called successfully.');
	return true;
}
function migrate_004(): bool {
	home_debug('Migration 004 deliberately failing.');
	return true;
}

function migrate_005(): bool {
	home_debug('Test Journal write.');
	return true;
}

function migrate_006(): bool {
	home_debug('Test Journal write fail.');
	return true;
}