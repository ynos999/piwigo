<?php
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

class user_delete_photo_maintain extends PluginMaintain
{
  function install($plugin_version, &$errors=array())
  {
	$query = 'INSERT INTO ' . CONFIG_TABLE . ' (param,value,comment) VALUES ("udp","Categories","user delete photo");';
    pwg_query($query);
  }

  function update($old_version, $new_version, &$errors=array())
  {
  }

  function uninstall()
  {
	conf_delete_param('udp');
  }
}
