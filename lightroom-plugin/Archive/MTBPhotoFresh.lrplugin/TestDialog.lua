local LrDialogs = import 'LrDialogs'

-- Simplest possible menu: just show a popup. No file writes, no async.
return function()
    LrDialogs.message('MTBPhoto Fresh', 'Test menu fired.', 'info')
end
