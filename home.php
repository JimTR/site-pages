<?php
/***************************************************************
 * Home Pages
 * Copyright Â© 2026 PhpOryx, All Rights Reserved
 *
 * Website: http://www.phporyx.co.uk/
 * License: http://creativecommons.org/licenses/by-nc-sa/3.0/
 ***************************************************************/

define("IN_MYBB", 1);
define("IN_PORTAL", 1);
define('THIS_SCRIPT', 'home.php');
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

// set the path to your forums directory here (without trailing slash)
// end editing
$doc_root = __DIR__;
//$templatelist = "pro_portal,pro_portal_left,pro_portal_page,pro_portal_right,pro_portal_block,pro_portal_announcement,calendar_mini,calendar_mini_weekrow,calendar_mini_weekrow_day,calendar_mini_weekdayheader, multipage, multipage_nextpage, multipage_page, multipage_page_current";
if(!is_file( "$doc_root/global.php")){die("forum dir appears invalid");}
require_once "$doc_root/global.php";
require_once MYBB_ROOT."inc/functions_post.php";
require_once MYBB_ROOT."inc/functions_user.php";
require_once MYBB_ROOT."inc/class_parser.php";
$parser = new postParser;
$proportal = new page;
$templatelist .= "pro_portal,pro_portal_left,pro_portal_page,pro_portal_right,pro_portal_block,pro_portal_announcement,calendar_mini,calendar_mini_weekrow,calendar_mini_weekrow_day,calendar_mini_weekdayheader, multipage, multipage_nextpage, multipage_page, multipage_page_current";
if($mybb->settings['home_disable']){ redirect("/index.php");}
// Dynamic year for copyright footer (auto-updates each year)
$portal_year = date("Y");
// Load portal language phrases
$lang->load("pro_portal");
// Check is portal installed
if(!$db->table_exists("portal_blocks") || !$db->table_exists("portal_pages") || !$db->table_exists("portal_settings")){error($lang->is_not_installed);}
// Fetch the current URL
$page_url = get_current_location();
//die($page_url);
//if(empty($navbits) && isset($_GET['page']) ){add_breadcrumb("Home", "portal.php");}
$plugins->run_hooks("pages_start");
// Construct portal settings
//print_r($navbits);
//print_r($_GET);
if(empty($navbits) && isset($_GET['page']) ){
	add_breadcrumb("Home", THIS_SCRIPT);
	//echo "added breadcrumb";
}
//print_r($navbits);
$options = array(
	"order_by" => "id",
	"order_dir" => "ASC"
);
$query = $db->simple_select("portal_settings", "*", "", $options);
while($setting = $db->fetch_array($query)){
	$setting['value'] = str_replace("\"", "\\\"", $setting['value']);
	$psettings[$setting['name']] = $setting['value'];
}
$proportal->settings = &$psettings;

// Newsticker defaults
$pp_nt_defaults = array(
	'newsticker_enabled' => '0',
	'newsticker_mode' => 'horizontal',
	'newsticker_fids' => '2',
	'newsticker_limit' => '10',
	'newsticker_speed' => '15000'
);
foreach($pp_nt_defaults as $k => $v){
	if(!isset($settings[$k])){$settings[$k] = $v;}
}
//require_once MYBB_ROOT."portal/inc/newsticker.php";

/**
 * Inject responsive CSS + Font Awesome + layout class (existing installs safe)
 */




// Defaults for newsticker if missing (existing installs)
$pp_nt_defaults = array(
	'newsticker_enabled' => '0',
	'newsticker_mode' => 'horizontal',
	'newsticker_fids' => '2',
	'newsticker_limit' => '10',
	'newsticker_speed' => '15000'
);
foreach($pp_nt_defaults as $k => $v)
{
	if(!isset($settings[$k]))
	{
		$settings[$k] = $v;
	}
}


// This allows users to login if the portal is stored offsite or in a different directory
// Login is handled by MyBB core (member.php) for security on modern MyBB/PHP
if(isset($mybb->input['action']) && $mybb->input['action'] == "do_login")
{
	redirect("member.php?action=login");
}

// Define portal-related seo urls
if($mybb->settings['seourls'] == "yes" || ($mybb->settings['seourls'] == "auto" && $_SERVER['SEO_SUPPORT'] == 1)){define('PAGE_URL', "page-{page}.html");}
else{define('PAGE_URL', "home.php?page={page}");}

// Choosing portal template by column setting
if($proportal->settings['portalcolumns'] == "left"){ $portaltemplate = "pro_portal_left"; }
elseif($proportal->settings['portalcolumns'] == "right"){ $portaltemplate = "pro_portal_right"; }
else{ $portaltemplate = "pro_portal"; }

// Getting center module
if($mybb->input['page']){
	//print_r(fetch_page());
	//die();
	$page_data = fetch_page();
	//print_r($navbits);
	if(empty($navbits) && isset($_GET['page']) ){add_breadcrumb("Home", THIS_SCRIPT);}
	if($page_data && $page_data['enabled'] == "1")	{
		$content = $page_data['centerblock'];
		eval("\$centerblocks .= \"".$templates->get("pro_portal_page")."\";");
		if($page_data['show_blocks']){
			if($proportal->settings['portalcolumns'] == "left" || $proportal->settings['portalcolumns'] == "both"){	$leftblocks = fetch_blocks(0);}
			if($proportal->settings['portalcolumns'] == "right" || $proportal->settings['portalcolumns'] == "both"){$rightblocks = fetch_blocks(2);}	
		}
		else { $status = "display:none";}
		
	// Newsticker above center content
		//$newsticker = newsticker();
		eval("\$portal = \"".$templates->get($portaltemplate)."\";");
		//print_r($page_data);
		$title=$page_data['title'];
		$portal = $proportal->page_title($portal, $title); // Change page title
		// Normalize ProPortal copyright + remove any duplicate right-side credit
		$portal_year = date("Y");
		$portal = preg_replace(
			'#(<td[^>]*class="smalltext"[^>]*>)\s*(?:<a[^>]*>)?\s*Pro Portal 1\.0.*?</td>#si',
			'$1Pro Portal 1.0 &copy; 2010 DragonFever | Updated '.$portal_year.' <a href="https://community.mybb.com/user-22201.html" target="_blank">Terzier</a></td>',
			$portal
		);
		// Remove leftover duplicate fragments (right-side "Update © YEAR Terzier")
		$portal = preg_replace('#Update\s*(?:&copy;|©)\s*\d{4}\s*Terzier#si', '', $portal);
		$portal = preg_replace('#<td[^>]*>\s*(?:&nbsp;|\s)*Updated?\s*(?:&copy;|©)?\s*\d{4}\s*(?:<a[^>]*>)?Terzier(?:</a>)?\s*</td>#si', '', $portal);

		$plugins->run_hooks("home_end");
		
	if(!isset($newsticker)) { $newsticker = function_exists('proportal_build_newsticker') ? proportal_build_newsticker() : ''; }
	// Legacy templates: inject ticker + mark layout if needed (new templates already have {$newsticker})
	if(!empty($newsticker) && strpos($portal, 'ticker-container') === false && strpos($portal, 'pp-newsticker') === false){
		$pp_pos = stripos($portal, '<table width="100%"');
		if($pp_pos === false) { $pp_pos = stripos($portal, "class=\"pp-layout\""); }
		if($pp_pos !== false){$portal = substr($portal, 0, $pp_pos) . $newsticker . substr($portal, $pp_pos);		}
	}
	$proportal = new page;
	//echo "<br>{$proportal->settings['leftcolwidth']} just before responsive<br>";
	$proportal->settings = &$psettings;
	//print_r	($psettings);
	//$portal = proportal_inject_responsive($portal);
	output_page($portal);
	}             
	else {redirect("/");}
}
else{
	$centerblocks = fetch_blocks(1);// Getting center blocks
	if($proportal->settings['portalcolumns'] == "left" || $proportal->settings['portalcolumns'] == "both"){	$leftblocks = fetch_blocks(0);}
	if($proportal->settings['portalcolumns'] == "right" || $proportal->settings['portalcolumns'] == "both"){$rightblocks = fetch_blocks(2);}
	$topblocks = fetch_blocks(-1);
		//die($topblocks);
	

	// Newsticker above center content
	//$newsticker = newsticker();

	eval("\$portal = \"".$templates->get($portaltemplate)."\";");

	// Normalize ProPortal copyright + remove any duplicate right-side credit
	$portal_year = date("Y");



	$portal = preg_replace(
		'#(<td[^>]*class="smalltext"[^>]*>)\s*(?:<a[^>]*>)?\s*Pro Portal 1\.0.*?</td>#si',
		'$1Pro Portal 1.0 &copy; 2010 DragonFever | Updated '.$portal_year.' <a href="https://community.mybb.com/user-22201.html" target="_blank">Terzier</a></td>',
		$portal
	);
	// Remove leftover duplicate fragments (right-side "Update © YEAR Terzier")
	$portal = preg_replace('#Update\s*(?:&copy;|©)\s*\d{4}\s*Terzier#si', '', $portal);
	$portal = preg_replace('#<td[^>]*>\s*(?:&nbsp;|\s)*Updated?\s*(?:&copy;|©)?\s*\d{4}\s*(?:<a[^>]*>)?Terzier(?:</a>)?\s*</td>#si', '', $portal);

	$plugins->run_hooks("home_end");
	
	
	if(!isset($newsticker)) { $newsticker = function_exists('proportal_build_newsticker') ? proportal_build_newsticker() : ''; }
	// Legacy templates: inject ticker + mark layout if needed (new templates already have {$newsticker})
	if(!empty($newsticker) && strpos($portal, 'ticker-container') === false && strpos($portal, 'pp-newsticker') === false)
	{
		$pp_pos = stripos($portal, '<table width="100%"');
		if($pp_pos === false) { $pp_pos = stripos($portal, "class=\"pp-layout\""); }
		if($pp_pos !== false)
		{
			$portal = substr($portal, 0, $pp_pos) . $newsticker . substr($portal, $pp_pos);
		}
	}

	//$portal = proportal_inject_responsive($portal);
	output_page($portal);
}
function proportal_inject_responsive(&$portal){
	global $mybb;
	$bburl = rtrim($mybb->settings['bburl'], '/');
	//$css = $bburl . '/portal/css/proportal-responsive.css';
	//$fa = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css';

	//$head_extra = '<link rel="stylesheet" type="text/css" href="' . htmlspecialchars($css, ENT_QUOTES, 'UTF-8') . '" />'
	//	. '<link rel="stylesheet" href="' . $fa . '" crossorigin="anonymous" referrerpolicy="no-referrer" />';

	/*if (stripos($portal, 'proportal-responsive.css') === false) {
		if (stripos($portal, '</head>') !== false) {$portal = preg_replace('/<\/head>/i', $head_extra . '</head>', $portal, 1);} 
		else {$portal = $head_extra . $portal;}
	}*/

	// Mark first full-width layout table for mobile stacking (legacy templates)
	if (stripos($portal, 'pp-portal-layout') === false && stripos($portal, 'pp-layout') === false) {
		$portal = preg_replace('/(<table[^>]*width=["\']100%["\'][^>]*)(>)/i','$1 class="pp-portal-layout"$2',$portal,	1);
		// if class already existed on tag, may double - fix simple case
		$portal = str_replace('class="pp-portal-layout" class="', 'class="pp-portal-layout ', $portal);
	}

	return $portal;
}
function fetch_blocks($zone,$block_list=array()){
	// fetch left blocks
	global $mybb, $proportal,$templates,$db,$lang,$cache,$thread,$parser,$plugins;
	if ($fetch_blocks = $proportal->get_list("SELECT * FROM ".TABLE_PREFIX."portal_blocks WHERE zone='$zone' AND enabled='1' AND FIND_IN_SET(".$mybb->user['usergroup'].", visible) > 0 ORDER BY position")) {
		//echo "left blocks<br>";
		//print_r($fetch_blocks);
		foreach ($fetch_blocks as $result_blocks) {
			$title = $result_blocks['title'];
			//if($result_blocks['zone'] == -1){continue;}
			//print_r($result_blocks);
			$file = $result_blocks['file'];
			$content = $result_blocks['content'];
			//die(addslashes($content));
			$block = $result_blocks['block'];
			//if(!is_null($block)){echo "block = $block";}
			// Collapse block thing
			$expdisplay = '';
			$collapsed_name = "block_{$result_blocks['id']}_c";
			if(isset($collapsed[$collapsed_name]) && $collapsed[$collapsed_name] == "display: show;"){
				$expcolimage = "images/collapse_collapsed.png";
				$expdisplay = "display: none;";
				$expaltext = "[+]";
			}
			else{
				$expcolimage = "images/collapse.png";
				$expaltext = "[-]";
			}
			//if(empty($block)){die("empty block");}
			if(!empty($block)){
				file_put_contents("tmp.php",$block);
				ob_start();
				include "tmp.php";
				//$content .= addslashes(ob_get_contents());
				ob_end_clean();
				test:
				try {
					eval("\$content = \"$content\";");
				}
				catch (ParseError $e) {
					// Report error somehow
					$content = str_replace('"',"'",$content);
					goto test;
				
				}

				//eval("\$content = \"$content\";");
				if(!$result_blocks['show_title']){$dn ="display:none;";} 
				eval("\$blocks .= \"".$templates->get("pro_portal_block")."\";");
				$dn="";
				//die($blocks);
				//$blocks .= "<div style=\"padding-bottom:".$proportal->settings['horizontalspace']."px;\">".$content."</div>"; // writes the block
				unlink("tmp.php");
				continue;
			}
			
			elseif(!empty($file)){
				
				// Security: sanitize block filename (alphanumeric, dash, underscore only)
				$file = preg_replace("/[^a-zA-Z0-9_\-]/", "", (string)$file);
				if($file != "" && file_exists(MYBB_ROOT."portal/blocks/block_$file.php")) {
					ob_start();
					include MYBB_ROOT."portal/blocks/block_$file.php";
					$content .= ob_get_contents();
					ob_end_clean();
				} 
				else {$content = $lang->block_file_missing;	}
			} 
			//else {$content = $result_blocks['content'];}
			
			if($result_blocks['custom'] == "0"){
				
				eval("\$blocks .= \"".$templates->get("pro_portal_block")."\";");
			} else {
				$blocks .= "<div style=\"padding-bottom:".$proportal->settings['horizontalspace']."px;\">".$content."</div>";
			}
		}
	} 
	return $blocks;
}
function fetch_page(){
	// fetch a page
	global $mybb,$db,$templates,$proportal,$cache,$parser,$plugins,$lang;
	$page = isset($mybb->input['page']) ? $db->escape_string($mybb->input['page']) : '';
	//echo "$page<br>";
	if($page === '')	{redirect("/");	}
	$query = $db->simple_select("portal_pages", "*", "name='{$page}'");
	$page_data = $db->fetch_array($query);
	//print_r($page_data);
	$visible = explode(",", $page_data['visible']);
	if(!in_array($mybb->user['usergroup'], $visible))	{error_no_permission();	}
	$title = $page_data['title'];
	add_breadcrumb($title, $proportal->page_url($page));
	if($page_data['php_enabled']){
		$file = MYBB_ROOT."portal/pages/page_".$page.".php";
		include "$file";
	}
	$content = addslashes($page_data['content']);
	eval("\$content = \"$content\";");
	//echo $content;
	eval("\$centerblock .= \"".$templates->get("pro_portal_page")."\";");
	$data['centerblock'] = $centerblock;
	$data['show_blocks'] = $page_data['show_blocks'];
	$data['enabled'] = $page_data['enabled'];
	$data['title'] = $page_data['title'];
	return $data;
}
function newsticker(){
	// show the news ticker
	//$pp_newsticker = proportal_build_newsticker();
	//echo $pp_newsticker;
	if(!empty($pp_newsticker)){return $pp_newsticker;}
	return "";
}
class page {
	/** @var array */
	public $settings = array();
	
	/**
	 * Get results as an array.
	 *
	 * @param string Incoming query
	 */
	function get_list($query)
	{
		global $db;
	
		$result = array();
		$query = $db->query($query);
		while ($row = $db->fetch_array($query)) {
			$result[] = $row;
		}
		$db->free_result($query);
		return $result;
	}
	
	/**
	 * Build the module url.
	 *
	 * @param string Name of the module
	 */
	function module_url($module)
	{
		$link = str_replace("{module}", $module, MODULE_URL);
		return htmlspecialchars_uni($link);
	}
	
	/**
	 * Build the page url.
	 *
	 * @param string Name of the page
	 */
	function page_url($page)
	{
		$link = str_replace("{page}", $page, PAGE_URL);
		return htmlspecialchars_uni($link);
	}
	
	/**
	 * Replaces page title with the specified input.
	 *
	 * @param string Page content
	 * @param string Page title
	 */
	function page_title($content, $title)
	{
		global $mybb;
		
		$portal = preg_replace("/<title>(.*)<\/title>/", "<title>{$title} - {$mybb->settings['bbname']}</title>", $content);
		return $portal;
	}
}
?>
