<?php

if (!defined('IN_MYBB') || !defined('THIS_SCRIPT') || THIS_SCRIPT !== 'home.php'){
	die('Direct access is not permitted.');
}

function home_render_block($block){
	// single block
	global $mybb, $db, $templates, $cache, $plugins, $lang, $theme, $parser;
	switch ((int) $block['zone']){
		case 0:
		case 3:
			$block_template = "sitepages_fullblock";
			break;
		case 1:
		case 2:
			$block_template = "sitepages_block";
			break;
		default:
			return;
	}			
	$content = $block['content'];
	$block_title = '';
	$block_title_class = '';

	$show_title = match ((int)$block['title_mode']){
		0 => false,
		1 => true,
		default => (int)$block['show_title'] === 1
	};
	if (!$show_title && trim($block['content']) === '' && trim($block['block']) === ''){
		return '';
	}
	if ($show_title){
		$block_title = htmlspecialchars_uni($block['title']);

		if (trim($block['content']) === '' && trim($block['block']) === ''){
			$block_title_class = 'sp-block-heading';
		}
	}
	
	$php = trim($block['block']);
	// no testing  for length or enabled
	$php = preg_replace('/^<\?php(?=\s|$)/i', '', $php, 1);
	$php_output = '';
	if ((int)$block['php_enabled'] === 1 && $php !== ''){
		ob_start();

		home_set_render_error_handler("Block '{$block['title']}' (ID: {$block['id']}) - PHP");
	
	try {
		eval($php);
			//throw new \RuntimeException('Deliberate Site Pages test exception');	
		$php_output = ob_get_clean();
	}	
	catch (\Throwable $e){
		ob_end_clean();
		return home_block_error($block, 'PHP', $e);
	}
	finally {
		restore_error_handler();
	}
}
	do {
		$delimiter = 'SITEPAGES_'.bin2hex(random_bytes(8));
	} while (str_contains($content, $delimiter));
	home_set_render_error_handler("Block '{$block['title']}' (ID: {$block['id']}) - HTML");
	try {
		$block_content = $php_output.eval("return <<<{$delimiter}\n".$content."\n{$delimiter};");
	}
	catch (\Throwable $e){
		return home_block_error($block, 'HTML', $e);
	}
	finally {
		restore_error_handler();
	}
	$template = $templates->get($block_template, 0);
	
	do {
		$delimiter = 'SITEPAGES_'.bin2hex(random_bytes(8));
	} while (str_contains($template, $delimiter));
	home_set_render_error_handler("Template '{$block_template}' - Block '{$block['title']}' (ID: {$block['id']})");
	try {
		$main = eval("return <<<{$delimiter}\n".$template."\n{$delimiter};");
	}
	catch (\Throwable $e){
		return home_block_error($block, "Template '{$block_template}'", $e);
	}
	finally {
		restore_error_handler();
	}
	//die($main);
	return $main;
}

function home_render_blocks( int $page_id){
	// assemble blocks
	$options = array(
		"order_by" => 'zone, display_order',
		"order_dir" => 'ASC'
	);
		
	global $db;
	$zones = array(
	'top' => '',
	'left' => '',
	'right' => '',
	'bottom' => ''
);

$zone_names = array('top', 'left', 'right', 'bottom');
	$query = $db->query("
	SELECT l.zone, l.display_order, l.title_mode, b.*
	FROM ".TABLE_PREFIX."pages_layout l
	INNER JOIN ".TABLE_PREFIX."pages_blocks b ON b.id = l.block_id
	WHERE l.page_id = {$page_id}
	AND b.enabled = 1
	ORDER BY l.zone ASC, l.display_order ASC
");
	while ($block = $db->fetch_array($query)){
	$zone = (int)$block['zone'];

	if (!isset($zone_names[$zone]) || !is_member($block['visible'])){
		continue;
	}
	$block_html = home_render_block($block);

	if (trim((string)$block_html) === ''){
		continue;
	}

	$zones[$zone_names[$zone]] .= '<div class="sp-block-wrap">'.$block_html.'</div>';
	
}

	$db->free_result($query);
//echo '<pre>'.htmlspecialchars_uni(print_r($zones, true)).'</pre>';
//exit;
	return $zones;
}

function home_render_page(array $page, array $zones): string {
	global $mybb, $db, $templates, $cache, $plugins, $lang, $theme, $parser;
	global $header, $headerinclude, $footer;
	//die(print_r($page));
	$topblocks = $zones['top'];
	$leftblocks = $zones['left'];
	$rightblocks = $zones['right'];
	$bottomblocks = $zones['bottom'];

	$php = trim($page['php']);
	
	$page_error = '';
	
	if ((int)$page['php_enabled'] === 1 && $php !== ''){
		$php = preg_replace('/^<\?php(?=\s|$)/i', '', $php, 1);

		home_set_render_error_handler("Page '{$page['title']}' (ID: {$page['id']}) - PHP");

		try {
			eval($php);
		}
		catch (\Throwable $e){
			$page_error = home_page_error($page, 'PHP', $e);
		}
		finally {
			restore_error_handler();
		}
	}
$centerblocks = $page_error;

if ($page_error === ''){
	$content = $page['content'];

	// Continue with our existing heredoc evaluation.
	do {
		$delimiter = 'SITEPAGES_'.bin2hex(random_bytes(8));
	} while (str_contains($content, $delimiter));
	
	home_set_render_error_handler("Page '{$page['title']}' (ID: {$page['id']}) - HTML");
	
	try {
		
		$centerblocks = eval("return <<<{$delimiter}\n".$content."\n{$delimiter};");
	}
	catch (\Throwable $e){
		$centerblocks = home_page_error($page, 'HTML', $e);
	}
	finally {
		restore_error_handler();
	}
}
	$template = $templates->get('sitepages_main', 0);
	$layout_class = 'sp-layout-page';

if (trim($leftblocks) !== ''){
	$layout_class .= ' sp-has-left';
}

if (trim($rightblocks) !== ''){
	$layout_class .= ' sp-has-right';
}
$template_failed = false;
//error_log($layout_class);
	do {
		$delimiter = 'SITEPAGES_'.bin2hex(random_bytes(8));
	} while (str_contains($template, $delimiter));
	$page_title = $page['title'];
	home_set_render_error_handler("Template 'sitepages_main' - Page '{$page['title']}' (ID: {$page['id']})");
	try {
		
		$main = eval("return <<<{$delimiter}\n".$template."\n{$delimiter};");
	}
	catch (\Throwable $e){
		error_log("Site Pages - Template 'sitepages_main' - Page '{$page['title']}' (ID: {$page['id']}): ".$e->getMessage().' - Line: '.$e->getLine().' - File: '.$e->getFile());
		$template_failed = true;
	}
	finally {
		restore_error_handler();
	}
	if ($template_failed){
		error($lang->sitepages_template_error);
	}

	return $main;
}

function home_set_render_error_handler(string $context): void {
	global $error_handler, $lang;

	set_error_handler(static function($type, $message, $file, $line) use ($context, $error_handler){
		$message = 'Site Pages - '.htmlspecialchars_uni($context).': '.$message;
	
		return $error_handler->error_callback($type, $message, $file, $line);
	});
}

function home_block_error(array $block, string $source, \Throwable $e): string {
	global $lang;
	error_log("Site Pages - Block '{$block['title']}' (ID: {$block['id']}) - {$source}: ".$e->getMessage().' - Line: '.$e->getLine().' - File: '.$e->getFile());

	return '<div class="sp-block-error">'.$lang->sprintf($lang->sitepages_block_error, '<b>'.htmlspecialchars_uni($block['title']).'</b>').'</div>';

}

function home_page_error(array $page, string $source, \Throwable $e): string {
	global $lang;
	error_log("Site Pages - Page '{$page['title']}' (ID: {$page['id']}) - {$source}: ".$e->getMessage().' - Line: '.$e->getLine().' - File: '.$e->getFile());
	
	return '<div class="sp-block-error">'.$lang->sprintf($lang->sitepages_page_error, '<b>'.htmlspecialchars_uni($page['title']).'</b>').'</div>';
}