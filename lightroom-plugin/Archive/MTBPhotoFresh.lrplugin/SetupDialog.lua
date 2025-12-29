local LrDialogs = import 'LrDialogs'
local LrView = import 'LrView'
local LrBinding = import 'LrBinding'
local LrPrefs = import 'LrPrefs'
local LrApplication = import 'LrApplication'
local LrLogger = import 'LrLogger'
local LrPathUtils = import 'LrPathUtils'
local LrFileUtils = import 'LrFileUtils'
local LrTasks = import 'LrTasks'

local bind = LrView.bind
local function trim(s) return (s or ''):gsub('^%s+', ''):gsub('%s+$', '') end

local function getService()
    local catalog = LrApplication.activeCatalog()
    if catalog and catalog.getPublishServicesForPlugin then
        local list = catalog:getPublishServicesForPlugin(_PLUGIN) or {}
        return list
    end
    return {}
end

return function()
    LrTasks.startAsyncTask(function()
    local logger = LrLogger('MTBPhotoFreshSetup')
    logger:enable('logfile')

    local prefs = LrPrefs.prefsForPlugin()
    local services = getService()

    local props = LrBinding.makePropertyTable(_PLUGIN)
    props.endpoint = prefs.endpoint or 'https://mountainbaker.com/wp-json/openmtb/v1/photos/ingest'
    props.apiKey = prefs.apiKey or ''
    props.mirrorPath = prefs.mirrorPath or ''
    props.status = 'Enter settings and click Save.'

    local function save()
        local ok, err = pcall(function()
            prefs.endpoint = trim(props.endpoint)
            prefs.apiKey = trim(props.apiKey)
            prefs.mirrorPath = trim(props.mirrorPath)
            for _, svc in ipairs(services) do
                local s = svc:getPublishSettings()
                s.endpoint = prefs.endpoint
                s.apiKey = prefs.apiKey
                s.mirrorPath = prefs.mirrorPath
                svc:updatePublishSettings(s)
            end
            props.status = 'Saved.'
            logger:trace('Saved settings')
            pcall(function()
                local base = _PLUGIN.path or LrPathUtils.getStandardFilePath('appData')
                local file = LrPathUtils.child(base, 'mtbphoto_fresh_setup.txt')
                LrFileUtils.writeFile(file, 'saved @ ' .. os.date('%Y-%m-%d %H:%M:%S') .. '\nendpoint=' .. (prefs.endpoint or '') .. '\nmirror=' .. (prefs.mirrorPath or ''))
            end)
            LrDialogs.message('MTBPhoto Fresh', 'Saved endpoint/API key/mirror.', 'info')
        end)
        if not ok then
            logger:error('Save error: ' .. tostring(err))
            LrDialogs.message('MTBPhoto Fresh', 'Save error: ' .. tostring(err), 'error')
        end
    end

    local f = LrView.osFactory()
    local c = f:column {
        spacing = 8,
        bind_to_object = props,
        f:static_text { title = 'MTBPhoto Fresh Quick Setup' },
        f:row { f:static_text { title = 'Endpoint', width = 90 }, f:edit_field { value = bind('endpoint'), width_in_chars = 40 } },
        f:row { f:static_text { title = 'API Key', width = 90 }, f:password_field { value = bind('apiKey'), width_in_chars = 30 } },
        f:row { f:static_text { title = 'Mirror path', width = 90 }, f:edit_field { value = bind('mirrorPath'), width_in_chars = 40 } },
        f:push_button { title = 'Save', action = save, width = 80 },
        f:static_text { title = bind('status'), width_in_chars = 60 },
    }

    LrDialogs.presentModalDialog({
        title = 'MTBPhoto Fresh Setup',
        contents = c,
    })
    end)
end
