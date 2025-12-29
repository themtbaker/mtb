local LrApplication = import 'LrApplication'
local LrDialogs = import 'LrDialogs'
local LrTasks = import 'LrTasks'
local LrLogger = import 'LrLogger'
local LrPathUtils = import 'LrPathUtils'
local LrFileUtils = import 'LrFileUtils'

-- Lua 5.1 compatibility
local unpack = table.unpack or unpack

local function getService(catalog)
    if catalog.getPublishServicesForPlugin then
        local list = catalog:getPublishServicesForPlugin(_PLUGIN) or {}
        return list[1]
    end
    local all = catalog:getPublishServices() or {}
    for _, svc in ipairs(all) do
        local ok, pid = pcall(function() return svc:getPluginId() end)
        if ok and pid == _PLUGIN.id then return svc end
    end
    return nil
end

local function makePathParts(src)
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

local function findChildSetByName(parent, name)
    local sets = parent.getChildCollectionSets and parent:getChildCollectionSets() or {}
    for _, s in ipairs(sets) do
        if s:getName() == name then return s end
    end
    return nil
end

return function()
    local logger = LrLogger('MTBPhotoFreshMirror')
    logger:enable('logfile')
    logger:trace('Mirror menu invoked')

    -- also drop a marker file on Desktop so we can see execution even if dialogs fail
    pcall(function()
        local base = _PLUGIN.path or LrPathUtils.getStandardFilePath('appData')
        local file = LrPathUtils.child(base, 'mtbphoto_fresh_mirror.txt')
        LrFileUtils.writeFile(file, 'mirror clicked @ ' .. os.date('%Y-%m-%d %H:%M:%S'))
    end)

    LrDialogs.message('MTBPhoto Fresh', 'Starting mirror…', 'info')
    LrTasks.startAsyncTask(function()
        local ok, err = pcall(function()
            local catalog = LrApplication.activeCatalog()
            local svc = getService(catalog)
            if not svc then
                LrDialogs.message('MTBPhoto Fresh', 'No publish service found. Open Plugin Manager, click Save once, then retry.', 'warning')
                logger:error('No publish service found')
                return
            end

            local sources = catalog:getActiveSources() or {}
            local selected = {}
            for _, src in ipairs(sources) do
                local okT, kind = pcall(function() return src:type() end)
                if okT and (kind == 'LrCollection' or kind == 'LrCollectionSet') then
                    table.insert(selected, src)
                end
            end
            if #selected == 0 then
                LrDialogs.message('MTBPhoto Fresh', 'Select collections or sets in Library, then run mirror.', 'info')
                logger:trace('No selections to mirror')
                return
            end

            local modeChoice = LrDialogs.confirm('Mirror mode', 'Standard = public, E-comm = download-ready', 'Standard', 'E-comm')
            if modeChoice == 'cancel' then return end
            local mode = (modeChoice == 'ok') and 'standard' or 'ecommerce'

            catalog:withWriteAccessDo('MTBPhoto Fresh mirror', function()
                for _, src in ipairs(selected) do
                    local parts = makePathParts(src)
                    local parent = svc
                    for i = 1, #parts - 1 do
                        local seg = parts[i]
                        local existingSet = findChildSetByName(parent, seg)
                        if not existingSet then
                            existingSet = svc:createPublishedCollectionSet(seg, parent, {})
                        end
                        parent = existingSet
                    end
                    local leaf = parts[#parts]
                    local existing = svc:findPublishedCollectionByName(leaf, parent)
                    if not existing then
                        svc:createPublishedCollection(leaf, parent, { mode = mode, folderLabel = table.concat(parts, '/') })
                    end
                end
            end)

            LrDialogs.message('MTBPhoto Fresh', 'Mirror complete.', 'info')
            logger:trace('Mirror complete')
        end)
        if not ok then
            logger:error('Mirror error: ' .. tostring(err))
            LrDialogs.message('MTBPhoto Fresh error', tostring(err), 'error')
        end
    end)
end
