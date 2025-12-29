return {
    LrSdkVersion = 12.0,
    LrSdkMinimumVersion = 10.0,
    LrToolkitIdentifier = 'com.openmtb.mtbphotofresh',
    LrPluginName = 'MTBPhoto Fresh',
    LrPluginInfoUrl = 'https://mountainbaker.com',
    LrInitPlugin = 'PluginInit.lua',
    LrPluginInfoProvider = 'PluginInfoProvider.lua',
    LrExportServiceProvider = { title = 'MTBPhoto Fresh', file = 'PublishServiceProvider.lua' },
    LrPublishServiceProvider = { title = 'MTBPhoto Fresh', file = 'PublishServiceProvider.lua' },
    LrLibraryMenuItems = {
        { title = 'MTBPhoto Fresh Test', file = 'TestDialog.lua' },
        { title = 'MTBPhoto Fresh Quick Setup', file = 'SetupDialog.lua' },
        { title = 'Mirror selected collections to MTBPhoto Fresh', file = 'MirrorCollections.lua' },
    },
    VERSION = { major = 0, minor = 1, revision = 0, build = 0 },
}
