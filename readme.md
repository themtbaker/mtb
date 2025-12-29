# OpenMTB Assistant

Dark-mode WordPress toolkit for MTB editors that blends AI workflows with rich route/marker management, NextGEN + Treweler integrations, and strict deployment protocols.

## Mission & Intent
- Keep the WP admin in lockstep with the floating chat UI so editors can plan, edit, and deploy without leaving WordPress.
- Consolidate all MTB data (routes, markers, galleries, transcripts) into AI-friendly APIs plus human dashboards.
- Automate repetitive jobs (GPX uploads, dedupe, post attachments, SEO tweaks) while preserving a clear audit trail (`mistakes.md`, queue logs, sync status).
- Enforce reliable deployment: FTPS sync script, alert files, and documented runbooks prevent accidental drift between local + production.

## Feature Overview

### Route Intelligence & Data Store
- Multi-format uploader (GPX, GeoJSON, TCX, FIT) that normalizes metrics into `wp_omtb_routes`.
- Hash-based dedupe, quality scoring badges, auto-tagging, location detection (state/city/local), and route history with admin notes.
- Processing queue with retries, error alerts (b1_27), and heatmap overlays for quick health checks.
- Route cards, summary panels, and REST endpoints feeding MTB Map + embeds.

### Map & Embed Tooling
- Shortcode builder with presets, live preview, and post meta-box controls.
- Route + photo marker map upgrades: marker toggles, gallery support, basemap/cluster controls, trail reader overlay, and difficulty badges.
- Suggested post carousel and auto-attach wizard tie routes back to content.

### AI Command Center
- Floating chat + inline panels with provider/model selectors (OpenAI, Grok, Gemini).
- Command registry powering tasks like write-post, SEO optimize, NextGEN tagging, marker generation, Treweler sync, transcript linkage, and weather enrichment.
- Knowledge base, transcripts, scanner, and integrations pages feed context directly into the assistant.

### Integrations & Ops
- Treweler listener/status page, NextGEN + Meow gallery helpers, WooCommerce/ACF/media/Code Snippets access, Wordfence/AIOS detection, Slider Revolution hooks, and Breakdance compatibility fixes.
- Dark-mode theme enforced across admin assets for consistency.
- Sync automation via `scripts/connect.sh` (FTPS upload/download) that logs status, clears/creates `backups/SYNC_ALERT.md`, and updates `backups/sync-status.json`.

### MTBPhoto (Lightroom → WP → Cloudflare)
- REST ingest endpoints (`openmtb/v1/photos/*`) accept Lightroom/CLI uploads with UUID-based dedupe and attachment metadata (`_omtbphoto_*`).
- Admin hub (`MTBPhoto` menu) manages API keys, Cloudflare variants, watermark text, Woo template IDs, and folder taxonomy mapping.
- Intermediate sizes are suppressed during MTBPhoto ingestion to keep a single master per photo; Cloudflare/offline plugin handles variants + watermarking.
- Attachment fields expose purchasable flags + collection type for Breakdance/lightbox hooks; Woo product clones can be spawned from a template (draft/hidden).
- Local-only Lightroom plugin lives in `lightroom-plugin/MTBPhoto.lrplugin` to publish into WordPress while mirroring files to disk.
- Metadata sync: keywords → tags, caption/description/alt mapping, folder path mirroring into taxonomy, and delete/detach endpoint for republish parity.
- Helpers: admin key generator/copy, metadata-only endpoint, repair tool to reapply folder paths, and LR Plug-in Extras to mirror selected collections into the publish service.

## Key Files & Folders
- `openmtb-assistant/openmtb-assistant.php` – bootstrap, menus, script loader.
- `admin/*` – dashboard/queue/dedupe/chat/support pages plus JS/CSS for heatmaps, compare modals, floating chat, etc.
- `includes/*` – helpers, AI context, integrations, command runtime, REST/treweler bridges.
- `scripts/connect.sh` – single source of truth for FTPS sync; obey `SYNC_PROTOCOL.md`.
- `ROADMAP.md` – roadmap b1_1 → b1_52 with completion markers.
- `mistakes.md` – accountability log for every regression or process miss.
- `reference/*` – prompts, schema docs, architecture sketches, deployment guides.
- `lightroom-plugin/` – local-only Lightroom publish plugin for MTBPhoto ingestion + mirroring.

## Sync & Deployment Protocol
1. Always consult `SYNC_PROTOCOL.md` before work. If `backups/SYNC_ALERT.md` exists, resolve it immediately.
2. Use `scripts/connect.sh upload` / `download` to move code; request network approval if needed.
3. On failure, emit 🚨🚨🚨🚨🚨🚨🚨, log the issue in `mistakes.md`, and rerun until green.
4. `backups/sync-status.json` tracks the latest successful sync; mention it in status reports.

## Roadmap & Tracking
- Active roadmap lives in `ROADMAP.md` (completed b1_1–b1_27 plus upcoming b1_28–b1_52 reliability items like sync watchdogs, ops heartbeat, and protocol wizard).
- Larger context/intent snapshots live in `reference/progress-notes.md`.
- When adding features, update both README (purpose/feature set) and `ROADMAP.md` (status) so future sessions retain context even after memory resets.

## Development Notes
- This repo is the canonical source shipped to production via FTPS; no direct edits on the live site.
- Tests/linting are manual today; rely on queue diagnostics and admin alerts when touching ingestion code.
- Before handing off work, confirm sync status, summarize commands run, and file any regressions in `mistakes.md`.
- **BROKEN ARROW:** If the user says this, stop looping. Scrap the current approach, list 10 different ways to solve the issue, pick a fresh path, and proceed with a reset mindset.
- **Offline rule:** If network access is denied or you are offline, immediately flag with a loud emoji block (e.g. 🚨🚨🚨🚨🚨🚨🚨), state you are offline, and stop trying network calls until instructed.
- **FTPS ops (no exceptions):** Use `scripts/connect.sh upload` / `download` only; never edit live directly. If a sync fails, emit 🚨🚨🚨🚨🚨🚨🚨 and log in `mistakes.md`, then rerun after resolving.
- **Hourly backups while actively working:** Keep an up-to-date snapshot every hour. Use `scripts/hourly-backup.sh` (runs `connect.sh download` then tars `openmtb-assistant` into `backups/hourly-<timestamp>.tar.gz`). Start it when you begin a work session; stop it when you’re done.
- **Broken Arrow meaning (for all future sessions):** You are stuck/looping; abandon the current line, enumerate 10 alternative solutions, choose a fresh path, then proceed.

This README reflects the current production build as of the latest sync (`scripts/connect.sh upload`). Review code/config before deploying elsewhere.
