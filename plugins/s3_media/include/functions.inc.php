<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/**
 * Function bodies for the S3 Media plugin.
 *
 * Kept in a separate file and pulled in via include_once from main.inc.php,
 * AFTER main.inc.php's function_exists() guard, so a duplicate install cannot
 * fatal with "Cannot redeclare function ...".
 */


/**
 * Plugin initialization: load the language file and unserialize the plugin's
 * config blob into $conf['s3_media'] for the rest of the request.
 *
 * Hooked on the 'init' event (see main.inc.php).
 *
 * @return void
 */
function s3media_init()
{
  global $conf;

  load_language('plugin.lang', S3MEDIA_PATH);

  $conf['s3_media'] = safe_unserialize($conf['s3_media']);
}


/**
 * Add the "S3 Media" link to the admin Plugins menu.
 *
 * Hooked on 'get_admin_plugin_menu_links', gated behind defined('IN_ADMIN')
 * (see main.inc.php).
 *
 * @param array $menu existing admin plugin menu entries
 * @return array $menu with this plugin's entry appended
 */
function s3media_admin_plugin_menu_links($menu)
{
  $menu[] = array(
    'NAME' => 'S3 Media',
    'URL'  => S3MEDIA_ADMIN,
  );
  return $menu;
}


/**
 * Add an "Add S3" link to the admin left drawer's Photos/Media section, right
 * after the core "Add" link. The section is hardcoded in admin.tpl with no
 * plugin hook, so we register a Smarty prefilter to splice our <li> in
 * (same technique as the author_tag plugin).
 *
 * Hooked on 'loc_begin_admin' (fires before admin.tpl is parsed), gated
 * behind defined('IN_ADMIN') (see main.inc.php).
 *
 * @return void
 */
function s3media_admin_menu_setup()
{
  global $template;
  $template->set_prefilter('admin', 's3media_admin_menu_prefilter');
}

function s3media_admin_menu_prefilter($content, $smarty)
{
  // Core Add entry in the Photos/Media section (admin/.../admin.tpl):
  //   <li><a href="{$U_ADD_PHOTOS}"><i class="icon-plus-circled"></i>{'Add'|@translate}</a></li>
  // Insert our Add S3 <li> right after it.
  $pattern = '/(<li><a href="\{\$U_ADD_PHOTOS\}">.*?<\/a><\/li>)/s';
  if (!preg_match($pattern, $content))
  {
    return $content; // core template changed — leave it untouched
  }

  $s3_li = '<li><a href="' . S3MEDIA_ADMIN . '-add">'
    . '<i class="icon-upload-cloud"></i>' . l10n('Add S3') . '</a></li>';

  return preg_replace($pattern, '${1}' . "\n" . $s3_li, $content, 1);
}


/**
 * On the admin photo Properties page, add an "S3 media" info card (next to
 * the filename and posted-date cards) when the image is registered s3 media.
 *
 * Hooked on 'loc_end_picture_modify', which fires right before the template
 * parses, so both the assign and the prefilter land in time.
 */
function s3media_picture_modify()
{
  global $template;

  if (empty($_GET['image_id']) || !preg_match('/^\d+$/', $_GET['image_id']))
  {
    return;
  }

  $query = '
SELECT *
  FROM ' . S3MEDIA_TABLE . '
  WHERE image_id = ' . (int)$_GET['image_id'] . '
;';
  $result = pwg_query($query);
  if (!pwg_db_num_rows($result))
  {
    return;
  }

  $info = pwg_db_fetch_assoc($result);

  // size/pages live in the meta blob; flatten the ones worth showing into
  // display-ready strings so the template stays free of formatting logic
  $meta = s3media_meta_decode(isset($info['meta']) ? $info['meta'] : null);
  $extent = array();
  if (!empty($meta['pages']))
  {
    $extent[] = l10n_dec('%d page', '%d pages', (int)$meta['pages']);
  }
  if (!empty($meta['filesize']))
  {
    $extent[] = s3media_format_size($meta['filesize']);
  }
  $info['extent'] = implode(' · ', $extent);

  $template->assign('S3MEDIA_INFO', $info);
  $template->set_prefilter('picture_modify', 's3media_picture_modify_prefilter');
}

function s3media_picture_modify_prefilter($content, $smarty)
{
  $card = '
      <div class=\'info-framed\' style=\'grid-column: 1 / -1; max-width: none; margin-top: 10px; margin-bottom: 10px;\'>
        <div class=\'info-framed-icon\'>
          <span class=\'icon-upload-cloud\'></span>
        </div>
        <div class=\'info-framed-container\'>
          <div class=\'info-framed-title\'>' . l10n('S3 media') . ' ({$S3MEDIA_INFO.type})</div>
          <div style="word-break:break-all;"><a href="{$S3MEDIA_INFO.url|@escape}" target="_blank" rel="noopener">{$S3MEDIA_INFO.url|@escape}</a></div>
          <div>{$S3MEDIA_INFO.mimetype}{if $S3MEDIA_INFO.extent} &middot; {$S3MEDIA_INFO.extent|@escape}{/if}</div>
        </div>
      </div>';

  // splice the card in right after the posted-date (calendar) card
  $pattern = '#(<div>\{\$INTRO\.stats\}</div>\s*</div>\s*</div>)#';
  if (!preg_match($pattern, $content))
  {
    return $content; // core template changed — leave it untouched
  }

  return preg_replace(
    $pattern,
    '$1' . "\n" . '{if isset($S3MEDIA_INFO)}' . $card . "\n" . '{/if}',
    $content,
    1
  );
}


/**
 * The supported file extensions, each mapped to array(MIME type, media type).
 * Media types: 'video' | 'image' | 'document' | 'book'. Doubles as the list
 * of supported extensions: an extension not in this map cannot be registered.
 *
 * @return array ext => array(mimetype, type)
 */
function s3media_ext_map()
{
  return array(
    // video — MIME types as video.js expects them in <source type="...">
    'mp4'  => array('video/mp4', 'video'),
    'm4v'  => array('video/mp4', 'video'),
    'mov'  => array('video/mp4', 'video'),
    'webm' => array('video/webm', 'video'),
    'ogg'  => array('video/ogg', 'video'),
    'ogv'  => array('video/ogg', 'video'),
    'm3u8' => array('application/x-mpegURL', 'video'),
    // image
    'jpg'  => array('image/jpeg', 'image'),
    'jpeg' => array('image/jpeg', 'image'),
    'png'  => array('image/png', 'image'),
    'gif'  => array('image/gif', 'image'),
    'webp' => array('image/webp', 'image'),
    'avif' => array('image/avif', 'image'),
    'svg'  => array('image/svg+xml', 'image'),
    // document
    'pdf'  => array('application/pdf', 'document'),
    'txt'  => array('text/plain', 'document'),
    'rtf'  => array('application/rtf', 'document'),
    'doc'  => array('application/msword', 'document'),
    'docx' => array('application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'document'),
    'odt'  => array('application/vnd.oasis.opendocument.text', 'document'),
    'ods'  => array('application/vnd.oasis.opendocument.spreadsheet', 'document'),
    'xls'  => array('application/vnd.ms-excel', 'document'),
    'xlsx' => array('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'document'),
    'ppt'  => array('application/vnd.ms-powerpoint', 'document'),
    'pptx' => array('application/vnd.openxmlformats-officedocument.presentationml.presentation', 'document'),
    // book
    'epub' => array('application/epub+zip', 'book'),
    'mobi' => array('application/x-mobipocket-ebook', 'book'),
    'azw3' => array('application/vnd.amazon.ebook', 'book'),
    'djvu' => array('image/vnd.djvu', 'book'),
    'cbz'  => array('application/vnd.comicbook+zip', 'book'),
    'cbr'  => array('application/vnd.comicbook-rar', 'book'),
  );
}


/**
 * Map a file extension to its MIME type and media type.
 *
 * @param string $ext file extension, any case
 * @return array|null array(mimetype, type), or null when unsupported
 */
function s3media_media_from_ext($ext)
{
  $map = s3media_ext_map();
  $ext = strtolower((string)$ext);
  return isset($map[$ext]) ? $map[$ext] : null;
}


/**
 * Validate a remote media URL and derive its MIME type and media type.
 *
 * @param string $url as typed by the admin
 * @return array|string array(url, mimetype, filename, type) on success, or
 *                      an error message string
 */
function s3media_parse_url($url)
{
  $url = trim($url);

  if (!preg_match('#^https?://#i', $url))
  {
    return l10n('The media URL must start with http:// or https://');
  }

  $path = parse_url($url, PHP_URL_PATH);
  if (empty($path))
  {
    return l10n('The media URL has no file path');
  }

  $filename = rawurldecode(basename($path));
  $media = s3media_media_from_ext(get_extension($filename));

  if (null === $media)
  {
    return l10n(
      'Unsupported file extension "%s" (supported: %s)',
      get_extension($filename),
      implode(', ', array_keys(s3media_ext_map()))
    );
  }

  return array(
    'url'      => $url,
    'mimetype' => $media[0],
    'filename' => $filename,
    'type'     => $media[1],
  );
}


/**
 * Guess the SigV4 region from an S3 endpoint host. Bunny Storage regions are
 * the endpoint subdomain (ny.storage.bunnycdn.com -> ny; the main endpoint is
 * Falkenstein, "de"); AWS embeds it in the host; anything else gets the
 * S3-compatible default us-east-1.
 */
function s3media_s3_region($host)
{
  if (preg_match('#^([a-z0-9-]+)\.storage\.bunnycdn\.com$#i', $host, $m))
  {
    // S3-style endpoints are <region>-s3.storage.bunnycdn.com
    $region = strtolower(preg_replace('#-s3$#i', '', $m[1]));
    return '' !== $region && 's3' !== $region ? $region : 'de';
  }
  if (0 === strcasecmp($host, 'storage.bunnycdn.com'))
  {
    return 'de';
  }
  if (preg_match('#^s3[.-]([a-z0-9-]+)\.amazonaws\.com$#i', $host, $m))
  {
    return strtolower($m[1]);
  }
  return 'us-east-1';
}


/**
 * Native Bunny Storage API host for an endpoint host, or null when the
 * endpoint is not Bunny Storage. The native API lists empty directories,
 * which S3-style ListObjects cannot see (a "folder" only exists there as a
 * prefix of some object key).
 */
function s3media_bunny_host($host)
{
  if (preg_match('#^([a-z0-9-]+)-s3\.storage\.bunnycdn\.com$#i', $host, $m))
  {
    return strtolower($m[1]) . '.storage.bunnycdn.com';
  }
  if (0 === strcasecmp($host, 'storage.bunnycdn.com'))
  {
    return 'storage.bunnycdn.com';
  }
  return null;
}


/**
 * List one directory via the native Bunny Storage API, in the same shape as
 * s3media_s3_list(). Unlike the S3 gateway this also returns empty folders.
 *
 * @param string $prefix key prefix ('' = zone root, otherwise ends in /)
 * @return array|null the listing, or null when the endpoint is not Bunny or
 *                    the request failed (caller falls back to the S3 listing)
 */
function s3media_bunny_list($prefix)
{
  global $conf;

  $c = is_array($conf['s3_media']) ? $conf['s3_media'] : array();
  if (empty($c['s3_access_key']) || empty($c['s3_endpoint']))
  {
    return null;
  }
  $host = s3media_bunny_host((string)parse_url($c['s3_endpoint'], PHP_URL_HOST));
  $password = '' !== (string)($c['s3_secret_key'] ?? '')
    ? $c['s3_secret_key'] : (string)($c['s3_readonly_password'] ?? '');
  if (null === $host || '' === $password)
  {
    return null;
  }

  $path = '/' . rawurlencode($c['s3_access_key']) . '/';
  if ('' !== $prefix)
  {
    $path .= implode('/', array_map('rawurlencode', explode('/', rtrim($prefix, '/')))) . '/';
  }

  $ch = curl_init('https://' . $host . $path);
  curl_setopt_array($ch, array(
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT        => 60,
    CURLOPT_HTTPHEADER     => array(
      'AccessKey: ' . $password,
      'Accept: application/json',
    ),
  ));
  $body = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
  curl_close($ch);

  if (false === $body || 200 !== $code)
  {
    return null;
  }
  $entries = json_decode($body, true);
  if (!is_array($entries))
  {
    return null;
  }

  $folders = array();
  $files = array();
  foreach ($entries as $entry)
  {
    if (!isset($entry['ObjectName']))
    {
      continue;
    }
    if (!empty($entry['IsDirectory']))
    {
      $folders[] = $prefix . $entry['ObjectName'] . '/';
    }
    else
    {
      $files[] = array(
        'key'  => $prefix . $entry['ObjectName'],
        'size' => (int)($entry['Length'] ?? 0),
      );
    }
  }

  return array(
    'folders'   => $folders,
    'files'     => $files,
    'truncated' => false,
  );
}


/**
 * Signed request against the configured S3-compatible endpoint (AWS
 * Signature V4, path-style). Supports what this plugin needs: GET (listing),
 * HEAD (existence/size check) and PUT streamed from a local file.
 *
 * @param string $method 'GET' | 'HEAD' | 'PUT'
 * @param array $query query parameters (unencoded)
 * @param string $key object key ('' = the bucket itself)
 * @param string|null $upload_file local file to stream as the PUT body
 * @return array|string array(http_code, body, content_length) or an error
 *                      message string
 */
function s3media_s3_request($method, $query = array(), $key = '', $upload_file = null)
{
  global $conf;

  $c = is_array($conf['s3_media']) ? $conf['s3_media'] : array();

  foreach (array('s3_access_key', 's3_endpoint') as $k)
  {
    if (empty($c[$k]))
    {
      return l10n('S3 API credentials are not configured (see the Settings tab)');
    }
  }

  // GET/HEAD are read-only: the full secret when set, else the read-only
  // password. PUT (upload) and DELETE always need the full secret — the
  // read-only password must never sign a write.
  $writes = in_array($method, array('PUT', 'DELETE'), true);
  $secret = (string)($c['s3_secret_key'] ?? '');
  if ('' === $secret && !$writes)
  {
    $secret = (string)($c['s3_readonly_password'] ?? '');
  }
  if ('' === $secret)
  {
    if (!$writes)
    {
      return l10n('S3 API credentials are not configured (see the Settings tab)');
    }
    return 'PUT' === $method
      ? l10n('Uploading requires the full Secret Access Key (see the Settings tab)')
      : l10n('Deleting requires the full Secret Access Key (see the Settings tab)');
  }

  $host = parse_url($c['s3_endpoint'], PHP_URL_HOST);
  if (empty($host))
  {
    return l10n('The S3 endpoint URL is invalid');
  }

  $access = $c['s3_access_key'];
  $region = s3media_s3_region($host);

  // Bunny-style: the storage zone name is both the access key and the bucket
  $uri = '/' . rawurlencode($access);
  if ('' !== $key)
  {
    $uri .= '/' . implode('/', array_map('rawurlencode', explode('/', $key)));
  }

  ksort($query);
  $query_parts = array();
  foreach ($query as $k => $v)
  {
    $query_parts[] = rawurlencode($k) . '=' . rawurlencode($v);
  }
  $canonical_query = implode('&', $query_parts);

  $amzdate      = gmdate('Ymd\THis\Z');
  $datestamp    = gmdate('Ymd');
  $payload_hash = null !== $upload_file ? hash_file('sha256', $upload_file) : hash('sha256', '');
  $scope        = $datestamp . '/' . $region . '/s3/aws4_request';

  $canonical_headers = 'host:' . $host . "\n"
    . 'x-amz-content-sha256:' . $payload_hash . "\n"
    . 'x-amz-date:' . $amzdate . "\n";
  $signed_headers = 'host;x-amz-content-sha256;x-amz-date';

  $canonical_request = $method . "\n" . $uri . "\n" . $canonical_query . "\n"
    . $canonical_headers . "\n" . $signed_headers . "\n" . $payload_hash;

  $string_to_sign = "AWS4-HMAC-SHA256\n" . $amzdate . "\n" . $scope . "\n"
    . hash('sha256', $canonical_request);

  $k = hash_hmac('sha256', $datestamp, 'AWS4' . $secret, true);
  $k = hash_hmac('sha256', $region, $k, true);
  $k = hash_hmac('sha256', 's3', $k, true);
  $k = hash_hmac('sha256', 'aws4_request', $k, true);
  $signature = hash_hmac('sha256', $string_to_sign, $k);

  $authorization = 'AWS4-HMAC-SHA256 Credential=' . $access . '/' . $scope
    . ', SignedHeaders=' . $signed_headers . ', Signature=' . $signature;

  $ch = curl_init('https://' . $host . $uri . ('' !== $canonical_query ? '?' . $canonical_query : ''));
  $curl_opts = array(
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT        => null !== $upload_file ? 1800 : 60,
    CURLOPT_HTTPHEADER     => array(
      'x-amz-content-sha256: ' . $payload_hash,
      'x-amz-date: ' . $amzdate,
      'Authorization: ' . $authorization,
    ),
  );
  if ('HEAD' === $method)
  {
    $curl_opts[CURLOPT_NOBODY] = true;
  }
  else if ('PUT' === $method)
  {
    $curl_opts[CURLOPT_UPLOAD]     = true;
    $curl_opts[CURLOPT_INFILE]     = fopen($upload_file, 'rb');
    $curl_opts[CURLOPT_INFILESIZE] = filesize($upload_file);
    $curl_opts[CURLOPT_CUSTOMREQUEST] = 'PUT';
  }
  else if ('GET' !== $method)
  {
    $curl_opts[CURLOPT_CUSTOMREQUEST] = $method;
  }
  curl_setopt_array($ch, $curl_opts);

  $body = curl_exec($ch);
  $errno = curl_errno($ch);
  $error = curl_error($ch);
  $code  = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
  $length = (float)curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
  curl_close($ch);
  if (isset($curl_opts[CURLOPT_INFILE]) && is_resource($curl_opts[CURLOPT_INFILE]))
  {
    fclose($curl_opts[CURLOPT_INFILE]);
  }

  if (false === $body || 0 !== $errno)
  {
    return l10n('Could not reach the S3 endpoint: %s', $error);
  }

  return array($code, $body, $length);
}


/**
 * Signed GET, kept as the listing entry point.
 *
 * @param array $query query parameters (unencoded)
 * @return array|string array(http_code, body, content_length) or an error
 *                      message string
 */
function s3media_s3_get($query)
{
  return s3media_s3_request('GET', $query);
}


/**
 * List one "directory" of the bucket: the native Bunny API when available
 * (it also sees empty folders), otherwise ListObjectsV2 with delimiter=/ so
 * sub-prefixes come back as folders.
 *
 * @param string $prefix key prefix ('' = bucket root, otherwise ends in /)
 * @return array|string array(folders => string[], files => [{key, size}],
 *                      truncated => bool) or an error message string
 */
function s3media_s3_list($prefix)
{
  // Bunny endpoints: the native API sees empty folders, ListObjects doesn't
  $native = s3media_bunny_list($prefix);
  if (null !== $native)
  {
    return $native;
  }

  $response = s3media_s3_get(array(
    'list-type' => '2',
    'delimiter' => '/',
    'prefix'    => $prefix,
    'max-keys'  => '1000',
  ));
  if (is_string($response))
  {
    return $response;
  }
  list($code, $body) = $response;

  if (200 !== $code)
  {
    // surface the S3 error code/message, not the whole XML blob
    $detail = '';
    if (preg_match('#<Code>([^<]*)</Code>#', $body, $m))
    {
      $detail = $m[1];
      if (preg_match('#<Message>([^<]*)</Message>#', $body, $m))
      {
        $detail .= ': ' . $m[1];
      }
    }
    return l10n('S3 listing failed (HTTP %d) %s', $code, $detail);
  }

  $xml = @simplexml_load_string($body);
  if (false === $xml)
  {
    return l10n('The S3 endpoint returned an unreadable response');
  }

  $folders = array();
  foreach ($xml->CommonPrefixes as $cp)
  {
    $folders[] = (string)$cp->Prefix;
  }

  $files = array();
  foreach ($xml->Contents as $obj)
  {
    $key = (string)$obj->Key;
    if ($key === $prefix)
    {
      continue; // the folder placeholder object itself
    }
    $files[] = array('key' => $key, 'size' => (int)$obj->Size);
  }

  return array(
    'folders'   => $folders,
    'files'     => $files,
    'truncated' => 'true' === (string)$xml->IsTruncated,
  );
}


/**
 * The public (pull zone) base URL media is served from: the configured
 * value, or — on a Bunny Storage endpoint — the default pull zone name
 * derived from the storage zone (https://<zone>.b-cdn.net).
 *
 * @return string|null null when unconfigured and not derivable
 */
function s3media_public_base()
{
  global $conf;

  $c = is_array($conf['s3_media']) ? $conf['s3_media'] : array();

  if (!empty($c['s3_public_base']))
  {
    return rtrim($c['s3_public_base'], '/');
  }

  if (!empty($c['s3_access_key']) && !empty($c['s3_endpoint'])
    && preg_match('#(^|\.)storage\.bunnycdn\.com$#i', (string)parse_url($c['s3_endpoint'], PHP_URL_HOST)))
  {
    return 'https://' . $c['s3_access_key'] . '.b-cdn.net';
  }

  return null;
}


/**
 * Is debug logging switched on (Settings tab)?
 *
 * @return bool
 */
function s3media_debug_on()
{
  global $conf;

  $c = isset($conf['s3_media']) && is_array($conf['s3_media'])
    ? $conf['s3_media'] : array();

  return !empty($c['debug']);
}


/**
 * Log one diagnostic line when debug logging is on, otherwise do nothing.
 *
 * Writes to the PHP error log, and collects the same line in
 * $GLOBALS['s3media_debug_log'] so the ws methods can hand it back for the
 * admin page to replay into the browser console.
 *
 * @param string $message what happened
 * @param array $context extra values to append as key=value pairs; secrets
 *                       must not be passed in — nothing here redacts them
 */
function s3media_debug($message, $context = array())
{
  if (!s3media_debug_on())
  {
    return;
  }

  $line = (string)$message;
  if (!empty($context))
  {
    $parts = array();
    foreach ($context as $key => $value)
    {
      if (is_bool($value))
      {
        $value = $value ? 'true' : 'false';
      }
      else if (is_array($value))
      {
        $value = json_encode($value);
      }
      else if (null === $value)
      {
        $value = 'null';
      }
      $parts[] = $key . '=' . $value;
    }
    $line .= ' [' . implode(' ', $parts) . ']';
  }

  error_log('[s3_media] ' . $line);

  if (!isset($GLOBALS['s3media_debug_log']))
  {
    $GLOBALS['s3media_debug_log'] = array();
  }
  $GLOBALS['s3media_debug_log'][] = $line;
}


/**
 * The lines collected by s3media_debug() this request, for a ws method to
 * return alongside its result. Empty when debug logging is off.
 *
 * @return array the logged lines, in order
 */
function s3media_debug_lines()
{
  if (!s3media_debug_on() or empty($GLOBALS['s3media_debug_log']))
  {
    return array();
  }
  return $GLOBALS['s3media_debug_log'];
}


/**
 * Canonical comparison key for a media URL: percent-encoding varies between
 * hand-typed URLs and rawurlencode-built ones ("(1990)" vs "%281990%29"),
 * so URLs are always compared fully decoded.
 */
function s3media_url_key($url)
{
  return rawurldecode((string)$url);
}


/**
 * The registered media URLs, as a map keyed by s3media_url_key().
 *
 * @return array decoded url => image_id
 */
function s3media_registered_urls()
{
  $registered = array();
  $result = pwg_query('SELECT url, image_id FROM ' . S3MEDIA_TABLE . ';');
  while ($row = pwg_db_fetch_assoc($result))
  {
    $registered[s3media_url_key($row['url'])] = (int)$row['image_id'];
  }
  return $registered;
}


/**
 * The registered media filenames, as a map keyed by decoded basename.
 *
 * Registration stores the object's full public URL, so moving the object
 * inside the bucket (the usual "_incoming/ -> final album folder" shuffle)
 * changes its key and its URL, and the media stops matching by URL even
 * though it is still in the gallery. The filename is what survives a move,
 * so it is the second key the browser and the add path check to avoid
 * re-adding the same media as a duplicate.
 *
 * When two registered media share a basename ("video.mp4" in two folders) the
 * filename no longer identifies one image, so the id is null: the name is
 * still known to be taken (the caller must not offer it for adding) but there
 * is nothing unambiguous to link to.
 *
 * @return array decoded basename => image_id, or null when ambiguous
 */
function s3media_registered_filenames()
{
  $seen = array();
  $result = pwg_query('SELECT url, image_id FROM ' . S3MEDIA_TABLE . ';');
  while ($row = pwg_db_fetch_assoc($result))
  {
    $name = basename(s3media_url_key($row['url']));
    if ('' === $name)
    {
      continue;
    }
    $image_id = (int)$row['image_id'];
    if (!array_key_exists($name, $seen))
    {
      $seen[$name] = $image_id;
    }
    else if ($seen[$name] !== $image_id)
    {
      $seen[$name] = null;
    }
  }
  return $seen;
}


/**
 * Record the S3 URL as the element's Dublin Core Source (dc_source) and its
 * MIME type as the Format (dc_format), when the Dublin Core plugin is
 * installed. Soft dependency: dublin_core defines DUBLIN_CORE_PATH on every
 * request when active; without it this is a no-op.
 */
function s3media_set_dc_source($image_id, $url, $mimetype = null)
{
  if (!defined('DUBLIN_CORE_PATH'))
  {
    return;
  }

  include_once(DUBLIN_CORE_PATH . 'include/functions.inc.php');
  if (!function_exists('dc_save_values'))
  {
    return;
  }

  // dc_save_values only touches the keys it is given, so other DC fields
  // are left alone
  $values = array('dc_source' => $url);
  if (null !== $mimetype && '' !== $mimetype && function_exists('dc_table'))
  {
    // a dublin_core install whose table predates the dc_format column would
    // fatal on the upsert — only write the format when the column exists
    $result = pwg_query('SHOW COLUMNS FROM `' . dc_table() . '` LIKE \'dc_format\';');
    if (pwg_db_num_rows($result))
    {
      $values['dc_format'] = $mimetype;
    }
  }
  dc_save_values($image_id, $values);
}


/**
 * Media that Piwigo still holds as photos, and whose Dublin Core Source is a
 * URL in our bucket, but which have no row in the plugin's table.
 *
 * Registration writes the media URL to dc_source as a side record (see
 * s3media_set_dc_source), so that column survives anything that drops our own
 * table — a restore from a backup taken before the media was added, most
 * obviously. This is the read side of recovering from exactly that: the
 * gallery still has the photo and Dublin Core still has the URL, and the pair
 * is enough to rebuild the registration.
 *
 * Only images that still exist are returned. A dc_source whose image_id has
 * left the gallery has no photo to attach a registration to, so it is counted
 * separately (see s3media_dc_orphan_count) rather than offered for recovery.
 *
 * @param int $limit max rows to return
 * @return array list of array(image_id, url), oldest image first
 */
function s3media_dc_recoverable($limit = 20)
{
  $base = s3media_public_base();
  if (null === $base or !defined('DUBLIN_CORE_PATH') or !function_exists('dc_table'))
  {
    return array();
  }

  $like = pwg_db_real_escape_string($base) . '%';

  $result = pwg_query('
SELECT d.image_id, d.dc_source AS url
  FROM `' . dc_table() . '` AS d
  INNER JOIN ' . IMAGES_TABLE . ' AS i ON i.id = d.image_id
  LEFT JOIN ' . S3MEDIA_TABLE . ' AS s ON s.image_id = d.image_id
  WHERE s.image_id IS NULL
    AND d.dc_source LIKE \'' . $like . '\'
  ORDER BY d.image_id
  LIMIT ' . (int)$limit . '
;');

  $rows = array();
  while ($row = pwg_db_fetch_assoc($result))
  {
    $rows[] = $row;
  }
  return $rows;
}


/**
 * How many bucket dc_source records are still unregistered, split into what
 * can be recovered and what cannot.
 *
 * 'orphans' are records whose image_id is no longer in the gallery. They are
 * reported rather than silently skipped: after a restore they are the count of
 * media that has to be added again from the bucket, which is not something an
 * admin should have to infer from a total that does not add up.
 *
 * @return array array(recoverable, orphans)
 */
function s3media_dc_pending_counts()
{
  $base = s3media_public_base();
  if (null === $base or !defined('DUBLIN_CORE_PATH') or !function_exists('dc_table'))
  {
    return array('recoverable' => 0, 'orphans' => 0);
  }

  $like = pwg_db_real_escape_string($base) . '%';

  $result = pwg_query('
SELECT
    SUM(CASE WHEN i.id IS NULL THEN 0 ELSE 1 END) AS recoverable,
    SUM(CASE WHEN i.id IS NULL THEN 1 ELSE 0 END) AS orphans
  FROM `' . dc_table() . '` AS d
  LEFT JOIN ' . IMAGES_TABLE . ' AS i ON i.id = d.image_id
  LEFT JOIN ' . S3MEDIA_TABLE . ' AS s ON s.image_id = d.image_id
  WHERE s.image_id IS NULL
    AND d.dc_source LIKE \'' . $like . '\'
;');

  $row = pwg_db_fetch_assoc($result);
  return array(
    'recoverable' => (int)$row['recoverable'],
    'orphans'     => (int)$row['orphans'],
  );
}


/**
 * Rebuild one registration row from a recovered dc_source URL.
 *
 * The URL is re-parsed rather than trusted, so a hand-edited dc_source that no
 * longer names a supported media type is refused instead of writing a row the
 * rest of the plugin cannot render. width/height are left NULL: Dublin Core
 * never carried them, and they only affect player sizing.
 *
 * INSERT IGNORE, so a row that appeared between the listing and the write (a
 * second admin running the same recovery) is a no-op rather than an error.
 *
 * @param int $image_id
 * @param string $url the dc_source value
 * @return true|string true on success, else an error message
 */
function s3media_dc_recover_one($image_id, $url)
{
  $media = s3media_parse_url($url);
  if (is_string($media))
  {
    return $media;
  }

  pwg_query('
INSERT IGNORE INTO ' . S3MEDIA_TABLE . '
    (image_id, url, mimetype, type)
  VALUES (
    ' . (int)$image_id . ',
    \'' . pwg_db_real_escape_string($media['url']) . '\',
    \'' . pwg_db_real_escape_string($media['mimetype']) . '\',
    \'' . pwg_db_real_escape_string($media['type']) . '\'
  )
;');

  s3media_debug('recover: registration rebuilt from dc_source', array(
    'image_id' => $image_id,
    'url'      => $media['url'],
    'type'     => $media['type'],
  ));

  return true;
}


/**
 * Public (pull zone) URL for a bucket key. Each path segment is
 * percent-encoded; slashes are kept.
 *
 * @return string|null null when no public base is configured or derivable
 */
function s3media_public_url($key)
{
  $base = s3media_public_base();
  if (null === $base)
  {
    return null;
  }

  return $base . '/' . implode('/', array_map('rawurlencode', explode('/', $key)));
}


/**
 * Bucket key for a stored media URL: the inverse of s3media_public_url().
 *
 * Deliberately strict — a key is only returned when the URL really sits under
 * the configured public base, so a URL pointing at some other host (a media
 * file added by hand from elsewhere) is never mistaken for one of ours and
 * deleted. Host comparison is case-insensitive, the path prefix is not.
 *
 * @param string $url
 * @return string|null the decoded key, or null when the URL is not in the
 *                     bucket (or no public base is configured)
 */
function s3media_key_from_url($url)
{
  $base = s3media_public_base();
  if (null === $base)
  {
    return null;
  }

  $b = parse_url($base);
  $u = parse_url((string)$url);
  if (empty($b['host']) or empty($u['host'])
    or 0 !== strcasecmp($b['host'], $u['host']))
  {
    return null;
  }

  $base_path = isset($b['path']) ? rtrim($b['path'], '/') : '';
  $path      = isset($u['path']) ? $u['path'] : '';

  if ('' !== $base_path)
  {
    if (0 !== strpos($path, $base_path . '/'))
    {
      return null;
    }
    $path = substr($path, strlen($base_path));
  }

  $key = ltrim(rawurldecode($path), '/');

  // no key, or a traversal attempt, is not something we will delete
  if ('' === $key or false !== strpos($key, '../'))
  {
    return null;
  }

  return $key;
}


/**
 * Delete one object from the bucket.
 *
 * @param string $key bucket key
 * @return true|string true on success (including "already gone"), otherwise
 *                     an error message
 */
function s3media_s3_delete($key)
{
  if ('' === (string)$key)
  {
    return l10n('No file to delete');
  }

  $response = s3media_s3_request('DELETE', array(), $key);
  if (!is_array($response))
  {
    return $response;
  }

  list($code, $body) = $response;

  // 404 means the object is already gone — the desired end state either way
  if (($code >= 200 && $code < 300) or 404 === $code)
  {
    return true;
  }

  return l10n('S3 refused to delete "%s" (HTTP %d)', $key, $code);
}


/**
 * Delete every cached derivative of a file, addressed by its images-table
 * path. Literal prefix match, no glob (glob would choke on '[' / ']' in
 * filenames).
 */
function s3media_purge_file_derivatives($rel_path)
{
  $rel = preg_replace('#^\.\.?/#', '', $rel_path);

  $deriv_dir = PHPWG_ROOT_PATH . PWG_DERIVATIVE_DIR . dirname($rel) . '/';
  $basename  = basename($rel);
  $stem      = substr($basename, 0, strrpos($basename, '.'));
  $prefix    = $stem . '-';

  if (!is_dir($deriv_dir))
  {
    return;
  }

  foreach (scandir($deriv_dir) as $f)
  {
    if ($f === '.' || $f === '..')
    {
      continue;
    }
    if (0 === strncmp($f, $prefix, strlen($prefix)))
    {
      @unlink($deriv_dir . $f);
    }
  }
}


/**
 * Build the local poster that replaces a migrated original, staged at $dest
 * (.jpg). Per type: images are downscaled to 1200px wide, videos get their
 * first frame via ffmpeg, PDFs their first page via pdftoppm, everything
 * else the bundled per-type placeholder.
 *
 * @param string $local path of the original file
 * @param string $type media type from s3media_ext_map()
 * @param string $mimetype
 * @param string $dest staged poster path (.jpg)
 * @return bool
 */
function s3media_migrate_poster($local, $type, $mimetype, $dest)
{
  if ('image' === $type && function_exists('imagecreatefromstring'))
  {
    $img = @imagecreatefromstring(file_get_contents($local));
    if ($img)
    {
      if (imagesx($img) > 1200)
      {
        $img = imagescale($img, 1200);
      }
      $ok = imagejpeg($img, $dest, 88);
      imagedestroy($img);
      if ($ok && is_file($dest) && filesize($dest) > 0)
      {
        return true;
      }
    }
  }
  else if ('video' === $type)
  {
    $cmd = 'ffmpeg -nostdin -loglevel error'
      . ' -i ' . escapeshellarg($local)
      . ' -frames:v 1 -vf scale=\'min(1200,iw)\':-2 -q:v 3 -y ' . escapeshellarg($dest)
      . ' 2>&1';
    exec($cmd, $output, $code);
    if (0 === $code && is_file($dest) && filesize($dest) > 0)
    {
      return true;
    }
    @unlink($dest);
  }
  else if ('application/pdf' === $mimetype)
  {
    $prefix = substr($dest, 0, -4);
    $cmd = 'pdftoppm -jpeg -f 1 -l 1 -singlefile -scale-to 1200 '
      . escapeshellarg($local) . ' ' . escapeshellarg($prefix) . ' 2>&1';
    exec($cmd, $output, $code);
    if (0 === $code && is_file($dest) && filesize($dest) > 0)
    {
      return true;
    }
    @unlink($dest);
  }

  // fallback: bundled per-type placeholder
  $placeholder = S3MEDIA_PATH . 'mimetypes/' . $type . '.jpg';
  if (!is_file($placeholder))
  {
    $placeholder = S3MEDIA_PATH . 'mimetypes/video.jpg';
  }
  return copy($placeholder, $dest);
}


/**
 * Migrate one local gallery element to S3: upload the original (verified by
 * size before anything local is touched), register it as s3 media, then
 * replace the local original with a poster-sized JPG and drop the element
 * from the current user's caddie.
 *
 * A jpg original no wider than 1200px is kept as-is (it already IS its
 * poster); everything else becomes <same path>.jpg.
 *
 * @param int $image_id
 * @param string $prefix destination "directory" in the bucket ('' = root)
 * @param bool $play_icon bake the play badge into video posters
 * @return array|string {image_id, url, page_url, uploaded} or an error string
 */
function s3media_migrate_element($image_id, $prefix, $play_icon = true)
{
  global $conf, $user;

  $image_id = (int)$image_id;

  $query = '
SELECT i.*, s.image_id AS s3_registered
  FROM ' . IMAGES_TABLE . ' i
    LEFT JOIN ' . S3MEDIA_TABLE . ' s ON s.image_id = i.id
  WHERE i.id = ' . $image_id . '
;';
  $row = pwg_db_fetch_assoc(pwg_query($query));

  if (empty($row))
  {
    return l10n('Image not found');
  }
  if (!empty($row['s3_registered']))
  {
    return l10n('This element already is s3 media');
  }

  $ext   = strtolower(get_extension($row['path']));
  $media = s3media_media_from_ext($ext);
  if (null === $media)
  {
    return l10n('Unsupported file extension "%s"', $ext);
  }
  list($mimetype, $type) = $media;

  $local = get_element_path($row);
  if (!is_file($local))
  {
    return l10n('The original file is missing');
  }
  $local_size = filesize($local);

  $prefix = ltrim((string)$prefix, '/');
  if ('' !== $prefix && '/' !== substr($prefix, -1))
  {
    $prefix .= '/';
  }
  $key = $prefix . basename($row['path']);

  $url = s3media_public_url($key);
  if (null === $url)
  {
    return l10n('The public URL base is not configured (see the Settings tab)');
  }

  $registered = s3media_registered_urls();
  if (isset($registered[s3media_url_key($url)]))
  {
    return l10n('This media URL is already registered');
  }

  // upload — but never clobber a different file already at the destination
  $head = s3media_s3_request('HEAD', array(), $key);
  if (is_string($head))
  {
    return $head;
  }
  $uploaded = false;
  if (200 === $head[0])
  {
    if ((float)$local_size !== $head[2])
    {
      return l10n('A different file already exists at the destination');
    }
    // same size: already uploaded (e.g. an earlier partial run) — reuse it
  }
  else
  {
    $put = s3media_s3_request('PUT', array(), $key, $local);
    if (is_string($put))
    {
      return $put;
    }
    if (!in_array($put[0], array(200, 201), true))
    {
      return l10n('S3 upload failed (HTTP %d)', $put[0]);
    }

    // verify before anything destructive: the object must be there, same size
    $head = s3media_s3_request('HEAD', array(), $key);
    if (is_string($head) || 200 !== $head[0] || (float)$local_size !== $head[2])
    {
      return l10n('S3 upload verification failed');
    }
    $uploaded = true;
  }

  // local poster that will replace the original; a small jpg stays as-is
  $swap = !('image' === $type && in_array($ext, array('jpg', 'jpeg'), true) && (int)$row['width'] <= 1200);
  $staged = '';
  if ($swap)
  {
    $staged = $conf['data_location'] . 's3media-migrate-' . $image_id . '.jpg';
    if (!s3media_migrate_poster($local, $type, $mimetype, $staged))
    {
      return l10n('Could not build the replacement poster');
    }
    if ('video' === $type && $play_icon)
    {
      s3media_overlay_play_icon($staged);
    }
  }

  // size and page count, both free here: the size was measured off the local
  // file before upload, and the local original is still on disk to count PDF
  // pages from — no network probe needed at all
  $meta = s3media_probe_meta(
    array('url' => $url, 'mimetype' => $mimetype),
    $local,
    $local_size
  );

  // register first: if the swap fails midway the gallery still renders
  single_insert(
    S3MEDIA_TABLE,
    array(
      'image_id' => $image_id,
      'url'      => $url,
      'mimetype' => $mimetype,
      'type'     => $type,
      'width'    => !empty($row['width']) ? (int)$row['width'] : null,
      'height'   => !empty($row['height']) ? (int)$row['height'] : null,
      'meta'     => s3media_meta_encode($meta),
    )
  );

  // the media's source is now its S3 URL, its format the media MIME type
  s3media_set_dc_source($image_id, $url, $mimetype);

  if ($swap)
  {
    // stale caches of the old original
    s3media_purge_file_derivatives($row['path']);
    if (!empty($row['representative_ext']))
    {
      $rep = original_to_representative($row['path'], $row['representative_ext']);
      s3media_purge_file_derivatives($rep);
      @unlink($rep);
    }

    $new_path = dirname($row['path']) . '/'
      . get_filename_wo_extension(basename($row['path'])) . '.jpg';

    if (!@rename($staged, $new_path))
    {
      return l10n('Could not write the replacement poster');
    }
    if ($new_path !== $row['path'])
    {
      @unlink($local);
    }

    $size = @getimagesize($new_path);
    single_update(
      IMAGES_TABLE,
      array(
        'path'     => $new_path,
        'width'    => $size ? $size[0] : null,
        'height'   => $size ? $size[1] : null,
        'filesize' => round(filesize($new_path) / 1024),
        'md5sum'   => md5_file($new_path),
        'representative_ext' => null,
      ),
      array('id' => $image_id)
    );
  }

  // migrated: out of this user's caddie
  pwg_query('
DELETE FROM ' . CADDIE_TABLE . '
  WHERE element_id = ' . $image_id . '
    AND user_id = ' . (int)$user['id'] . '
;');

  return array(
    'image_id' => $image_id,
    'url'      => $url,
    'page_url' => make_picture_url(array('image_id' => $image_id)),
    'uploaded' => $uploaded,
  );
}


/**
 * Decode a stored meta blob into an array.
 *
 * The `meta` column is a JSON object holding the open-ended per-media facts
 * that do not deserve a column of their own (file size, page count, and
 * whatever gets added later). Anything unparseable — an empty column on rows
 * registered before it existed, a truncated write — degrades to an empty
 * array rather than fataling.
 *
 * @param string|null $json raw column value
 * @return array
 */
function s3media_meta_decode($json)
{
  if (empty($json))
  {
    return array();
  }
  $meta = json_decode((string)$json, true);
  return is_array($meta) ? $meta : array();
}


/**
 * Encode a meta array for storage, dropping null/empty entries so an unknown
 * value is absent rather than stored as a null that later reads as "known to
 * be nothing".
 *
 * @param array $meta
 * @return string JSON object ('{}' when empty)
 */
function s3media_meta_encode($meta)
{
  $clean = array();
  foreach ((array)$meta as $k => $v)
  {
    if (null !== $v && '' !== $v)
    {
      $clean[$k] = $v;
    }
  }
  ksort($clean);
  $json = json_encode($clean);
  return false === $json ? '{}' : $json;
}


/**
 * Merge new facts into a media row's stored meta and persist it.
 *
 * Merge rather than replace: a backfill that only learned the file size must
 * not wipe a page count discovered at import time. Passing null for a key
 * leaves any existing value alone.
 *
 * @param int $image_id
 * @param array $values keys to set, e.g. array('filesize' => 12345)
 * @return array the merged meta as stored
 */
function s3media_meta_update($image_id, $values)
{
  $image_id = (int)$image_id;

  $result = pwg_query('
SELECT meta FROM ' . S3MEDIA_TABLE . '
  WHERE image_id = ' . $image_id . '
;');
  if (!pwg_db_num_rows($result))
  {
    return array();
  }
  list($json) = pwg_db_fetch_row($result);

  $meta = s3media_meta_decode($json);
  foreach ((array)$values as $k => $v)
  {
    if (null !== $v && '' !== $v)
    {
      $meta[$k] = $v;
    }
  }

  single_update(
    S3MEDIA_TABLE,
    array('meta' => s3media_meta_encode($meta)),
    array('image_id' => $image_id)
  );

  return $meta;
}


/**
 * Byte size of a remote object, without downloading it.
 *
 * Prefers a signed S3 HEAD (authoritative, and the only option for a bucket
 * that is not publicly readable); falls back to a plain HEAD on the public
 * URL when the URL is not in our bucket or the S3 credentials are unset.
 *
 * @param string $url public media URL
 * @return int|null bytes, or null when neither probe produced a size
 */
function s3media_remote_size($url)
{
  $key = s3media_key_from_url($url);
  if (null !== $key)
  {
    $head = s3media_s3_request('HEAD', array(), $key);
    if (is_array($head) && 200 === $head[0] && $head[2] > 0)
    {
      return (int)$head[2];
    }
  }

  if (!function_exists('curl_init'))
  {
    return null;
  }

  $ch = curl_init($url);
  curl_setopt_array($ch, array(
    CURLOPT_NOBODY         => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS      => 3,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_USERAGENT      => 'Piwigo',
  ));
  curl_exec($ch);
  $code   = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
  $length = (float)curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
  curl_close($ch);

  return ($code >= 200 && $code < 300 && $length > 0) ? (int)$length : null;
}


/**
 * Page count of a LOCAL PDF file.
 *
 * pdfinfo first (poppler, cheap and exact), then ImageMagick's identify as a
 * fallback — the same two renderers the poster pipeline already relies on, so
 * this adds no new dependency. Returns null when neither is installed or the
 * file is not a readable PDF.
 *
 * @param string $file local path
 * @return int|null
 */
function s3media_pdf_pages_local($file)
{
  if (!is_file($file))
  {
    return null;
  }

  exec('pdfinfo ' . escapeshellarg($file) . ' 2>/dev/null', $output, $code);
  if (0 === $code)
  {
    foreach ($output as $line)
    {
      if (preg_match('#^Pages:\s+(\d+)#', $line, $m))
      {
        return (int)$m[1];
      }
    }
  }

  // ImageMagick: one line per page, so the line count is the page count
  if (class_exists('pwg_image') && 'ext_imagick' === pwg_image::get_library())
  {
    global $conf;
    $identify = $conf['ext_imagick_dir'] . 'identify';
    $out = array();
    exec(
      escapeshellarg($identify) . ' -format "%n\n" ' . escapeshellarg($file) . ' 2>/dev/null',
      $out,
      $code
    );
    if (0 === $code && !empty($out) && ctype_digit(trim($out[0])))
    {
      return (int)trim($out[0]);
    }
  }

  return null;
}


/**
 * Page count of a REMOTE PDF, without downloading the whole file.
 *
 * A PDF's page tree root carries /Count, and the trailer that points at it
 * lives at the end of the file — so a ranged fetch of the tail is usually
 * enough. Two shapes are handled:
 *   - classic: an uncompressed "/Type /Page" tree, /Count readable as text
 *   - linearized: the first-page cross-reference at the HEAD of the file
 *     carries /N <total pages>
 * Cross-reference *streams* (PDF 1.5+) are compressed binary and are not
 * parsed here; those return null and the caller decides whether a full
 * download is worth it.
 *
 * The tail window defaults to 1 MB. Measured against a 929-PDF library, that
 * resolves ~73% of files versus ~47% at 64 KB, and costs no measurable extra
 * time — at these sizes the request is dominated by round-trip latency, not
 * transfer. Files that still miss return null rather than a guess.
 *
 * @param string $url
 * @param int $tail bytes to pull from the end
 * @return int|null
 */
function s3media_pdf_pages_remote($url, $tail = 1048576)
{
  if (!function_exists('curl_init'))
  {
    return null;
  }

  // linearized PDFs declare the total in /N near the start
  $head = s3media_fetch_range($url, 0, 4095);
  if (null !== $head && preg_match('#/Linearized[^>]*?/N\s+(\d+)#s', $head, $m))
  {
    return (int)$m[1];
  }

  $end = s3media_fetch_range($url, -$tail, null);
  if (null === $end)
  {
    return null;
  }

  // /Count on the page-tree root; take the largest, since nested /Pages nodes
  // each carry their own subtree count and the root's is the total
  if (preg_match_all('#/Type\s*/Pages\b.*?/Count\s+(\d+)#s', $end, $m)
    && !empty($m[1]))
  {
    return max(array_map('intval', $m[1]));
  }
  if (preg_match_all('#/Count\s+(\d+)#', $end, $m) && !empty($m[1]))
  {
    return max(array_map('intval', $m[1]));
  }

  return null;
}


/**
 * Fetch a byte range of a remote file.
 *
 * @param string $url
 * @param int $from first byte, or a negative number for "last N bytes"
 * @param int|null $to last byte (null when $from is negative)
 * @return string|null the bytes, or null on failure / no range support
 */
function s3media_fetch_range($url, $from, $to = null)
{
  $range = $from < 0 ? (string)$from : $from . '-' . ($to === null ? '' : $to);

  $ch = curl_init($url);
  curl_setopt_array($ch, array(
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS      => 3,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT        => 60,
    CURLOPT_USERAGENT      => 'Piwigo',
    CURLOPT_RANGE          => $range,
  ));
  $body = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
  curl_close($ch);

  // 206 = range honoured. A 200 means the server ignored Range and sent the
  // whole file; that is still usable, just not the saving we wanted.
  if (false === $body || ($code !== 206 && $code !== 200))
  {
    return null;
  }
  return $body;
}


/**
 * Collect the metadata worth storing for one media file.
 *
 * Deliberately cheap: the size comes from a HEAD, and the page count from
 * $local_file when the caller already has the bytes on disk (the PDF poster
 * pipeline downloads the file anyway), otherwise from a ranged fetch. Nothing
 * here downloads a whole file on its own.
 *
 * @param array $video from s3media_parse_url()
 * @param string|null $local_file an already-downloaded copy, when available
 * @param int|null $size known size in bytes, when the caller has it
 * @return array meta, keys omitted when undetermined
 */
function s3media_probe_meta($video, $local_file = null, $size = null)
{
  $meta = array();

  if (null === $size)
  {
    $size = s3media_remote_size($video['url']);
  }
  if (null !== $size && $size > 0)
  {
    $meta['filesize'] = (int)$size;
  }

  if ('application/pdf' === $video['mimetype'])
  {
    $pages = (null !== $local_file && is_file($local_file))
      ? s3media_pdf_pages_local($local_file)
      : s3media_pdf_pages_remote($video['url']);

    if (null !== $pages && $pages > 0)
    {
      $meta['pages'] = (int)$pages;
    }
  }

  return $meta;
}


/**
 * Human-readable byte size ("48.2 MB"), for display and for the Dublin Core
 * extent string. Binary units, matching what file managers report.
 *
 * @param int $bytes
 * @return string
 */
function s3media_format_size($bytes)
{
  $bytes = (float)$bytes;
  $units = array('B', 'KB', 'MB', 'GB', 'TB');
  $i = 0;
  while ($bytes >= 1024 && $i < count($units) - 1)
  {
    $bytes /= 1024;
    $i++;
  }
  return ($i === 0 ? (int)$bytes : round($bytes, 1)) . ' ' . $units[$i];
}


/**
 * Where extracted candidate poster frames for a given video URL are staged,
 * inside Piwigo's web-accessible _data directory. Trailing slash included.
 *
 * @param string $url the (validated) video URL
 * @return string absolute-ish path relative to the Piwigo root
 */
function s3media_thumbs_dir($url)
{
  global $conf;

  return $conf['data_location'] . 's3media_thumbs/' . md5($url) . '/';
}


/**
 * Extract candidate poster frames from the remote video with ffmpeg. By
 * default one frame every 10 seconds from the start (0/10/20/30/40s, so at
 * most 5); pass $secs for a specific offset (ws s3_media.add does). A seek
 * past the end of a short video simply yields no frame.
 *
 * Frames land in s3media_thumbs_dir($url) as thumb-<sec>.jpg, scaled to
 * 480px wide. Stale staging dirs from abandoned sessions (>1 day) are
 * pruned on each call.
 *
 * @param string $url the (validated) video URL
 * @param int[] $secs offsets to grab, in seconds
 * @return array|string list of seconds that produced a frame, or an error
 *                      message string when none did
 */
function s3media_extract_thumbs($url, $secs_wanted = array(0, 10, 20, 30, 40))
{
  global $conf;

  // prune abandoned staging dirs
  foreach (glob($conf['data_location'] . 's3media_thumbs/*', GLOB_ONLYDIR) as $dir)
  {
    if (filemtime($dir) < time() - 86400)
    {
      array_map('unlink', glob($dir . '/*'));
      rmdir($dir);
    }
  }

  $dir = s3media_thumbs_dir($url);
  if (!is_dir($dir))
  {
    mkgetdir($dir);
  }

  $secs = array();
  $last_error = '';

  foreach ($secs_wanted as $sec)
  {
    $out = $dir . 'thumb-' . $sec . '.jpg';

    // -rw_timeout (µs) caps each network stall; -ss before -i is a fast
    // keyframe seek, so ffmpeg only range-requests the bytes it needs
    $cmd = 'ffmpeg -nostdin -loglevel error -rw_timeout 10000000'
      . ' -ss ' . $sec
      . ' -i ' . escapeshellarg($url)
      . ' -frames:v 1 -vf scale=480:-2 -q:v 3 -y ' . escapeshellarg($out)
      . ' 2>&1';

    exec($cmd, $output, $code);

    if (is_file($out) && filesize($out) > 0)
    {
      $secs[] = $sec;
    }
    else
    {
      @unlink($out);
      if (0 !== $code && !empty($output))
      {
        $last_error = implode(' ', array_slice($output, -2));
      }
      // past the end of the video: no point seeking further
      if (!empty($secs))
      {
        break;
      }
    }
    $output = array();
  }

  if (empty($secs))
  {
    return '' !== $last_error
      ? l10n('ffmpeg could not read the video: %s', $last_error)
      : l10n('ffmpeg could not extract any frame from the video');
  }

  return $secs;
}


/**
 * Remove the staged candidate frames for a video URL (after the video was
 * added, or the frames are no longer needed).
 *
 * @param string $url the video URL
 * @return void
 */
function s3media_cleanup_thumbs($url)
{
  $dir = s3media_thumbs_dir($url);
  if (is_dir($dir))
  {
    array_map('unlink', glob($dir . '/*'));
    rmdir($dir);
  }
}


/**
 * Download a remote file to a local path. Streams with curl so large files
 * (a 30MB+ PDF, say) never sit in PHP memory — core's fetchRemote() buffers
 * the whole response as a string, which dies on the memory_limit. Falls back
 * to fetchRemote when the curl extension is missing.
 *
 * @param string $url remote URL
 * @param string $dest local file path, written on success
 * @return bool
 */
function s3media_fetch_to_file($url, $dest)
{
  $fh = @fopen($dest, 'wb');
  if (!$fh)
  {
    return false;
  }

  if (function_exists('curl_init'))
  {
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
      CURLOPT_FILE           => $fh,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_MAXREDIRS      => 3,
      CURLOPT_CONNECTTIMEOUT => 10,
      CURLOPT_TIMEOUT        => 300,
      CURLOPT_USERAGENT      => 'Piwigo',
      CURLOPT_FAILONERROR    => true,
    ));
    $ok = curl_exec($ch);
    curl_close($ch);
    fclose($fh);
  }
  else
  {
    // fetchRemote lives in the admin functions, not loaded on ws.php requests
    include_once(PHPWG_ROOT_PATH . 'admin/include/functions.php');
    $ok = fetchRemote($url, $fh);
    fclose($fh);
  }

  if (!$ok || !is_file($dest) || 0 === filesize($dest))
  {
    @unlink($dest);
    return false;
  }
  return true;
}


/**
 * Build a JPEG poster from a remote image: download it and re-encode with GD
 * (scaled to 1200px wide max). Re-encoding both normalizes exotic formats to
 * the staged .jpg the upload pipeline expects and guarantees the poster is a
 * real image. Fails soft: returns false when the download or decode fails
 * (e.g. SVG/AVIF without GD support) and the caller falls back.
 *
 * @param string $url the (validated) remote image URL
 * @param string $dest staged poster path (.jpg), written on success
 * @return bool
 */
function s3media_poster_from_image($url, $dest)
{
  if (!function_exists('imagecreatefromstring'))
  {
    return false;
  }

  $tmp = $dest . '.fetch';
  if (!s3media_fetch_to_file($url, $tmp))
  {
    return false;
  }

  $img = @imagecreatefromstring(file_get_contents($tmp));
  @unlink($tmp);
  if (!$img)
  {
    return false;
  }

  $w = imagesx($img);
  $h = imagesy($img);
  if ($w > 1200)
  {
    $img = imagescale($img, 1200);
  }

  $ok = imagejpeg($img, $dest, 88);
  imagedestroy($img);
  return $ok && is_file($dest) && filesize($dest) > 0;
}


/**
 * Build a JPEG poster from the first page of a remote PDF.
 *
 * Prefers the same ImageMagick binary Piwigo itself uses to make cover pages
 * for locally uploaded PDFs (core's upload_file_pdf handler), so a remote PDF
 * gets the same cover a normal upload would. Falls back to pdftoppm where
 * ImageMagick is unavailable but poppler is installed.
 *
 * Fails soft: returns false when neither renderer is present or the
 * download/render fails, and the caller falls back to the placeholder.
 *
 * The downloaded copy is normally removed before returning; pass $keep_tmp to
 * hold onto it, so a caller that also wants the page count can read it from
 * the bytes already on disk instead of fetching them again. The caller then
 * owns the file and must unlink it.
 *
 * @param string $url the (validated) remote PDF URL
 * @param string $dest staged poster path (.jpg), written on success
 * @param string|null &$keep_tmp set to the retained download path when given
 * @return bool
 */
function s3media_poster_from_pdf($url, $dest, &$keep_tmp = null)
{
  global $conf;

  $keep = func_num_args() > 2;

  $tmp = $dest . '.fetch';
  if (!s3media_fetch_to_file($url, $tmp))
  {
    return false;
  }
  if ($keep)
  {
    $keep_tmp = $tmp;
  }

  // ImageMagick first, matching core's PDF cover page. "[0]" selects page 1;
  // it is part of the filename argument, so it goes inside the quoting.
  $magick = '';
  if (class_exists('pwg_image') && 'ext_imagick' === pwg_image::get_library())
  {
    $magick = $conf['ext_imagick_dir'] . pwg_image::get_ext_imagick_command();
  }

  if ('' !== $magick)
  {
    $quality = conf_get_param('pdf_jpg_quality', 90);
    $cmd = escapeshellarg($magick) . ' ' . escapeshellarg($tmp . '[0]')
      . ' -quality ' . (int)$quality . ' ' . escapeshellarg($dest) . ' 2>&1';
    exec($cmd, $output, $code);

    if (0 === $code && is_file($dest) && filesize($dest) > 0)
    {
      if (!$keep)
      {
        @unlink($tmp);
      }
      return true;
    }
  }

  // -singlefile writes exactly <prefix>.jpg for page 1
  $prefix = substr($dest, 0, -4);
  $cmd = 'pdftoppm -jpeg -f 1 -l 1 -singlefile -scale-to 800 '
    . escapeshellarg($tmp) . ' ' . escapeshellarg($prefix) . ' 2>&1';
  exec($cmd, $output, $code);
  if (!$keep)
  {
    @unlink($tmp);
  }

  return 0 === $code && is_file($dest) && filesize($dest) > 0;
}


/**
 * Stamp a semi-transparent "play" badge (dark disc + white triangle) in the
 * center of a poster image, watermark-style, so video items are recognizable
 * in album views. The badge is baked into the file BEFORE add_uploaded_file()
 * runs, so every derivative Piwigo generates inherits it — including ones
 * served from a CDN.
 *
 * Drawn with GD at 4x size and downsampled for antialiased edges. Silently a
 * no-op when GD is missing or the format is not jpg/png/gif.
 *
 * @param string $file path to the staged poster image, modified in place
 * @return void
 */
function s3media_overlay_play_icon($file)
{
  if (!function_exists('imagecreatetruecolor'))
  {
    return;
  }

  switch (strtolower(get_extension($file)))
  {
    case 'jpg':
    case 'jpeg':
      $img = @imagecreatefromjpeg($file);
      break;
    case 'png':
      $img = @imagecreatefrompng($file);
      break;
    case 'gif':
      $img = @imagecreatefromgif($file);
      break;
    default:
      return;
  }

  if (!$img)
  {
    return;
  }

  $w = imagesx($img);
  $h = imagesy($img);

  // badge box: 36% of the smaller image dimension, drawn 4x then downsampled
  $s = max(24, (int)round(min($w, $h) * 0.36));
  $ss = $s * 4;

  $badge = imagecreatetruecolor($ss, $ss);
  imagealphablending($badge, false);
  imagesavealpha($badge, true);
  imagefill($badge, 0, 0, imagecolorallocatealpha($badge, 0, 0, 0, 127));
  imagealphablending($badge, true);

  // dark disc at ~57% opacity (GD alpha: 0 opaque .. 127 transparent)
  imagefilledellipse(
    $badge,
    (int)($ss / 2), (int)($ss / 2),
    $ss - 4, $ss - 4,
    imagecolorallocatealpha($badge, 0, 0, 0, 55)
  );

  // white triangle, nudged right of center so it looks optically centered
  imagefilledpolygon(
    $badge,
    array(
      (int)($ss * 0.38), (int)($ss * 0.30),
      (int)($ss * 0.38), (int)($ss * 0.70),
      (int)($ss * 0.72), (int)($ss * 0.50),
    ),
    imagecolorallocatealpha($badge, 255, 255, 255, 10)
  );

  imagealphablending($img, true);
  imagecopyresampled(
    $img, $badge,
    (int)round(($w - $s) / 2), (int)round(($h - $s) / 2), 0, 0,
    $s, $s, $ss, $ss
  );
  imagedestroy($badge);

  switch (strtolower(get_extension($file)))
  {
    case 'jpg':
    case 'jpeg':
      imagejpeg($img, $file, 88);
      break;
    case 'png':
      imagepng($img, $file);
      break;
    case 'gif':
      imagegif($img, $file);
      break;
  }
  imagedestroy($img);
}


/**
 * Register a remote media file: create the poster photo in the gallery via
 * the standard upload pipeline (so all derivatives exist and it behaves like
 * any photo), then remember the media URL in our table.
 *
 * @param array $video from s3media_parse_url (url, mimetype, filename, type)
 * @param array $config the validated form input:
 *   - category, integer: album the poster photo is added to
 *   - title, string: photo name (empty -> derived from the media filename)
 *   - width/height, string: intrinsic media size, both empty or both ints
 *   - poster_pick, string: second of an extracted candidate frame ('' = none)
 *   - play_icon, bool-ish: bake a play badge into the poster (videos only)
 * @return int|string the new image_id, or an error message string
 */
function s3media_add_video($video, $config)
{
  global $conf;

  // already registered? compared decoded, so differently percent-encoded
  // spellings of the same URL still count as duplicates
  $registered = s3media_registered_urls();
  s3media_debug('add: start', array(
    'url'      => $video['url'],
    'type'     => $video['type'],
    'category' => isset($config['category']) ? $config['category'] : '?',
  ));
  if (isset($registered[s3media_url_key($video['url'])]))
  {
    s3media_debug('add: refused, URL already registered', array(
      'image_id' => $registered[s3media_url_key($video['url'])],
    ));
    return l10n('This media URL is already registered');
  }

  // same media at a different URL: the object was moved inside the bucket
  // after it was registered. Adding it again would duplicate the gallery
  // entry, so it is refused here too, on the filename that survived the move.
  $by_name = s3media_registered_filenames();
  $name = basename(s3media_url_key($video['url']));
  if ('' !== $name && array_key_exists($name, $by_name))
  {
    s3media_debug('add: refused, filename already registered (moved in bucket)', array(
      'name'     => $name,
      'image_id' => null === $by_name[$name] ? 'ambiguous' : $by_name[$name],
    ));
    return l10n('This media is already registered under a different URL');
  }
  s3media_debug('add: no duplicate found, proceeding', array(
    'name'        => $name,
    'known_urls'  => count($registered),
    'known_names' => count($by_name),
  ));

  include_once(PHPWG_ROOT_PATH . 'admin/include/functions_upload.inc.php');

  // Poster, by priority: admin-uploaded image > extracted frame the admin
  // picked (videos) > auto-derived from the media itself (images: the file,
  // PDFs: page 1) > bundled per-type placeholder. Staged in data_location
  // because add_uploaded_file() moves its source file.
  $poster_name = 's3media-' . uniqid() . '.jpg';
  $poster_source = $conf['data_location'] . $poster_name;

  $picked_frame = '';
  if (isset($config['poster_pick']) && ctype_digit((string)$config['poster_pick']))
  {
    // path is rebuilt server-side from the URL hash + integer second, so the
    // client input cannot point outside the staging dir
    $candidate = s3media_thumbs_dir($video['url']) . 'thumb-' . (int)$config['poster_pick'] . '.jpg';
    if (is_file($candidate))
    {
      $picked_frame = $candidate;
    }
  }

  if (isset($_FILES['poster_file']) && UPLOAD_ERR_OK === $_FILES['poster_file']['error'])
  {
    list(,, $type) = getimagesize($_FILES['poster_file']['tmp_name']);
    if (!in_array($type, array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF), true))
    {
      return l10n('The poster image must be a JPEG, PNG or GIF file');
    }
    move_uploaded_file($_FILES['poster_file']['tmp_name'], $poster_source);
  }
  else if ('' !== $picked_frame)
  {
    copy($picked_frame, $poster_source);
  }
  else if ('image' === $video['type']
    && s3media_poster_from_image($video['url'], $poster_source))
  {
    // poster derived from the remote image itself
  }
  else if ('application/pdf' === $video['mimetype']
    && s3media_poster_from_pdf($video['url'], $poster_source))
  {
    // poster derived from the PDF's first page; the download is cleaned up
    // inside that function, since nothing here needs it afterwards
  }
  else
  {
    $placeholder = S3MEDIA_PATH . 'mimetypes/' . $video['type'] . '.jpg';
    if (!is_file($placeholder))
    {
      $placeholder = S3MEDIA_PATH . 'mimetypes/video.jpg';
    }
    copy($placeholder, $poster_source);
  }

  // watermark-style play badge, baked in so every derivative inherits it
  if ('video' === $video['type'] && !empty($config['play_icon']))
  {
    s3media_overlay_play_icon($poster_source);
  }

  // Piwigo dedupes uploads by checksum ($conf['upload_detect_duplicate']):
  // distinct media sharing identical poster bytes — typically the bundled
  // placeholder — would otherwise collapse onto one photo and the second
  // registration would die on the plugin table's primary key. Each media
  // gets its own synthetic checksum, derived from its URL so re-adding the
  // same media stays idempotent. Passed to add_uploaded_file() rather than
  // altering the file: the poster's bytes, size and dimensions stay
  // truthful, and only the identity Piwigo dedupes on is made unique.
  $poster_md5 = md5('s3media:' . $video['url']);

  $image_id = add_uploaded_file(
    $poster_source,
    $poster_name,
    array($config['category']),
    null,
    null,
    $poster_md5
  );

  $title = empty($config['title'])
    ? str_replace('_', ' ', get_filename_wo_extension($video['filename']))
    : $config['title'];

  // Escape here: single_update() interpolates values raw (core relies on the
  // request data already being addslashes()ed, and this title is derived from
  // the file name, not taken from the request). An apostrophe in it ("An
  // anonymous treatise on the Philosophers' stone") would otherwise break the
  // UPDATE — a SQL syntax error at best, an injection point at worst.
  single_update(
    IMAGES_TABLE,
    array('name' => pwg_db_real_escape_string($title)),
    array('id' => $image_id)
  );

  // the image row was just created, so a leftover s3media row under this id
  // is an orphan (photo deleted without cleanup, id reused after a MySQL
  // restart reset the auto_increment counter) — clear it or the insert
  // dies on the primary key
  pwg_query('
DELETE FROM ' . S3MEDIA_TABLE . '
  WHERE image_id = ' . (int)$image_id . '
;');

  // Deliberately NOT probed here. Measuring size and page count costs a HEAD
  // and, for a PDF without a local copy, two more ranged reads — round-trips
  // that turned adding a hundred media from about a minute into minutes per
  // file. Registration should cost one request, so meta is left empty and the
  // "Backfill metadata" button on the Settings tab fills it in later, in
  // batches, when it suits the admin.
  $meta = array();

  single_insert(
    S3MEDIA_TABLE,
    array(
      'image_id' => $image_id,
      'url'      => $video['url'],
      'mimetype' => $video['mimetype'],
      'type'     => $video['type'],
      'width'    => '' === $config['width'] ? null : (int)$config['width'],
      'height'   => '' === $config['height'] ? null : (int)$config['height'],
      'meta'     => s3media_meta_encode($meta),
    )
  );

  // the media's source is its S3 URL, its format the media MIME type
  s3media_set_dc_source($image_id, $video['url'], $video['mimetype']);

  // the staged candidate frames served their purpose
  s3media_cleanup_thumbs($video['url']);

  return $image_id;
}


/**
 * On picture.php, check whether the displayed element is a registered S3
 * video; if so, stash the video row on the element and swap the default
 * picture renderer for ours.
 *
 * Hooked on 'picture_pictures_data' (trigger_change: we must return $picture).
 *
 * @param array $picture the picture.php elements (prev/current/next)
 * @return array $picture, with ['current']['s3_media'] set when applicable
 */
function s3media_prepare_picture($picture)
{
  if (!isset($picture['current']['id']))
  {
    return $picture;
  }

  $query = '
SELECT *
  FROM ' . S3MEDIA_TABLE . '
  WHERE image_id = ' . (int)$picture['current']['id'] . '
;';
  $result = pwg_query($query);

  if (!pwg_db_num_rows($result))
  {
    return $picture;
  }

  $picture['current']['s3_media'] = pwg_db_fetch_assoc($result);

  // remove default parser, add ours (same dance as the gvideo plugin)
  remove_event_handler('render_element_content', 'default_picture_content', EVENT_HANDLER_PRIORITY_NEUTRAL);
  add_event_handler('render_element_content', 's3media_render_media', EVENT_HANDLER_PRIORITY_NEUTRAL - 10, 2);

  return $picture;
}


/**
 * Byte size of the remote media, remembered in the row's meta.
 *
 * The picture page needs it to label the download control, and a HEAD on
 * every view would be a network round trip per page load. So probe once and
 * store the answer, together with the same 'probed' flag the admin backfill
 * sets, so a media whose size cannot be read is not asked about again on
 * every single view.
 *
 * @param int $image_id
 * @param array $media the s3_media row (needs 'url' and 'meta'); its 'url'
 *   must be the stored one, not a signed copy -- s3media_remote_size() reads
 *   the bucket key back out of it.
 * @return int|null bytes, or null when the size is not known
 */
function s3media_cached_size($image_id, $media)
{
  $meta = s3media_meta_decode(isset($media['meta']) ? $media['meta'] : null);

  if (!empty($meta['filesize']))
  {
    return (int)$meta['filesize'];
  }
  if (!empty($meta['probed']))
  {
    return null; // asked before, and the answer was "cannot tell"
  }

  $size = s3media_remote_size($media['url']);

  // s3media_meta_update() drops null values, so a failed probe stores only
  // the flag and leaves any size learned elsewhere alone
  s3media_meta_update($image_id, array('filesize' => $size, 'probed' => 1));

  return (null !== $size && $size > 0) ? (int)$size : null;
}


/**
 * Point the picture page's download dropdown at the remote file.
 *
 * Core builds that list in picture.php from the images row, which for our
 * media describes the local POSTER -- so the dropdown offered "JPG (0.1MB)"
 * for a 5.3 MB EPUB, and picking it handed the visitor the cover image. The
 * list is assembled before 'render_element_content' fires, which is what lets
 * it be read back and corrected here rather than patched into the theme.
 *
 * With no rows in IMAGE_FORMAT_TABLE the list holds exactly one entry, core's
 * synthetic "original"; that is the one replaced. Any real format rows after
 * it describe the local file as well, but they are core's to explain, so they
 * are left as they are.
 *
 * When the remote size cannot be read the list is dropped instead of being
 * labelled with a size we do not have: the theme then falls back to a plain
 * download link, which already points at the right file.
 *
 * @param array $element_info the current element, carrying its s3_media row
 * @param string $url the media URL, already through the signing hook
 */
function s3media_fix_download_formats($element_info, $url)
{
  global $template, $lang;

  $current = $template->get_template_vars('current');
  if (empty($current['formats']) or !is_array($current['formats']))
  {
    // formats are switched off: the theme renders U_DOWNLOAD as a plain
    // link, which is already the remote file
    return;
  }

  $size = s3media_cached_size($element_info['id'], $element_info['s3_media']);
  if (null === $size)
  {
    $template->append('current', array('formats' => array()), true);
    return;
  }

  $ext = strtolower(get_extension(rawurldecode((string)parse_url($url, PHP_URL_PATH))));

  // same label rule core applies, so a format it has a name for keeps it
  $label = strtoupper($ext);
  if (isset($lang['format ' . $label]))
  {
    $label = $lang['format ' . $label];
  }

  $formats = $current['formats'];
  $formats[0] = array(
    'download_url' => $url,
    'ext'          => $ext,
    'label'        => $label,
    'filesize'     => s3media_format_size($size),
  );

  $template->append('current', array('formats' => $formats), true);
}


/**
 * Render the media in place of the default <img> content: the video.js
 * player for videos, the remote image for images, an embedded viewer for
 * PDF/TXT, and a poster + download block for everything else.
 *
 * Hooked on 'render_element_content' only when s3media_prepare_picture()
 * matched, so $element_info['s3_media'] is always set for our elements.
 *
 * @param string $content existing content (empty unless another plugin ran)
 * @param array $element_info the current element, with our 's3_media' row
 * @return string rendered media HTML, or $content untouched
 */
function s3media_render_media($content, $element_info)
{
  global $template, $page, $conf, $refresh;

  if (!isset($element_info['s3_media']))
  {
    return $content;
  }

  $video = $element_info['s3_media'];

  // Extension point: let a plugin rewrite the URL before it reaches the page.
  // idlor_membership uses this to sign URLs for a Bunny pull zone running
  // token authentication. Applied to every media type, not just the gated
  // ones, because token auth is a zone-wide switch -- an unsigned URL 403s
  // whatever it points at.
  $video['url'] = trigger_change('s3media_media_url', $video['url'], $video);

  $c = is_array($conf['s3_media']) ? $conf['s3_media'] : array();

  // rows registered before the type column existed are all videos
  $type = !empty($video['type']) ? $video['type'] : 'video';

  if ('video' !== $type)
  {
    // non-video media: the core download button points at the remote file
    $template->append('current', array('U_DOWNLOAD' => $video['url']), true);

    // ...and so must the formats dropdown beside it, which core built from
    // the local poster
    s3media_fix_download_formats($element_info, $video['url']);

    // PDFs embed in an inline viewer unless the "Embed PDFs" setting is off,
    // in which case they fall through to the poster + download block. Configs
    // saved before the setting existed have no key at all and keep embedding.
    $embed_pdf = !array_key_exists('embed_pdf', $c) || !empty($c['embed_pdf']);
    $embeddable_types = $embed_pdf
      ? array('application/pdf', 'text/plain')
      : array('text/plain');
    $embeddable = in_array($video['mimetype'], $embeddable_types, true);

    $template->set_filename('s3media_content', realpath(S3MEDIA_PATH . 'template/media.tpl'));
    $template->assign(array(
      'S3MEDIA'            => $video,
      'S3MEDIA_TYPE'       => $type,
      'S3MEDIA_EMBED'      => $embeddable,
      // The poster of a non-video is the cover page of the document, and it is
      // all the visitor gets to read before downloading -- so serve it whole.
      // Asking for the largest standard size hands back the original itself
      // (DerivativeImage never upsamples), while still capping a monster scan
      // at 3000px instead of pushing the raw file.
      'S3MEDIA_POSTER_URL' => DerivativeImage::url(IMG_4XLARGE, $element_info['src_image']),
      'S3MEDIA_FILENAME'   => rawurldecode(basename((string)parse_url($video['url'], PHP_URL_PATH))),
    ));

    return $template->parse('s3media_content', true);
  }

  // intrinsic size, defaulting to 16:9 at the configured max height
  $max_height = !empty($c['max_height']) ? (int)$c['max_height'] : 480;
  $width  = !empty($video['width'])  ? (int)$video['width']  : round(16 * $max_height / 9);
  $height = !empty($video['height']) ? (int)$video['height'] : $max_height;

  // scale down to the height cap, keeping the aspect ratio
  if ($height > $max_height)
  {
    $width  = round($width * $max_height / $height);
    $height = $max_height;
  }

  $autoplay = !empty($c['autoplay']);
  if (!empty($page['slideshow']))
  {
    // in a slideshow the video must start by itself; the page refresh gives
    // the visitor time to watch before advancing
    $autoplay = true;
    $refresh = 60;
  }

  $options = '';
  if (!isset($c['controls']) || $c['controls'])
  {
    $options .= ' controls';
  }
  if ($autoplay)
  {
    // muted is required by browser autoplay policies
    $options .= ' autoplay muted';
  }
  $preload = !empty($c['preload']) ? $c['preload'] : 'metadata';
  $options .= ' preload="' . $preload . '"';

  // poster: the photo's own large-ish derivative, like any gallery image
  $poster_url = DerivativeImage::url(IMG_LARGE, $element_info['src_image']);

  // The player assets come from the VideoJS plugin; when it is missing we
  // fall back to a bare HTML5 <video> tag rather than a broken page.
  $vjs_available = file_exists(S3MEDIA_VJS_DIR . 'video.min.js');

  // no local file -> no download of the original
  $template->append('current', array('U_DOWNLOAD' => null), true);

  $template->set_filename('s3media_content', realpath(S3MEDIA_PATH . 'template/player.tpl'));
  $template->assign(array(
    'S3MEDIA'            => $video,
    'S3MEDIA_POSTER_URL' => $poster_url,
    'S3MEDIA_WIDTH'      => $width,
    'S3MEDIA_HEIGHT'     => $height,
    'S3MEDIA_RATIO'      => round($height / $width * 100, 2),
    'S3MEDIA_OPTIONS'    => $options,
    'S3MEDIA_VJS_URL'    => $vjs_available
      ? get_root_url() . 'plugins/piwigo-videojs/video-js-7/'
      : '',
  ));

  return $template->parse('s3media_content', true);
}


/**
 * Forget videos whose poster photo is deleted from the gallery.
 *
 * Hooked on 'delete_elements'. The remote file on S3 is left alone unless the
 * 'delete_remote' setting is on, in which case the original is deleted from
 * the bucket too (see s3media_delete_remote_files()).
 *
 * @param array $ids deleted image ids
 * @return void
 */
function s3media_delete_elements($ids)
{
  global $conf;

  $ids = array_map('intval', (array)$ids);
  if (empty($ids))
  {
    return;
  }

  $c = is_array($conf['s3_media']) ? $conf['s3_media'] : array();
  $urls = array();

  // read the URLs while the rows still exist
  if (!empty($c['delete_remote']))
  {
    $result = pwg_query('
SELECT url FROM ' . S3MEDIA_TABLE . '
  WHERE image_id IN (' . implode(',', $ids) . ')
;');
    while ($row = pwg_db_fetch_assoc($result))
    {
      $urls[] = $row['url'];
    }
  }

  $query = '
DELETE FROM ' . S3MEDIA_TABLE . '
  WHERE image_id IN (' . implode(',', $ids) . ')
;';
  pwg_query($query);

  if (!empty($urls))
  {
    s3media_delete_remote_files($urls);
  }
}


/**
 * Delete the originals behind the given media URLs from the bucket.
 *
 * Call this only after the rows are gone from S3MEDIA_TABLE: a URL still
 * registered to another photo is kept, so sharing one file between two
 * elements and deleting just one of them does not break the survivor.
 *
 * Failures are reported to the admin but never abort the deletion — by the
 * time we run, the photo is already gone from the gallery.
 *
 * @param string[] $urls
 * @return void
 */
function s3media_delete_remote_files($urls)
{
  global $page;

  $still_registered = s3media_registered_urls();

  foreach (array_unique($urls) as $url)
  {
    if (isset($still_registered[s3media_url_key($url)]))
    {
      continue;
    }

    $key = s3media_key_from_url($url);
    if (null === $key)
    {
      // not in our bucket (or no public base configured): not ours to delete
      continue;
    }

    $deleted = s3media_s3_delete($key);
    if (true !== $deleted)
    {
      if (isset($page) && is_array($page))
      {
        $page['errors'][] = $deleted;
      }
      continue;
    }

    if (isset($page) && is_array($page))
    {
      $page['infos'][] = l10n('Deleted "%s" from S3', $key);
    }
  }
}
