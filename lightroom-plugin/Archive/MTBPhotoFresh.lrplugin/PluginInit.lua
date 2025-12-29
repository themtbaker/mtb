local LrPrefs = import 'LrPrefs'
local LrApplication = import 'LrApplication'
local LrTasks = import 'LrTasks'
local LrFileUtils = import 'LrFileUtils'
local LrPathUtils = import 'LrPathUtils'
local LrLogger = import 'LrLogger'
local LrDialogs = import 'LrDialogs'

local prefs = LrPrefs.prefsForPlugin()
local logger = LrLogger('MTBPhotoFreshInit')
logger:enable('logfile')

local function ensureDefaults()
    if not prefs.endpoint then
        prefs.endpoint = 'https://mountainbaker.com/wp-json/openmtb/v1/photos/ingest'
    end
    if not prefs.apiKey then
        prefs.apiKey = ''
    end
    if prefs.mirrorPath == nil then
        prefs.mirrorPath = ''
    end
end

local function ensureService()
    local catalog = LrApplication.activeCatalog()
    if not (catalog and catalog.getPublishServices) then return end
    local existing = catalog:getPublishServices() or {}
    for _, svc in ipairs(existing) do
        local ok, pid = pcall(function() return svc:getPluginId() end)
        if ok and pid == _PLUGIN.id then
            return
        end
    end
    if catalog.createPublishService then
        catalog:createPublishService(_PLUGIN.id, 'MTBPhoto Fresh', {})
    end
end

ensureDefaults()

-- Write a marker file on load (inside plug-in folder). Only show the popup once per session.
pcall(function()
    local base = _PLUGIN.path or LrPathUtils.getStandardFilePath('appData')
    local marker = LrPathUtils.child(base, 'mtbphoto_fresh_loaded.txt')
    LrFileUtils.writeFile(marker, 'PluginInit ran @ ' .. os.date('%Y-%m-%d %H:%M:%S'))
    logger:trace('PluginInit executed')
end)

LrTasks.startAsyncTask(function()
    if not prefs.mtbInitShown then
        prefs.mtbInitShown = true
        local ok, err = pcall(function()
            LrDialogs.message('MTBPhoto Fresh', 'Loaded. If you see this, PluginInit ran.', 'info')
        end)
        if not ok then
            pcall(function()
                local base = _PLUGIN.path or LrPathUtils.getStandardFilePath('appData')
                LrFileUtils.writeFile(LrPathUtils.child(base, 'mtbphoto_fresh_error.txt'), tostring(err))
            end)
        end
    end
end)

LrTasks.startAsyncTask(function()
    pcall(ensureService)
end)
