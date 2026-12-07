<?php
/*
Plugin Name: S3 Media
Version: 16.7.4
Description: Register media hosted on S3-compatible storage (or any direct-file CDN, e.g. a BunnyCDN pull zone) as Piwigo photos: videos, images, documents (PDF, office files) and books (EPUB & co). The poster image lives in the gallery like a normal photo; videos stream through the VideoJS player, images display full size, PDFs embed in a viewer, and other files get a download button. Requires the VideoJS (piwigo-videojs) plugin for its bundled player assets.
Plugin URI: https://piwigo.org/ext/extension_view.php?eid=1105
Author: Greg Bosen
Author URI:
Has Settings: true
*/

/**
 * Main plugin file, loaded by Piwigo from include/common.inc.php before
 * initialization is complete. Only define constants and register event
 * handlers here (see http://piwigo.org/doc/doku.php?id=dev:plugins). The
 * function bodies live in include/functions.inc.php.
 */

defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');


// Guard against a duplicate install (e.g. both an "s3_media" and a stray
// "s3-media" copy in plugins/). Piwigo loads every plugin's main.inc.php, so
// two copies would each declare s3media_* and PHP would fatal with "Cannot
// redeclare function s3media_init()". The function bodies are in a separate
// file pulled in with include_once BELOW this guard, so if our functions
// already exist a copy has loaded first: bail out here (before the include)
// and flag the duplicate for the admin.
if (function_exists('s3media_init'))
{
  if (!function_exists('s3media_duplicate_error'))
  {
    function s3media_duplicate_error()
    {
      global $page;
      $page['errors'][] = 'S3 Media: more than one copy of the plugin is '
        . 'installed (check for both "s3_media" and "s3-media" folders in '
        . 'plugins/). Delete the extra copy; keep only "s3_media".';
    }
    add_event_handler('init', 's3media_duplicate_error');
  }
  return;
}

// The plugin folder MUST be named "s3_media" (underscore). Piwigo derives the
// maintain class name and config param from the folder, and a hyphen or other
// name yields an invalid class ("s3-media_maintain") so the plugin fails to
// activate. If the folder was extracted/renamed wrong, surface a clear error.
if (basename(dirname(__FILE__)) != 's3_media')
{
  add_event_handler('init', 's3media_bad_folder_error');
  function s3media_bad_folder_error()
  {
    global $page;
    $page['errors'][] = 'S3 Media: the plugin folder name is incorrect. '
      . 'Deactivate/uninstall it and rename the folder to "s3_media" '
      . '(with an underscore), then reactivate.';
  }
  return;
}


// +-----------------------------------------------------------------------+
// | Define plugin constants                                               |
// +-----------------------------------------------------------------------+
global $prefixeTable;

/**
 * The "Version:" value from a plugin's main file header.
 *
 * Defined here rather than in functions.inc.php because it is needed before
 * that file is included. Only the first 1 KB is read — the header is the top
 * of the file — and an unreadable or headerless file yields '' rather than a
 * fatal, since a missing version is cosmetic.
 *
 * @param string $file path to the plugin main file
 * @return string the version, or '' when it cannot be determined
 */
function s3media_header_version($file)
{
  $head = @file_get_contents($file, false, null, 0, 1024);
  if (false === $head
    or !preg_match('#^[ \t/*]*Version:\s*(.+?)\s*$#mi', $head, $m))
  {
    return '';
  }
  return $m[1];
}

define('S3MEDIA_ID',    basename(dirname(__FILE__)));
define('S3MEDIA_PATH',  PHPWG_PLUGINS_PATH . S3MEDIA_ID . '/');
// read back from this file's own "Version:" header, so the release version
// lives in exactly one place and cannot drift out of sync with it
define('S3MEDIA_VERSION', s3media_header_version(__FILE__));
define('S3MEDIA_TABLE', $prefixeTable . 'image_s3media');
define('S3MEDIA_ADMIN', get_root_url() . 'admin.php?page=plugin-' . S3MEDIA_ID);

// The VideoJS (piwigo-videojs) plugin ships the video.js 7 player assets we
// embed. Root-relative so it works from any of the multisite domains.
define('S3MEDIA_VJS_DIR', PHPWG_PLUGINS_PATH . 'piwigo-videojs/video-js-7/');


// load the function bodies (guarded above against a duplicate install)
include_once(S3MEDIA_PATH . 'include/functions.inc.php');


// +-----------------------------------------------------------------------+
// | Add event handlers                                                    |
// +-----------------------------------------------------------------------+

// init the plugin (load language, unserialize config)
add_event_handler('init', 's3media_init');

// On picture.php, detect that the current element is a registered S3 video
// and swap the default <img> renderer for our video player.
add_event_handler('picture_pictures_data', 's3media_prepare_picture');

// Drop our table rows when the poster photos are deleted from the gallery.
//
// 'begin_delete_elements', not 'delete_elements': core fires the latter only
// after delete_element_files() has filtered the id list, and that function
// drops any id whose local files it did not remove. Our media then never
// reached the handler, so the row was cleaned up by core's own DELETE while
// the remote file silently stayed in the bucket — "Delete originals from S3"
// appeared to do nothing, with no error. The begin_ event runs first, with the
// complete list, and while our rows still exist to be read.
add_event_handler('begin_delete_elements', 's3media_delete_elements');

if (defined('IN_ADMIN'))
{
  // admin plugins menu link -> the "Add video" page
  add_event_handler('get_admin_plugin_menu_links', 's3media_admin_plugin_menu_links');

  // "Add S3" link in the left drawer's Photos/Media section, after "Add"
  add_event_handler('loc_begin_admin', 's3media_admin_menu_setup');

  // "S3 media" info card on the photo Properties page (Edit Photo)
  add_event_handler('loc_end_picture_modify', 's3media_picture_modify');
}

// ws.php method backing the Add-video page's "Fetch thumbnails" AJAX button.
// Lazy-included only when the ws service is actually built (see
// PluginInfos->fireEvent in ws.php), so the extra file never loads on
// ordinary gallery/admin requests.
add_event_handler(
  'ws_add_methods',
  's3media_ws_add_methods',
  EVENT_HANDLER_PRIORITY_NEUTRAL,
  S3MEDIA_PATH . 'include/ws_functions.inc.php'
);
