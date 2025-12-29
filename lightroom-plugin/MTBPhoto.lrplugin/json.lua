--
-- dkjson - DKJSON - JSON encode/decode in pure Lua.
-- Extracted minimal parts for decoding needed by MTBPhoto plugin.
--
local json = { version = "dkjson" }

local function decode_error(str, idx, msg)
  error(string.format("Error at position %d: %s", idx, msg))
end

local function next_char(str, idx, set, negate)
  for i = idx, #str do
    local c = str:sub(i, i)
    if set[c] ~= negate then
      return i, c
    end
  end
  return #str + 1, ''
end

local space_chars = { [' '] = true, ['\t'] = true, ['\r'] = true, ['\n'] = true }
local delim_chars = { [']'] = true, ['}'] = true, [','] = true }
local escape_chars = { ['\\'] = '\\', ['"'] = '"', ['/'] = '/', ['b'] = '\b', ['f'] = '\f', ['n'] = '\n', ['r'] = '\r', ['t'] = '\t' }

local function codepoint_to_utf8(n)
  if n <= 0x7F then
    return string.char(n)
  elseif n <= 0x7FF then
    return string.char(0xC0 + math.floor(n / 0x40), 0x80 + (n % 0x40))
  elseif n <= 0xFFFF then
    return string.char(0xE0 + math.floor(n / 0x1000), 0x80 + (math.floor(n / 0x40) % 0x40), 0x80 + (n % 0x40))
  end
  return '?'
end

local function parse_string(str, i)
  local res = {}
  local j = i + 1
  local k = j
  while j <= #str do
    local c = str:sub(j, j)
    if c == '"' then
      table.insert(res, str:sub(k, j - 1))
      return table.concat(res), j + 1
    elseif c == '\\' then
      table.insert(res, str:sub(k, j - 1))
      j = j + 1
      c = str:sub(j, j)
      if escape_chars[c] then
        table.insert(res, escape_chars[c])
        j = j + 1
      elseif c == 'u' then
        local hex = str:match('^%x%x%x%x', j + 1)
        if not hex then decode_error(str, j, "invalid unicode escape") end
        local cp = tonumber(hex, 16)
        table.insert(res, codepoint_to_utf8(cp))
        j = j + 5
      else
        decode_error(str, j, "invalid escape char '" .. tostring(c) .. "'")
      end
      k = j
    else
      j = j + 1
    end
  end
  decode_error(str, i, "unterminated string")
end

local function parse_number(str, i)
  local x = str:match('^-?%d+%.?%d*[eE]?[+-]?%d*', i)
  if not x then decode_error(str, i, "invalid number") end
  local val = tonumber(x)
  if not val then decode_error(str, i, "invalid number") end
  return val, i + #x
end

local function parse_literal(str, i)
  if str:sub(i, i + 3) == "true" then return true, i + 4 end
  if str:sub(i, i + 4) == "false" then return false, i + 5 end
  if str:sub(i, i + 3) == "null" then return nil, i + 4 end
  decode_error(str, i, "invalid literal")
end

local parse_value

local function parse_array(str, i)
  local res = {}
  i = i + 1
  i = next_char(str, i, space_chars, false)
  if str:sub(i, i) == ']' then return res, i + 1 end
  local val
  val, i = parse_value(str, i)
  res[#res + 1] = val
  while true do
    i = next_char(str, i, space_chars, false)
    local c = str:sub(i, i)
    if c == ']' then return res, i + 1 end
    if c ~= ',' then decode_error(str, i, "expected ']' or ','") end
    val, i = parse_value(str, i + 1)
    res[#res + 1] = val
  end
end

local function parse_object(str, i)
  local res = {}
  i = i + 1
  i = next_char(str, i, space_chars, false)
  if str:sub(i, i) == '}' then return res, i + 1 end
  while true do
    if str:sub(i, i) ~= '"' then decode_error(str, i, "expected string for key") end
    local key
    key, i = parse_string(str, i)
    i = next_char(str, i, space_chars, false)
    if str:sub(i, i) ~= ':' then decode_error(str, i, "expected ':' after key") end
    local val
    val, i = parse_value(str, i + 1)
    res[key] = val
    i = next_char(str, i, space_chars, false)
    local c = str:sub(i, i)
    if c == '}' then return res, i + 1 end
    if c ~= ',' then decode_error(str, i, "expected '}' or ','") end
    i = next_char(str, i + 1, space_chars, false)
  end
end

function parse_value(str, i)
  i = next_char(str, i, space_chars, false)
  local c = str:sub(i, i)
  if c == '"' then return parse_string(str, i) end
  if c == '-' or c:match('%d') then return parse_number(str, i) end
  if c == '{' then return parse_object(str, i) end
  if c == '[' then return parse_array(str, i) end
  return parse_literal(str, i)
end

function json.decode(str)
  if type(str) ~= 'string' then error("expected string for decode") end
  local res, idx = parse_value(str, 1)
  idx = next_char(str, idx, space_chars, false)
  if idx <= #str then decode_error(str, idx, "trailing garbage") end
  return res
end

return json
