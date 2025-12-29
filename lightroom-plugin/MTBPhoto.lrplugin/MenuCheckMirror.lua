local MirrorCore = require 'MirrorCore'
local LrDialogs = import 'LrDialogs'
local LrTasks = import 'LrTasks'
local LrPrefs = import 'LrPrefs'

return function()
    LrTasks.startAsyncTask(function()
        local prefs = LrPrefs.prefsForPlugin()
        local mirrorRoot = prefs.mirrorRoot
        local sources = MirrorCore.collectActiveSources()
        if #sources == 0 then
            LrDialogs.message('MTBPhoto', 'Status: Pick collections first.', 'info')
            return
        end
        local missing = 0
        local reports = {}
        for _, src in ipairs(sources) do
            local st = MirrorCore.statusForSource(src, mirrorRoot, prefs.endpoint, prefs.apiKey)
            if st.mirror and type(st.mirror) == 'string' and st.mirror:find('Missing', 1, true) then
                missing = missing + 1
            end
            reports[#reports + 1] = string.format('%s: online %s | mirror %s | meta %s', src:getName(), st.online, st.mirror, st.meta)
        end
        local header = missing > 0 and 'Status: Issues found' or 'Status: Good'
        LrDialogs.message('MTBPhoto', header .. '\n' .. table.concat(reports, '\n'), missing > 0 and 'warning' or 'info')
    end)
end
