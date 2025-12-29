local LrApplication = import 'LrApplication'
local LrDialogs = import 'LrDialogs'
local LrTasks = import 'LrTasks'
local LrLogger = import 'LrLogger'
local LrFileUtils = import 'LrFileUtils'
local LrPathUtils = import 'LrPathUtils'
local LrHttp = import 'LrHttp'

local logger = LrLogger('MTBPhotoMirrorCore')
logger:enable('logfile')

local function urlencode(s)
    return (s or ''):gsub("([^%w%-_%.~])", function(c) return string.format("%%%02X", string.byte(c)) end)
end

-- Helpers to walk the publish service tree
local function getServices(catalog)
    if catalog.getPublishServicesForPlugin then
        return catalog:getPublishServicesForPlugin(_PLUGIN) or {}
    end
    local all = catalog.getPublishServices and catalog:getPublishServices() or {}
    local filtered = {}
    for _, svc in ipairs(all) do
        local ok, pid = pcall(function() return svc:getPluginId() end)
        if ok and pid == _PLUGIN.id then
            table.insert(filtered, svc)
        end
    end
    return filtered
end

local function ensureService()
    local catalog = LrApplication.activeCatalog()
    local services = getServices(catalog)
    if #services == 0 and catalog.createPublishService then
        catalog:createPublishService(_PLUGIN.id, 'MTBPhoto', { mtbCollection = 'standard' })
        services = getServices(catalog)
    end
    return services[1], services
end

local function makeParts(src)
    local parts = {}
    local cursor = src
    while cursor do
        table.insert(parts, 1, cursor:getName())
        local ok, parent = pcall(function() return cursor:getParent() end)
        if not ok or not parent then break end
        cursor = parent
    end
    return parts
end

local function findChildSet(parent, name)
    local sets = parent.getChildCollectionSets and parent:getChildCollectionSets() or {}
    for _, s in ipairs(sets) do
        if s:getName() == name then return s end
    end
    return nil
end

local function findChildCollection(parent, name)
    local colls = parent.getChildCollections and parent:getChildCollections() or {}
    for _, c in ipairs(colls) do
        if c:getName() == name then return c end
    end
    return nil
end

local function ensurePath(service, parts, mode)
    local parent = nil
    for i = 1, #parts - 1 do
        local seg = parts[i]
        local found = findChildSet(parent or service, seg)
        if not found then
            found = service:createPublishedCollectionSet(seg, parent, {})
        end
        parent = found
    end
    local collName = parts[#parts]
    local existing = findChildCollection(parent or service, collName)
    if existing then
        existing:setPropertyForPlugin('mtbCollection', mode)
        existing:setPropertyForPlugin('mtbFolder', table.concat(parts, '/'))
        return existing, false
    end
    local created = service:createPublishedCollection(collName, parent, {
        mtbCollection = mode,
        mtbFolder = table.concat(parts, '/'),
    })
    return created, true
end

local function findPublished(service, parts)
    local parent = nil
    for i = 1, #parts - 1 do
        local seg = parts[i]
        local found = findChildSet(parent or service, seg)
        if not found then return nil end
        parent = found
    end
    return findChildCollection(parent or service, parts[#parts])
end

local MirrorCore = {}

function MirrorCore.ensureService()
    return ensureService()
end

function MirrorCore.syncSelected(mode, sources)
    local catalog = LrApplication.activeCatalog()
    local svc = ensureService()
    if not svc then
        LrDialogs.message('MTBPhoto', 'Status: No publish service. Run Setup/Check.', 'warning')
        return { created = 0, updated = 0, skipped = #sources }
    end
    local created, updated, skipped = 0, 0, 0
    catalog:withWriteAccessDo('MTBPhoto mirror', function()
        for _, src in ipairs(sources) do
            local parts = makeParts(src)
            local coll, isNew = ensurePath(svc, parts, mode)
            if isNew then
                created = created + 1
            else
                updated = updated + 1
            end
        end
    end)
    return { created = created, updated = updated, skipped = skipped }
end

function MirrorCore.removeSelected(sources)
    local catalog = LrApplication.activeCatalog()
    local svc = ensureService()
    if not svc then
        LrDialogs.message('MTBPhoto', 'No publish service found.', 'warning')
        return { removed = 0 }
    end
    local removed = 0
    catalog:withWriteAccessDo('MTBPhoto remove mirror', function()
        for _, src in ipairs(sources) do
            local parts = makeParts(src)
            local coll = findPublished(svc, parts)
            if coll then
                coll:delete()
                removed = removed + 1
            end
        end
    end)
    return { removed = removed }
end

function MirrorCore.quickSyncSelected(sources)
    local catalog = LrApplication.activeCatalog()
    local svc = ensureService()
    if not svc then
        LrDialogs.message('MTBPhoto', 'No publish service found.', 'warning')
        return { created = 0, updated = 0, skipped = #sources }
    end
    local created, updated, skipped = 0, 0, 0
    catalog:withWriteAccessDo('MTBPhoto quick mirror', function()
        for _, src in ipairs(sources) do
            local parts = makeParts(src)
            local existing = findPublished(svc, parts)
            local mode = existing and existing:getPropertyForPlugin('mtbCollection') or 'standard'
            local coll, isNew = ensurePath(svc, parts, mode)
            if isNew then
                created = created + 1
            else
                updated = updated + 1
            end
        end
    end)
    return { created = created, updated = updated, skipped = skipped }
end

function MirrorCore.collectActiveSources()
    local catalog = LrApplication.activeCatalog()
    local sources = catalog:getActiveSources() or {}
    local filtered = {}
    for _, src in ipairs(sources) do
        local ok, kind = pcall(function() return src:type() end)
        if ok and (kind == 'LrCollection' or kind == 'LrCollectionSet') then
            table.insert(filtered, src)
        end
    end
    return filtered
end

function MirrorCore.statusForSource(src, mirrorRoot, endpoint, apiKey)
    local svc = ensureService()
    if not svc then
        return { online = 'No', mirror = 'No', meta = 'No', mode = 'None' }
    end
    local parts = makeParts(src)
    local coll = findPublished(svc, parts)
    if not coll then
        return { online = 'No', mirror = 'No', meta = 'No', mode = 'None' }
    end
    local mode = coll:getPropertyForPlugin('mtbCollection') or 'standard'
    local online = 'Yes'
    if endpoint and endpoint ~= '' then
        local statusUrl = endpoint:gsub('/ingest$', '/status')
        local okPhotos, photos = pcall(function() return coll:getPublishedPhotos() end)
        if okPhotos and photos and #photos > 0 then
            local headers = {}
            if apiKey and apiKey ~= '' then
                headers['X-OMTB-Photo-Key'] = apiKey
                headers['X-Api-Key'] = apiKey
            end
            local missing = 0
            for _, item in ipairs(photos) do
                local rid = item.photo:getRemoteId()
                if rid and rid ~= '' then
                    local url = statusUrl .. '?uuid=' .. rid
                    if apiKey and apiKey ~= '' then
                        url = url .. '&api_key=' .. urlencode(apiKey)
                    end
                    local resp = LrHttp.get(url, headers)
                    if not resp or resp == '' then
                        missing = missing + 1
                    end
                else
                    missing = missing + 1
                end
            end
            if missing > 0 then
                online = 'Missing ' .. missing
            end
        else
            online = 'No photos'
        end
    end
    local meta = (coll:getPropertyForPlugin('mtbFolder') and 'Yes') or 'Maybe'
    local mirror = 'No'
    if mode == 'ecommerce' then
        if mirrorRoot and mirrorRoot ~= '' then
            mirror = 'Maybe'
            local ok, photos = pcall(function() return coll:getPublishedPhotos() end)
            if ok then
                local missing = 0
                for _, item in ipairs(photos) do
                    local filename = item.photo:getFormattedMetadata('fileName')
                    local dest = LrPathUtils.child(LrPathUtils.child(mirrorRoot, mode), filename)
                    if not LrFileUtils.exists(dest) then
                        missing = missing + 1
                    end
                end
                mirror = missing == 0 and 'Yes' or ('Missing ' .. missing)
            end
        else
            mirror = 'No path'
        end
    else
        mirror = 'Not needed'
    end
    return { online = online, mirror = mirror, meta = meta, mode = mode }
end

return MirrorCore
