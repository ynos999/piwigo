{combine_script id='common' load='footer' path='admin/themes/default/js/common.js'}
{combine_css id='s3media_admin' path='plugins/s3_media/admin/template/admin.css'}
{html_style}
/* Two columns: settings on the left, maintenance tools on the right. The
   maintenance boxes are outside the settings form (they post over AJAX and
   must not nest in it), so the halves are siblings laid out by a wrapper. */
#s3media_columns {
  display: flex;
  align-items: flex-start;
  gap: 20px;
}
#s3media_columns > * {
  flex: 1 1 50%;
  min-width: 0;
}
/* the halves are what is 50% wide now, so the fieldsets fill them */
#s3media_config fieldset,
#s3media_backfill_box,
#s3media_recover_box {
  max-width: 100%;
}
/* first box in the right column lines up with the first fieldset on the left */
#s3media_maintenance > fieldset:first-child {
  margin-top: 0;
}
#s3media_recover_box .s3media-row-err {
  color: #e53935;
}
/* narrow screens: stack rather than squeeze two columns of form fields */
@media (max-width: 1100px) {
  #s3media_columns {
    display: block;
  }
}
{/html_style}

<div class="titrePage">
  <h2>S3 Media</h2>
</div>

<div id="s3media_columns" class="s3media-page">

<form method="post" action="" class="properties" id="s3media_config">
  <input type="hidden" name="pwg_token" value="{$PWG_TOKEN}">
<div id="configContent">

<fieldset>
  <legend>{'Plugin'|translate}</legend>

  <ul>
    <li>
      <span class="property">{'Version'|translate}</span>
      <span>{if $S3MEDIA_VERSION}{$S3MEDIA_VERSION|@escape}{else}{'unknown'|translate}{/if}</span>
    </li>
  </ul>
</fieldset>

<fieldset>
  <legend>{'Player'|translate}</legend>

  <ul>
    <li>
      <span class="property">{'Maximum height'|translate}</span>
      <input type="number" name="max_height" value="{$S3MEDIA_CONF.max_height}" min="100" max="4320" size="5"> px
    </li>
    <li>
      <span class="property">{'Show controls'|translate}</span>
      <label><input type="checkbox" name="controls" value="1" {if $S3MEDIA_CONF.controls}checked{/if}></label>
    </li>
    <li>
      <span class="property">{'Autoplay'|translate}</span>
      <label><input type="checkbox" name="autoplay" value="1" {if $S3MEDIA_CONF.autoplay}checked{/if}> {'(muted, as required by browsers)'|translate}</label>
    </li>
    <li>
      <span class="property">{'Preload'|translate}</span>
      <select name="preload">
        {foreach from=['none', 'metadata', 'auto'] item=opt}
        <option value="{$opt}" {if $S3MEDIA_CONF.preload == $opt}selected{/if}>{$opt}</option>
        {/foreach}
      </select>
    </li>
  </ul>
</fieldset>

<fieldset>
  <legend>{'Documents'|translate}</legend>

  <ul>
    <li>
      <span class="property">{'Embed PDFs'|translate}</span>
      <label><input type="checkbox" name="embed_pdf" value="1" {if $S3MEDIA_CONF.embed_pdf}checked{/if}> {'Show PDFs in an inline viewer. When off, a PDF shows its thumbnail and a download link instead.'|translate}</label>
    </li>
  </ul>
</fieldset>

<fieldset>
  <legend>{'S3 API'|translate}</legend>

  <ul>
    <li>
      <span class="property">{'Access Key ID / Bucket name'|translate}<a class="s3media-hint" tabindex="0" role="button" aria-label="{'On Bunny Storage the Storage Zone name is both the Access Key ID and the bucket, so this one value is used for both. On other S3 providers, enter the Access Key ID.'|translate}" title="{'On Bunny Storage the Storage Zone name is both the Access Key ID and the bucket, so this one value is used for both. On other S3 providers, enter the Access Key ID.'|translate}"><i class="icon-help-circled"></i></a></span>
      <input type="text" name="s3_access_key" value="{$S3MEDIA_CONF.s3_access_key|@escape}" style="width:320px;" autocomplete="off">
    </li>
    <li>
      <span class="property">Bucket name</span>
      <input type="text" name="s3_bucket" value="{$S3MEDIA_CONF.s3_bucket|@escape}" style="width:320px;" autocomplete="off" placeholder="piwi">
    </li>
    <li>
      <span class="property">{'Secret Access Key'|translate}<a class="s3media-hint" tabindex="0" role="button" aria-label="{'Password'|translate}" title="{'Password'|translate}"><i class="icon-help-circled"></i></a></span>
      <input type="password" name="s3_secret_key" value="" style="width:320px;" autocomplete="new-password"
        placeholder="{if $S3MEDIA_HAS.s3_secret_key}{'stored — leave blank to keep'|translate}{else}{'not set'|translate}{/if}">
      {if $S3MEDIA_HAS.s3_secret_key}
      <label style="margin-left:10px;white-space:nowrap;">
        <input type="checkbox" name="s3_secret_key_clear" value="1"> {'forget'|translate}
      </label>
      {/if}
    </li>
    <li>
      <span class="property">{'Read-only password'|translate}<a class="s3media-hint" tabindex="0" role="button" aria-label="{'Enough for the Add multiple tab; Migrate needs the full key'|translate}" title="{'Enough for the Add multiple tab; Migrate needs the full key'|translate}"><i class="icon-help-circled"></i></a></span>
      <input type="password" name="s3_readonly_password" value="" style="width:320px;" autocomplete="new-password"
        placeholder="{if $S3MEDIA_HAS.s3_readonly_password}{'stored — leave blank to keep'|translate}{else}{'not set'|translate}{/if}">
      {if $S3MEDIA_HAS.s3_readonly_password}
      <label style="margin-left:10px;white-space:nowrap;">
        <input type="checkbox" name="s3_readonly_password_clear" value="1"> {'forget'|translate}
      </label>
      {/if}
    </li>
    <li>
      <span class="property">{'S3 Region Endpoint URL'|translate}</span>
      <input type="text" name="s3_endpoint" value="{$S3MEDIA_CONF.s3_endpoint|@escape}" style="width:320px;" placeholder="https://storage.bunnycdn.com" autocomplete="off">
    </li>
    <li>
      <span class="property">{'Public URL base'|translate}<a class="s3media-hint" tabindex="0" role="button" aria-label="{'Pull zone the media is served from; empty = <zone>.b-cdn.net'|translate}" title="{'Pull zone the media is served from; empty = <zone>.b-cdn.net'|translate}"><i class="icon-help-circled"></i></a></span>
      <input type="text" name="s3_public_base" value="{$S3MEDIA_CONF.s3_public_base|@escape}" style="width:320px;" placeholder="https://myzone.b-cdn.net" autocomplete="off">
    </li>
    <li>
      <span class="property">{'Delete originals from S3'|translate}<a class="s3media-hint" tabindex="0" role="button" aria-label="{'When a photo is deleted from the gallery'|translate}" title="{'When a photo is deleted from the gallery'|translate}"><i class="icon-help-circled"></i></a></span>
      <label><input type="checkbox" name="delete_remote" value="1" {if $S3MEDIA_CONF.delete_remote}checked{/if}> {'Permanently delete the file from the bucket too (requires the full Secret Access Key)'|translate}</label>
    </li>
    <li>
      <span class="property">{'Debug logging'|translate}<a class="s3media-hint" tabindex="0" role="button" aria-label="{'Diagnostics — leave off for normal use'|translate}" title="{'Diagnostics — leave off for normal use'|translate}"><i class="icon-help-circled"></i></a></span>
      <label><input type="checkbox" name="debug" value="1" {if $S3MEDIA_CONF.debug}checked{/if}> {'Log what the plugin is doing to the browser console and the PHP error log'|translate}</label>
    </li>
  </ul>
</fieldset>

</div>{* #configContent *}

<div class="savebar-footer">
  <div class="savebar-footer-start"></div>
  <div class="savebar-footer-end">
    <div class="savebar-footer-block">
      <button class="buttonLike" type="submit" name="save_config" value="1">
        <i class="icon-floppy"></i> {'Save Settings'|translate}
      </button>
    </div>
  </div>
</div>

</form>

{* Right column. Outside the settings form on purpose: nested forms are invalid
   HTML, and these post over AJAX rather than submitting anything. *}
<div id="s3media_maintenance">

<fieldset id="s3media_backfill_box">
  <legend>{'Media metadata'|translate}</legend>

  <p style="margin:0 0 10px;">
    {'File size and page count are recorded when media is added. Media registered before that was recorded has neither — this fills them in.'|translate}
  </p>

  <p style="margin:0 0 10px;">
    <button type="button" class="buttonLike" id="s3media_backfill_start">
      <i class="icon-download-cloud"></i> {'Backfill metadata'|translate}
    </button>
    <label style="margin-left:12px;">
      <input type="checkbox" id="s3media_backfill_force">
      {'Re-probe media already checked'|translate}
    </label>
  </p>

  <div id="s3media_backfill_status" style="display:none;">
    <p id="s3media_backfill_progress" style="margin:0 0 6px;font-weight:bold;"></p>
    <ul id="s3media_backfill_log" style="margin:0;padding-left:18px;max-height:220px;overflow-y:auto;"></ul>
  </div>
</fieldset>

{* Recovery, not routine maintenance: rebuilding registrations from Dublin
   Core is only useful after our table has lost rows the gallery still has
   photos for. Kept as its own box, and defaulting to a dry run. *}
<fieldset id="s3media_recover_box">
  <legend>{'Recover lost registrations'|translate}</legend>

  <p style="margin:0 0 10px;">
    {'Registration records each media\'s URL in its Dublin Core Source as well as in this plugin\'s own table. If that table loses rows — a database restored from a backup taken before the media was added, most often — the photos stay in the gallery but the plugin no longer recognises them, and their status shows as empty. This rebuilds those registrations from the Dublin Core Source.'|translate}
  </p>

  <p style="margin:0 0 10px;">
    <button type="button" class="buttonLike" id="s3media_recover_check">
      <i class="icon-search"></i> {'Check what can be recovered'|translate}
    </button>
    <button type="button" class="buttonLike" id="s3media_recover_start" style="display:none;">
      <i class="icon-history"></i> {'Recover'|translate}
    </button>
  </p>

  <div id="s3media_recover_status" style="display:none;">
    <p id="s3media_recover_progress" style="margin:0 0 6px;font-weight:bold;"></p>
    <ul id="s3media_recover_log" style="margin:0;padding-left:18px;max-height:220px;overflow-y:auto;"></ul>
  </div>
</fieldset>

</div>{* #s3media_maintenance *}
</div>{* #s3media_columns *}

<script type="text/javascript">
jQuery(function ($) {
  var $btn      = $('#s3media_backfill_start'),
      $force    = $('#s3media_backfill_force'),
      $status   = $('#s3media_backfill_status'),
      $progress = $('#s3media_backfill_progress'),
      $log      = $('#s3media_backfill_log'),
      token     = '{$PWG_TOKEN}',
      done      = 0,
      updated   = 0;

  function fmtSize(bytes) {
    if (!bytes) { return ''; }
    var units = ['B', 'KB', 'MB', 'GB', 'TB'], i = 0;
    while (bytes >= 1024 && i < units.length - 1) { bytes /= 1024; i++; }
    return (i === 0 ? bytes : Math.round(bytes * 10) / 10) + ' ' + units[i];
  }

  // One batch per request, looping until the server reports nothing left.
  // Keeps each request short enough that no PHP or gateway timeout applies,
  // however many media are registered.
  function runBatch() {
    $.ajax({
      url: 'ws.php?format=json&method=s3_media.backfillMeta',
      type: 'POST',
      data: { pwg_token: token, limit: 10, force: $force.is(':checked') ? 'true' : 'false' },
      dataType: 'json'
    }).done(function (res) {
      if (!res || res.stat !== 'ok') {
        $progress.text('{'Backfill failed'|translate}' + ': ' + ((res && res.message) || 'error'));
        $btn.prop('disabled', false);
        return;
      }

      var r = res.result;
      done += r.processed;
      updated += r.updated;

      $.each(r.results, function (i, f) {
        var bits = [];
        if (f.filesize) { bits.push(fmtSize(f.filesize)); }
        if (f.pages)    { bits.push(f.pages + ' {'pages'|translate}'); }
        $log.append(
          $('<li>').text(f.name + (bits.length ? ' — ' + bits.join(', ') : ' — {'nothing found'|translate}'))
        );
      });
      $log.scrollTop($log[0].scrollHeight);

      $progress.text(
        '{'Checked'|translate} ' + done + ', ' +
        '{'updated'|translate} ' + updated + ', ' +
        '{'remaining'|translate} ' + r.remaining
      );

      // processed === 0 guards against an empty batch looping forever
      if (r.remaining > 0 && r.processed > 0) {
        runBatch();
      } else {
        $progress.text('{'Done.'|translate} ' + '{'Checked'|translate} ' + done + ', {'updated'|translate} ' + updated + '.');
        $btn.prop('disabled', false);
      }
    }).fail(function () {
      $progress.text('{'Backfill failed'|translate}');
      $btn.prop('disabled', false);
    });
  }

  $btn.on('click', function () {
    $btn.prop('disabled', true);
    done = 0;
    updated = 0;
    $log.empty();
    $status.show();
    $progress.text('{'Working…'|translate}');
    runBatch();
  });
});
</script>

<script type="text/javascript">
jQuery(function ($) {
  var $check    = $('#s3media_recover_check'),
      $start    = $('#s3media_recover_start'),
      $status   = $('#s3media_recover_status'),
      $progress = $('#s3media_recover_progress'),
      $log      = $('#s3media_recover_log'),
      token     = '{$PWG_TOKEN}',
      recovered = 0,
      failed    = 0;

  function short(url) {
    // the tail is what identifies the file; the bucket prefix is the same
    // on every row and just pushes it off the line
    try { return decodeURIComponent(url.split('/').pop()); } catch (e) { return url; }
  }

  function logRow(r, cls) {
    $log.append($('<li>').addClass(cls).text('#' + r.image_id + ' ' + short(r.url) + ' — ' + r.status));
    $log.scrollTop($log[0].scrollHeight);
  }

  function fail(res) {
    $progress.text('{'Recovery failed'|translate}' + ': ' + ((res && res.message) || 'error'));
    $check.prop('disabled', false);
    $start.prop('disabled', false);
  }

  // Dry run first: report what would be rebuilt, and only then offer the
  // button that writes. One batch is a sample, so the server reports zero
  // remaining and this does not loop.
  $check.on('click', function () {
    $check.prop('disabled', true);
    recovered = 0; failed = 0;
    $log.empty();
    $status.show();
    $progress.text('{'Checking…'|translate}');

    $.ajax({
      url: 'ws.php?format=json&method=s3_media.recoverFromDc',
      type: 'POST', dataType: 'json',
      data: { pwg_token: token, limit: 20, dry_run: 'true' }
    }).done(function (res) {
      if (!res || res.stat !== 'ok') { return fail(res); }
      var r = res.result;
      $.each(r.results, function (i, row) { logRow(row, ''); });
      $progress.text(
        '{'Sample of'|translate} ' + r.processed + '. ' +
        '{'Orphans (no photo in the gallery, cannot be recovered):'|translate} ' + r.orphans
      );
      $check.prop('disabled', false);
      if (r.processed > 0) { $start.show(); }
    }).fail(fail);
  });

  function runBatch() {
    $.ajax({
      url: 'ws.php?format=json&method=s3_media.recoverFromDc',
      type: 'POST', dataType: 'json',
      data: { pwg_token: token, limit: 20, dry_run: 'false' }
    }).done(function (res) {
      if (!res || res.stat !== 'ok') { return fail(res); }

      var r = res.result;
      recovered += r.recovered;
      failed    += r.failed;
      $.each(r.results, function (i, row) {
        logRow(row, row.status === 'recovered' ? '' : 's3media-row-err');
      });

      $progress.text(
        '{'Recovered'|translate} ' + recovered +
        (failed ? ', {'failed'|translate} ' + failed : '') +
        ', {'remaining'|translate} ' + r.remaining
      );

      // processed === 0 guards against an empty batch looping forever
      if (r.remaining > 0 && r.processed > 0) {
        runBatch();
      } else {
        $progress.text(
          '{'Done.'|translate} {'Recovered'|translate} ' + recovered +
          (failed ? ', {'failed'|translate} ' + failed : '') + '. ' +
          '{'Orphans (no photo in the gallery, cannot be recovered):'|translate} ' + r.orphans
        );
        $start.prop('disabled', false);
      }
    }).fail(fail);
  }

  $start.on('click', function () {
    $start.prop('disabled', true);
    $check.prop('disabled', true);
    recovered = 0; failed = 0;
    $log.empty();
    $status.show();
    $progress.text('{'Working…'|translate}');
    runBatch();
  });
});
</script>
