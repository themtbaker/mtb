# Using OpenAI Extensions with OpenMTB Assistant

This guide explains how to use OpenAI Extensions (like Codex) with your WordPress plugin.

## Finding Extensions

### In ChatGPT (Web/Desktop)

1. **Open ChatGPT** (chat.openai.com)
2. Click your **profile icon** (bottom left)
3. Go to **Settings** → **Beta features** or **Extensions**
4. Look for installed extensions in the **Extensions** section
5. Or check the **three-dot menu** (⋯) in a chat → **Extensions**

### In ChatGPT Mobile App

1. Open the app
2. Tap your **profile** (top left)
3. Go to **Settings** → **Extensions** or **Beta features**
4. Enable/configure extensions there

### In OpenAI Projects/Assistants

Extensions might be configured as:
- **Actions** (Custom GPTs)
- **Tools** (Assistants API)
- **Code Interpreter** (Projects)

## Setting Up Codex Extension

The "Codex OpenAI coding agent" extension needs to be configured to connect to your WordPress site.

### Step 1: Get Your WordPress REST API Details

1. Go to **WordPress Admin → Settings → OpenMTB Assistant**
2. Copy your **Project Token** (this is your authentication key)
3. Your REST API base URL is:
   ```
   https://your-site.com/wp-json/openmtb/v1
   ```

### Step 2: Configure Codex Extension

The Codex extension needs to know:
- **Base URL**: `https://your-site.com/wp-json/openmtb/v1`
- **Authentication**: Bearer token or query parameter
- **Available endpoints**: File read/write and command execution

#### Option A: If Codex Uses Actions/OpenAPI Schema

Create an OpenAPI schema file for Codex:

```yaml
openapi: 3.0.0
info:
  title: OpenMTB Assistant API
  version: 1.0.0
servers:
  - url: https://your-site.com/wp-json/openmtb/v1
security:
  - bearerAuth: []
paths:
  /file:
    get:
      summary: Read a plugin file
      parameters:
        - name: path
          in: query
          required: true
          schema:
            type: string
      responses:
        '200':
          description: File content
    post:
      summary: Write a plugin file
      requestBody:
        required: true
        content:
          application/json:
            schema:
              type: object
              properties:
                path:
                  type: string
                content:
                  type: string
      responses:
        '200':
          description: File written
  /command/run:
    post:
      summary: Execute a command
      requestBody:
        required: true
        content:
          application/json:
            schema:
              type: object
              properties:
                name:
                  type: string
                payload:
                  type: object
      responses:
        '200':
          description: Command executed
components:
  securitySchemes:
    bearerAuth:
      type: http
      scheme: bearer
      bearerFormat: JWT
```

#### Option B: If Codex Uses Function Definitions

Provide Codex with these function definitions:

```json
{
  "functions": [
    {
      "name": "read_plugin_file",
      "description": "Read a file from the OpenMTB Assistant plugin",
      "parameters": {
        "type": "object",
        "properties": {
          "path": {
            "type": "string",
            "description": "Relative path to file (e.g., 'includes/helpers.php')"
          }
        },
        "required": ["path"]
      }
    },
    {
      "name": "write_plugin_file",
      "description": "Write/update a file in the OpenMTB Assistant plugin",
      "parameters": {
        "type": "object",
        "properties": {
          "path": {
            "type": "string",
            "description": "Relative path to file"
          },
          "content": {
            "type": "string",
            "description": "File content to write"
          }
        },
        "required": ["path", "content"]
      }
    },
    {
      "name": "run_wordpress_command",
      "description": "Execute a WordPress command (create post, sync Treweler, etc.)",
      "parameters": {
        "type": "object",
        "properties": {
          "name": {
            "type": "string",
            "description": "Command name (write_post, treweler_sync, route_describe, etc.)"
          },
          "payload": {
            "type": "object",
            "description": "Command arguments and data"
          }
        },
        "required": ["name"]
      }
    }
  ]
}
```

### Step 3: Set Authentication

In the Codex extension settings, configure:

- **Authentication Type**: Bearer Token
- **Token**: Your Project Token from WordPress settings
- **Header Name**: `Authorization` (or use `x-openmtb-token`)

Or use query parameter:
- Add `?omtb_token=YOUR_PROJECT_TOKEN` to all requests

## Using Codex Extension

Once configured, you can ask Codex to:

### 1. Read Plugin Files
```
"Read the helpers.php file from the OpenMTB plugin"
```

Codex will call: `GET /wp-json/openmtb/v1/file?path=includes/helpers.php`

### 2. Update Plugin Files
```
"Update the write-post.php command to add featured image support"
```

Codex will:
1. Read the current file
2. Modify it
3. Write it back via `POST /wp-json/openmtb/v1/file`

### 3. Execute Commands
```
"Create a WordPress post about mammoth storms"
```

Codex will call: `POST /wp-json/openmtb/v1/command/run` with:
```json
{
  "name": "write_post",
  "payload": {
    "args": {"title": "Mammoth Storms"},
    "ai_reply": "Post content..."
  }
}
```

## Troubleshooting

### Extension Not Showing Up

1. **Check if it's enabled**:
   - Settings → Extensions → Make sure Codex is toggled ON
   - Some extensions only show in specific chat types

2. **Refresh the page/app**

3. **Check if it requires a specific model**:
   - Some extensions only work with GPT-4
   - Try switching models

4. **Look in chat interface**:
   - Some extensions appear as a **tool icon** or **plugin icon** in the chat
   - Check the message input area for extension indicators

### Authentication Errors

- Verify Project Token is correct in WordPress
- Check that token is being sent in requests
- Try both Bearer header and query parameter methods

### 404 Errors

- Ensure REST API is enabled: Go to **Settings → Permalinks** and just click Save
- Verify the plugin is activated
- Check that the base URL is correct (no trailing slash)

### Extension Not Responding

- Check browser console for errors
- Verify the extension has internet access
- Make sure your WordPress site is publicly accessible (not behind a firewall)

## Alternative: Manual Configuration

If the Codex extension doesn't have a UI, you might need to:

1. **Edit extension config file** (if accessible)
2. **Use OpenAI Projects** instead (more control)
3. **Create a Custom GPT** with Actions pointing to your REST API

## Quick Test

Test if Codex can connect:

1. Ask Codex: "Can you read the openmtb-assistant.php file?"
2. It should make a GET request to your WordPress site
3. If successful, you'll see the file content
4. If it fails, check the error message

## Next Steps

Once Codex is connected:

1. **Give it context** about your plugin structure
2. **Ask it to make improvements** to specific files
3. **Have it create new commands** or features
4. **Use it to debug** issues in your code

The extension should be able to read your entire plugin codebase and make intelligent updates!








