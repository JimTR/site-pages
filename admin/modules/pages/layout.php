<?php
// Disallow direct access to this file.
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')){
	die('Direct initialization of this file is not allowed.');
}

require_once __DIR__.'/functions.php';

function home_page_layout( int $page_id ){
	if ($page_id < 1) {
		return false;
	}
	global $mybb, $db, $page, $lang, $cache,$plugins;
	$query = $db->simple_select('pages_blocks', '*');
	$available_blocks = home_fetch_all($query); // build a multi select from this data
	//print_r($available_blocks);
	$a_blocks ='<select id="available_blocks" multiple size="7">';
	foreach($available_blocks as $block){
		$title = htmlspecialchars_uni($block['title']);
		$a_blocks.= "<option value='{$block["id"]}'>{$title}</option>";
	}
	$a_blocks .="</select>";
	$query = $db->query("SELECT l.*, b.title FROM ".TABLE_PREFIX."pages_layout l    LEFT JOIN ".TABLE_PREFIX."pages_blocks b ON (l.block_id = b.id) WHERE l.page_id = '{$page_id}'  ORDER BY l.zone, l.display_order");
	$page_blocks = home_fetch_all($query);
	$c_blocks = '<select id="current_blocks" name="blocks[]" multiple size="7">';
	foreach ($page_blocks as $block) {
		switch ($block['zone']){
			case 0:
				$zone = $lang->pages_blocks_zonetop;
				break;
			case 1:
				$zone = $lang->pages_blocks_zoneleft;
				break;
			case 2:
				$zone = $lang->pages_blocks_zoneright;
				break;
			case 3:
				$zone = $lang->pages_blocks_zonebottom;
				break;
		}
		$title = htmlspecialchars_uni($block['title']);
		$title_mode = (int)$block['title_mode'];

		$c_blocks .= '<option value="'.(int)$block['block_id'].'" data-zone="'.(int)$block['zone'].'" data-title="'.$title.'" data-title-mode="'.$title_mode.'">'.$title.' ('.htmlspecialchars_uni($zone).')</option>';
	}
	$c_blocks .="</select>";
	// start the from
	$zone_blocks = '<select id="zone_blocks" size="7">';
	$zone_blocks .= '<option value="" disabled selected>'.htmlspecialchars_uni($lang->pages_layout_no_blocks).'</option>';
	$zone_blocks .= '</select>';
	$form = new Form("index.php?module=pages/pages&action=layout&id=$page_id", "post","layout_form",array('id' =>'layout_form'));

	ob_start();
	$radio_options = array(
		$form->generate_radio_button("zone", 0, $lang->pages_blocks_zonetop, array("checked" => true)),
		$form->generate_radio_button("zone", 1, $lang->pages_blocks_zoneleft, array("checked" => false)),
		$form->generate_radio_button("zone", 2, $lang->pages_blocks_zoneright, array("checked" => false)),
		$form->generate_radio_button("zone", 3, $lang->pages_blocks_zonebottom, array("checked" => false))
	);
	echo $form->generate_hidden_field('my_post_key', $mybb->post_code);
	echo $form->generate_hidden_field('do','savelayout');
	echo  $form->generate_hidden_field('id',$page_id);
	$test = $_SERVER['QUERY_STRING'];
	$zone_radios = implode('',$radio_options);
	$form_container = new FormContainer(""); // title the form however this should be titled at the modal & not here the title should be removed
	$form_container->output_row("","","<div><div style='float:left'><b>{$lang->pages_layout_select_zone}</b></div><div style='float:left'>$zone_radios</div></div>",'');
	$a = "<div style='float:left;width:33%;'><span style='float:left;padding-bottom: 2%;padding-right:2%;'><b>{$lang->pages_layout_available_blocks}</b></span> $a_blocks</div>";
	$b ="<div style='float:left;width:33%'><span style='float:left;padding-right:2%;'><b>{$lang->pages_layout_current_blocks}</b><br></span> $c_blocks</div>";
	$zone_controls = "
	<div id='zone-controls'>
		<button type='button' id='move-up'>{$lang->pages_layout_move_up}</button>
		<button type='button' id='move-down'>{$lang->pages_layout_move_down}</button>
		<button type='button' id='remove-block'>{$lang->pages_layout_remove}</button>
	</div>
	<div id='block-title-control'>
	<b>{$lang->pages_title_enabled}:</b>
	<label><input type='radio' name='block_title_mode' value='-1' disabled> {$lang->pages_layout_default}</label>
	<label><input type='radio' name='block_title_mode' value='1' disabled> {$lang->pages_layout_on}</label>
	<label><input type='radio' name='block_title_mode' value='0' disabled> {$lang->pages_layout_off}</label>
</div>
";

$c = "
	<div style='float:left;width:33%;' id='selected-zone'>
		<span style='float:left;padding-right:4%;'><b>{$lang->pages_layout_selected_zone}</b></span>
		<div style='float:left;padding-bottom:2%;'>
			$zone_blocks
		</div>
		<div style='margin-top:1%;text-align:center;clear:both;'>
			$zone_controls
		</div>
		</div>
	</div>
";

	$form_container->output_row("","","{$b}{$a}{$c}",'');
	 //display  the form table
	 $form_container->end();
	 $buttons[] = $form->generate_submit_button($lang->pages_save_layout);
	 $form->output_submit_wrapper($buttons);
	 $form->end();
	 echo '<script>
		var page_blocks = '.json_encode($page_blocks, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE).';
		</script>';
	$layout_html = ob_get_clean();
	return $layout_html;
}

function home_page_layout_modal() {
	// display the modal
	global $mybb, $lang;
	$page_id = (int)$mybb->get_input('id');
	$layout = home_page_layout($page_id);
	$content = "
		<div class='modal'>
			<div class='thead'>
				{$lang->pages_layout_title}
				 <button type='button' class='modal-close' onclick='home_close_layout_modal()'>&times;</button>
			</div>
			<div class='tborder'>
				<div style='padding:15px;'>
				   $layout
				</div>
			</div>
		</div>
	";

	echo $content;
}
