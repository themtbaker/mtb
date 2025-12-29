local MirrorCore = require 'MirrorCore'
local LrDialogs = import 'LrDialogs'
local LrTasks = import 'LrTasks'

return function()
    LrTasks.startAsyncTask(function()
        local sources = MirrorCore.collectActiveSources()
        if #sources == 0 then
            LrDialogs.message('MTBPhoto', 'Status: Pick collections first.', 'info')
            return
        end
        local res = MirrorCore.syncSelected('ecommerce', sources)
        LrDialogs.message('MTBPhoto', string.format('Status: Good\nEcommerce synced. New: %d Updated: %d', res.created, res.updated), 'info')
    end)
end
