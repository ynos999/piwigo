<?php
/*
Plugin Name: user delete photo
Version: 14.0.a
Description: Users can delete their photos (option on the photo page)
Plugin URI: http://piwigo.org/ext/extension_view.php?eid=690
Author: ddtddt
Author URI: http://temmii.com/piwigo/
Has Settings: webmaster
*/

// +-----------------------------------------------------------------------+
// | user delete photo plugin for piwigo by TEMMII                         |
// +-----------------------------------------------------------------------+
// | Copyright(C) 2013 - 2023 ddtddt             http://temmii.com/piwigo/ |
// +-----------------------------------------------------------------------+
// | This program is free software; you can redistribute it and/or modify  |
// | it under the terms of the GNU General Public License as published by  |
// | the Free Software Foundation                                          |
// |                                                                       |
// | This program is distributed in the hope that it will be useful, but   |
// | WITHOUT ANY WARRANTY; without even the implied warranty of            |
// | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU      |
// | General Public License for more details.                              |
// |                                                                       |
// | You should have received a copy of the GNU General Public License     |
// | along with this program; if not, write to the Free Software           |
// | Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307, |
// | USA.                                                                  |
// +-----------------------------------------------------------------------+

if (!defined('PHPWG_ROOT_PATH')) die('Hacking attempt!');

global $prefixeTable;

define('UDP_DIR' , basename(dirname(__FILE__)));
define('UDP_PATH' , PHPWG_PLUGINS_PATH . UDP_DIR . '/');
define('UDP_ADMIN',get_root_url().'admin.php?page=plugin-'.UDP_DIR);

add_event_handler('loading_lang', 'user_delete_photo_loading_lang');	  
function user_delete_photo_loading_lang(){
  load_language('plugin.lang', UDP_PATH);
}

 // Plugin on picture page
if (script_basename() == 'picture'){  
  include_once(dirname(__FILE__).'/initpicture.php');
}

?>