{combine_css id='s3media_admin' path='plugins/s3_media/admin/template/admin.css'}
{combine_script id='common' load='footer' path='admin/themes/default/js/common.js'}

{html_style}
/* keep the migrate panels in the left half of the page */
#s3media_migrate fieldset {
  max-width: 50%;
}
#s3media_dest_folders {
  margin-bottom: 8px;
}
#s3media_dest_folders a {
  display: inline-block;
  margin: 2px 10px 2px 0;
  font-weight: bold;
  cursor: pointer;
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

<form class="properties s3media-page" id="s3media_migrate" onsubmit="return false;">
<div id="configContent">

<p class="s3media-intro">
  {'Move photos you already have in the gallery out to S3. Each selected photo\'s original file is uploaded to the destination folder below, registered as s3 media, and the local original is then replaced by a small poster image — the photo keeps its id, title, tags and album, so nothing in the gallery moves or breaks, but the bytes now live in the bucket instead of on this server. Choose a destination, fill the caddie from the Batch Manager, then migrate.'|translate}
</p>

<fieldset>
  <legend>{'Destination'|translate}</legend>
  <p>{'Navigate to the S3 folder the originals should be uploaded into.'|translate}</p>
  <div id="s3media_dest_breadcrumb" class="s3media-breadcrumb"></div>
  <div id="s3media_dest_folders"></div>
  <p><strong>{'Migrate into:'|translate}</strong> <span id="s3media_dest_label">/</span></p>
</fieldset>

<fieldset>
  <legend>{'Caddie'|translate}</legend>

  <p>
    {'The original file is uploaded to S3 (verified), registered as s3 media, and the local original is then replaced by a poster image. Fill the caddie from the Batch Manager.'|translate}
  </p>

  <ul class="s3media-fields">
    <li>
      <span class="property">{'Play icon'|translate}</span>
      <label><input type="checkbox" id="s3media_migrate_playicon" checked> {'Overlay a play icon on video posters'|translate}</label>
    </li>
  </ul>

  <table id="s3media_caddie" class="s3media-table">
    <thead>
      <tr>
        <th style="width:24px;"><input type="checkbox" id="s3media_select_all" title="{'Select all'|translate}"></th>
        <th>{'Name'|translate}</th>
        <th>{'Type'|translate}</th>
        <th>{'Size'|translate}</th>
        <th>{'Status'|translate}</th>
      </tr>
    </thead>
    <tbody>
      {foreach from=$elements item=el}
      <tr>
        <td>
          {if $el.ELIGIBLE}
          <input type="checkbox" class="s3media-pick" data-id="{$el.ID}">
          {/if}
        </td>
        <td {if not $el.ELIGIBLE}class="s3media-muted"{/if}>{$el.FILE|@escape}</td>
        <td {if not $el.ELIGIBLE}class="s3media-muted"{/if}>{if $el.TYPE}{$el.TYPE}{else}{'unsupported'|translate}{/if}</td>
        <td style="white-space:nowrap;">{$el.SIZE_KB} KB</td>
        <td class="s3media-status">{if $el.REGISTERED}<span class="s3media-status-ok">{'already s3 media'|translate}</span>{/if}</td>
      </tr>
      {/foreach}
      {if empty($elements)}
      <tr><td></td><td colspan="4">{'The caddie is empty. Add photos to it from the Batch Manager.'|translate}</td></tr>
      {/if}
    </tbody>
  </table>
</fieldset>

</div>{* #configContent *}

<div class="savebar-footer">
  <div class="savebar-footer-start"></div>
  <div class="savebar-footer-end">
    <div class="savebar-footer-block">
      <span id="s3media_progress"></span>
    </div>
    <div class="savebar-footer-block">
      <button class="buttonLike" type="button" id="s3media_migrate_selected">
        <i class="icon-upload"></i> {'Migrate selected to S3'|translate}
      </button>
    </div>
  </div>
</div>

</form>

{footer_script}
(function () {
  var TOKEN = '{$PWG_TOKEN}';
  var currentPrefix = '';
  var running = false;
  var $progress = jQuery('#s3media_progress');

  function renderBreadcrumb(prefix) {
    var $bc = jQuery('#s3media_dest_breadcrumb').empty();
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

  function loadDir(prefix) {
    jQuery.ajax({
      url: 'ws.php?format=json&method=s3_media.listBucket',
      type: 'POST', dataType: 'json',
      data: { pwg_token: TOKEN, prefix: prefix }
    }).done(function (data) {
      if (data.stat !== 'ok') {
        console.error('s3_media.listBucket failed:', data);
        jQuery('#s3media_dest_folders').text(data.message || 'error');
        return;
      }
      currentPrefix = data.result.prefix;
      jQuery('#s3media_dest_label').text('/' + currentPrefix);
      renderBreadcrumb(currentPrefix);

      var $folders = jQuery('#s3media_dest_folders').empty();
      data.result.folders.forEach(function (f) {
        var $link = jQuery('<a>').text('📁 ' + f.name + '/');
        $link.on('click', function () { loadDir(f.prefix); });
        $folders.append($link);
      });
      if (!data.result.folders.length) {
        $folders.text('{'No sub-folders here.'|translate|escape:'javascript'}');
      }
    }).fail(function (xhr) {
      console.error('s3_media.listBucket request failed:', xhr.status, xhr.responseText);
      jQuery('#s3media_dest_folders').text('error (see console)');
    });
  }

  jQuery('#s3media_select_all').on('change', function () {
    jQuery('.s3media-pick:not(:disabled)').prop('checked', this.checked);
  });

  jQuery('#s3media_migrate_selected').on('click', function () {
    if (running) return;

    var picks = jQuery('.s3media-pick:checked');
    if (!picks.length) {
      $progress.text('{'No files selected'|translate|escape:'javascript'}');
      return;
    }

    running = true;
    jQuery('#s3media_migrate_selected').prop('disabled', true);
    var total = picks.length, done = 0, failed = 0;

    // the individual migrations deferred it, so publish the whole batch at once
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
        jQuery('#s3media_migrate_selected').prop('disabled', false);
        $progress.text(done + '/' + total + ' {'migrated'|translate|escape:'javascript'}'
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
      $status.empty().removeClass('s3media-status-err')
        .text('{'uploading...'|translate|escape:'javascript'}');
      $progress.text((i + 1) + '/' + total);

      jQuery.ajax({
        url: 'ws.php?format=json&method=s3_media.migrate',
        type: 'POST', dataType: 'json',
        data: {
          pwg_token: TOKEN,
          image_id: $cb.data('id'),
          prefix: currentPrefix,
          play_icon: jQuery('#s3media_migrate_playicon').prop('checked'),
          defer_cache: true
        }
      }).done(function (data) {
        if (data.stat === 'ok') {
          done++;
          $status.empty().append(jQuery('<a target="_blank" rel="noopener" class="s3media-status-ok">')
            .attr('href', data.result.page_url)
            .text('✓ {'migrated'|translate|escape:'javascript'}'));
          $cb.prop('checked', false).prop('disabled', true);
        } else {
          failed++;
          console.error('s3_media.migrate failed for image', $cb.data('id'), ':', data);
          $status.addClass('s3media-status-err').text(data.message || 'error');
        }
        next(i + 1);
      }).fail(function (xhr) {
        failed++;
        console.error('s3_media.migrate request failed for image', $cb.data('id'), ':',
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
