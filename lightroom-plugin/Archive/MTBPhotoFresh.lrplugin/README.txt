MTBPhoto Fresh (clean minimal rebuild)

Menus (Plug-in Extras):
- MTBPhoto Fresh Test: shows a popup. Uses LrLogger (logfile) for errors.
- MTBPhoto Fresh Quick Setup: dialog to set endpoint, API key, mirror path. Saves to prefs + publish service.
- Mirror selected collections to MTBPhoto Fresh: mirrors highlighted collections/sets into the single publish service. Logs to LrLogger logfile.

Plugin Manager panel:
- One section with endpoint / API key / mirror path / Save. Also writes to publish service settings.

Publish service:
- Single provider for JPEG/sRGB. Uploads to endpoint; mirrors to local folder for ecommerce mode if mirror path set; delete calls /delete.

Logging:
- Uses LrLogger with default logfile output. Check Lightroom log folder if menus seem silent.
