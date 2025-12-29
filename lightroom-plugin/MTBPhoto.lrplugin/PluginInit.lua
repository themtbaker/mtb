local LrPrefs = import 'LrPrefs'
local LrPathUtils = import 'LrPathUtils'
local LrApplication = import 'LrApplication'
local LrTasks = import 'LrTasks'

local prefs = LrPrefs.prefsForPlugin()

if not prefs.endpoint then
    prefs.endpoint = 'https://mountainbaker.com/wp-json/openmtb/v1/photos/ingest'
end
if not prefs.apiKey then
    prefs.apiKey = ''
end
if not prefs.mirrorRoot then
    prefs.mirrorRoot = LrPathUtils.child(LrPathUtils.getStandardFilePath('pictures'), 'MTBPhotoMirror')
end
if prefs.mtbDetachOnly == nil then
    prefs.mtbDetachOnly = false
end

-- Auto-create a single default publish service if none exists (first load only).
if not prefs.createdDefaultService then
    LrTasks.startAsyncTask(function()
        local ok, err = pcall(function()
            local catalog = LrApplication.activeCatalog()
            if not (catalog and catalog.getPublishServices) then return end
            local existing = catalog:getPublishServices()
            for _, svc in ipairs(existing) do
                local okId, pid = pcall(function() return svc:getPluginId() end)
                if okId and pid == _PLUGIN.id then
                    return
                end
            end
            if catalog.createPublishService then
                catalog:createPublishService(_PLUGIN.id, 'MTBPhoto', { mtbCollection = 'standard' })
                prefs.createdDefaultService = true
            end
        end)
        if not ok then
            -- fail silently; user can use Plug-in Extras menu to create manually
        end
    end)
end
