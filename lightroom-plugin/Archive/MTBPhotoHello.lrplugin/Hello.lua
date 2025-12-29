local LrDialogs = import 'LrDialogs'
local LrFileUtils = import 'LrFileUtils'
local LrPathUtils = import 'LrPathUtils'
local LrTasks = import 'LrTasks'

local function writeMarker(note)
    local ts = (note or 'clicked') .. ' @ ' .. os.date('%Y-%m-%d %H:%M:%S')
    local base = _PLUGIN.path or LrPathUtils.getStandardFilePath('appData')
    LrFileUtils.writeFile(LrPathUtils.child(base, 'mtbhello_menu.txt'), ts)
    local desktop = LrPathUtils.getStandardFilePath('desktop')
    if desktop then
        LrFileUtils.writeFile(LrPathUtils.child(desktop, 'mtbhello_menu.txt'), ts)
    end
end

return function()
    LrTasks.startAsyncTask(function()
        local ok, err = pcall(function()
            writeMarker('hello menu clicked')
            LrDialogs.message('MTBPhoto Hello', 'Hello from plug-in menu. If you see this, menus run.', 'info')
        end)
        if not ok then
            writeMarker('error: ' .. tostring(err))
            LrDialogs.message('MTBPhoto Hello', 'Error: ' .. tostring(err), 'error')
        end
    end)
end
