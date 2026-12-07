# Changelog

## 16.7.4 - 2026-11-11

- **The download menu on a media's page describes the media, not its poster.**
  A 5.3 MB EPUB used to offer "JPG (0.1MB)", and picking it downloaded the
  cover image. Core builds that list from the poster photo before the media is
  rendered, so the entry is now corrected on the way past: real extension,
  real size, remote URL. It reads "EPUB (5.3 MB)". Size comes from the media's
  stored metadata; a media the "Backfill metadata" button has not reached yet
  is probed once on first view and the answer kept, so this costs at most one
  HEAD request per media, ever. When the size cannot be read the menu is
  dropped rather than labelled with a guess.
- **Documents show their cover page at full size.** The poster of a PDF or
  other document was shown as a 480 px-tall "large" thumbnail. It now uses the
  original poster image, shrinking only to fit the page. The "Max height"
  setting now sizes only the video player, which is what its "Player" heading
  always said.
- **The download link under a document opens in a new tab.** The media lives on
  a different origin (the CDN), where browsers ignore the `download` attribute
  and simply navigate — so clicking it used to replace the gallery page with the
  file.
- **Office documents (docx, xlsx, pptx) can be added.** Their MIME types are
  longer than the plugin table's `mimetype` column allowed (64 characters), so
  adding one failed with "Data too long for column 'mimetype'" after its poster
  photo had already been created, leaving an orphan photo behind. The column is
  now 255 characters; existing installs are widened on update.
- **Media whose file name contains an apostrophe can be added.** The title
  derived from the file name ("The Philosophers' stone") was written into the
  photo's name unescaped, so the database update failed. It is escaped now.
- New extension point for other plugins: `s3media_media_url` filters the URL
  the player, viewer and download link use, e.g. to sign it for a CDN that
  requires token authentication. Without a listener nothing changes.

## 16.7.2 - 2026-08-14

- Fixed bulk imports emptying the gallery. Every single add threw away
  Piwigo's whole user cache — twice — and the "Add multiple s3 media" page
  does one add per selected file, so importing a hundred media discarded and
  rebuilt the cache two hundred times. Anyone loading the gallery during an
  import could land in one of those gaps and see no albums and no photos at
  all. Worse, an unlucky overlap could leave the cache marked up-to-date while
  it was still empty, in which case the gallery stayed blank until the cache
  was rebuilt by hand. Bulk adds and migrations now refresh the cache once,
  when the run finishes, and they flag it for rebuild instead of discarding it,
  so there is no longer a window in which the gallery has nothing to show.
  Imported media becomes visible when the batch completes rather than one file
  at a time; per-file progress in the list is unchanged.
- Adding a single media — from the Add page, or by a script calling the API —
  is unaffected and still publishes immediately.
- If a gallery is currently stuck showing no albums after an import, running
  `UPDATE piwigo_user_cache SET need_update = 'true';` against the Piwigo
  database forces one rebuild and fixes it. The cache is derived data, so this
  is safe; it repopulates on the next page load.

## 16.7.1 - 2026-08-12

- Adding media is fast again. 16.6.0 started measuring file size and PDF page
  count during registration, which costs up to three extra requests per media —
  a HEAD for the size, plus two ranged reads for a PDF's page count. On a
  remote bucket that turned adding a hundred media from about a minute into
  minutes per file. Registration is back to a single request; the "Backfill
  metadata" button on the Settings tab fills that information in afterwards,
  in batches, which is what it was built for.
- Fixed registration failing on any media whose filename contains an
  apostrophe ("An anonymous treatise on the Philosophers' stone"). The title
  was written to the database unescaped, so the apostrophe ended the SQL string
  early: the add died with a syntax error and left the photo half-registered,
  present in the gallery but unknown to the plugin.
- Fixed "Delete originals from S3" never actually deleting anything. The
  plugin was notified of a deletion too late — after Piwigo had already
  filtered the list of photos being removed — so the gallery rows were cleaned
  up while the file silently stayed in the bucket, with no error reported. The
  setting now does what it says; it remains off by default.
- New "Embed PDFs" setting. PDFs are shown in an inline viewer on the picture
  page; turning this off shows the thumbnail and a download link instead, the
  way the other document types behave. On by default, so nothing changes unless
  you turn it off.
- Added `tools/verify-published.sh`, which downloads the package piwigo.org is
  actually serving for a tag and checks that it really is that tag — the
  revision it recorded, the file contents, and the version header.

## 16.7.0 - 2026-08-11

- The Secret Access Key and read-only password are no longer written into the
  Settings page. They were rendered back into their password inputs, which
  masks them on screen but leaves them readable in the page source. The fields
  now render empty and say whether a secret is stored; an empty field means
  "unchanged", and clearing one is explicit via a new "forget" checkbox.
  **If you have used an earlier version, treat your Secret Access Key as
  exposed and rotate it.**
- New "Recover lost registrations" tool on the Settings tab. Registration
  records each media's URL in its Dublin Core Source as well as in the
  plugin's own table; if that table loses rows — most often a database
  restored from a backup taken before the media was added — the photos stay in
  the gallery but the plugin no longer recognises them and their status shows
  as empty. This rebuilds those registrations from the Dublin Core Source,
  reporting separately any whose photo has left the gallery and so cannot be
  recovered. It checks before it writes, and runs in batches so it cannot time
  out.
- The plugin now ships en_UK and fr_FR translations. Previously every string
  fell through to its English key text, so a French gallery showed an English
  admin.
- Admin pages reworked: the four tabs share one stylesheet instead of each
  carrying a copy of the same rules; Settings is laid out in two columns with
  the maintenance tools beside the settings; S3 API help text is now hover
  icons rather than small print under every label; the plugin version has its
  own section; and the Migrate tab explains what migrating actually does.
- "Access Key ID" is relabelled "Access Key ID / Bucket name" — on Bunny
  Storage the Storage Zone name serves as both, which the old label did not
  convey.
- Fixed the Settings tab relying on the admin theme to provide jQuery for its
  buttons instead of loading common.js like the other tabs.
- Added `tools/verify-release.sh`, which checks that what the marketplace will
  package is really the tagged release (see the 16.6.0 note below).

## 16.6.0 - 2026-08-11

- Media metadata (file size, and page count for PDFs) is now recorded when
  media is added, and shown on the photo page alongside the MIME type. The
  page count is read from the PDF's page tree over a byte-range request, so
  only the tail of the file is fetched rather than the whole document.
- A "Backfill metadata" button on the Settings tab fills in size and page
  count for media registered before that was recorded. It works in batches
  and loops until done, so it does not time out however many media exist.
- Metadata is stored in a new schemaless `meta` JSON column, added to existing
  installs by migration. Rows stay empty until the backfill fills them in.
- New "Debug logging" setting on the Settings tab. When on, the plugin logs
  what it is doing to the PHP error log and mirrors the same lines into the
  browser console on admin pages. Off by default.
- The Settings tab now shows the installed plugin version, read back from the
  plugin header so it cannot drift out of sync with the release.
- The bucket browser sorts folders and files alphabetically ignoring case,
  instead of the raw byte order S3 returns (which listed every capitalised
  name ahead of every lowercase one).
- Widened the bucket browser's Status column so longer statuses and error
  messages fit on one line.

## 16.5.0 - 2026-08-10

- Media that was moved inside the bucket after being added is no longer offered
  for adding a second time. Registration records a media's full public URL, so
  moving the file (the usual "_incoming" to final-album shuffle) changed its
  URL and the bucket browser stopped recognising it — letting the same media be
  added again as a duplicate photo.
- Such a file is now matched on its filename, which survives a move, and shown
  as "already added (moved — URL is stale)" with a link to the existing photo.
  It cannot be selected.
- The duplicate check in the add path was extended the same way, so a moved
  media is also refused when added through the web-service API or a script, not
  just in the browser.
- When two registered media share a filename, the name is still treated as
  taken but no photo link is shown, so the status can never point at the wrong
  photo.
- Support shift-click range selection in the bucket browser.
- Stop reporting a reused photo as a registration failure.

## 16.4.0 - 2026-08-03

- Deleting a photo can now delete the original from the S3 bucket too. This is
  off by default and enabled per install with the new "Delete originals from
  S3" setting on the Settings tab; until it is turned on, deletion behaves
  exactly as before and the remote file is left in place.
- The remote file is only removed when it can be proved to belong to the
  bucket: the stored URL must resolve back to a key under the configured
  public URL base. Media whose URL points anywhere else is never touched.
- A file still registered to another photo is kept, so deleting one of two
  elements backed by the same original does not break the survivor.
- Deleting from the bucket requires the full Secret Access Key. The read-only
  password can no longer sign a destructive request.
- A bucket deletion that fails is reported on the admin page without
  interrupting the deletion — the photo has already left the gallery by then.

## 16.3.3 - 2026-07-30

- PDFs now get a cover-page poster on servers without `pdftoppm`. The first
  page is rendered with the same ImageMagick binary Piwigo uses to make
  cover pages for locally uploaded PDFs, so a remote PDF gets the cover a
  normal upload would; `pdftoppm` remains as a fallback. Previously the
  poppler tool was the only renderer, and where it was absent every PDF
  silently fell back to the generic document placeholder.

## 16.3.2 - 2026-07-30

- Fixed missing thumbnails on media registered by 16.3.1. That release made
  posters unique by appending bytes to the file after Piwigo had already
  recorded its checksum and size, leaving the database describing a file
  that no longer existed on disk and breaking derivative generation.
  Uniqueness is now supplied as a synthetic checksum passed to Piwigo,
  derived from the media URL, so the poster's bytes, size and dimensions
  stay truthful and re-adding the same media stays idempotent.

## 16.3.1 - 2026-07-30

- Fixed registration failing with a duplicate-key error when several media
  shared the same poster image (typically the bundled placeholder). Piwigo
  deduplicates uploads by checksum, so identical posters collapsed onto a
  single photo; posters are now made unique before upload.
- Registration clears any leftover row for a reused photo id, so a media
  deleted without cleanup can no longer block a later add.
- Bucket listing failures in the "Add multiple" tab are logged to the browser
  console for debugging.

## 16.3.0 - 2026-07-30

- Renamed the plugin from `s3_video` to `s3_media`; existing installs are
  adopted automatically (config, media table, plugin registration).
- New media types beyond video: images, documents (PDF, office files) and
  books (EPUB & co), each with type-specific rendering on the picture page
  and bundled placeholder posters.
- New "Add multiple" tab: browse the S3 bucket and register selected files
  into an album.
- New "Migrate" tab: upload caddie originals to S3 (verified), register them
  as s3 media, and replace the local original with a poster.
- Bunny Storage folder listing now uses the native storage API, so folders
  the S3 gateway omits (empty ones, names the gateway chokes on) still show.
- Optional read-only password: enough for the Add multiple tab; only Migrate
  needs the full Secret Access Key. Secrets can now also be cleared from the
  Settings tab.
- Dublin Core integration: registration records the media URL as `dc_source`
  and its MIME type as `dc_format` when the Dublin Core plugin is active.
- Migrate failures are logged to the browser console for debugging.
- Admin layout rework: 50% left column, inline rows, fixed savebar.

## 16.2.0 - 2026-07-29

- Initial release.
- Register remote (S3/CDN) video URLs as gallery photos with a local poster
  image (picked from ffmpeg-extracted frames, uploaded, or placeholder).
- "Fetch thumbnails from video": ffmpeg extracts up to 5 candidate poster
  frames (one every 10s from the start) via an admin-only ws.php method.
- Watermark-style play badge baked into the poster (GD, 4x supersampled),
  optional per video.
- `s3_media.add` ws.php method for scripted adds with a Piwigo API key
  (X-Piwigo-Api header): url + album + optional title/poster_sec/size.
- Playback through video.js 7 (assets from the piwigo-videojs plugin) with a
  bare HTML5 fallback when that plugin is absent.
- Settings tab: max height, controls, autoplay, preload.
- Cleanup on photo deletion; table + conf dropped on uninstall.
