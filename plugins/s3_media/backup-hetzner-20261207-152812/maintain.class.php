<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/**
 * Maintenance hooks exposed to the plugin manager. Must extend PluginMaintain
 * and be named "<PLUGINID>_maintain" where PLUGINID is the plugin directory
 * name (s3_media).
 */
class s3_media_maintain extends PluginMaintain
{
  private $default_conf = array(
    // player height cap in px; the player scales down to fit, never up
    'max_height' => 480,
    // show the player control bar
    'controls'   => true,
    // start playback automatically on the picture page
    'autoplay'   => false,
    // <video preload>: 'none' | 'metadata' | 'auto'
    'preload'    => 'metadata',
    // embed PDFs in an inline iframe viewer on the picture page; when off, a
    // PDF shows its thumbnail plus a download link, like the other documents.
    // On by default, which is how PDFs behaved before this setting existed
    'embed_pdf'  => true,
    // S3-compatible API credentials (e.g. Bunny Storage): the storage zone
    // name doubles as access key id and bucket name
    's3_access_key'        => '',
    's3_secret_key'        => '',
    's3_readonly_password' => '',
    's3_endpoint'          => '',
    // pull-zone base URL public media URLs are built from (bucket browser)
    's3_public_base'       => '',
    // also delete the original from the bucket when the photo is deleted
    // from the gallery; off by default — deleting remote files is not
    // something an install should start doing on its own
    'delete_remote'        => false,
    // log what the plugin is doing to the browser console (admin pages) and
    // the PHP error log (server side); off by default — it is a diagnostic
    'debug'                => false,
  );

  private $table;

  function __construct($plugin_id)
  {
    global $prefixeTable;

    parent::__construct($plugin_id);
    $this->table = $prefixeTable . 'image_s3media';
  }

  function install($plugin_version, &$errors = array())
  {
    global $conf, $prefixeTable;

    // adopt an install made under the old plugin id "s3_video": take over its
    // table, config blob and plugin registration so nothing is lost
    $old_table = $prefixeTable . 'image_s3video';
    if (!pwg_db_num_rows(pwg_query('SHOW TABLES LIKE \'' . $this->table . '\';'))
      && pwg_db_num_rows(pwg_query('SHOW TABLES LIKE \'' . $old_table . '\';')))
    {
      pwg_query('RENAME TABLE `' . $old_table . '` TO `' . $this->table . '`;');
    }
    if (empty($conf['s3_media']) && !empty($conf['s3_video']))
    {
      $old = safe_unserialize($conf['s3_video']);
      if (is_array($old))
      {
        conf_update_param('s3_media', $old, true);
      }
      conf_delete_param('s3_video');
    }
    // drop the old id's plugins-table row so it cannot linger as "missing"
    pwg_query('DELETE FROM `' . $prefixeTable . 'plugins` WHERE id = \'s3_video\';');

    if (empty($conf['s3_media']))
    {
      // conf_update_param serializes + escapes; third arg updates the global too
      conf_update_param('s3_media', $this->default_conf, true);
    }
    else
    {
      // merge in any keys added since the saved config was written
      $old = safe_unserialize($conf['s3_media']);
      $old = array_merge($this->default_conf, is_array($old) ? $old : array());
      conf_update_param('s3_media', $old, true);
    }

    // one row per registered media file; image_id is the poster photo's id
    $query = '
CREATE TABLE IF NOT EXISTS `' . $this->table . '` (
  `image_id` mediumint(8) unsigned NOT NULL,
  `url` varchar(1024) NOT NULL,
  `mimetype` varchar(255) NOT NULL,
  `type` varchar(16) NOT NULL DEFAULT \'video\',
  `width` smallint(5) unsigned DEFAULT NULL,
  `height` smallint(5) unsigned DEFAULT NULL,
  `meta` text DEFAULT NULL,
  PRIMARY KEY (`image_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8
;';
    pwg_query($query);

    // migration: mimetype was varchar(64), which is shorter than three of the
    // MIME strings s3media_ext_map() itself emits -- pptx is 73 characters,
    // docx 71, xlsx 65 -- so registering any OOXML document died on
    // "Data too long for column 'mimetype'" under STRICT_TRANS_TABLES, after
    // the poster photo had already been created.
    $result = pwg_query('SHOW COLUMNS FROM `' . $this->table . '` LIKE \'mimetype\';');
    if (pwg_db_num_rows($result))
    {
      $column = pwg_db_fetch_assoc($result);
      if (isset($column['Type']) and 'varchar(255)' != strtolower($column['Type']))
      {
        pwg_query('
ALTER TABLE `' . $this->table . '`
  MODIFY `mimetype` varchar(255) NOT NULL
;');
      }
    }

    // migration: installs created before the type column existed (all rows
    // were videos, matching the column default)
    $result = pwg_query('SHOW COLUMNS FROM `' . $this->table . '` LIKE \'type\';');
    if (!pwg_db_num_rows($result))
    {
      pwg_query('
ALTER TABLE `' . $this->table . '`
  ADD COLUMN `type` varchar(16) NOT NULL DEFAULT \'video\' AFTER `mimetype`
;');
    }

    // migration: installs created before the meta column existed. A JSON
    // object of the open-ended per-media facts (file size, page count, and
    // whatever gets added later) — deliberately schemaless, so a new fact
    // needs no further ALTER. Existing rows stay NULL until the Settings
    // tab's backfill fills them in.
    $result = pwg_query('SHOW COLUMNS FROM `' . $this->table . '` LIKE \'meta\';');
    if (!pwg_db_num_rows($result))
    {
      pwg_query('
ALTER TABLE `' . $this->table . '`
  ADD COLUMN `meta` text DEFAULT NULL AFTER `height`
;');
    }
  }

  function activate($plugin_version, &$errors = array())
  {
    // handle (re)activation the same as install, so a config key or table
    // that went missing gets re-seeded
    $this->install($plugin_version, $errors);
  }

  function deactivate()
  {
  }

  function update($old_version, $new_version, &$errors = array())
  {
    // handle install + update in the same method
    $this->install($new_version, $errors);
  }

  function uninstall()
  {
    conf_delete_param('s3_media');

    // The poster photos stay in the gallery as ordinary images (nothing on
    // S3 is touched either) — we only forget the video URLs.
    pwg_query('DROP TABLE IF EXISTS `' . $this->table . '`;');
  }
}
