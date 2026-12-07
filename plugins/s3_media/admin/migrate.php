<?php
/**
 * "Migrate" tab: move local originals (from the caddie) to S3. The listing
 * is rendered server-side; the destination folder is picked via ws
 * s3_media.listBucket and each migration runs through ws s3_media.migrate.
 */

defined('S3MEDIA_PATH') or die('Hacking attempt!');

global $template, $page, $conf, $user;

$c = is_array($conf['s3_media']) ? $conf['s3_media'] : array();

$missing = array();
if (empty($c['s3_access_key']))  $missing[] = l10n('Access Key ID / Bucket name');
if (empty($c['s3_secret_key']))  $missing[] = l10n('Secret Access Key');
if (empty($c['s3_endpoint']))    $missing[] = l10n('S3 Region Endpoint URL');
if (null === s3media_public_base()) $missing[] = l10n('Public URL base');

// the current user's caddie, with s3 registration state
$query = '
SELECT i.id, i.file, i.path, i.filesize, i.width, i.height,
       s.image_id AS s3_registered
  FROM ' . CADDIE_TABLE . ' c
    JOIN ' . IMAGES_TABLE . ' i ON i.id = c.element_id
    LEFT JOIN ' . S3MEDIA_TABLE . ' s ON s.image_id = i.id
  WHERE c.user_id = ' . (int)$user['id'] . '
  ORDER BY i.file
;';
$result = pwg_query($query);

$elements = array();
while ($row = pwg_db_fetch_assoc($result))
{
  $media = s3media_media_from_ext(get_extension($row['path']));
  $elements[] = array(
    'ID'         => (int)$row['id'],
    'FILE'       => $row['file'],
    'TYPE'       => null !== $media ? $media[1] : null,
    'SIZE_KB'    => (int)$row['filesize'],
    'REGISTERED' => !empty($row['s3_registered']),
    'ELIGIBLE'   => null !== $media && empty($row['s3_registered']),
  );
}

$template->assign(array(
  'PWG_TOKEN'     => get_pwg_token(),
  'S3_READY'      => empty($missing),
  'S3_MISSING'    => implode(', ', $missing),
  'S3_CONFIG_URL' => S3MEDIA_ADMIN . '-config',
  'elements'      => $elements,
));

$template->set_filename('s3media_content', realpath(S3MEDIA_PATH . 'admin/template/migrate.tpl'));
