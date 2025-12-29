local LrView = import 'LrView'
local LrPrefs = import 'LrPrefs'
local LrDialogs = import 'LrDialogs'
local LrPathUtils = import 'LrPathUtils'
local LrApplication = import 'LrApplication'
local LrTasks = import 'LrTasks'
local LrHttp = import 'LrHttp'
local LrFileUtils = import 'LrFileUtils'
local LrLogger = import 'LrLogger'
local json = require 'json'
local function safeEncode(val)
    local ok, res = pcall(function() return json.encode(val) end)
    if ok and res then return res end
    local ok2, res2 = pcall(function() return tostring(val) end)
    return ok2 and res2 or '<encode failed>'
end
local LrTasks = import 'LrTasks'
local LrHttp = import 'LrHttp'

local bind = LrView.bind
local function trim(s) return (s or ''):gsub('^%s+', ''):gsub('%s+$', '') end
local function defaultMirrorPath()
    local pics = LrPathUtils.getStandardFilePath('pictures')
    if pics and pics ~= '' then
        return LrPathUtils.child(pics, 'MTBPhotoMirror')
    end
    local docs = LrPathUtils.getStandardFilePath('documents')
    if docs and docs ~= '' then
        return LrPathUtils.child(docs, 'MTBPhotoMirror')
    end
    return 'MTBPhotoMirror'
end

local function urlencode(s)
    return (s or ''):gsub("([^%w%-_%.~])", function(c) return string.format("%%%02X", string.byte(c)) end)
end

local function backupPaths()
    local paths = {}
    local appData = LrPathUtils.getStandardFilePath('appData')
    if appData and appData ~= '' then
        paths[#paths + 1] = LrPathUtils.child(appData, 'mtbphoto_prefs_backup.txt')
    end
    if _PLUGIN and _PLUGIN.path then
        paths[#paths + 1] = LrPathUtils.child(_PLUGIN.path, 'prefs_backup.txt')
    end
    return paths
end

local function loadBackup()
    for _, path in ipairs(backupPaths()) do
        if path and LrFileUtils.exists(path) then
            local content = LrFileUtils.readFile(path)
            if content and content ~= '' then
                local data = {}
                for line in content:gmatch('[^\n]+') do
                    local k, v = line:match('^(%w+):(.*)$')
                    if k then data[k] = v end
                end
                if next(data) then return data end
            end
        end
    end
    return nil
end

local function saveBackup(endpoint, apiKey, mirrorRoot)
    local content = string.format('endpoint:%s\napiKey:%s\nmirror:%s\n', endpoint or '', apiKey or '', mirrorRoot or '')
    for _, path in ipairs(backupPaths()) do
        pcall(function() LrFileUtils.writeFile(path, content) end)
    end
end

local function getServices()
    local catalog = LrApplication.activeCatalog()
    if not catalog then return {} end
    -- Some Lightroom builds lack getPublishServicesForPlugin; guard everything.
    local okDirect, direct = pcall(function()
        if catalog.getPublishServicesForPlugin then
            return catalog:getPublishServicesForPlugin(_PLUGIN) or {}
        end
        return {}
    end)
    if okDirect and direct and #direct > 0 then return direct end

    local okAll, all = pcall(function()
        return catalog.getPublishServices and catalog:getPublishServices() or {}
    end)
    if not okAll or not all then return {} end

    local filtered = {}
    for _, svc in ipairs(all) do
        local ok, pid = pcall(function() return svc:getPluginId() end)
        if ok and pid == _PLUGIN.id then
            filtered[#filtered + 1] = svc
        end
    end
    return filtered
end

return {
    sectionsForTopOfDialog = function(f, props)
        local ok, result = pcall(function()
        local prefs = LrPrefs.prefsForPlugin()
        local defaultEndpoint = 'https://mountainbaker.com/wp-json/openmtb/v1/photos/ingest'
        local defaultMirror = defaultMirrorPath()
        local logger = LrLogger('MTBPhotoInfo')
        logger:enable('logfile')

        if prefs.endpoint and prefs.endpoint:find('example.com', 1, true) then
            prefs.endpoint = defaultEndpoint
        end

        local services = getServices()
        local backup = loadBackup()
        if backup then
            if (not prefs.endpoint or prefs.endpoint == '') and backup.endpoint and backup.endpoint ~= '' then
                prefs.endpoint = backup.endpoint
            end
            if (not prefs.apiKey or prefs.apiKey == '') and backup.apiKey and backup.apiKey ~= '' and not backup.apiKey:find('%s') then
                prefs.apiKey = backup.apiKey
            end
            if (not prefs.mirrorRoot or prefs.mirrorRoot == '') and backup.mirror and backup.mirror ~= '' then
                prefs.mirrorRoot = backup.mirror
            end
        end

        -- Fill blanks with defaults so the panel never renders empty and prefs persist.
        if not prefs.endpoint or trim(prefs.endpoint) == '' then
            prefs.endpoint = defaultEndpoint
        end
        if not prefs.mirrorRoot or trim(prefs.mirrorRoot) == '' then
            prefs.mirrorRoot = defaultMirror
        end

        props.endpoint = trim(prefs.endpoint or defaultEndpoint)
        if props.endpoint == '' then props.endpoint = defaultEndpoint end
        props.apiKey = prefs.apiKey or ''
        props.mirrorRoot = trim(prefs.mirrorRoot or defaultMirror)
        if props.mirrorRoot == '' then props.mirrorRoot = defaultMirror end
        props.saved = props.saved or ''
        props.showKey = props.showKey or false

        local function checkConnection()
            local ep = trim(props.endpoint or prefs.endpoint or defaultEndpoint)
            if ep == '' then
                props.saved = 'Set endpoint first.'
                LrDialogs.message('MTBPhoto', 'Set the ingest endpoint first.', 'warning')
                return
            end
            local statusUrl = ep:gsub('/ingest$', '/status')
            local headers = {}
            if props.apiKey and props.apiKey ~= '' then
                headers['X-OMTB-Photo-Key'] = props.apiKey
                headers['X-Api-Key'] = props.apiKey
            end
            local url = statusUrl .. '?uuid=ping'
            if props.apiKey and props.apiKey ~= '' then
                url = url .. '&api_key=' .. urlencode(props.apiKey)
            end
            props.saved = 'Checking...'
            LrTasks.startAsyncTask(function()
                local body, hdrs = LrHttp.get(url, headers)
                local code = (hdrs and hdrs.status) or 0
                local msg
                if code >= 200 and code < 300 then
                    msg = string.format('Connection OK (%s)', tostring(code))
                else
                    msg = string.format('Connection failed (%s): %s', tostring(code), tostring(body or ''))
                    logger:error('Connection check failed: url=' .. url .. ' headers=' .. safeEncode(headers) .. ' code=' .. tostring(code) .. ' body=' .. tostring(body))
                end
                props.saved = msg
                LrDialogs.message('MTBPhoto', msg, (code >= 200 and code < 300) and 'info' or 'warning')
            end)
        end

        local function saveAll()
            prefs.endpoint = trim(props.endpoint) ~= '' and trim(props.endpoint) or defaultEndpoint
            prefs.apiKey = trim(props.apiKey)
            if prefs.apiKey:find('%s') then
                LrDialogs.message('MTBPhoto', 'API Key cannot contain spaces. Paste the exact key.', 'warning')
                return
            end
            prefs.mirrorRoot = trim(props.mirrorRoot) ~= '' and trim(props.mirrorRoot) or defaultMirror
            for _, svc in ipairs(services) do
                pcall(function()
                    local s = svc:getPublishSettings()
                    if s then
                        s.endpoint = prefs.endpoint or defaultEndpoint
                        s.apiKey = prefs.apiKey or ''
                        s.mirrorRoot = prefs.mirrorRoot or defaultMirror
                        svc:updatePublishSettings(s)
                    end
                end)
            end
            saveBackup(prefs.endpoint, prefs.apiKey, prefs.mirrorRoot)
            if prefs.endpoint == defaultEndpoint then
                props.saved = 'Saved defaults (not validated).'
                LrDialogs.message('MTBPhoto', 'Saved locally (using default endpoint). Enter your real ingest URL + API key.', 'warning')
            elseif prefs.apiKey == '' then
                props.saved = 'Saved (no API key).'
                LrDialogs.message('MTBPhoto', 'Saved locally (no API key). Set a key before publishing.', 'warning')
            else
                props.saved = 'Saved (validate on publish/status).'
                LrDialogs.message('MTBPhoto', 'Saved locally. Use Check connection / publish / status to validate.', 'info')
            end
        end

        local function browseMirror()
            local pick = LrDialogs.runOpenPanel({
                title = 'Choose local mirror folder',
                canChooseFiles = false,
                canChooseDirectories = true,
                allowsMultipleSelection = false,
            })
            if pick and pick[1] then
                props.mirrorRoot = LrPathUtils.standardizePath(pick[1])
            end
        end

        return {
            {
                title = 'MTBPhoto Connection',
                synopsis = bind('endpoint'),
                f:column {
                    spacing = 6,
                f:row { f:static_text { title = 'Ingest endpoint', width = 110 }, f:edit_field { value = bind('endpoint'), width_in_chars = 40 } },
                f:row {
                    f:static_text { title = 'API Key', width = 110 },
                    f:password_field { value = bind('apiKey'), width_in_chars = 30, visible = LrView.bind { key = 'showKey', transform = function(v) return not v end } },
                    f:edit_field { value = bind('apiKey'), width_in_chars = 30, visible = bind('showKey') },
                    f:push_button { title = bind('showKey', { transform = function(v) return v and 'Hide' or 'Show' end }), width = 60, action = function() props.showKey = not props.showKey end },
                },
                f:row {
                        f:static_text { title = 'Local mirror', width = 110 },
                        f:edit_field { value = bind('mirrorRoot'), width_in_chars = 32, placeholder_string = '/Users/you/Pictures/MTBPhotoMirror' },
                        f:push_button { title = 'Browse…', action = browseMirror, width = 80 },
                    },
                    f:row {
                        f:push_button { title = 'Save', action = saveAll, width = 80 },
                        f:push_button { title = 'Check connection', action = checkConnection, width = 140 },
                        f:static_text { title = bind('saved'), width_in_chars = 40 },
                    },
                    f:static_text { title = 'If fields go blank, re-enter and click Save. One publish service is auto-created.', width_in_chars = 60 },
                },
            },
        }
        end)

        if ok and result then return result end

        -- Hard fallback if something blew up: still render a minimal panel with defaults.
        local fallbackProps = {
            endpoint = 'https://mountainbaker.com/wp-json/openmtb/v1/photos/ingest',
            apiKey = '',
            mirrorRoot = defaultMirrorPath(),
        }
        props.endpoint = fallbackProps.endpoint
        props.apiKey = fallbackProps.apiKey
        props.mirrorRoot = fallbackProps.mirrorRoot
        return {
            {
                title = 'MTBPhoto Connection (safe mode)',
                synopsis = bind('endpoint'),
                f:column {
                    spacing = 6,
                    f:static_text { title = 'Panel failed to load; using defaults. Re-enter values and Save.', width_in_chars = 60 },
                    f:row { f:static_text { title = 'Ingest endpoint', width = 110 }, f:edit_field { value = bind('endpoint'), width_in_chars = 40 } },
                    f:row { f:static_text { title = 'API Key', width = 110 }, f:password_field { value = bind('apiKey'), width_in_chars = 30 } },
                    f:row {
                        f:static_text { title = 'Local mirror', width = 110 },
                        f:edit_field { value = bind('mirrorRoot'), width_in_chars = 32, placeholder_string = '/Users/you/Pictures/MTBPhotoMirror' },
                    },
                    f:static_text { title = 'Save to persist settings.', width_in_chars = 60 },
                },
            },
        }
    end,
}
