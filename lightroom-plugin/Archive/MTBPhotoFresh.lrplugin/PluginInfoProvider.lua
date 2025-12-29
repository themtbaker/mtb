local LrView = import 'LrView'
local LrPrefs = import 'LrPrefs'
local LrDialogs = import 'LrDialogs'
local LrApplication = import 'LrApplication'

local bind = LrView.bind
local function trim(s) return (s or ''):gsub('^%s+', ''):gsub('%s+$', '') end

local function getServices()
    local catalog = LrApplication.activeCatalog()
    if catalog and catalog.getPublishServicesForPlugin then
        return catalog:getPublishServicesForPlugin(_PLUGIN) or {}
    end
    return {}
end

return {
    sectionsForTopOfDialog = function(f, props)
        local prefs = LrPrefs.prefsForPlugin()
        local defaultEndpoint = 'https://mountainbaker.com/wp-json/openmtb/v1/photos/ingest'

        local services = getServices()
        if services[1] then
            local s = services[1]:getPublishSettings()
            if s and s.endpoint and s.endpoint ~= '' then prefs.endpoint = s.endpoint end
            if s and s.apiKey and s.apiKey ~= '' then prefs.apiKey = s.apiKey end
            if s and s.mirrorPath and s.mirrorPath ~= '' then prefs.mirrorPath = s.mirrorPath end
        end

        props.endpoint = trim(prefs.endpoint or defaultEndpoint)
        if props.endpoint == '' then props.endpoint = defaultEndpoint end
        props.apiKey = prefs.apiKey or ''
        props.mirrorPath = trim(prefs.mirrorPath or '')
        props.saved = props.saved or ''

        local function save()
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
            props.saved = 'Saved.'
            LrDialogs.message('MTBPhoto', 'Saved endpoint/API key/mirror.', 'info')
        end

        return {
            {
                title = 'MTBPhoto Fresh',
                synopsis = bind('endpoint'),
                f:column {
                    spacing = 6,
                    f:row { f:static_text { title = 'Endpoint', width = 90 }, f:edit_field { value = bind('endpoint'), width_in_chars = 40 } },
                    f:row { f:static_text { title = 'API Key', width = 90 }, f:password_field { value = bind('apiKey'), width_in_chars = 30 } },
                    f:row { f:static_text { title = 'Mirror path', width = 90 }, f:edit_field { value = bind('mirrorPath'), width_in_chars = 40 } },
                    f:row { f:push_button { title = 'Save', action = save, width = 80 }, f:static_text { title = bind('saved'), width_in_chars = 20 } },
                    f:static_text { title = 'One publish service auto-creates. Use Plug-in Extras for mirror.', width_in_chars = 60 },
                },
            },
        }
    end,
}
