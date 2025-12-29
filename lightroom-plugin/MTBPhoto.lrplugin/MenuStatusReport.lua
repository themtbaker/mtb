local LrApplication = import 'LrApplication'
local LrDialogs = import 'LrDialogs'
local LrTasks = import 'LrTasks'
local LrPrefs = import 'LrPrefs'
local LrHttp = import 'LrHttp'

local function urlencode(s)
    return (s or ''):gsub("([^%w%-_%.~])", function(c) return string.format("%%%02X", string.byte(c)) end)
end

return function()
    LrTasks.startAsyncTask(function()
        local prefs = LrPrefs.prefsForPlugin()
        local endpoint = prefs.endpoint or ''
        local apiKey = prefs.apiKey or ''
        if endpoint == '' then
            LrDialogs.message('MTBPhoto', 'Status: Set endpoint first.', 'warning')
            return
        end
        local statusUrl = endpoint:gsub('/ingest$', '/status')
        local catalog = LrApplication.activeCatalog()
        local sources = catalog:getActiveSources() or {}
        local collections = {}
        for _, src in ipairs(sources) do
            local ok, kind = pcall(function() return src:type() end)
            if ok and kind == 'LrPublishedCollection' then
                collections[#collections + 1] = src
            end
        end
        if #collections == 0 then
            LrDialogs.message('MTBPhoto', 'Status: Pick published collections first.', 'info')
            return
        end

        local headers = {}
        if apiKey ~= '' then
            headers['X-OMTB-Photo-Key'] = apiKey
            headers['X-Api-Key'] = apiKey
        end

        local lines = {}
        for _, coll in ipairs(collections) do
            local okPhotos, photos = pcall(function() return coll:getPublishedPhotos() end)
            if not okPhotos or not photos or #photos == 0 then
                lines[#lines + 1] = string.format('%s: no photos', coll:getName())
            else
                local okCount, miss = 0, 0
                for _, item in ipairs(photos) do
                    local rid = item.photo:getRemoteId()
                    if rid and rid ~= '' then
                        local url = statusUrl .. '?uuid=' .. rid
                        if apiKey ~= '' then url = url .. '&api_key=' .. urlencode(apiKey) end
                        local resp = LrHttp.get(url, headers)
                        if resp and resp ~= '' then
                            okCount = okCount + 1
                        else
                            miss = miss + 1
                        end
                    else
                        miss = miss + 1
                    end
                end
                lines[#lines + 1] = string.format('%s: OK %d / Missing %d', coll:getName(), okCount, miss)
            end
        end
        LrDialogs.message('MTBPhoto', 'Status: Report\n' .. table.concat(lines, '\n'), 'info')
    end)
end
