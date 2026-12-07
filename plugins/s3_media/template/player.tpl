{* video.js player for a remote (S3/CDN) video. Assets come from the VideoJS
   (piwigo-videojs) plugin; when S3MEDIA_VJS_URL is empty the plugin is
   missing and we degrade to the browser's bare HTML5 player. *}
{if $S3MEDIA_VJS_URL}
{html_head}
<link href="{$S3MEDIA_VJS_URL}video-js.min.css" rel="stylesheet">
<script src="{$S3MEDIA_VJS_URL}video.min.js"></script>
{/html_head}
{/if}
{html_head}
<style>
.s3media-container {
    width: 100%;
    max-width: {$S3MEDIA_WIDTH}px;
    margin: 0 auto;
    position: relative;
    display: flex;
    justify-content: center;
}
.s3media-container .video-js {
    position: relative;
    padding-top: {$S3MEDIA_RATIO}% !important;
    width: 100%;
    height: 0;
    max-width: {$S3MEDIA_WIDTH}px;
    margin: 0 auto;
}
.s3media-container .video-js .vjs-tech {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    object-fit: contain !important;
}
.s3media-container video.s3media-bare {
    width: 100%;
    max-height: {$S3MEDIA_HEIGHT}px;
}
@media (max-width: 768px) {
    .s3media-container {
        max-width: 100vw;
        max-height: 80vh;
    }
    .s3media-container .video-js {
        max-height: 80vh;
    }
}
</style>
{/html_head}

<div class="s3media-container">
{if $S3MEDIA_VJS_URL}
  <video id="s3media_player" class="video-js vjs-fluid" {$S3MEDIA_OPTIONS} poster="{$S3MEDIA_POSTER_URL}" data-setup='{ldelim}{rdelim}' x-webkit-airplay="allow" playsinline>
    <source src="{$S3MEDIA.url}" type="{$S3MEDIA.mimetype}">
    <p>{'Your browser does not support the video tag.'|translate}</p>
  </video>
{else}
  <video class="s3media-bare" {$S3MEDIA_OPTIONS} poster="{$S3MEDIA_POSTER_URL}" playsinline>
    <source src="{$S3MEDIA.url}" type="{$S3MEDIA.mimetype}">
    <p>{'Your browser does not support the video tag.'|translate}</p>
  </video>
{/if}
</div>
