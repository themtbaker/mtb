local LrPrefs = import 'LrPrefs'
local LrHttp = import 'LrHttp'
local LrTasks = import 'LrTasks'
local LrDialogs = import 'LrDialogs'
local LrFileUtils = import 'LrFileUtils'
local LrPathUtils = import 'LrPathUtils'
local LrView = import 'LrView'
local LrBinding = import 'LrBinding'
local LrStringUtils = import 'LrStringUtils'

local bind = LrView.bind
local prefs = LrPrefs.prefsForPlugin()
local LrLogger = import 'LrLogger'
local logger = LrLogger('MTBPhotoFreshPublish')
logger:enable('logfile')

local MTB = {}

MTB.hideSections = { 'exportLocation', 'fileNaming', 'metadata', 'outputSharpening', 'watermarking' }
MTB.allowFileFormats = { 'JPEG' }
MTB.allowColorSpaces = { 'sRGB' }
MTB.supportsIncrementalPublish = true
MTB.exportPresetFields = {
    { key = 'endpoint', default = prefs.endpoint },
    { key = 'apiKey', default = prefs.apiKey },
    { key = 'mirrorPath', default = prefs.mirrorPath },
    { key = 'mode', default = 'standard' },
    { key = 'folderLabel', default = '' },
    { key = 'sendKeywords', default = true },
    { key = 'sendCaption', default = true },
    { key = 'sendAlt', default = true },
}

local function copyMirror(src, mode, mirrorRoot)
    if not mirrorRoot or mirrorRoot == '' then return end
    local name = LrPathUtils.leafName(src)
    local destDir = LrPathUtils.child(mirrorRoot, mode or 'standard')
    LrFileUtils.createAllDirectories(destDir)
    local dest = LrPathUtils.child(destDir, name)
    LrFileUtils.copy(src, dest)
end

function MTB.sectionsForTopOfDialog(f, props)
    props.endpoint = props.endpoint or prefs.endpoint
    props.apiKey = props.apiKey or prefs.apiKey
    props.mirrorPath = props.mirrorPath or prefs.mirrorPath
    props.mode = props.mode or 'standard'
    props.folderLabel = props.folderLabel or ''
    if props.sendKeywords == nil then props.sendKeywords = true end
    if props.sendCaption == nil then props.sendCaption = true end
    if props.sendAlt == nil then props.sendAlt = true end

    return {
        {
            title = 'MTBPhoto Fresh',
            synopsis = bind('mode'),
            f:column {
                spacing = 6,
                f:row { f:static_text { title = 'Mode', width = 90 }, f:popup_menu { value = bind('mode'), width_in_chars = 30, items = {
                    { title = 'Standard (public)', value = 'standard' },
                    { title = 'E-commerce (download-ready)', value = 'ecommerce' },
                } } },
                f:row { f:static_text { title = 'Folder label', width = 90 }, f:edit_field { value = bind('folderLabel'), width_in_chars = 30 } },
                f:row { f:static_text { title = 'Endpoint', width = 90 }, f:edit_field { value = bind('endpoint'), width_in_chars = 40 } },
                f:row { f:static_text { title = 'API Key', width = 90 }, f:password_field { value = bind('apiKey'), width_in_chars = 30 } },
                f:row { f:static_text { title = 'Mirror path', width = 90 }, f:edit_field { value = bind('mirrorPath'), width_in_chars = 40 } },
                f:row {
                    f:static_text { title = 'Metadata', width = 90 },
                    f:checkbox { title = 'Keywords', value = bind('sendKeywords') },
                    f:checkbox { title = 'Caption/desc', value = bind('sendCaption') },
                    f:checkbox { title = 'Alt/Title', value = bind('sendAlt') },
                },
            },
        },
    }
end

function MTB.processRenderedPhotos(functionContext, exportContext)
    local exportSession = exportContext.exportSession
    local props = exportContext.propertyTable

    prefs.endpoint = props.endpoint
    prefs.apiKey = props.apiKey
    prefs.mirrorPath = props.mirrorPath

    local endpoint = props.endpoint or ''
    local apiKey = props.apiKey or ''
    local mirrorPath = props.mirrorPath or ''
    local mode = props.mode or 'standard'
    local folderLabel = props.folderLabel or ''

    if endpoint == '' then
        LrDialogs.message('MTBPhoto', 'Set endpoint in Plugin Manager or Quick Setup first.', 'error')
        logger:error('No endpoint configured')
        for _, rendition in exportSession:renditions { stopIfCanceled = true } do
            rendition:uploadFailed('No endpoint')
        end
        return
    end

    local successes, failures = 0, 0

    for _, rendition in exportSession:renditions { stopIfCanceled = true } do
        local ok, pathOrMessage = rendition:waitForRender()
        if not ok then
            rendition:uploadFailed('Render failed: ' .. tostring(pathOrMessage))
            failures = failures + 1
        else
            local photo = rendition.photo
            local uuid = 'mtb-' .. tostring(photo.localIdentifier)
            local title = photo:getFormattedMetadata('title') or photo:getFormattedMetadata('fileName')
            local caption = props.sendCaption and (photo:getFormattedMetadata('caption') or '') or ''
            local description = caption
            local keywords = props.sendKeywords and (photo:getFormattedMetadata('keywordTagsForExport') or '') or ''
            if type(keywords) == 'table' then keywords = table.concat(keywords, ',') end
            local altText = props.sendAlt and (title or '') or ''

            local headers = {}
            if apiKey ~= '' then headers['X-OMTB-Photo-Key'] = apiKey end

            local params = {
                { name = 'uuid', value = uuid },
                { name = 'title', value = title },
                { name = 'collection', value = mode },
                { name = 'folder', value = folderLabel },
                { name = 'folder_path', value = folderLabel },
                { name = 'ecommerce', value = mode == 'ecommerce' and '1' or '0' },
                { name = 'create_product', value = mode == 'ecommerce' and '1' or '0' },
                { name = 'caption', value = caption },
                { name = 'description', value = description },
                { name = 'keywords', value = keywords },
                { name = 'alt', value = altText },
                { name = 'file', filePath = pathOrMessage },
            }

            local body, hdrs = LrHttp.postMultipart(endpoint, params, headers)
            local status = hdrs and (hdrs.status or hdrs.statusCode or 0)
            if status >= 200 and status < 300 then
                rendition:recordPublishedPhotoId(uuid)
                rendition:recordPublishedPhotoUrl(endpoint)
                if mirrorPath ~= '' and mode == 'ecommerce' then
                    copyMirror(pathOrMessage, mode, mirrorPath)
                end
                successes = successes + 1
            else
                rendition:uploadFailed('Upload failed: ' .. (body or 'status ' .. tostring(status)))
                failures = failures + 1
                logger:error('Upload failed status ' .. tostring(status) .. ' body ' .. tostring(body))
            end
        end
    end

    local msg = string.format('Published: %d | Failed: %d', successes, failures)
    LrDialogs.message('MTBPhoto', msg, failures > 0 and 'warning' or 'info')
    logger:trace(msg)
end

function MTB.deletePublishedPhoto(publishSettings, arrayOfPhotos, deletedCallback)
    local endpoint = (publishSettings and publishSettings.endpoint) or prefs.endpoint
    local apiKey = (publishSettings and publishSettings.apiKey) or prefs.apiKey
    if not endpoint or endpoint == '' then return end
    local deleteUrl = endpoint:gsub('/ingest$', '/delete')
    local headers = {}
    if apiKey and apiKey ~= '' then headers['X-OMTB-Photo-Key'] = apiKey end
    for _, photo in ipairs(arrayOfPhotos) do
        local uuid = photo:getRemoteId()
        if uuid and uuid ~= '' then
            LrTasks.startAsyncTask(function()
                LrHttp.post(deleteUrl, LrStringUtils.encodeQuery({ uuid = uuid }), headers, 'application/x-www-form-urlencoded')
            end)
        end
        if deletedCallback then deletedCallback(photo) end
    end
end

return MTB
