## OpenMTB Assistant Roadmap (b1_1 → b1_42)

### Outstanding (Map UX + Codex Assistant)
- **Map filters/drawer** — Glass filters (desktop sidebar + mobile drawer): activity pills, distance/elevation sliders, “has photos/beta” toggles; hash/localStorage state already wired; add saved view tabs (All/Nearby/Favorites/My Routes) and list/grid toggle polish.
- **Elevation + drawer polish** — Glass elevation tray with map↔chart hover tooltip, segment/POI/photo list in drawer with fly-to, clear popup vs full drawer behavior.
- **Search + heatmap** — Typed autocomplete UI (type labels/icons, jump + open sidebar) and visible heatmap toggle (Leaflet.heat enqueued) with gradient styling.
- **Codex floating chat parity** — Align floating chat with control-room UI: modes, task queue, safety gates (confirm destructive, undo for low-risk), persistent changelog, pinned spec blocks, command palette (/fix …), collapsible code blocks.
- **REST client + logs** — JS helper for plugin endpoints (route_describe, marker_link, map_settings, etc.) with auto-auth + success/failure logging; warn if endpoint missing.
- **Autocomplete/snippets** — Admin helper to suggest marker categories, route types, post tags, location/lat-lng helpers in custom fields; reduce typos.
- **Sessions + suggestions** — Saved/pinned chat sessions with rename/resume; dynamic “What can I do?” menu; recent actions/undo shortcuts.
- **Diff preview + undo** — Intelligent diff viewer (side-by-side/inline, summary) with approve/reject/edit-before-apply; action history with per-item undo (omtb_codex_log).
- **Env/spec awareness** — Auto-load WP env (plugin version, CPTs, shortcodes, theme), brand tokens, breakpoint guidance; auto-generate CSS tokens/icons (Lucide/SVG) per spec; contextual sidebar (post/route/settings aware).
- **Hover sync & clusters** — Full bidirectional elevation↔map hover (animated dot, tooltips, mobile-friendly), gradient glass clusters with glow ring, and lazy-load strategy (bbox, simplified polylines, debounced filters, async GPX fetch on select).
- **Heatmap from hidden routes** — Heat overlay driven by routes with `visible=false` + `heatmap_only=true` (orange-red scale, zoom fade, tile/lazy load when >1000), toggle in layers menu.
- **Post-first enforcement** — Route↔post linking enforced; warn/flag orphans; inline post suggest (slug/date) on route edit; markers linked to route+post where possible.
- **Route/marker admin polish** — Route table inline edits (distance/elev/category/date/visibility) + drawers with preview/stats/markers/sync status; marker table icon/photo previews, hover minimap, batch assign route/post; category manager UI (name/color/gradient/icon) saves to options.
- **Codex assistant modules (121–150)** — Execution-first role with safety confirmations, sessions/pinned threads, suggested commands, REST client hooks, saved prompts, diff preview/approval, logs/undo, favorites, manual prompt mode, mode switching, spec pinning, breakpoint-aware styling advice, CSS token/icon generation, contextual sidebar awareness, and chat layout (history/main/context) across admin/floating UI.
- **Phase 4 — Advanced Layers & Performance**
  - Heatmap rendering/toggles for `heatmap_only` routes (orange-red, zoom fade, lazy tiles; toolbar pill with activity/timeframe/opacity controls).
  - Snowpack/weather overlays (Open-Meteo/OpenSnow if feasible) with shaded toggle/tooltip fallback; graceful degradation on slow connections.
  - Adaptive zoom/detail: <10 clusters only; 10–13 simplified outlines; >13 full markers + GPX detail; viewport-aware prefetch.
  - Caching: restore last map view/filters from localStorage unless URL overrides; deep-link map state (filters/bounds/selection) into URL/history.
  - GPX simplification/decimation at low zoom; async GPX/elevation fetch on select; debounced filters/search/redraw (~250ms); heatmap-first fallback.
  - Async media: defer gallery thumbs/lightbox until visible; async elevation data fetch separate from GPX.
  - Route comparison mode: select 2+ routes, split elevation + stats; multi-day overlays with per-day colors/toggles.
  - Map screenshot/export tool to PNG with overlay toggles.
- **Phase 5 — Polishing & Extras**
  - Micro-interactions: hover/active states for markers/GPX/sidebar/buttons with CSS transitions only; small motion/easing system (fast/medium/slow, defined cubic-beziers).
  - Skeletons/empty states: shimmer placeholders for sidebar/detail/elevation/admin tables; friendly empty states with icon, short copy, primary CTA.
  - Toasts/notifications: success/warn/error/info with auto-dismiss, “View details” link; top-right (desktop) / bottom (mobile).
  - Keyboard shortcuts: `/` search, `f` filters, `l` layers, `h` heatmap, `esc` close; help overlay.
  - Compare/day-by-day hooks: design UI/structure for multi-route compare and multi-day/segment overlays (can defer execution).
  - Gear/places integration hooks: chips linking gear/posts/routes; define data contracts.
  - Ad/promo slots: tasteful card slots (map sidebar/detail) with toggle + “Sponsored” label.
  - Visual QA checklist: dark/light usability, legibility, no hover jitter, admin readable at 70% zoom; produce QA markdown log.

### Next Steps Pipeline (batches we can ship safely)
- **Batch A: Menu/Layout Cleanup** — Collapse to one OpenMTB menu with Maps, Routes, Markers, Settings; drop duplicate `mtb-map` top-level; remove GPX Tool page/menu.
- **Batch B: Routes Ingestion Unification** — Remove legacy attachment-only GPX handlers; route uploads flow through the queue and `wp_omtb_routes`; keep dedupe/normalize/queue/timeline as tabs inside Routes.
- **Batch C: Marker UX Pass** — Add primary-post marker editor and route POI/start/end controls inside Routes; clarify standalone marker management; expose marker category/icon defaults in Settings.
- **Batch D: Maps Consolidation** — Keep shortcode builder + map settings together; ensure map-only assets live under Maps; wire marker/route toggle defaults.
- **Batch E: Assistant Spine** — Add an “Assistant” dashboard tying chat status, KB health, transcript log, integrations detection, and safety scanner results; ensure chat actions can call ingestion/markers/maps.
- **Batch F: Safety & Settings** — Expose scanner “run now” + log in admin; keep security headers toggle; centralize Settings for route/marker categories, defaults, and API keys/tokens.
- **Batch G: Legacy Trim** — Remove or archive redundant pages (support, treweler status, standalone GPX tool) once replacements exist; strip unused `_omtb_gpx_*` meta paths after migration.
- **Batch H: Map Builder + Frontend UX Rebuild** — Redesign the map experience (admin + frontend) with a single, sleek canvas: dropdown filters (regions/activities/categories/styles), saved map instances with per-shortcode settings, better clustering, default marker icons, compact route/marker list (cards minimize), and “expand” interactions for posts/routes with embedded markers. Adopt the dark visual language from the provided references; make filters/typeahead friendly and non-freeform where possible.
- **Batch I: Assistant UX in Builders** — Bring the assistant back into Breakdance and the rich text/map editors as inline buttons (generate/update text, insert map/marker, apply scoped CSS) with approve/deny, progress, and status readouts. Avoid covering the canvas; prefer inline toolbars/palettes over floating chat.
- **Batch J: Post ↔ Route Automation & Media** — Add a REST+UI flow to link posts to routes at scale (filters -> ID list), attach route start/end/markers to posts, auto-set featured image from WPLR/folder/galleries, and surface per-post marker/route editor (map click + search + defaults). Enable chat intents to run these link/repair actions.
- **Batch K: Gallery/WPLR Integration** — Map WPLR folders to posts/routes; ingest gallery IDs into post meta for map popups; Breakdance element to render the post gallery used by map markers; optional auto-featured-image selection from gallery/folder.
- **Batch L: Chat Autopilot & Taxonomy Fixer** — Expand chat intents (categorize posts/routes, attach routes to posts, set featured image, fix POI/activity categories), add inline approve/progress HUD, and ensure actions execute immediately when safe (no instruction loops).

### Future: Treweler Marker Auto-Repair (planned)
- Add a repair module that scans all Treweler markers (wp_posts/wp_postmeta) for missing marker meta and fills safe defaults to stop renderer errors (`circle_marker_*` keys).
- Function `omtb_repair_treweler_meta( $post_id )` to patch a single marker; bulk tool in OpenMTB Tools (“Repair Treweler Markers”) to log repaired counts to `wp_omtb_data`; optional WP-CLI `wp omtb markers repair`.
- Defaults to apply when missing/empty: size 24, border width 3, color `#f44336`, border `#ffffff`, use_category_color `close`, border_use_category_color `close`.
- Optional hook: run repair when creating/updating markers or during GPX/GeoJSON imports to prevent new broken markers.
- This is roadmap-only; do not implement until prioritized.

### Future: Breakdance Inline Assistant Controls (planned)
- Add an inline “MTB” toolbar/button inside Breakdance to trigger assistant actions directly in the builder (generate/update copy, insert map/marker blocks, apply custom CSS snippets).
- Actions: rewrite selected text, insert OpenMTB map/marker element with shortcode/config, apply scoped CSS to the current section/block, and run “fix layout” on the current page.
- Provide a small modal/palette for prompts and confirmations; respect approve/reject flow and show progress/loading states.
- Expose a settings panel for default template, per-post template override, and enabling “auto-convert on save.”

### Completed
1. **b1_1** Shortcode builder UI.  
2. **b1_2** Live shortcode preview.  
3. **b1_3** Builder presets/options.  
4. **b1_4** Post editor meta box.  
5. **b1_5** Route auto-link scanner.  
6. **b1_6** Post map upgrade (routes + photo markers).  
7. **b1_7** Photo marker embedding.  
8. **b1_8** Marker controls (feature/milestone/gallery toggles).  
9. **b1_9** Route summary card (embed wrap).  
10. **b1_10** Global embed styles.  
11. **b1_11** Slippy map preview modal (Leaflet).  
12. **b1_12** Basemap controls (preview).  
13. **b1_13** Route geocoding (state/city/local).  
14. **b1_14** Trail reader overlay (marker proximity).  
15. **b1_15** Trail confidence + difficulty badges.  
16. **b1_16** Route heatmap on dashboard (clusters).  
17. **b1_17** Bulk auto-attach posts (location/taxonomy).  
18. **b1_18** Processing queue page.  
19. **b1_19** FIT parser improvements.  
20. **b1_20** Route metrics normalizer.  
21. **b1_21** Route quality scoring (quality badge refresh).  
22. **b1_22** (Quality scoring already delivered as part of b1_21/b1_25).  
23. **b1_23** Side-by-side dedupe compare modal.  
24. **b1_24** Suggested post carousel.  
25. **b1_25** Auto route tags.  
26. **b1_26** Route history + admin notes.  
27. **b1_27** Processing alerts (queue failure notice).  
28. **b1_28** Support diagnostics checklist (schema/queue/API) on Support page.  
29. **b1_29** Multi-route preview modal with legend + selection (up to four).  
30. **b1_30** Heatmap filters + drill-down controls (status, difficulty, state/city).  
31. **b1_31** Trail surface estimator with chips (dirt/gravel/paved/mixed).  
32. **b1_32** Historical weather enrichment (summary, temp, conditions per route).  
33. **b1_33** Inline map editor for trimming/splitting routes with AJAX workflow.  
34. **b1_34** Attachment suggester scoring by location + trail keywords.  
35. **b1_35** Route timeline view (filters + grouped monthly tables).  
36. **b1_36** Unified dark-mode styles across embeds/maps (shared palette + controls).  
37. **b1_37** Auto-filter Garmin “watch sync” noise during ingestion.  
38. **b1_38** Quick edit controls on Routes/Markers tables.  
39. **b1_39** Leaflet mini maps on the Routes table (basemap context).  
40. **b1_40** Auto-generate markers for route start/end.  

### Pending / Upcoming
41. **b1_41** Transcript linkage to routes.  

### Pending / Upcoming
42. **b1_42** Batch export (GPX/GeoJSON/CSV).  
43. **b1_43** Difficulty classifier (XC/Enduro/DH).  
44. **b1_44** Duplicate prevention dialog pre-upload.  
45. **b1_45** API/REST hooks exposing enriched metadata + category handling (Bike → Enduro/Road, etc.).
46. **b1_46** Fix “Post (Suggested)” column scoring/display to always show relevant matches and keep context after uploads.  
47. **b1_47** Make Routes table mini-map tiles fully interactive (click to open preview / zoom) and surface inline edit controls directly on each row.  
48. **b1_48** Consolidate all map-building/preview tooling inside the dedicated Map section (reduce duplication on Routes table).  
49. **b1_49** Map frontend polish: dropdown filters (regions/activities/categories/styles), default marker icons & category palettes, improved clustering/stacking, and compact card rail beneath the map.  
50. **b1_50** Saved map instances: per-map settings stored with IDs/shortcodes, ability to edit/update later, plus per-post override support.  
51. **b1_51** Marker + route “expand” UX: clustered post/route markers can expand to show embedded markers/media instead of being buried under lines.  
52. **b1_52** Route upload resilience: large-batch drag/drop, progress with counts, “upload only new” vs “upload anyway,” and removal of the 20-file practical ceiling.  
53. **b1_53** Assistant inline actions in builders: add MTB toolbar buttons for generate/replace text, insert map/marker blocks, apply CSS snippets, and run page fixes with approval + progress.  
54. **b1_54** Breakdance assistant presentation: replace full-screen chat with inline palette/modal; ensure it can be minimized and never blocks editing.  
55. **b1_55** Map settings UX: dropdown-driven selections for categories/activities/styles/icons (no freeform text), sensible defaults, and a clean admin panel for map/marker defaults.  
56. **b1_56** Cluster aesthetics: tuned cluster icons that sit above tracks and remain legible on dark basemaps; configurable per-map.  
57. **b1_57** Post/route marker manager on the post edit screen: full POI/marker editor (map click + search + lat/lng) with default icons and gallery attachment flow.  
58. **b1_58** Gallery → Breakdance module: expose page/post gallery (used for map popups) as a Breakdance element and map embed option.  
59. **b1_59** Chat progress UX: add approval button, progress (% + current action), and avoid “I’m working on it” loops; actions execute before response when safe.  
60. **b1_60** Breakdance safety guard: keep cleanup tools to strip rogue builder JSON (non-_breakdance_ meta), provide per-post/global repair, and never auto-write builder JSON.  

### Nice-to-haves
- Bulk post attachment wizard.  
- Route quality analytics dashboard.  
- Offline cache inspector for map tiles/trail datasets.  
- Dedup automation that auto-picks canonical route based on quality.
