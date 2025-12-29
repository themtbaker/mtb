# MTBPhoto Lightroom Plugin (local-only)

This folder stays local; it is **not** shipped with the WordPress plugin. Copy `MTBPhoto.lrplugin` to your Lightroom modules directory to publish directly into the MTBPhoto REST endpoints.

## Install
1) Copy `MTBPhoto.lrplugin` into `~/Library/Application Support/Adobe/Lightroom/Modules/` (macOS) or `%AppData%\\Adobe\\Lightroom\\Modules\\` (Windows).  
2) In Lightroom Classic, open **File → Plug-in Manager**, select MTBPhoto Publisher, and set:
   - Ingest endpoint: `https://yoursite.com/wp-json/openmtb/v1/photos/ingest`
   - API key: value from `MTBPhoto → Sync + Cloudflare Settings` in WordPress
   - Local mirror: where you want a deterministic on-disk copy (defaults to `Pictures/MTBPhotoMirror`)
3) Create two publish services (recommended):
   - **MTBPhoto — Standard**: `Collection=standard`, `Create Woo product` off.
   - **MTBPhoto — E-commerce**: `Collection=ecommerce`, `Create Woo product` on. This uploads the digital-download master and requests a draft Woo product clone.

## What it does
- Renders JPEGs, POSTs them via multipart form to the MTBPhoto ingest endpoint, and records the UUID in Lightroom for republish.
- Mirrors each exported file to `<mirror>/<collection>/<filename>` so you always have a local master for print/licensing.
- Respects `folder` and `post_id` fields so WordPress can map Lightroom collections to taxonomy folders and related posts.
- Plug-in Extras > “Sync selected collections to MTBPhoto Publish” will take the currently selected collections/sets and auto-create matching Publish collections (with nested sets and `folder_path`) inside your MTBPhoto Publish Service, so you don’t have to build them one-by-one.
- Deleting/unpublishing in Lightroom calls the `/photos/delete` endpoint using the stored UUID to clean up the remote attachment.
- Optional “Detach only on unpublish” toggle keeps the media but unhooks it remotely when you remove it from a publish collection.
- Second menu: Plug-in Extras > “Sync selected collections to MTBPhoto Publish (choose service)” lets you target a specific publish service (e.g., Standard vs E-comm).
- Slug template + metadata toggles: per-publish settings let you send/skip keywords, caption/alt, and push a slug template.
- Robust uploads: retries/backoff on publish plus a post-publish summary dialog (success/fail counts, first error if any).
- Metadata-only republish: toggle in publish settings skips the image upload when a UUID exists and pushes only metadata to `/photos/metadata`.
- Mirror dashboard: Plug-in Extras > “MTBPhoto Mirror Dashboard” lists selected collections with ✓/✗ mirrored state, lets you add/remove them to/from a chosen publish service in one modal.
- Pull metadata: Plug-in Extras > “Pull metadata from WordPress for selected photos” fetches `/photos/status` and applies caption/description/alt/keywords into Lightroom for the selected/published photos.

## Request fields sent
- `uuid`: `mtbphoto-<Lightroom local id>` (override via UUID prefix)
- `title`: photo title or filename
- `collection`: `standard` or `ecommerce`
- `folder`: optional folder label, maps to `MTBPhoto Folders` taxonomy
- `post_id`: optional WordPress post to associate
- `ecommerce`: `1` for the e-commerce publish service
- `create_product`: `1` when the e-commerce publish root is used
- `file`: rendered JPEG payload

## Notes
- The plugin intentionally suppresses Lightroom-side watermarking. Watermarks are applied at the edge via Cloudflare/WordPress settings so you keep a clean master.
- If the API key is blank in WordPress, the plugin relies on an authenticated WP admin session during testing; set a key for headless uploads.
- Publish statuses live inside Lightroom (uses the UUID as `publishedPhotoId`), so republish overwrites the existing attachment instead of making duplicates.
