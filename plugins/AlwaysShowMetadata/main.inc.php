<?php
/*
Plugin Name: AlwaysShowMetadata
Version: 12.0.a
Description: Always Show Metadata
Plugin URI: http://piwigo.org/ext/extension_view.php?eid=856
Author: ddtddt
Author URI: http://temmii.com/piwigo/
*/
// +-----------------------------------------------------------------------+
// | AlwaysShowMetadata plugin for piwigo by TEMMII                        |
// +-----------------------------------------------------------------------+
// | Copyright(C) 2017 - 2021 ddtddt             http://temmii.com/piwigo/ |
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

add_event_handler('loc_begin_picture','showmeta');

function showmeta(){
  pwg_set_session_var('show_metadata', 1 );
}


?>