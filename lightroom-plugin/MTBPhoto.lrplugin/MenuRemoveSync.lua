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
        local res = MirrorCore.removeSelected(sources)
        LrDialogs.message('MTBPhoto', string.format('Status: Good\nRemoved: %d', res.removed), 'info')
    end)
end
