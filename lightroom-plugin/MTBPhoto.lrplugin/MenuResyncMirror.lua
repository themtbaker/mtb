local MirrorCore = require 'MirrorCore'
local LrDialogs = import 'LrDialogs'
local LrTasks = import 'LrTasks'
local LrPrefs = import 'LrPrefs'
local LrPathUtils = import 'LrPathUtils'
local LrFileUtils = import 'LrFileUtils'

local function copyIfNeeded(srcPath, destPath)
    if not srcPath or srcPath == '' then return false end
    LrFileUtils.createAllDirectories(LrPathUtils.parent(destPath))
    if LrFileUtils.exists(destPath) then
        return true
    end
    local ok = LrFileUtils.copy(srcPath, destPath)
    return ok
end

return function()
    LrTasks.startAsyncTask(function()
        local prefs = LrPrefs.prefsForPlugin()
        local mirrorRoot = prefs.mirrorRoot
        if not mirrorRoot or mirrorRoot == '' then
            LrDialogs.message('MTBPhoto', 'Status: Set mirror folder first.', 'warning')
            return
        end
        local sources = MirrorCore.collectActiveSources()
        if #sources == 0 then
            LrDialogs.message('MTBPhoto', 'Status: Pick collections first.', 'info')
            return
        end
        local svc = MirrorCore.ensureService()
        if not svc then
            LrDialogs.message('MTBPhoto', 'Status: No publish service.', 'warning')
            return
        end
        local copied = 0
        for _, src in ipairs(sources) do
            local parts = (function()
                local p, cursor = {}, src
                while cursor do
                    table.insert(p, 1, cursor:getName())
                    local ok, parent = pcall(function() return cursor:getParent() end)
                    if not ok or not parent then break end
                    cursor = parent
                end
                return p
            end)()
            local coll = (function()
                local parent = nil
                for i = 1, #parts - 1 do
                    local seg = parts[i]
                    local sets = (parent and parent.getChildCollectionSets and parent:getChildCollectionSets()) or svc:getChildCollectionSets() or {}
                    local found = nil
                    for _, s in ipairs(sets) do
                        if s:getName() == seg then found = s break end
                    end
                    if not found then return nil end
                    parent = found
                end
                local colls = (parent and parent.getChildCollections and parent:getChildCollections()) or svc:getChildCollections() or {}
                for _, c in ipairs(colls) do
                    if c:getName() == parts[#parts] then return c end
                end
                return nil
            end)()
            if coll then
                local mode = coll:getPropertyForPlugin('mtbCollection') or 'standard'
                if mode == 'ecommerce' then
                    local ok, photos = pcall(function() return coll:getPublishedPhotos() end)
                    if ok then
                        for _, item in ipairs(photos) do
                            local filename = item.photo:getFormattedMetadata('fileName')
                            local dest = LrPathUtils.child(LrPathUtils.child(mirrorRoot, mode), filename)
                            local srcPath = item.photo:getRawMetadata('path')
                            if copyIfNeeded(srcPath, dest) then
                                copied = copied + 1
                            end
                        end
                    end
                end
            end
        end
        LrDialogs.message('MTBPhoto', string.format('Status: Good\nMirror resync done. Files copied: %d', copied), 'info')
    end)
end
