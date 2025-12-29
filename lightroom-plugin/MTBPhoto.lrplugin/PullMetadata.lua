local LrApplication = import 'LrApplication'
local LrDialogs = import 'LrDialogs'
local LrTasks = import 'LrTasks'
local LrPrefs = import 'LrPrefs'
local LrHttp = import 'LrHttp'
local json = require 'json'

local function urlencode(s)
    return (s or ''):gsub("([^%w%-_%.~])", function(c) return string.format("%%%02X", string.byte(c)) end)
end

return function()
    LrTasks.startAsyncTask(function()
        local catalog = LrApplication.activeCatalog()
        local prefs = LrPrefs.prefsForPlugin()
        local endpoint = prefs.endpoint or ''
        local apiKey = prefs.apiKey or ''
        if endpoint == '' then
            LrDialogs.message('MTBPhoto', 'Set the ingest endpoint in Plug-in Manager first.', 'warning')
            return
        end
        local statusUrl = endpoint:gsub('/ingest$', '/status')
        local sources = catalog:getActiveSources() or {}
        local photos = {}
        for _, src in ipairs(sources) do
            if src.type and src:type() == 'LrPublishedCollection' then
                local items = src:getPublishedPhotos()
                for _, item in ipairs(items) do
                    table.insert(photos, item.photo)
                end
            elseif src.getPhotos then
                local items = src:getPhotos()
                for _, item in ipairs(items) do
                    table.insert(photos, item)
                end
            end
        end
        if #photos == 0 then
            LrDialogs.message('MTBPhoto', 'Select published photos or a publish collection to pull metadata.', 'info')
            return
        end

        local headers = {}
        if apiKey ~= '' then
            headers['X-OMTB-Photo-Key'] = apiKey
            headers['X-Api-Key'] = apiKey
        end

        local updated = 0
        catalog:withWriteAccessDo('MTBPhoto pull metadata', function()
            for _, photo in ipairs(photos) do
                local uuid = photo:getRemoteId()
                if uuid and uuid ~= '' then
                    local url = statusUrl .. '?uuid=' .. uuid
                    if apiKey ~= '' then url = url .. '&api_key=' .. urlencode(apiKey) end
                    local body = LrHttp.get(url, headers)
                    if body and #body > 0 then
                        local ok, json = pcall(function() return require('json').decode(body) end)
                        if ok and json and json.data then
                            local d = json.data
                            if d.caption then photo:setRawMetadata('caption', d.caption) end
                            if d.description then photo:setRawMetadata('description', d.description) end
                            if d.alt then photo:setRawMetadata('title', d.alt) end
                            if d.keywords and type(d.keywords) == 'table' then photo:setRawMetadata('keywords', d.keywords) end
                            if d.city then photo:setRawMetadata('city', d.city) end
                            if d.state then photo:setRawMetadata('state', d.state) end
                            if d.country then photo:setRawMetadata('country', d.country) end
                            updated = updated + 1
                        end
                    end
                end
            end
        end)

        LrDialogs.message('MTBPhoto', string.format('Status: Good\nMetadata pulled: %d', updated), 'info')
    end)
end
