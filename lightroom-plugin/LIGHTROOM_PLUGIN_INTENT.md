# MTBPhoto Lightroom Plug-in — Intent & Requirements

Author intent (agreed goals; keep this as the source of truth when making changes):

- One shared mirror function that takes a mode: `standard` or `ecommerce`.
- Two entry styles to trigger mirroring:
  1) Plug-in Extras when viewing a collection: **Sync Standard**, **Sync Ecommerce**, **Remove Sync**.
  2) Plug-in Extras **Dashboard**: shows all (normal) collections with current sync status and lets you set each to Standard, Ecommerce, or Remove.
- Additional menu: **Setup/Check Publish Services**. If no MTBPhoto publish service exists, create it; if it exists, show a simple “service is good” popup.
- “Quick sync selected” menu is allowed to refresh mirrored collections on demand; no background auto-sync (Lightroom doesn’t fire change hooks for normal collections).
- UX tone: plain, short messages (think first-grader). Status and instructions must be obvious and minimal.
- Keep code clean and de-duplicated; remove legacy or unused paths when implementing these intents.
- Publish behaviors:
  - Standard: upload to WordPress without watermarking or WooCommerce product creation. Intended for blog use. Export preset: JPEG, sRGB, long edge 2048px, 72–96 DPI (Lightroom flag), quality ~82. No local mirror required.
  - Ecommerce: upload to WordPress (watermarking handled on WordPress side, not in Lightroom) and trigger ecommerce behavior; also mirror a copy to a user-defined local folder (path set in plug-in settings). WordPress copy preset: JPEG, sRGB, long edge 3200px, 96 DPI, quality ~92 (digital download). Local mirrored copy preset: print-friendly (keep full resolution, 300 DPI flag, quality 100, no downscale). Files should register with WordPress in a Cloudflare offline–compatible way; WooCommerce download should use the optimized digital file from WordPress.
- Mirror path: user-configurable in plug-in settings. Keep in prefs/service settings.
- Health menus: add a “Check local mirror” that scans the mirror path for missing files vs publish collections, and a “Resync mirror” that regenerates local copies for the selected publish collections.
- Metadata-only support: add a publish toggle to send only metadata (title, tags, description, location, etc.) without uploading image files; WordPress side should process this so WooCommerce/Cloudflare links stay intact and references aren’t broken.
- Pull metadata: add a menu to pull updated metadata (tags, location, etc.) from WordPress back into Lightroom for selected/published photos.
- Dashboard status: include a “Check status” action and columns showing, per collection, whether it is (a) online/synced, (b) local mirror present/up to date, and (c) metadata up to date. Status should be persisted and updated by the check.
- Folder hierarchy parity: keep Lightroom collection/collection-set hierarchy mirrored into WordPress media organization (e.g., Real Media Library/Meow Photo Engine). A parent + child in Lightroom should create matching parent/child in WordPress; selecting a parent in WordPress should show all descendants (like Lightroom). Use `folder_path`/similar metadata to keep paths consistent; allow WordPress-side drag/drop while keeping Lightroom path in sync on publish/check/status.
- Watermarking: applied on WordPress side (not in Lightroom); ecommerce/web previews are watermarked there; purchased digital downloads are delivered without watermark.

Notes/constraints:
- Lightroom won’t auto-run code on collection changes. Mirroring must be user-triggered (menus/dashboard).
- Target plug-in: `MTBPhoto.lrplugin` (primary). `MTBPhotoFresh.lrplugin` was an experiment; prefer consolidating on the primary.
- This file should be updated if desired behavior changes, so future chats have the agreed plan without extra speculation.
