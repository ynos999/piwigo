<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/**
 * Web-service methods for the S3 Media plugin. Registered on 'ws_add_methods'
 * (lazy-included by main.inc.php) and used by the Add-video page's "Fetch
 * thumbnails" AJAX button.
 */

/**
 * Register this plugin's ws.php methods.
 *
 * Hooked on the 'ws_add_methods' event (see main.inc.php).
 *
 * @param array $arr trigger_notify payload; $arr[0] is the PwgServer instance
 * @return void
 */
function s3media_ws_add_methods($arr)
{
  $service = &$arr[0];

  $service->addMethod(
    's3_media.getThumbnails',
    'ws_s3media_get_thumbnails',
    array(
      'pwg_token' => array(),
      'url'       => array(),
    ),
    'Extract candidate poster frames (one every 10s from the start, max 5) from a remote video with ffmpeg.',
    null,
    array('hidden' => true, 'post_only' => true, 'admin_only' => true)
  );

  $service->addMethod(
    's3_media.listBucket',
    'ws_s3media_list_bucket',
    array(
      'pwg_token' => array(),
      'prefix'    => array('flags' => WS_PARAM_OPTIONAL, 'default' => ''),
    ),
    'List one directory level of the configured S3 bucket (folders + files, '
      . 'with public URLs and registration state). Backs the '
      . '"Add multiple s3 media" browser.',
    null,
    array('hidden' => true, 'post_only' => true, 'admin_only' => true)
  );

  $service->addMethod(
    's3_media.migrate',
    'ws_s3media_migrate',
    array(
      'pwg_token' => array(),
      'image_id'  => array('type' => WS_TYPE_ID),
      'prefix'    => array('flags' => WS_PARAM_OPTIONAL, 'default' => ''),
      'play_icon' => array('flags' => WS_PARAM_OPTIONAL, 'type' => WS_TYPE_BOOL, 'default' => true),
      // bulk callers pass true and call s3_media.flushCache once at the end;
      // defaults to false so single/external callers keep the old behaviour
      'defer_cache' => array('flags' => WS_PARAM_OPTIONAL, 'type' => WS_TYPE_BOOL, 'default' => false),
    ),
    'Migrate one local element to S3: upload the original (size-verified), '
      . 'register it as s3 media, replace the local original with a poster '
      . 'JPG and drop it from the caddie. Backs the "Migrate" tab.',
    null,
    array('hidden' => true, 'post_only' => true, 'admin_only' => true)
  );

  $service->addMethod(
    's3_media.add',
    'ws_s3media_add',
    array(
      'pwg_token'  => array(),
      'url'        => array(),
      'category'   => array('type' => WS_TYPE_ID),
      'title'      => array('flags' => WS_PARAM_OPTIONAL, 'default' => ''),
      'poster_sec' => array('flags' => WS_PARAM_OPTIONAL, 'type' => WS_TYPE_INT | WS_TYPE_POSITIVE, 'default' => 0),
      'width'      => array('flags' => WS_PARAM_OPTIONAL, 'type' => WS_TYPE_INT | WS_TYPE_POSITIVE, 'default' => 0),
      'height'     => array('flags' => WS_PARAM_OPTIONAL, 'type' => WS_TYPE_INT | WS_TYPE_POSITIVE, 'default' => 0),
      'play_icon'  => array('flags' => WS_PARAM_OPTIONAL, 'type' => WS_TYPE_BOOL, 'default' => true),
      // bulk callers pass true and call s3_media.flushCache once at the end;
      // defaults to false so single/external callers keep the old behaviour
      'defer_cache' => array('flags' => WS_PARAM_OPTIONAL, 'type' => WS_TYPE_BOOL, 'default' => false),
    ),
    'Register a remote (S3/CDN) video as a Piwigo photo. The poster frame is '
      . 'extracted with ffmpeg at poster_sec (default 0). Intended for scripts, '
      . 'authenticated with a Piwigo API key (X-Piwigo-Api header).',
    null,
    array('hidden' => true, 'post_only' => true, 'admin_only' => true)
  );

  $service->addMethod(
    's3_media.backfillMeta',
    'ws_s3media_backfill_meta',
    array(
      'pwg_token' => array(),
      'limit'     => array('flags' => WS_PARAM_OPTIONAL, 'type' => WS_TYPE_INT | WS_TYPE_POSITIVE, 'default' => 10),
      'force'     => array('flags' => WS_PARAM_OPTIONAL, 'type' => WS_TYPE_BOOL, 'default' => false),
    ),
    'Fill in size and page count for already-registered media, oldest gaps '
      . 'first, in batches of `limit`. Returns how many remain so the caller '
      . 'can loop. Backs the "Backfill metadata" button on the Settings tab.',
    null,
    array('hidden' => true, 'post_only' => true, 'admin_only' => true)
  );

  $service->addMethod(
    's3_media.recoverFromDc',
    'ws_s3media_recover_from_dc',
    array(
      'pwg_token' => array(),
      'limit'     => array('flags' => WS_PARAM_OPTIONAL, 'type' => WS_TYPE_INT | WS_TYPE_POSITIVE, 'default' => 20),
      'dry_run'   => array('flags' => WS_PARAM_OPTIONAL, 'type' => WS_TYPE_BOOL, 'default' => false),
    ),
    'Rebuild registrations for media that is still in the gallery and still '
      . 'has a bucket URL in its Dublin Core Source, but has no row in the '
      . 'plugin table — recovery after a restore that dropped it. Batched like '
      . 'backfillMeta; returns how many remain. With dry_run, reports what '
      . 'would be recovered and writes nothing.',
    null,
    array('hidden' => true, 'post_only' => true, 'admin_only' => true)
  );

  $service->addMethod(
    's3_media.flushCache',
    'ws_s3media_flush_cache',
    array(
      'pwg_token' => array(),
    ),
    'Empty the lounge and flag the user cache stale, once. Called at the end '
      . 'of a bulk add/migrate run whose individual calls passed defer_cache, '
      . 'so a batch costs one invalidation instead of one per item.',
    null,
    array('hidden' => true, 'post_only' => true, 'admin_only' => true)
  );
}

/**
 * Publish freshly added media and flag the user cache for rebuild.
 *
 * Shared by the per-item callbacks (when they are not deferring) and by
 * s3_media.flushCache (once, at the end of a batch).
 *
 * invalidate_user_cache(false) sets need_update='true' rather than truncating
 * the cache tables. The cache is still rebuilt on the next request, but there
 * is never a window where user_cache_categories is empty while user_cache
 * claims to be current — which is the state that leaves a gallery showing no
 * albums until the cache is rebuilt by hand.
 *
 * @return void
 */
function s3media_publish_and_invalidate()
{
  if (function_exists('empty_lounge'))
  {
    // core would invalidate for us, but with $full = true; do it ourselves
    empty_lounge(false);
  }
  invalidate_user_cache(false);
}

/**
 * ws callback: s3_media.flushCache — one invalidation for a whole batch.
 *
 * @param array $params 'pwg_token'
 * @param PwgServer $service the calling ws service (unused)
 * @return array|PwgError {flushed: true} or a PwgError (403)
 */
function ws_s3media_flush_cache($params, &$service)
{
  if (get_pwg_token() != $params['pwg_token'])
  {
    return new PwgError(403, l10n('Invalid security token'));
  }

  s3media_publish_and_invalidate();

  return array('flushed' => true);
}

/**
 * ws callback: s3_media.getThumbnails — runs ffmpeg against the remote video
 * and returns the extracted candidate frames as web URLs (cache-busted, since
 * a re-fetch for the same URL overwrites the same files).
 *
 * @param array $params 'pwg_token', 'url'
 * @param PwgServer $service the calling ws service (unused)
 * @return array|PwgError {thumbnails: [{sec, url}]}, or a PwgError
 *                        (403 bad token, 400 bad URL, 500 ffmpeg failure)
 */
function ws_s3media_get_thumbnails($params, &$service)
{
  if (get_pwg_token() != $params['pwg_token'])
  {
    return new PwgError(403, l10n('Invalid security token'));
  }

  $video = s3media_parse_url($params['url']);
  if (is_string($video))
  {
    return new PwgError(WS_ERR_INVALID_PARAM, $video);
  }
  if ('video' !== $video['type'])
  {
    return new PwgError(WS_ERR_INVALID_PARAM, l10n('Frame extraction only works for videos'));
  }

  $secs = s3media_extract_thumbs($video['url']);
  if (is_string($secs))
  {
    return new PwgError(500, $secs);
  }

  $base = get_root_url() . s3media_thumbs_dir($video['url']);
  $bust = time();

  $thumbnails = array();
  foreach ($secs as $sec)
  {
    $thumbnails[] = array(
      'sec' => $sec,
      'url' => $base . 'thumb-' . $sec . '.jpg?t=' . $bust,
    );
  }

  return array('thumbnails' => $thumbnails);
}

/**
 * ws callback: s3_media.listBucket — one directory level of the bucket for
 * the admin browser. Files carry their public URL (from the configured pull
 * zone base), detected media type (null = unsupported) and whether that URL
 * is already registered.
 *
 * @param array $params 'pwg_token', 'prefix'
 * @return array|PwgError {prefix, folders: [{prefix, name}],
 *                        files: [{key, name, size, type, url, registered}],
 *                        truncated}
 */
function ws_s3media_list_bucket($params, &$service)
{
  global $conf;

  if (get_pwg_token() != $params['pwg_token'])
  {
    return new PwgError(403, l10n('Invalid security token'));
  }

  if (null === s3media_public_base())
  {
    return new PwgError(500, l10n('The public URL base is not configured (see the Settings tab)'));
  }

  $prefix = ltrim((string)$params['prefix'], '/');

  s3media_debug('listBucket: start', array(
    'prefix'      => '' === $prefix ? '(root)' : $prefix,
    'public_base' => s3media_public_base(),
    'version'     => defined('S3MEDIA_VERSION') ? S3MEDIA_VERSION : '?',
  ));

  $listing = s3media_s3_list($prefix);
  if (is_string($listing))
  {
    return new PwgError(500, $listing);
  }

  $folders = array();
  foreach ($listing['folders'] as $folder_prefix)
  {
    $folders[] = array(
      'prefix' => $folder_prefix,
      'name'   => basename(rtrim($folder_prefix, '/')),
    );
  }

  // flag files whose public URL is already registered; compared decoded,
  // since percent-encoding differs between hand-typed and built URLs
  $registered = s3media_registered_urls();

  // moving an object inside the bucket changes its URL, so a media already in
  // the gallery would otherwise look addable again from its new folder. The
  // filename is the identity that survives the move, so it is checked as a
  // fallback and reported as a distinct "moved" state: still registered (never
  // offered for adding), but at a URL the gallery no longer knows about.
  $by_name = s3media_registered_filenames();

  $files = array();
  foreach ($listing['files'] as $f)
  {
    $media = s3media_media_from_ext(get_extension($f['key']));
    $url   = s3media_public_url($f['key']);
    $name  = basename($f['key']);

    // 'registered' is what gates the checkbox, so it must be true for a moved
    // media even when the filename is ambiguous and there is no id to link to
    $registered_here = false;
    $image_id = null;
    $moved    = false;
    if (null !== $media)
    {
      $name_key = s3media_url_key($name);
      if (isset($registered[s3media_url_key($url)]))
      {
        $registered_here = true;
        $image_id = $registered[s3media_url_key($url)];
      }
      else if (array_key_exists($name_key, $by_name))
      {
        $registered_here = true;
        $moved    = true;
        $image_id = $by_name[$name_key];
        s3media_debug('listBucket: matched by filename, not URL (moved in bucket)', array(
          'key'      => $f['key'],
          'name'     => $name_key,
          'url'      => $url,
          'image_id' => null === $image_id ? 'ambiguous' : $image_id,
        ));
      }
      else
      {
        s3media_debug('listBucket: not registered, offered for adding', array(
          'key'  => $f['key'],
          'name' => $name_key,
          'url'  => $url,
        ));
      }
    }

    $files[] = array(
      'key'        => $f['key'],
      'name'       => $name,
      'size'       => $f['size'],
      'type'       => null !== $media ? $media[1] : null,
      'url'        => $url,
      'registered' => $registered_here,
      'moved'      => $moved,
      'image_id'   => $image_id,
      'page_url'   => null !== $image_id
        ? make_picture_url(array('image_id' => $image_id)) : null,
    );
  }

  // S3 returns keys in raw byte order, which puts every capitalised name ahead
  // of every lowercase one. Sort both lists case-insensitively instead, so the
  // listing reads alphabetically the way a file browser would show it.
  $by_name_ci = function ($a, $b)
  {
    return strcasecmp($a['name'], $b['name']);
  };
  usort($folders, $by_name_ci);
  usort($files, $by_name_ci);

  $moved_count = 0;
  $reg_count   = 0;
  foreach ($files as $f)
  {
    if ($f['registered']) $reg_count++;
    if ($f['moved'])      $moved_count++;
  }
  s3media_debug('listBucket: done', array(
    'prefix'         => '' === $prefix ? '(root)' : $prefix,
    'folders'        => count($folders),
    'files'          => count($files),
    'registered'     => $reg_count,
    'moved'          => $moved_count,
    'known_urls'     => count($registered),
    'known_names'    => count($by_name),
    'truncated'      => $listing['truncated'],
  ));

  return array(
    'prefix'    => $prefix,
    'folders'   => $folders,
    'files'     => $files,
    'truncated' => $listing['truncated'],
    'debug'     => s3media_debug_on() ? s3media_debug_lines() : null,
  );
}


/**
 * ws callback: s3_media.migrate — one element, full flow (upload, verify,
 * register, swap the local original for a poster, leave the caddie).
 *
 * @param array $params 'pwg_token', 'image_id', 'prefix', 'play_icon'
 * @return array|PwgError {image_id, url, page_url, uploaded} or a PwgError
 */
function ws_s3media_migrate($params, &$service)
{
  if (get_pwg_token() != $params['pwg_token'])
  {
    return new PwgError(403, l10n('Invalid security token'));
  }

  $result = s3media_migrate_element(
    $params['image_id'],
    (string)$params['prefix'],
    (bool)$params['play_icon']
  );

  if (is_string($result))
  {
    return new PwgError(500, $result);
  }

  if (!$params['defer_cache'])
  {
    invalidate_user_cache(false);
  }

  return $result;
}


/**
 * ws callback: s3_media.add — the whole Add-video flow for scripts: validate
 * the URL, extract a poster frame with ffmpeg (falling back to the bundled
 * placeholder when extraction fails), create the poster photo and register
 * the video. Callable from outside Piwigo with an API key:
 *
 *   curl "https://gallery/ws.php?format=json" \
 *     -H "X-Piwigo-Api: pkid-...:secret" \
 *     -d method=s3_media.add -d url=... -d category=...
 *
 * (Core auto-fills pwg_token for X-Piwigo-Api requests, so scripts don't
 * need to supply it.)
 *
 * @param array $params 'pwg_token', 'url', 'category', 'title',
 *                      'poster_sec', 'width', 'height', 'play_icon'
 * @param PwgServer $service the calling ws service (unused)
 * @return array|PwgError {image_id, name, page_url, poster: 'frame'|'placeholder'},
 *                        or a PwgError (403/400/404/500)
 */
function ws_s3media_add($params, &$service)
{
  if (get_pwg_token() != $params['pwg_token'])
  {
    return new PwgError(403, l10n('Invalid security token'));
  }

  $video = s3media_parse_url($params['url']);
  if (is_string($video))
  {
    return new PwgError(WS_ERR_INVALID_PARAM, $video);
  }

  $query = '
SELECT id, name, permalink
  FROM ' . CATEGORIES_TABLE . '
  WHERE id = ' . (int)$params['category'] . '
;';
  $result = pwg_query($query);
  if (!pwg_db_num_rows($result))
  {
    return new PwgError(404, 'category not found');
  }
  $category = pwg_db_fetch_assoc($result);

  // poster frame (videos only); a failure (unreachable URL past validation,
  // sec beyond the end, no ffmpeg) degrades to the auto-derived poster or
  // placeholder instead of aborting the add
  $have_frame = false;
  $poster_sec = (int)$params['poster_sec'];
  if ('video' === $video['type'])
  {
    $extracted = s3media_extract_thumbs($video['url'], array($poster_sec));
    $have_frame = is_array($extracted) && in_array($poster_sec, $extracted);
  }

  $image_id = s3media_add_video($video, array(
    'category'    => $category['id'],
    'title'       => trim($params['title']),
    'width'       => $params['width'] > 0 ? (string)$params['width'] : '',
    'height'      => $params['height'] > 0 ? (string)$params['height'] : '',
    'poster_pick' => $have_frame ? (string)$poster_sec : '',
    'play_icon'   => (bool)$params['play_icon'],
  ));

  // s3media_add_video() reports failure by returning a message string, but a
  // success can be a string too: when add_uploaded_file()'s duplicate
  // detection reuses an existing photo it hands back that row's id, which
  // comes out of the database as a string. That happens whenever the image
  // row outlived its s3media row. Only a non-numeric string is an error.
  if (is_string($image_id) and !ctype_digit($image_id))
  {
    return new PwgError(500, $image_id);
  }
  $image_id = (int)$image_id;

  // make the poster visible immediately, like the admin form does — unless
  // the caller is a bulk loop, which flushes once at the end instead
  if (!$params['defer_cache'])
  {
    s3media_publish_and_invalidate();
  }

  list($name) = pwg_db_fetch_row(pwg_query(
    'SELECT name FROM ' . IMAGES_TABLE . ' WHERE id = ' . (int)$image_id . ';'
  ));

  s3media_debug('add: done', array(
    'image_id' => $image_id,
    'poster'   => $have_frame ? 'frame' : 'placeholder',
  ));

  return array(
    'image_id' => $image_id,
    'name'     => $name,
    'page_url' => make_picture_url(array(
      'image_id' => $image_id,
      'category' => $category,
    )),
    'poster'   => $have_frame ? 'frame' : 'placeholder',
    'debug'    => s3media_debug_on() ? s3media_debug_lines() : null,
  );
}


/**
 * ws callback: s3_media.backfillMeta — fill in size and page count for media
 * registered before those were recorded.
 *
 * Batched: each call handles at most `limit` rows and reports how many are
 * still outstanding, so the caller can loop without any single request
 * running long enough to hit a PHP or gateway timeout. Rows that yield
 * nothing (an unreachable URL, a PDF whose page count needs the whole file)
 * are stamped with a 'probed' marker so the next batch moves past them rather
 * than retrying them forever — pass force=true to re-probe those too.
 *
 * @param array $params 'pwg_token', 'limit', 'force'
 * @return array|PwgError {processed, updated, remaining, results: [...]}
 */
function ws_s3media_backfill_meta($params, &$service)
{
  if (get_pwg_token() != $params['pwg_token'])
  {
    return new PwgError(403, l10n('Invalid security token'));
  }

  $limit = max(1, min(100, (int)$params['limit']));
  $force = (bool)$params['force'];

  // Candidates: no meta at all, or meta lacking a filesize and not yet marked
  // as probed. LIKE on the JSON text is crude but portable — this runs a
  // handful of times from an admin button, not in a hot path.
  $where = $force
    ? '1 = 1'
    : '(meta IS NULL OR meta = \'\' OR meta = \'{}\''
      . ' OR (meta NOT LIKE \'%"filesize"%\' AND meta NOT LIKE \'%"probed"%\'))';

  $result = pwg_query('
SELECT image_id, url, mimetype, type, meta
  FROM ' . S3MEDIA_TABLE . '
  WHERE ' . $where . '
  ORDER BY image_id
  LIMIT ' . $limit . '
;');

  $rows = array();
  while ($row = pwg_db_fetch_assoc($result))
  {
    $rows[] = $row;
  }

  $results = array();
  $updated = 0;

  foreach ($rows as $row)
  {
    $meta = s3media_probe_meta(array(
      'url'      => $row['url'],
      'mimetype' => $row['mimetype'],
    ));

    // mark it seen even when nothing came back, so the next batch advances
    $meta['probed'] = 1;

    s3media_meta_update($row['image_id'], $meta);

    if (isset($meta['filesize']) || isset($meta['pages']))
    {
      $updated++;
    }

    $results[] = array(
      'image_id' => (int)$row['image_id'],
      'name'     => basename((string)parse_url($row['url'], PHP_URL_PATH)),
      'filesize' => isset($meta['filesize']) ? (int)$meta['filesize'] : null,
      'pages'    => isset($meta['pages']) ? (int)$meta['pages'] : null,
    );
  }

  list($remaining) = pwg_db_fetch_row(pwg_query('
SELECT COUNT(*)
  FROM ' . S3MEDIA_TABLE . '
  WHERE (meta IS NULL OR meta = \'\' OR meta = \'{}\''
    . ' OR (meta NOT LIKE \'%"filesize"%\' AND meta NOT LIKE \'%"probed"%\'))
;'));

  return array(
    'processed' => count($rows),
    'updated'   => $updated,
    'remaining' => (int)$remaining,
    'results'   => $results,
  );
}

/**
 * ws callback: s3_media.recoverFromDc — rebuild registrations from the Dublin
 * Core Source records of media that is still in the gallery.
 *
 * Batched and looped by the caller (the Settings tab button) so that however
 * many media need recovering, no single request runs long enough to hit a PHP
 * or gateway timeout. 'remaining' is what tells the caller to go again.
 *
 * @param array $params 'pwg_token', 'limit', 'dry_run'
 * @return array|PwgError {processed, recovered, failed, remaining, orphans,
 *                        dry_run, results: [{image_id, url, status}]}
 */
function ws_s3media_recover_from_dc($params, &$service)
{
  if (get_pwg_token() != $params['pwg_token'])
  {
    return new PwgError(403, l10n('Invalid security token'));
  }

  if (null === s3media_public_base())
  {
    return new PwgError(500, l10n('The public URL base is not configured (see the Settings tab)'));
  }

  if (!defined('DUBLIN_CORE_PATH') or !function_exists('dc_table'))
  {
    return new PwgError(500, l10n('The Dublin Core plugin must be active to recover from dc_source'));
  }

  $limit   = max(1, min(100, (int)$params['limit']));
  $dry_run = (bool)$params['dry_run'];

  $rows = s3media_dc_recoverable($limit);

  $results   = array();
  $recovered = 0;
  $failed    = 0;

  foreach ($rows as $row)
  {
    if ($dry_run)
    {
      // parse only, so the report shows what would be refused before anything
      // is written
      $media  = s3media_parse_url($row['url']);
      $status = is_string($media) ? $media : 'would recover (' . $media['type'] . ')';
      $results[] = array(
        'image_id' => (int)$row['image_id'],
        'url'      => $row['url'],
        'status'   => $status,
      );
      if (is_string($media)) $failed++; else $recovered++;
      continue;
    }

    $done = s3media_dc_recover_one($row['image_id'], $row['url']);
    if (true === $done)
    {
      $recovered++;
      $status = 'recovered';
    }
    else
    {
      $failed++;
      $status = $done;
    }

    $results[] = array(
      'image_id' => (int)$row['image_id'],
      'url'      => $row['url'],
      'status'   => $status,
    );
  }

  $counts = s3media_dc_pending_counts();

  // On a dry run nothing was written, so every row is still pending and
  // reporting the raw count would make the caller loop forever. Report zero
  // remaining instead: one dry-run batch is a sample, not a pass.
  $remaining = $dry_run ? 0 : $counts['recoverable'];

  s3media_debug('recoverFromDc: batch done', array(
    'processed'  => count($rows),
    'recovered'  => $recovered,
    'failed'     => $failed,
    'remaining'  => $remaining,
    'orphans'    => $counts['orphans'],
    'dry_run'    => $dry_run ? 'yes' : 'no',
  ));

  return array(
    'processed' => count($rows),
    'recovered' => $recovered,
    'failed'    => $failed,
    'remaining' => $remaining,
    'orphans'   => $counts['orphans'],
    'dry_run'   => $dry_run,
    'results'   => $results,
    'debug'     => s3media_debug_on() ? s3media_debug_lines() : null,
  );
}
