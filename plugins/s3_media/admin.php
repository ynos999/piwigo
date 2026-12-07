<?php
/**
 * Admin page for the S3 Media plugin: an "Add video" tab (register a remote
 * video URL as a gallery photo) and a "Settings" tab (player options), routed
 * via a standard core tabsheet.
 */

defined('S3MEDIA_PATH') or die('Hacking attempt!');

global $template, $page, $conf;

$tab = in_array($_GET['tab'] ?? '', array('add', 'browse', 'migrate', 'config'), true) ? $_GET['tab'] : 'add';

include_once(PHPWG_ROOT_PATH . 'admin/include/tabsheet.class.php');
$tabsheet = new tabsheet();
$tabsheet->set_id('s3_media');
$tabsheet->add('add', l10n('Add single s3 media'), S3MEDIA_ADMIN . '-add');
$tabsheet->add('browse', l10n('Add multiple s3 media'), S3MEDIA_ADMIN . '-browse');
$tabsheet->add('migrate', l10n('Migrate'), S3MEDIA_ADMIN . '-migrate');
$tabsheet->add('config', l10n('Settings'), S3MEDIA_ADMIN . '-config');
$tabsheet->select($tab);
$tabsheet->assign();

// each tab page sets the 's3media_content' template handle
include(S3MEDIA_PATH . 'admin/' . $tab . '.php');

$template->assign(array(
  'S3MEDIA_PATH'  => S3MEDIA_PATH,
  'S3MEDIA_ADMIN' => S3MEDIA_ADMIN,
));

$template->assign_var_from_handle('ADMIN_CONTENT', 's3media_content');
