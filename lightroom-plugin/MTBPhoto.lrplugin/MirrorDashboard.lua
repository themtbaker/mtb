local LrApplication = import 'LrApplication'
local LrDialogs = import 'LrDialogs'
local LrView = import 'LrView'
local LrBinding = import 'LrBinding'
local LrTasks = import 'LrTasks'
local LrPathUtils = import 'LrPathUtils'
local LrFileUtils = import 'LrFileUtils'
local LrLogger = import 'LrLogger'
local MirrorCore = require 'MirrorCore'

local logger = LrLogger('MTBPhotoDashboard')
logger:enable('logfile')

local function gatherCollections()
    local catalog = LrApplication.activeCatalog()
    local list = {}
    local function walkSet(set, prefix)
        local okCols, cols = pcall(function() return set:getChildCollections() end)
        if okCols and cols then
            for _, c in ipairs(cols) do
                list[#list + 1] = { source = c, path = prefix .. c:getName() }
            end
        end
        local okSets, sets = pcall(function() return set:getChildCollectionSets() end)
        if okSets and sets then
            for _, s in ipairs(sets) do
                walkSet(s, prefix .. s:getName() .. '/')
            end
        end
    end
    local okTopSets, topSets = pcall(function() return catalog:getChildCollectionSets() end)
    if okTopSets and topSets then
        for _, s in ipairs(topSets) do
            walkSet(s, s:getName() .. '/')
        end
    end
    local okTopCols, topCols = pcall(function() return catalog:getChildCollections() end)
    if okTopCols and topCols then
        for _, c in ipairs(topCols) do
            list[#list + 1] = { source = c, path = c:getName() }
        end
    end
    return list
end

local function readStatuses(items, props, mirrorRoot, endpoint, apiKey)
    for i, row in ipairs(items) do
        local st = MirrorCore.statusForSource(row.source, mirrorRoot, endpoint, apiKey)
        props['status' .. i] = string.format('Online %s | Mirror %s | Meta %s', st.online, st.mirror, st.meta)
        props['mode' .. i] = st.mode or 'none'
    end
end

return function()
    pcall(function()
        local base = _PLUGIN.path or LrPathUtils.getStandardFilePath('appData')
        local marker = LrPathUtils.child(base, 'mtbphoto_dashboard_invoked.txt')
        LrFileUtils.writeFile(marker, 'dashboard clicked @ ' .. os.date('%Y-%m-%d %H:%M:%S'))
        logger:trace('Dashboard menu invoked')
    end)
    LrDialogs.message('MTBPhoto', 'Status: Opening Dashboard…', 'info')
    LrTasks.startAsyncTask(function()
        local ok, err = pcall(function()
            local prefs = import 'LrPrefs'.prefsForPlugin()
            local svc = MirrorCore.ensureService()
            if not svc then
                LrDialogs.message('MTBPhoto', 'Status: No publish service. Run Setup/Check.', 'info')
                return
            end

            local items = gatherCollections()
            local props = LrBinding.makePropertyTable(_PLUGIN)
            local f = LrView.osFactory()

            readStatuses(items, props, prefs.mirrorRoot or '', prefs.endpoint, prefs.apiKey)

            local rows = {}
            for i, row in ipairs(items) do
                props['mode' .. i] = props['mode' .. i] or 'none'
                props['status' .. i] = props['status' .. i] or 'Not checked'
                rows[#rows + 1] = f:row {
                    spacing = 4,
                    f:static_text { title = row.path, width_in_chars = 40 },
                    f:popup_menu {
                        width_in_chars = 12,
                        items = {
                            { title = 'NotSynced', value = 'none' },
                            { title = 'Standard', value = 'standard' },
                            { title = 'Ecommerce', value = 'ecommerce' },
                        },
                        value = LrView.bind('mode' .. i),
                    },
                    f:static_text { title = LrView.bind('status' .. i), width_in_chars = 40 },
                }
            end

            local function applyChanges()
                local selected = {}
                for i, row in ipairs(items) do
                    local mode = props['mode' .. i]
                    if mode and mode ~= 'none' then
                        selected[#selected + 1] = { src = row.source, mode = mode }
                    elseif mode == 'none' then
                        MirrorCore.removeSelected({ row.source })
                    end
                end
                local byMode = { standard = {}, ecommerce = {} }
                for _, r in ipairs(selected) do
                    table.insert(byMode[r.mode], r.src)
                end
                if #byMode.standard > 0 then
                    MirrorCore.syncSelected('standard', byMode.standard)
                end
                if #byMode.ecommerce > 0 then
                    MirrorCore.syncSelected('ecommerce', byMode.ecommerce)
                end
                readStatuses(items, props, prefs.mirrorRoot or '', prefs.endpoint, prefs.apiKey)
                props.flash = 'Status: Applied.'
            end

            local function checkStatus()
                readStatuses(items, props, prefs.mirrorRoot or '', prefs.endpoint, prefs.apiKey)
                props.flash = 'Status: Checked.'
            end

            local c = f:column {
                spacing = 6,
                bind_to_object = props,
                f:static_text { title = 'MTBPhoto Dashboard' },
                f:static_text { title = bind('flash'), width_in_chars = 40 },
                f:row {
                    f:push_button { title = 'Apply modes', action = applyChanges },
                    f:push_button { title = 'Check status', action = checkStatus },
                },
                f:separator {},
                f:scrolled_view {
                    width = 700,
                    height = 400,
                    f:column(rows),
                },
            }

            LrDialogs.presentModalDialog({
                title = 'MTBPhoto Dashboard',
                contents = c,
            })
        end)
        if not ok then
            logger:error('Dashboard error: ' .. tostring(err))
            LrDialogs.message('MTBPhoto error', tostring(err), 'error')
        end
    end)
end
