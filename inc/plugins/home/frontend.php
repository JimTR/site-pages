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

if ((int)$block['show_title'] === 1){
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

		try {
			eval($php);
			$php_output = ob_get_clean();
		}
		catch (\Throwable $e){
			ob_end_clean();
			error_log('Site Pages: '.$e->getMessage());
			return '<div class="sp-block-error">Unable to render block:<b> '.htmlspecialchars_uni($block['title']).'</b></div>';
			//error("Unable to execute block PHP code {$block['title']}");
		}
	}

	do {
		$delimiter = 'SITEPAGES_'.bin2hex(random_bytes(8));
	} while (str_contains($content, $delimiter));
	
	try {
		$block_content = $php_output.eval("return <<<{$delimiter}\n".$content."\n{$delimiter};");
	}
	catch (\ParseError $e){
		error_log('Site Pages: '.$e->getMessage());
		error('Unable to render block content.');
	}
	
	$template = $templates->get($block_template, 0);
	
	do {
		$delimiter = 'SITEPAGES_'.bin2hex(random_bytes(8));
	} while (str_contains($template, $delimiter));
	
	try {
		$main = eval("return <<<{$delimiter}\n".$template."\n{$delimiter};");
	}
	catch (\ParseError $e){
		error_log('Site Pages: '.$e->getMessage());
		error('Unable to render the block template.');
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
	SELECT l.zone, l.display_order, b.*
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

	$block['content'] = home_render_block($block);
	$zones[$zone_names[$zone]] .= '<div class="sp-block-wrap">'.$block['content'].'</div>';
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

	if ((int)$page['php_enabled'] === 1 && $php !== ''){
		$php = preg_replace('/^<\?php(?=\s|$)/i', '', $php, 1);

		try {
			eval($php);
		}
		catch (\Throwable $e){
			error_log('Site Pages: '.$e->getMessage());
			error('Unable to execute page PHP code.');
		}
	}

	$content = $page['content'];

	// Continue with our existing heredoc evaluation.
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
	$layout_class = 'sp-layout-page';

if (trim($leftblocks) !== ''){
	$layout_class .= ' sp-has-left';
}

if (trim($rightblocks) !== ''){
	$layout_class .= ' sp-has-right';
}

//error_log($layout_class);
	do {
		$delimiter = 'SITEPAGES_'.bin2hex(random_bytes(8));
	} while (str_contains($template, $delimiter));
	$page_title = $page['title'];
		try {
		$main = eval("return <<<{$delimiter}\n".$template."\n{$delimiter};");
	}
	catch (\ParseError $e){
		error_log('Site Pages: '.$e->getMessage());
		error('Unable to render the page template.');
	}

	return $main;
}

