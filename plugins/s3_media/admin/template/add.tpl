{combine_css id='s3media_admin' path='plugins/s3_media/admin/template/admin.css'}
{combine_script id='common' load='footer' path='admin/themes/default/js/common.js'}

{include file='include/colorbox.inc.tpl'}
{include file='include/add_album.inc.tpl'}

{combine_script id='LocalStorageCache' load='footer' path='admin/themes/default/js/LocalStorageCache.js'}

{combine_script id='jquery.selectize' load='footer' path='themes/default/js/plugins/selectize.min.js'}
{combine_css id='jquery.selectize' path="themes/default/js/plugins/selectize.{$themeconf.colorscheme}.css"}

{footer_script}
var categoriesCache = new CategoriesCache({
  serverKey: '{$CACHE_KEYS.categories}',
  serverId: '{$CACHE_KEYS._hash}',
  rootUrl: '{$ROOT_URL}'
});

categoriesCache.selectize(jQuery('[data-selectize=categories]'));

// no album preselected: show a placeholder and require an explicit choice
(function () {
  var sel = jQuery('select[name=category]')[0].selectize;
  if (sel) {
    sel.settings.placeholder = '{'-- No album selected --'|translate|escape:'javascript'}';
    sel.updatePlaceholder();
  }
})();

jQuery('#s3media_add').on('submit', function () {
  var missing = !jQuery('select[name=category]').val();
  jQuery('#s3media_album_required').toggle(missing);
  return !missing;
});

jQuery('[data-add-album]').pwgAddAlbum();

// media-type detection from the URL's extension: shows the type badge,
// hides the video-only rows (frame extraction, play icon) for other types
// and adapts the poster row to how the poster is actually obtained
var s3ExtTypes = {$S3MEDIA_EXT_TYPES};

function s3mediaDetectExt() {
  var url = jQuery('input[name=url]').val().trim();
  var m = url.split(/[?#]/)[0].match(/\.([A-Za-z0-9]+)$/);
  return m ? m[1].toLowerCase() : null;
}

function s3mediaRefreshType() {
  var ext = s3mediaDetectExt();
  var t = ext ? (s3ExtTypes[ext] || null) : null;

  jQuery('#s3media_type_badge')
    .text(t ? t : '')
    .toggle(t !== null);

  // no type yet (empty/partial URL): keep the video-only rows visible
  var isVideo = (t === null || t === 'video');
  jQuery('#s3media_fetch_thumbs').toggle(isVideo);
  jQuery('#s3media_row_playicon').toggle(isVideo);

  // poster row: say where the poster comes from for this type
  var hint = '';
  if (t === 'image') {
    hint = '{'The image itself becomes the poster.'|translate|escape:'javascript'}';
  } else if (ext === 'pdf') {
    hint = '{'The PDF\'s first page becomes the poster.'|translate|escape:'javascript'}';
  }
  jQuery('#s3media_poster_hint').text(hint).toggle(hint !== '');

  jQuery('#s3media_upload_label').text(isVideo || hint !== ''
    ? '{'... or upload your own:'|translate|escape:'javascript'}'
    : '{'Upload a cover image:'|translate|escape:'javascript'}');
}

jQuery('input[name=url]').on('input change', s3mediaRefreshType);
s3mediaRefreshType();

jQuery('#s3media_fetch_thumbs').on('click', function(e) {
  e.preventDefault();

  var url = jQuery('input[name=url]').val().trim();
  var $status = jQuery('#s3media_thumbs_status');
  var $strip = jQuery('#s3media_thumbs_strip');

  if (!url) {
    $status.text('{'Please fill the media URL first'|translate|escape:'javascript'}');
    return;
  }

  $status.text('{'Extracting frames, this can take a few seconds...'|translate|escape:'javascript'}');
  $strip.empty();
  jQuery('input[name=poster_pick]').val('');

  jQuery.ajax({
    url: 'ws.php?format=json',
    type: 'POST',
    dataType: 'json',
    data: {
      method: 's3_media.getThumbnails',
      url: url,
      pwg_token: '{$PWG_TOKEN}'
    }
  }).done(function(data) {
    if (data.stat !== 'ok') {
      $status.text(data.message || 'error');
      return;
    }
    $status.text('{'Click a frame to use it as the poster:'|translate|escape:'javascript'}');
    jQuery.each(data.result.thumbnails, function(i, t) {
      jQuery('<img>', { src: t.url, 'class': 's3media-thumb', title: t.sec + 's' })
        .data('sec', t.sec)
        .appendTo($strip);
    });
  }).fail(function(xhr) {
    var msg = 'error';
    try { msg = JSON.parse(xhr.responseText).message || msg; } catch (err) { }
    $status.text(msg);
  });
});

jQuery('#s3media_thumbs_strip').on('click', '.s3media-thumb', function() {
  jQuery('.s3media-thumb').removeClass('s3media-thumb-selected');
  jQuery(this).addClass('s3media-thumb-selected');
  jQuery('input[name=poster_pick]').val(jQuery(this).data('sec'));
});
{/footer_script}

{html_style}
/* keep the fields in the left half of the page; the savebar spans full width */
#s3media_add fieldset {
  max-width: 50%;
}
#s3media_add li {
  margin-bottom: 14px;
}
#s3media_add input[type=text] {
  max-width: 100%;
}
/* keep the album selectize and the "create a new album" link on one line */
#s3media_add .selectize-control {
  display: inline-block;
  vertical-align: middle;
  width: 300px;
}
.s3media-add-album,
.s3media-upload-own {
  margin-left: 12px;
  white-space: nowrap;
}
#s3media_thumbs_status {
  display: block;
  margin-top: 4px;
}
.s3media-thumb {
  height: 90px;
  margin: 4px 6px 4px 0;
  cursor: pointer;
  border: 3px solid transparent;
  border-radius: 3px;
}
.s3media-thumb-selected {
  border-color: #ff7700;
}
{/html_style}

<div class="titrePage">
  <h2>S3 Media</h2>
</div>

{if $VJS_PLUGIN_MISSING}
<div class="warnings">
  <ul><li>{'The VideoJS (piwigo-videojs) plugin is not installed: videos will play with the browser\'s bare HTML5 player instead of the video.js player.'|translate}</li></ul>
</div>
{/if}

<form method="post" action="" class="properties s3media-page" enctype="multipart/form-data" id="s3media_add">
  <input type="hidden" name="pwg_token" value="{$PWG_TOKEN}">
<div id="configContent">

<fieldset>
  <legend>{'Add single s3 media'|translate}</legend>

  <ul>
    <li>
      <span class="property">{'Media URL'|translate}</span>
      <input type="text" name="url" value="{$POST.url}" style="width:500px;" placeholder="https://myzone.b-cdn.net/video_h264.mp4">
      <span class="badge" id="s3media_type_badge" style="display:none;"></span>
    </li>
    <li>
      <span class="property">{'Album'|translate}</span>
      <select data-selectize="categories" data-value="{$POST.category}" name="category"></select>
      <span class="s3media-add-album">{'... or '|translate} <a href="#" data-add-album="category" title="{'create a new album'|@translate}">{'create a new album'|translate}</a></span>
      <span id="s3media_album_required" style="display:none; color:#e53935;">{'Select an album'|translate}</span>
    </li>
    <li>
      <span class="property">{'Title'|translate} <small>({'optional'|translate})</small></span>
      <input type="text" name="title" value="{$POST.title}" style="width:400px;">
    </li>
    <li>
      <span class="property">{'Poster image'|translate} <small>({'optional'|translate})</small></span>
      <input type="hidden" name="poster_pick" value="{$POST.poster_pick}">
      <a href="#" id="s3media_fetch_thumbs" class="buttonLike">{'Fetch thumbnails from video'|translate}</a>
      <span id="s3media_poster_hint" style="display:none;"></span>
      <span class="s3media-upload-own"><span id="s3media_upload_label">{'... or upload your own:'|translate}</span>
        <input type="file" size="20" name="poster_file" accept="image/jpeg,image/png,image/gif"></span>
      <span id="s3media_thumbs_status"></span>
      <div id="s3media_thumbs_strip"></div>
    </li>
    <li id="s3media_row_playicon">
      <span class="property">{'Play icon'|translate}</span>
      <label><input type="checkbox" name="play_icon" value="1" {if $POST.play_icon}checked{/if}> {'Overlay a play icon on the poster (watermark-style, shows on album thumbnails)'|translate}</label>
    </li>
    <li>
      <span class="property">{'Media size'|translate} <small>({'optional'|translate})</small></span>
      <input type="text" name="width" value="{$POST.width}" size="4"> &times;
      <input type="text" name="height" value="{$POST.height}" size="4"> px
    </li>
  </ul>
</fieldset>

</div>{* #configContent *}

<div class="savebar-footer">
  <div class="savebar-footer-start"></div>
  <div class="savebar-footer-end">
    <div class="savebar-footer-block">
      <button class="buttonLike" type="submit" name="add_video" value="1">
        <i class="icon-plus"></i> {'Add'|translate}
      </button>
    </div>
  </div>
</div>

</form>
