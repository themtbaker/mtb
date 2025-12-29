-- Publish provider; no explicit dependency required beyond standard SDK modules.
local LrPrefs = import 'LrPrefs'
local LrHttp = import 'LrHttp'
local LrTasks = import 'LrTasks'
local LrDialogs = import 'LrDialogs'
local LrFileUtils = import 'LrFileUtils'
local LrPathUtils = import 'LrPathUtils'
local LrLogger = import 'LrLogger'
local LrView = import 'LrView'
local LrBinding = import 'LrBinding'
local LrStringUtils = import 'LrStringUtils'
-- Note: Lightroom Classic 5.1 Lua; keep dependencies minimal.

local prefs = LrPrefs.prefsForPlugin()
local logger = LrLogger('MTBPhotoPublisher')
logger:enable('print')

local MTBPhotoProvider = {}
local bind = LrView.bind
local function urlencode(s)
    return (s or ''):gsub("([^%w%-_%.~])", function(c) return string.format("%%%02X", string.byte(c)) end)
end

MTBPhotoProvider.supportsIncrementalPublish = true
MTBPhotoProvider.allowFileFormats = { 'JPEG' }
MTBPhotoProvider.allowColorSpaces = { 'sRGB' }
MTBPhotoProvider.hideSections = { 'exportLocation', 'fileNaming', 'metadata', 'outputSharpening', 'watermarking' }
MTBPhotoProvider.exportPresetFields = {
    { key = 'mtbCollection', default = 'standard' },
    { key = 'mtbFolder', default = '' },
    { key = 'mtbPostId', default = '' },
    { key = 'mtbCreateProduct', default = false },
    { key = 'uuidPrefix', default = 'mtbphoto-' },
    { key = 'endpoint', default = prefs.endpoint },
    { key = 'apiKey', default = prefs.apiKey },
    { key = 'mirrorRoot', default = prefs.mirrorRoot },
    { key = 'mtbSendKeywords', default = true },
    { key = 'mtbSendCaption', default = true },
    { key = 'mtbSendAlt', default = true },
    { key = 'mtbDetachOnly', default = false },
    { key = 'mtbSlugTemplate', default = '' },
    { key = 'mtbMetadataOnly', default = false },
}

local function copyToMirror(src, collection, mirrorRoot)
    if not mirrorRoot or mirrorRoot == '' then return end
    local filename = LrPathUtils.leafName(src)
    local destDir = LrPathUtils.child(mirrorRoot, collection or 'standard')
    LrFileUtils.createAllDirectories(destDir)
    local dest = LrPathUtils.child(destDir, filename)
    LrFileUtils.copy(src, dest)
    return dest
end

function MTBPhotoProvider.sectionsForTopOfDialog(f, props)
    props.mtbCollection = props.mtbCollection or 'standard'
    props.mtbFolder = props.mtbFolder or ''
    props.mtbPostId = props.mtbPostId or ''
    if props.mtbCreateProduct == nil then props.mtbCreateProduct = true end
    props.uuidPrefix = props.uuidPrefix or 'mtbphoto-'
    props.endpoint = props.endpoint or prefs.endpoint
    props.apiKey = props.apiKey or prefs.apiKey
    props.mirrorRoot = props.mirrorRoot or prefs.mirrorRoot
    props.mtbSendKeywords = (props.mtbSendKeywords == nil) and true or props.mtbSendKeywords
    props.mtbSendCaption = (props.mtbSendCaption == nil) and true or props.mtbSendCaption
    props.mtbSendAlt = (props.mtbSendAlt == nil) and true or props.mtbSendAlt
    if props.mtbDetachOnly == nil then props.mtbDetachOnly = false end
    props.mtbSlugTemplate = props.mtbSlugTemplate or ''
    if props.mtbMetadataOnly == nil then props.mtbMetadataOnly = false end
    props.saved = props.saved or ''

    -- Ensure headers support hosts that strip custom names; send both variants.
    props._mtbHeaders = {}
    if props.apiKey and props.apiKey ~= '' then
        props._mtbHeaders['X-OMTB-Photo-Key'] = props.apiKey
        props._mtbHeaders['X-Api-Key'] = props.apiKey
    end

    return {
        {
            title = 'MTBPhoto',
            synopsis = bind('mtbCollection'),
            f:row {
                f:static_text { title = 'Mode', width = 100 },
                f:popup_menu {
                    items = {
                        { title = 'Standard (public gallery)', value = 'standard' },
                        { title = 'E-commerce (download ready)', value = 'ecommerce' },
                    },
                    value = bind('mtbCollection'),
                    width_in_chars = 30,
                },
            },
            f:row {
                f:static_text { title = 'Folder label', width = 100 },
                f:edit_field { value = bind('mtbFolder'), width_in_chars = 30 },
            },
            f:row {
                f:static_text { title = 'Attach to Post ID', width = 100 },
                f:edit_field { value = bind('mtbPostId'), width_in_chars = 10 },
                f:checkbox { title = 'Create Woo product (ecommerce)', value = bind('mtbCreateProduct') },
            },
            f:row {
                f:static_text { title = 'UUID prefix', width = 100 },
                f:edit_field { value = bind('uuidPrefix'), width_in_chars = 20 },
            },
            f:row {
                f:static_text { title = 'Endpoint', width = 100 },
                f:edit_field { value = bind('endpoint'), width_in_chars = 50 },
            },
            f:row {
                f:static_text { title = 'API Key', width = 100 },
                f:password_field { value = bind('apiKey'), width_in_chars = 24 },
            },
            f:row {
                f:static_text { title = 'Local mirror', width = 100 },
                f:edit_field { value = bind('mirrorRoot'), width_in_chars = 50 },
            },
            f:row {
                f:static_text { title = 'Metadata', width = 100 },
                f:checkbox { title = 'Send keywords', value = bind('mtbSendKeywords') },
                f:checkbox { title = 'Send caption/desc', value = bind('mtbSendCaption') },
                f:checkbox { title = 'Send alt/title', value = bind('mtbSendAlt') },
                f:checkbox { title = 'Metadata-only when republishing', value = bind('mtbMetadataOnly') },
            },
            f:row {
                f:static_text { title = 'Slug template', width = 100 },
                f:edit_field { value = bind('mtbSlugTemplate'), width_in_chars = 30 },
            },
            f:row {
                f:static_text { title = 'On unpublish', width = 100 },
                f:checkbox { title = 'Detach only (keep media)', value = bind('mtbDetachOnly') },
            },
            f:row {
                f:push_button {
                    title = 'Save defaults',
                    action = function()
                        prefs.endpoint = props.endpoint
                        prefs.apiKey = props.apiKey
                        prefs.mirrorRoot = props.mirrorRoot
                        props.saved = 'Saved.'
                        LrDialogs.message('MTBPhoto', 'Saved publish defaults.', 'info')
                    end,
                    width = 100,
                },
                f:static_text { title = bind('saved'), width_in_chars = 20 },
            },
        },
    }
end

local function applyExportPreset(props)
    -- Set export rendering parameters (Lightroom applies these via propertyTable)
    local isEcom = props.mtbCollection == 'ecommerce'
    local sizeLong = isEcom and 3200 or 2048
    props.LR_format = 'JPEG'
    props.LR_exportColorSpace = 'sRGB'
    props.LR_jpeg_quality = isEcom and 0.92 or 0.82
    props.LR_size_doNotEnlarge = true
    props.LR_size_maxHeight = sizeLong
    props.LR_size_maxWidth = sizeLong
    props.LR_size_resizeType = 'longEdge'
    props.LR_size_resolution = isEcom and 96 or 72
    props.LR_size_resolutionUnits = 'inch'
    props.LR_outputSharpeningOn = false
    props.LR_watermarkingOn = false -- watermark handled on WordPress side
end

function MTBPhotoProvider.processRenderedPhotos(functionContext, exportContext)
    local exportSession = exportContext.exportSession
    local props = exportContext.propertyTable

    prefs.endpoint = props.endpoint
    prefs.apiKey = props.apiKey
    prefs.mirrorRoot = props.mirrorRoot

    local endpoint = props.endpoint or prefs.endpoint
    local apiKey = props.apiKey or prefs.apiKey
    local collection = props.mtbCollection or 'standard'
    local createProduct = props.mtbCreateProduct and collection == 'ecommerce'
    local purchasableFlag = collection == 'ecommerce' and '1' or '0'
    local retryCount = 5
    local mirrorEnabled = collection == 'ecommerce'
    local metadataOnlyEnabled = props.mtbMetadataOnly

    -- Apply export sizing/watermark presets before processing renditions.
    applyExportPreset(props)

    if not endpoint or endpoint == '' then
        LrDialogs.message('MTBPhoto', 'No ingest endpoint set. Open Plug-in Manager, set the endpoint, then retry.', 'error')
        for _, rendition in exportSession:renditions { stopIfCanceled = true } do
            rendition:uploadFailed('No ingest endpoint set')
        end
        return
    end

    local successes = 0
    local failures = {}

    for i, rendition in exportSession:renditions { stopIfCanceled = true } do
        local success, pathOrMessage = rendition:waitForRender()
        if success then
            local uuid = (props.uuidPrefix or 'mtbphoto-') .. tostring(rendition.photo.localIdentifier)
            local remoteId = rendition.photo:getRemoteId()
            local caption = props.mtbSendCaption and (rendition.photo:getFormattedMetadata('caption') or '') or ''
            local description = props.mtbSendCaption and (rendition.photo:getFormattedMetadata('description') or caption) or ''
            local keywords = props.mtbSendKeywords and (rendition.photo:getFormattedMetadata('keywordTagsForExport') or '') or ''
            if type(keywords) == 'table' then
                keywords = table.concat(keywords, ',')
            end
            local altText = props.mtbSendAlt and (rendition.photo:getFormattedMetadata('title') or caption) or ''
            local headers = {}
            if apiKey and apiKey ~= '' then
                headers['X-OMTB-Photo-Key'] = apiKey
                headers['X-Api-Key'] = apiKey
            end

            local params = {
                { name = 'uuid', value = uuid },
                { name = 'title', value = rendition.photo:getFormattedMetadata('title') or rendition.photo:getFormattedMetadata('fileName') },
                { name = 'collection', value = collection },
                { name = 'folder', value = props.mtbFolder or '' },
                { name = 'folder_path', value = props.mtbFolder or '' },
                { name = 'post_id', value = props.mtbPostId or '' },
                { name = 'purchasable', value = purchasableFlag },
                { name = 'ecommerce', value = collection == 'ecommerce' and '1' or '0' },
                { name = 'create_product', value = createProduct and '1' or '0' },
                { name = 'caption', value = caption },
                { name = 'description', value = description },
                { name = 'keywords', value = keywords },
                { name = 'alt', value = altText },
                { name = 'slug', value = props.mtbSlugTemplate or '' },
                { name = 'city', value = rendition.photo:getRawMetadata('city') or '' },
                { name = 'state', value = rendition.photo:getRawMetadata('stateProvince') or '' },
                { name = 'country', value = rendition.photo:getRawMetadata('country') or '' },
                { name = 'gps', value = rendition.photo:getRawMetadata('gps') or '' },
                { name = 'api_key', value = apiKey or '' },
                { name = 'file', filePath = pathOrMessage },
            }

            -- If the user requested metadata-only and a remote ID already exists, skip file upload and hit /metadata.
            local metadataOnly = metadataOnlyEnabled and (remoteId and remoteId ~= '')
            if metadataOnly and remoteId and remoteId ~= uuid then
                params[1].value = remoteId
            end
            -- No remote ID? do a full upload to establish it.
            if metadataOnly and (not remoteId or remoteId == '') then
                metadataOnly = false
            end

            logger:trace((metadataOnly and 'Sending metadata-only for ' or 'Uploading ') .. pathOrMessage .. ' to ' .. endpoint)

            local attempt = 0
            local uploaded = false
            local lastBody = nil
            local lastStatus = 0
            while attempt < retryCount and not uploaded do
                attempt = attempt + 1
                local body, hdrs
                if metadataOnly then
                    local metaUrl = endpoint:gsub('/ingest$', '/metadata')
                    local metaParams = {}
                    for _, p in ipairs(params) do
                        if p.name ~= 'file' then
                            metaParams[#metaParams + 1] = p
                        end
                    end
                    body, hdrs = LrHttp.post(metaUrl, LrStringUtils.encodeQuery(metaParams), headers, 'application/x-www-form-urlencoded')
                else
                    body, hdrs = LrHttp.postMultipart(endpoint, params, headers)
                end
                lastBody = body
                lastStatus = hdrs and hdrs.status or 0
                if lastStatus >= 200 and lastStatus < 300 then
                    uploaded = true
                    break
                end
                LrTasks.sleep(math.min(10, attempt * 2))
            end

            if uploaded then
                rendition:recordPublishedPhotoId(uuid)
                rendition:recordPublishedPhotoUrl(endpoint)
                if not metadataOnly and mirrorEnabled then
                    copyToMirror(pathOrMessage, collection, props.mirrorRoot)
                end
                successes = successes + 1
            else
                logger:error('Upload failed: ' .. (lastBody or ''))
                rendition:uploadFailed('Status: Upload failed: ' .. (lastBody or 'Unknown error'))
                table.insert(failures, { uuid = uuid, status = lastStatus, body = lastBody })
            end
        else
            rendition:uploadFailed('Status: Render failed: ' .. tostring(pathOrMessage))
            table.insert(failures, { uuid = 'render-' .. tostring(i), status = 0, body = tostring(pathOrMessage) })
        end
    end

    if #failures > 0 or successes > 0 then
        local msg = string.format('Published: %d\nFailed: %d', successes, #failures)
        if #failures > 0 then
            local f = failures[1]
            msg = msg .. string.format('\nFirst failure: %s (%s)', f.uuid or 'n/a', f.body or 'error')
        end
        local statusLabel = (#failures > 0) and 'Status: Issues' or 'Status: Good'
        LrDialogs.message('MTBPhoto publish summary', statusLabel .. '\n' .. msg, #failures > 0 and 'warning' or 'info')
    end
end

-- Delete/detach on Lightroom unpublish
function MTBPhotoProvider.deletePublishedPhoto(publishSettings, arrayOfPhotos, deletedCallback)
    local endpoint = (publishSettings and publishSettings.endpoint) or prefs.endpoint
    local apiKey = (publishSettings and publishSettings.apiKey) or prefs.apiKey
    local detachOnly = (publishSettings and publishSettings.mtbDetachOnly) or false
    if not endpoint or endpoint == '' then
        logger:error('Delete skipped: no endpoint configured')
        return
    end
    local deleteUrl = endpoint:gsub('/ingest$', '/delete')
            local headers = {}
    if apiKey and apiKey ~= '' then
        headers['X-OMTB-Photo-Key'] = apiKey
        headers['X-Api-Key'] = apiKey
    end
    for _, photo in ipairs(arrayOfPhotos) do
        local uuid = photo:getRemoteId()
        if uuid and uuid ~= '' then
            LrTasks.startAsyncTask(function()
                local payload = string.format('uuid=%s&detach_only=%d', urlencode(uuid), detachOnly and 1 or 0)
                if apiKey and apiKey ~= '' then
                    payload = payload .. '&api_key=' .. urlencode(apiKey)
                end
                local body, hdrs = LrHttp.post(deleteUrl, payload, headers, 'application/x-www-form-urlencoded')
                logger:trace('Delete response for ' .. uuid .. ': ' .. (body or ''))
            end)
        end
        if deletedCallback then
            deletedCallback(photo)
        end
    end
end

return MTBPhotoProvider
