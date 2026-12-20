<?php

if (!defined('IN_MYBB') || !defined('THIS_SCRIPT') || THIS_SCRIPT !== 'home.php'){
	die('Direct access is not permitted.');
}

function home_render_page(string $content): string {
	global $mybb, $db, $templates, $cache, $plugins, $lang, $theme, $parser;
	global $header, $headerinclude, $footer;

	$topblocks = '';
	$leftblocks = '';
	$rightblocks = '';
	$bottomblocks = '';

	$welcome_username = htmlspecialchars_uni($mybb->user['username']);

	do {
		$delimiter = 'SITEPAGES_'.bin2hex(random_bytes(8));
	} while (str_contains($content, $delimiter));

	try {
		$centerblocks = eval("return <<<{$delimiter}\n".$content."\n{$delimiter};");
	}
	catch (\ParseError $e){
		error_log('Site Pages: '.$e->getMessage());
		error('Unable to render page content.');
	}

	$template = $templates->get('sitepages_main', 0);

	do {
		$delimiter = 'SITEPAGES_'.bin2hex(random_bytes(8));
	} while (str_contains($template, $delimiter));

	try {
		$main = eval("return <<<{$delimiter}\n".$template."\n{$delimiter};");
	}
	catch (\ParseError $e){
		error_log('Site Pages: '.$e->getMessage());
		error('Unable to render the page template.');
	}

	return $main;
}