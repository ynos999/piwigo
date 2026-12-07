# S3 Media

Piwigo plugin that registers media hosted on S3-compatible storage (or any
direct-file CDN, e.g. a BunnyCDN pull zone / storage zone) as gallery photos:
**videos, images, documents and books**. Nothing full-sized is stored on the
gallery server: a poster image becomes a normal Piwigo photo (thumbnails,
albums, permissions, tags all work), and the media itself is served straight
from the remote URL — videos stream through the video.js player, images
display full size, PDF/TXT embed in a viewer, and other documents and books
(EPUB, MOBI, …) get a download button.

## Requirements

- Piwigo 15+
- The [VideoJS (piwigo-videojs)](https://piwigo.org/ext/extension_view.php?eid=610)
  plugin, for its bundled video.js 7 player assets. Without it the plugin
  still works but degrades to the browser's bare HTML5 `<video>` player.
- `ffmpeg` on the server, for the "Fetch thumbnails from video" button
  (optional; without it, upload a poster manually).

## Usage

1. Upload your file to your bucket / pull zone and copy its public URL,
   e.g. `https://myzone.b-cdn.net/video_h264.mp4`.
2. Admin → Plugins → S3 Media → **Add media**: paste the URL (the media type
   is detected from the extension), pick an album, and choose a poster:
   - videos: click "Fetch thumbnails from video" to extract up to 5 candidate
     frames with ffmpeg (one every 10 seconds from the start) and click the
     one you want — or upload your own image;
   - images: the image itself becomes the poster automatically;
   - PDFs: page 1 becomes the poster automatically (needs `pdftoppm`);
   - anything else: upload a cover image, or a per-type placeholder is used.
3. The media appears in the album as a photo; opening it shows the video.js
   player (videos), the full-size image, an embedded viewer (PDF/TXT), or the
   poster with a download button (other documents and books).

Supported extensions, by media type:

- **video**: `mp4`, `m4v`, `mov`, `webm`, `ogg`, `ogv`, `m3u8` (HLS)
- **image**: `jpg`, `jpeg`, `png`, `gif`, `webp`, `avif`, `svg`
- **document**: `pdf`, `txt`, `rtf`, `doc`, `docx`, `odt`, `ods`, `xls`,
  `xlsx`, `ppt`, `pptx`
- **book**: `epub`, `mobi`, `azw3`, `djvu`, `cbz`, `cbr`

For videos, a watermark-style play badge (translucent disc + triangle) is
baked into the poster before upload by default, so album thumbnails are
recognizable as videos everywhere, including CDN-served derivatives. Uncheck
"Play icon" on the add form to skip it.

## Scripted use (API)

The whole add flow is exposed as a ws.php method for scripts, authenticated
with a native Piwigo API key (Piwigo 15+; create one under your user profile,
or via `pwg.users.api_key.create`):

```sh
curl "https://your-gallery/ws.php?format=json" \
  -H "X-Piwigo-Api: pkid-XXXXXXXX-xxxxxxxxxxxxxxxxxxxx:secret" \
  -d method=s3_media.add \
  -d url="https://myzone.b-cdn.net/video_h264.mp4" \
  -d category=42 \
  -d title="My video" \
  -d poster_sec=10
```

Parameters: `url` and `category` (album id) are required; `title` (default:
derived from the filename), `poster_sec` (frame offset in seconds for the
poster, default 0), `width`/`height` (intrinsic size), `play_icon` (default
true) are optional. Returns `image_id`, `name`, `page_url` and whether the
poster came from an extracted `frame` or the `placeholder` (e.g. when
`poster_sec` is past the end of the video). The key must belong to an admin
user. On the multisite install, call the ws.php of the site's own domain.

A full pipeline script (`scripts/s3media-post`) builds on this method:
social-media URL → yt-dlp download → Bunny Storage upload → `s3_media.add`.

## Settings

Admin → Plugins → S3 Media → **Settings**: player height cap, controls,
autoplay (muted, per browser policy), preload.

## Behavior notes

- Deleting the poster photo from the gallery forgets the video URL; the
  remote file is never touched.
- Uninstalling drops the plugin's table and settings but keeps the poster
  photos as ordinary images.
- The download button is hidden on video pages (there is no local original).
