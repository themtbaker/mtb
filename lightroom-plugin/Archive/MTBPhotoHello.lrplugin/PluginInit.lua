local LrFileUtils = import 'LrFileUtils'
local LrPathUtils = import 'LrPathUtils'
local LrTasks = import 'LrTasks'
local LrDialogs = import 'LrDialogs'

-- Write a marker when the plug-in loads and show a popup immediately.
pcall(function()
    local ts = 'PluginInit ran @ ' .. os.date('%Y-%m-%d %H:%M:%S')
    local base = _PLUGIN.path or LrPathUtils.getStandardFilePath('appData')
    LrFileUtils.writeFile(LrPathUtils.child(base, 'mtbhello_loaded.txt'), ts)
    local desktop = LrPathUtils.getStandardFilePath('desktop')
    if desktop then
        LrFileUtils.writeFile(LrPathUtils.child(desktop, 'mtbhello_loaded.txt'), ts)
    end
end)

LrTasks.startAsyncTask(function()
    local ok, err = pcall(function()
        LrDialogs.message('MTBPhoto Hello', 'Plugin loaded (auto popup). If you see this, PluginInit is executing.', 'info')
    end)
    if not ok then
        pcall(function()
            local base = _PLUGIN.path or LrPathUtils.getStandardFilePath('appData')
            LrFileUtils.writeFile(LrPathUtils.child(base, 'mtbhello_error.txt'), tostring(err))
        end)
    end
end)
