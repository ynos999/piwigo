<?php
/**
 * "Settings" tab: player options (height cap, controls, autoplay, preload).
 */

defined('S3MEDIA_PATH') or die('Hacking attempt!');

global $template, $page, $conf;

if (isset($_POST['save_config']))
{
  check_pwg_token();

  $max_height = (int)($_POST['max_height'] ?? 0);
  if ($max_height < 100 or $max_height > 4320)
  {
    $page['errors'][] = l10n('Maximum height must be between 100 and 4320 pixels');
  }
  else
  {
    $endpoint = trim($_POST['s3_endpoint'] ?? '');
    if ('' !== $endpoint && !preg_match('#^https?://#i', $endpoint))
    {
      $endpoint = 'https://' . $endpoint;
    }

    $public_base = trim($_POST['s3_public_base'] ?? '');
    if ('' !== $public_base && !preg_match('#^https?://#i', $public_base))
    {
      $public_base = 'https://' . $public_base;
    }

    // Secrets are never rendered back into the form (see config.tpl), so an
    // empty field means "unchanged", not "clear". Keeping the stored value is
    // what makes it safe to leave them out of the HTML: saving any other
    // setting would otherwise wipe the credentials. Clearing is explicit,
    // via the "forget" checkbox beside each field.
    $old = is_array($conf['s3_media']) ? $conf['s3_media'] : array();

    $secret = trim($_POST['s3_secret_key'] ?? '');
    if ('' === $secret && empty($_POST['s3_secret_key_clear']))
    {
      $secret = (string)($old['s3_secret_key'] ?? '');
    }

    $readonly = trim($_POST['s3_readonly_password'] ?? '');
    if ('' === $readonly && empty($_POST['s3_readonly_password_clear']))
    {
      $readonly = (string)($old['s3_readonly_password'] ?? '');
    }

    $conf['s3_media'] = array(
      'max_height' => $max_height,
      'controls'   => !empty($_POST['controls']),
      'autoplay'   => !empty($_POST['autoplay']),
      'preload'    => in_array($_POST['preload'] ?? '', array('none', 'metadata', 'auto'), true)
        ? $_POST['preload'] : 'metadata',
      'embed_pdf'  => !empty($_POST['embed_pdf']),
      's3_access_key'        => trim($_POST['s3_access_key'] ?? ''),
      's3_bucket'            => trim($_POST['s3_bucket'] ?? ''),
      's3_secret_key'        => $secret,
      's3_readonly_password' => $readonly,
      's3_endpoint'          => $endpoint,
      's3_public_base'       => $public_base,
      'delete_remote'        => !empty($_POST['delete_remote']),
      'debug'                => !empty($_POST['debug']),
    );
    conf_update_param('s3_media', $conf['s3_media'], true);

    $page['infos'][] = l10n('Your configuration settings are saved');
  }
}

// merge in defaults for keys added after this install's config was saved
$s3media_conf = array_merge(
  array(
    'embed_pdf'            => true,
    's3_access_key'        => '',
    's3_bucket'            => '',
    's3_secret_key'        => '',
    's3_readonly_password' => '',
    's3_endpoint'          => '',
    's3_public_base'       => '',
    'delete_remote'        => false,
    'debug'                => false,
  ),
  is_array($conf['s3_media']) ? $conf['s3_media'] : array()
);

// The secrets themselves are deliberately NOT handed to the template: a
// password input still carries its value in the page source, so rendering them
// back would expose the Secret Access Key to anyone who can view source on the
// Settings page. The template only needs to know whether one is stored, so it
// can say so and leave the field empty.
$s3media_has = array(
  's3_secret_key'        => '' !== (string)$s3media_conf['s3_secret_key'],
  's3_readonly_password' => '' !== (string)$s3media_conf['s3_readonly_password'],
);
unset($s3media_conf['s3_secret_key'], $s3media_conf['s3_readonly_password']);

$template->assign(array(
  'S3MEDIA_CONF'    => $s3media_conf,
  'S3MEDIA_HAS'     => $s3media_has,
  'S3MEDIA_VERSION' => S3MEDIA_VERSION,
  'PWG_TOKEN'       => get_pwg_token(),
));

$template->set_filename('s3media_content', realpath(S3MEDIA_PATH . 'admin/template/config.tpl'));
