<?php
/**
 * "Add multiple s3 media" tab: browse the configured S3 bucket, select media
 * files and register them into an album. Render-only — navigation goes
 * through ws s3_media.listBucket and each add through ws s3_media.add.
 */

defined('S3MEDIA_PATH') or die('Hacking attempt!');

global $template, $page, $conf;

$c = is_array($conf['s3_media']) ? $conf['s3_media'] : array();

// everything the browser needs before it can work; the public base can be
// derived from a Bunny storage zone, so only flag it when underivable
$missing = array();
if (empty($c['s3_access_key']))  $missing[] = l10n('Access Key ID / Bucket name');
if (empty($c['s3_secret_key']) && empty($c['s3_readonly_password']))
{
  $missing[] = l10n('Secret Access Key or Read-only password');
}
if (empty($c['s3_endpoint']))    $missing[] = l10n('S3 Region Endpoint URL');
if (null === s3media_public_base()) $missing[] = l10n('Public URL base');

$template->assign(array(
  'PWG_TOKEN'      => get_pwg_token(),
  'CACHE_KEYS'     => get_admin_client_cache_keys(array('categories')),
  'S3_READY'       => empty($missing),
  'S3_MISSING'     => implode(', ', $missing),
  'S3_CONFIG_URL'  => S3MEDIA_ADMIN . '-config',
));

$template->set_filename('s3media_content', realpath(S3MEDIA_PATH . 'admin/template/browse.tpl'));
