# Piwigo Marketplace Listing

Updated copy for the piwigo.org extension page. Replaces the previous "S3 Video" listing — the plugin is now **S3 Media** and handles videos, images, documents and books.

---

**Keep the files off your server**

S3 Media registers a remote media URL as a gallery photo: videos, images, documents and books. The poster image becomes a normal Piwigo photo — thumbnails, albums, permissions, tags and search all work exactly as they do for any other picture — while the media itself is served directly from your bucket or pull zone to the visitor's browser. Your gallery server never stores, and never serves, the full-size file.

That makes it a fit for galleries where large files would otherwise blow past a disk quota or a hosting bandwidth allowance: a BunnyCDN pull zone, Backblaze B2, Wasabi, MinIO, Amazon S3, or any URL that serves the file directly.

Each media type gets a fitting page in the gallery: videos stream through the video.js player, images display full size, PDF and TXT open in an embedded viewer, and other documents and books show their cover with a download button.

**Adding media**

Paste the file's public URL, pick an album, and choose a poster. The media type is detected from the extension:

- Videos: if ffmpeg is available on your server, the plugin extracts up to five candidate frames from the remote file — one every ten seconds — and you click the one you want. You can also upload your own poster image.
- Images: the image itself becomes the poster automatically.
- PDFs: page 1 becomes the poster automatically (needs pdftoppm).
- Anything else: upload a cover image, or a per-type placeholder is used.

For videos, a translucent play badge is baked into the poster by default, so they are recognizable at a glance in album views. Because it is written into the image before Piwigo generates its derivatives, the badge survives everywhere — including thumbnails served from a CDN. It can be switched off per video.

**Supported formats**

- Video: mp4, m4v, mov, webm, ogg, ogv, and m3u8 (HLS)
- Image: jpg, jpeg, png, gif, webp, avif, svg
- Document: pdf, txt, rtf, doc, docx, odt, ods, xls, xlsx, ppt, pptx
- Book: epub, mobi, azw3, djvu, cbz, cbr

**Scripted uploads**

The whole add flow is exposed as a ws.php API method (s3_media.add), authenticated with a native Piwigo API key. Point it at a URL, give it an album, and it handles poster extraction and photo creation:

curl 'https://your-gallery/ws.php?format=json'
-H 'X-Piwigo-Api: pkid-XXXXXXXX-xxxxxxxxxxxxxxxxxxxx:secret'
-d method=s3_media.add
-d url='https://myzone.b-cdn.net/clip.mp4'
-d category=42

Useful for bulk imports, or for chaining onto a download-and-upload pipeline.

**Settings**

Player height cap, control bar, autoplay (muted, as browsers require), and preload behaviour.

**Requirements**

- Piwigo 15 or later
- The VideoJS (piwigo-videojs) plugin, for its bundled video.js player assets. Without it the plugin still works, falling back to the browser's built-in HTML5 player.
- ffmpeg on the server — optional, and only for the frame-extraction button. The add page tells you if it is missing.
- pdftoppm on the server — optional, and only for automatic PDF posters.

**Good to know**

- Deleting the poster photo from your gallery forgets the media URL. The remote file is never touched.
- Uninstalling drops the plugin's table and settings; poster photos remain as ordinary images.
- The download button is hidden on video pages, since there is no local original to hand out.
- Adding media is an administrator-only action, and the plugin fetches the URL you give it from the gallery server — keep that in mind if your server sits inside a network with private hosts.
