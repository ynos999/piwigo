<?php
/**
 * "Add video" tab: register a remote (S3/CDN) video URL as a gallery photo.
 * Classic POST form, same flow as the gvideo plugin's add page.
 */

defined('S3MEDIA_PATH') or die('Hacking attempt!');

global $template, $page, $conf;

if (isset($_POST['add_video']))
{
  check_pwg_token();

  $_POST['url'] = trim($_POST['url'] ?? '');
  $_POST['title'] = trim($_POST['title'] ?? '');
  $_POST['width'] = trim($_POST['width'] ?? '');
  $_POST['height'] = trim($_POST['height'] ?? '');
  $_POST['poster_pick'] = trim($_POST['poster_pick'] ?? '');
  $_POST['play_icon'] = !empty($_POST['play_icon']);

  $video = null;

  if (empty($_POST['category']))
  {
    $page['errors'][] = l10n('Select an album');
  }

  if (empty($_POST['url']))
  {
    $page['errors'][] = l10n('Please fill the media URL');
  }
  else if (is_string($video = s3media_parse_url($_POST['url'])))
  {
    $page['errors'][] = $video;
    $video = null;
  }

  // width/height: both empty (unknown) or both positive integers
  if (('' === $_POST['width']) xor ('' === $_POST['height']))
  {
    $page['errors'][] = l10n('Fill both width and height, or leave both empty');
  }
  else if ('' !== $_POST['width']
    && (!preg_match('#^[0-9]+$#', $_POST['width']) or !preg_match('#^[0-9]+$#', $_POST['height'])))
  {
    $page['errors'][] = l10n('Width and height must be integers');
  }

  if (empty($page['errors']) && null !== $video)
  {
    $image_id = s3media_add_video($video, $_POST);

    // A failure comes back as a message string, but so can a success:
    // add_uploaded_file() returns the reused row's id -- a database string --
    // when its duplicate detection matches an existing photo. Only a
    // non-numeric string is an error.
    if (is_string($image_id) and !ctype_digit($image_id))
    {
      $page['errors'][] = $image_id;
    }
    else
    {
      $query = '
SELECT id, name, permalink
  FROM ' . CATEGORIES_TABLE . '
  WHERE id = ' . (int)$_POST['category'] . '
;';
      $category = pwg_db_fetch_assoc(pwg_query($query));

      $page['infos'][] = l10n(
        'Media successfully added. <a href="%s">View</a>',
        make_picture_url(array(
          'image_id' => $image_id,
          'category' => $category,
        ))
      );

      // move the poster out of the lounge so it is visible immediately
      if (function_exists('empty_lounge'))
      {
        empty_lounge();
      }

      unset($_POST);
    }
  }
}

if (!isset($_POST['url']))
{
  $_POST = array(
    'category'    => '',
    'title'       => '',
    'url'         => '',
    'width'       => '',
    'height'      => '',
    'poster_pick' => '',
    'play_icon'   => true,
  );
}

// ext => media type, for the client-side type detection in add.tpl
$ext_types = array();
foreach (s3media_ext_map() as $ext => $media)
{
  $ext_types[$ext] = $media[1];
}

$template->assign(array(
  'POST'       => $_POST,
  'PWG_TOKEN'  => get_pwg_token(),
  'CACHE_KEYS' => get_admin_client_cache_keys(array('categories')),
  'VJS_PLUGIN_MISSING' => !file_exists(S3MEDIA_VJS_DIR . 'video.min.js'),
  'S3MEDIA_EXT_TYPES'  => json_encode($ext_types),
));

$template->set_filename('s3media_content', realpath(S3MEDIA_PATH . 'admin/template/add.tpl'));
