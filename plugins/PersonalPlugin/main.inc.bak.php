<?php
/*
Plugin Name: Personas spraudni
Version: 1.0
Description: Personas spraudni
Plugin URI: http://piwigo.org
Author:
Author URI:
*/
add_event_handler('loc_end_page_tail', 'removecontact');

  function removecontact() {
    global $template;
   
    $template->clear_assign('CONTACT_MAIL');
    }



?>