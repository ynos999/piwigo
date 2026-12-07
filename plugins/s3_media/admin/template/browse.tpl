{combine_css id='s3media_admin' path='plugins/s3_media/admin/template/admin.css'}
{combine_script id='common' load='footer' path='admin/themes/default/js/common.js'}

{include file='include/colorbox.inc.tpl'}
{include file='include/add_album.inc.tpl'}

{combine_script id='LocalStorageCache' load='footer' path='admin/themes/default/js/LocalStorageCache.js'}

{combine_script id='jquery.selectize' load='footer' path='themes/default/js/plugins/selectize.min.js'}
{combine_css id='jquery.selectize' path="themes/default/js/plugins/selectize.{$themeconf.colorscheme}.css"}

{html_style}
/* the listing needs the full page width for the wide Status column */
#s3media_browse fieldset {
  max-width: 100%;
}
#s3media_listing td.s3media-size {
  white-space: nowrap;
}
/* wide enough for the longest status ("already added (moved — URL is stale)")
   to sit on one line instead of wrapping, plus room for error messages */
#s3media_listing th.s3media-status-col,
#s3media_listing td.s3media-status {
  width: 810px;
}
#s3media_listing .s3media-folder {
  cursor: pointer;
  font-weight: bold;
}
{/html_style}

<div class="titrePage">
  <h2>S3 Media</h2>
</div>

{if not $S3_READY}
<div class="warnings">
  <ul><li>
    {'The S3 API is not fully configured. Missing:'|translate} {$S3_MISSING|@escape}.
    <a href="{$S3_CONFIG_URL}">{'Open the Settings tab'|translate}</a>
  </li></ul>
</div>
{else}

<form class="properties s3media-page" id="s3media_browse" onsubmit="return false;">
<div id="configContent">

<fieldset>
  <legend>{'Add multiple s3 media'|translate}</legend>

  <ul class="s3media-fields">
    <li>
      <span class="property">{'Album'|translate}</span>
      <select data-selectize="categories" data-value="" name="category"></select>
      <span style="margin-left:12px; white-space:nowrap;">{'... or '|translate} <a href="#" data-add-album="category" title="{'create a new album'|@translate}">{'create a new album'|translate}</a></span>
    </li>
    <li>
      <span class="property">{'Play icon'|translate}</span>
      <label><input type="checkbox" id="s3media_browse_playicon" checked> {'Overlay a play icon on video posters'|translate}</label>
    </li>
  </ul>

  <div id="s3media_breadcrumb" class="s3media-breadcrumb"></div>

  <table id="s3media_listing" class="s3media-table">
    <thead>
      <tr>
        <th style="width:24px;"><input type="checkbox" id="s3media_select_all" title="{'Select all'|translate}"></th>
        <th>{'Name'|translate}</th>
        <th>{'Type'|translate}</th>
        <th>{'Size'|translate}</th>
        <th class="s3media-status-col">{'Status'|translate}</th>
      </tr>
    </thead>
    <tbody></tbody>
  </table>
  <p id="s3media_listing_note"></p>
</fieldset>

</div>{* #configContent *}

<div class="savebar-footer">
  <div class="savebar-footer-start"></div>
  <div class="savebar-footer-end">
    <div class="savebar-footer-block">
      <span id="s3media_progress"></span>
    </div>
    <div class="savebar-footer-block">
      <button class="buttonLike" type="button" id="s3media_add_selected">
        <i class="icon-plus"></i> {'Add selected to album'|translate}
      </button>
    </div>
  </div>
</div>

</form>

{footer_script}
var categoriesCache = new CategoriesCache({
  serverKey: '{$CACHE_KEYS.categories}',
  serverId: '{$CACHE_KEYS._hash}',
  rootUrl: '{$ROOT_URL}'
});
categoriesCache.selectize(jQuery('[data-selectize=categories]'));
jQuery('[data-add-album]').pwgAddAlbum();

// no album preselected: show a placeholder and require an explicit choice
(function () {
  var sel = jQuery('select[name=category]')[0].selectize;
  if (sel) {
    sel.settings.placeholder = '{'-- No album selected --'|translate|escape:'javascript'}';
    sel.updatePlaceholder();
  }
})();

(function () {
  var TOKEN = '{$PWG_TOKEN}';
  var $tbody = jQuery('#s3media_listing tbody');
  var $note = jQuery('#s3media_listing_note');
  var $progress = jQuery('#s3media_progress');
  var running = false;

  function fmtSize(bytes) {
    if (bytes >= 1073741824) return (bytes / 1073741824).toFixed(1) + ' GB';
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(1) + ' MB';
    if (bytes >= 1024) return (bytes / 1024).toFixed(1) + ' KB';
    return bytes + ' B';
  }

  function renderBreadcrumb(prefix) {
    var $bc = jQuery('#s3media_breadcrumb').empty();
    var $root = jQuery('<a href="#">').text('{'bucket'|translate|escape:'javascript'}');
    $root.on('click', function (e) { e.preventDefault(); loadDir(''); });
    $bc.append($root);

    var parts = prefix.split('/').filter(Boolean);
    var acc = '';
    parts.forEach(function (part) {
      acc += part + '/';
      var target = acc;
      $bc.append(' / ');
      var $link = jQuery('<a href="#">').text(part);
      $link.on('click', function (e) { e.preventDefault(); loadDir(target); });
      $bc.append($link);
    });
  }

  // Replay the server's debug lines into the console. The ws methods only
  // return them when "Debug logging" is on in Settings, so a null/absent
  // value is the normal case and prints nothing.
  function logDebug(lines) {
    if (!lines || !lines.length) {
      return;
    }
    for (var i = 0; i < lines.length; i++) {
      console.log('[s3_media] ' + lines[i]);
    }
  }

  function loadDir(prefix) {
    if (running) return;
    $tbody.empty();
    $note.text('{'Loading...'|translate|escape:'javascript'}');
    jQuery('#s3media_select_all').prop('checked', false);

    jQuery.ajax({
      url: 'ws.php?format=json&method=s3_media.listBucket',
      type: 'POST', dataType: 'json',
      data: { pwg_token: TOKEN, prefix: prefix }
    }).done(function (data) {
      if (data.stat !== 'ok') {
        console.error('s3_media.listBucket failed:', data);
        $note.text(data.message || 'error');
        return;
      }
      // server-side diagnostics, when "Debug logging" is on in Settings
      logDebug(data.result.debug);
      $note.text(data.result.truncated
        ? '{'Listing truncated at 1000 entries.'|translate|escape:'javascript'}' : '');
      renderBreadcrumb(data.result.prefix);
      renderListing(data.result);
    }).fail(function (xhr) {
      console.error('s3_media.listBucket request failed:', xhr.status, xhr.responseText);
      var msg = 'error';
      try { msg = JSON.parse(xhr.responseText).message || msg; } catch (err) { }
      $note.text(msg);
    });
  }

  function renderListing(result) {
    $tbody.empty();

    result.folders.forEach(function (f) {
      var $tr = jQuery('<tr>');
      $tr.append('<td></td>');
      var $name = jQuery('<td class="s3media-folder">');
      $name.append(jQuery('<span>').text('📁 ' + f.name + '/'));
      $name.on('click', function () { loadDir(f.prefix); });
      $tr.append($name);
      $tr.append('<td></td><td></td><td></td>');
      $tbody.append($tr);
    });

    result.files.forEach(function (f) {
      var $tr = jQuery('<tr>');
      var supported = f.type !== null;

      var $sel = jQuery('<td>');
      if (supported && !f.registered) {
        $sel.append(jQuery('<input type="checkbox" class="s3media-pick">')
          .data('url', f.url).data('name', f.name));
      }
      $tr.append($sel);

      $tr.append(jQuery('<td>').text(f.name).toggleClass('s3media-muted', !supported));
      $tr.append(jQuery('<td>').text(f.type || '{'unsupported'|translate|escape:'javascript'}')
        .toggleClass('s3media-muted', !supported));
      $tr.append(jQuery('<td class="s3media-size">').text(fmtSize(f.size)));

      var $status = jQuery('<td class="s3media-status">');
      if (f.registered) {
        // matched by filename rather than URL: in the gallery, but registered
        // against a URL from before the object was moved in the bucket
        var moved = f.moved;
        $status.addClass(moved ? 's3media-status-warn' : 's3media-status-ok');
        var label = moved
          ? '{'already added (moved — URL is stale)'|translate|escape:'javascript'}'
          : '{'already added'|translate|escape:'javascript'}';
        if (f.page_url) {
          $status.append(jQuery('<a target="_blank" rel="noopener">')
            .attr('href', f.page_url)
            .text(label));
        } else {
          $status.text(label);
        }
      }
      $tr.append($status);
      $tbody.append($tr);
    });

    if (!result.folders.length && !result.files.length) {
      $tbody.append('<tr><td></td><td colspan="4">{'This folder is empty.'|translate|escape:'javascript'}</td></tr>');
    }
  }

  jQuery('#s3media_select_all').on('change', function () {
    jQuery('.s3media-pick').prop('checked', this.checked);
  });

  // Shift-click range selection. renderListing() rebuilds the rows, so this is
  // delegated from the tbody; a lastPick left over from a previous listing just
  // fails the index lookup and is ignored.
  var lastPick = null;

  $tbody.on('click', '.s3media-pick', function (e) {
    var $picks = jQuery('.s3media-pick');
    var idx = $picks.index(this);

    if (e.shiftKey && lastPick) {
      var prev = $picks.index(lastPick);
      if (prev !== -1 && idx !== -1) {
        $picks.slice(Math.min(prev, idx), Math.max(prev, idx) + 1)
          .prop('checked', this.checked);
      }
      // Shift-clicking drags a text selection across the rows as well.
      var sel = window.getSelection ? window.getSelection() : null;
      if (sel && sel.removeAllRanges) sel.removeAllRanges();
    }

    lastPick = this;
  });

  jQuery('#s3media_add_selected').on('click', function () {
    if (running) return;

    var category = jQuery('select[name=category]').val();
    if (!category) {
      $progress.text('{'Select an album first'|translate|escape:'javascript'}');
      return;
    }

    var picks = jQuery('.s3media-pick:checked');
    if (!picks.length) {
      $progress.text('{'No files selected'|translate|escape:'javascript'}');
      return;
    }

    running = true;
    jQuery('#s3media_add_selected').prop('disabled', true);
    var total = picks.length, done = 0, failed = 0;

    // the individual adds deferred it, so publish the whole batch at once
    function finish() {
      $progress.text('{'finishing...'|translate|escape:'javascript'}');
      jQuery.ajax({
        url: 'ws.php?format=json&method=s3_media.flushCache',
        type: 'POST', dataType: 'json',
        data: { pwg_token: TOKEN }
      }).fail(function (xhr) {
        console.error('s3_media.flushCache failed:', xhr.status, xhr.responseText);
      }).always(function () {
        // re-enable on failure too, so a failed flush can't wedge the button
        running = false;
        jQuery('#s3media_add_selected').prop('disabled', false);
        $progress.text(done + '/' + total + ' {'added'|translate|escape:'javascript'}'
          + (failed ? ', ' + failed + ' {'failed'|translate|escape:'javascript'}' : ''));
      });
    }

    function next(i) {
      if (i >= total) {
        finish();
        return;
      }

      var $cb = jQuery(picks[i]);
      var $status = $cb.closest('tr').find('.s3media-status');
      $status.removeClass('s3media-status-ok s3media-status-err')
        .text('{'adding...'|translate|escape:'javascript'}');
      $progress.text((i + 1) + '/' + total);

      jQuery.ajax({
        url: 'ws.php?format=json&method=s3_media.add',
        type: 'POST', dataType: 'json',
        data: {
          pwg_token: TOKEN,
          url: $cb.data('url'),
          category: category,
          play_icon: jQuery('#s3media_browse_playicon').prop('checked'),
          defer_cache: true
        }
      }).done(function (data) {
        logDebug(data.result && data.result.debug);
        if (data.stat === 'ok') {
          done++;
          $status.addClass('s3media-status-ok').empty()
            .append(jQuery('<a target="_blank" rel="noopener">')
              .attr('href', data.result.page_url)
              .text('✓ {'added'|translate|escape:'javascript'}'));
          $cb.prop('checked', false).prop('disabled', true);
        } else {
          failed++;
          console.error('s3_media.add failed for', $cb.data('url'), ':', data);
          $status.addClass('s3media-status-err').text(data.message || 'error');
        }
        next(i + 1);
      }).fail(function (xhr) {
        failed++;
        console.error('s3_media.add request failed for', $cb.data('url'), ':',
          xhr.status, xhr.responseText);
        var msg = 'error';
        try { msg = JSON.parse(xhr.responseText).message || msg; } catch (err) { }
        $status.addClass('s3media-status-err').text(msg);
        next(i + 1);
      });
    }

    next(0);
  });

  loadDir('');
})();
{/footer_script}

{/if}
