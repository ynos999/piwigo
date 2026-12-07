{* Non-video remote media. Images render straight from the remote URL;
   PDF/TXT embed in an iframe viewer; other documents and books show the
   poster with a download link (the core download button also points at the
   remote file, see s3media_render_media). Self-contained styling, no theme
   classes — must hold up on modus and bootstrap_darkroom alike. *}
{html_head}
<style>
.s3media-media {
    width: 100%;
    margin: 0 auto;
    text-align: center;
}
.s3media-media img.s3media-image {
    max-width: 100%;
    max-height: 85vh;
    height: auto;
}
.s3media-media iframe.s3media-doc {
    width: 100%;
    max-width: 1000px;
    height: 80vh;
    border: 0;
    background: #fff;
}
.s3media-media img.s3media-poster {
    /* the poster for a document is its cover page: show it at full size,
       shrinking only to fit the page (no height cap -- see S3MEDIA_POSTER_URL,
       which now serves the original rather than the 'large' derivative) */
    max-width: 100%;
    height: auto;
    display: block;
    margin: 0 auto 12px;
}
.s3media-media a.s3media-download {
    display: inline-block;
    padding: 10px 18px;
    border: 1px solid currentColor;
    border-radius: 4px;
    text-decoration: none;
}
</style>
{/html_head}

<div class="s3media-media">
{if $S3MEDIA_TYPE == 'image'}
  <img class="s3media-image" src="{$S3MEDIA.url}" alt="">
{elseif $S3MEDIA_EMBED}
  <iframe class="s3media-doc" src="{$S3MEDIA.url}"></iframe>
{else}
  <img class="s3media-poster" src="{$S3MEDIA_POSTER_URL}" alt="">
  {* target=_blank: the CDN is a different origin, so the `download` attribute
     is ignored and the browser navigates -- without this the visitor loses the
     gallery page to the PDF. rel=noopener is implied by _blank on current
     browsers, stated here for the older ones. *}
  <a class="s3media-download" href="{$S3MEDIA.url}" download target="_blank" rel="noopener">
    &#11015; {'Download'|translate} {$S3MEDIA_FILENAME|@escape}
  </a>
{/if}
</div>
