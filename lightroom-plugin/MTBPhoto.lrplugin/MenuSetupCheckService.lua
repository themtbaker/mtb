local MirrorCore = require 'MirrorCore'
local LrDialogs = import 'LrDialogs'
local LrTasks = import 'LrTasks'
local LrPathUtils = import 'LrPathUtils'
local LrFileUtils = import 'LrFileUtils'
local LrLogger = import 'LrLogger'
local LrApplication = import 'LrApplication'

local logger = LrLogger('MTBPhotoSetupCheck')
logger:enable('logfile')

return function()
    LrTasks.startAsyncTask(function()
        local ok, err = pcall(function()
            local svc, all = MirrorCore.ensureService and MirrorCore.ensureService() or nil
            local count = (all and #all) or (svc and 1) or 0
            pcall(function()
                local base = _PLUGIN.path or LrPathUtils.getStandardFilePath('appData')
                local marker = LrPathUtils.child(base, 'mtbphoto_setupcheck.txt')
                LrFileUtils.writeFile(marker, string.format('setup check @ %s | services=%d', os.date('%Y-%m-%d %H:%M:%S'), count))
            end)
            if (not svc) or count == 0 then
                -- Force-create a default publish service.
                local catalog = LrApplication.activeCatalog()
                if catalog and catalog.createPublishService then
                    catalog:createPublishService(_PLUGIN.id, 'MTBPhoto', { mtbCollection = 'standard' })
                    svc, all = MirrorCore.ensureService and MirrorCore.ensureService() or nil
                    count = (all and #all) or (svc and 1) or 0
                end
            end
            local names = {}
            if all then
                for _, s in ipairs(all) do
                    local okN, n = pcall(function() return s:getName() end)
                    names[#names + 1] = okN and n or 'Unknown'
                end
            elseif svc then
                local okN, n = pcall(function() return svc:getName() end)
                names[#names + 1] = okN and n or 'Unknown'
            end
            if not svc then
                LrDialogs.message('MTBPhoto', 'Status: No publish service. Failed to create.', 'error')
            else
                LrDialogs.message('MTBPhoto', string.format('Status: Good. Services: %d\n%s', count, table.concat(names, ', ')), 'info')
            end
        end)
        if not ok then
            logger:error('SetupCheck error: ' .. tostring(err))
            LrDialogs.message('MTBPhoto', 'Status: Error in Setup/Check: ' .. tostring(err), 'error')
        end
    end)
end
