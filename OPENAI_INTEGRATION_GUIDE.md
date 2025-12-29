# OpenAI Projects/Assistants Integration Guide

This guide explains how to connect your OpenAI Project or Assistant to the OpenMTB Assistant WordPress plugin.

## Overview

The plugin exposes REST API endpoints that allow OpenAI Projects to:
- **Read/Write plugin files** - Update code remotely
- **Execute commands** - Run WordPress actions (create posts, sync Treweler data, etc.)
- **Receive webhooks** - Get file updates pushed from OpenAI

## Setup Steps

### 1. Configure WordPress Settings

Go to **WordPress Admin → Settings → OpenMTB Assistant** and set:

- **OpenAI API Key** - Used by the WordPress chat interface
- **Project Token (Bridge)** - Shared secret for OpenAI to authenticate REST API calls
- **Signing Secret (Webhooks)** - Secret for verifying OpenAI webhook signatures

### 2. Get Your WordPress REST API Base URL

Your WordPress REST API base URL is:
```
https://your-site.com/wp-json/openmtb/v1
```

### 3. Available REST Endpoints

#### Read Plugin File
```
GET /wp-json/openmtb/v1/file?path=includes/helpers.php&omtb_token=YOUR_PROJECT_TOKEN
```

**Response:**
```json
{
  "path": "includes/helpers.php",
  "content": "<?php\n..."
}
```

#### Write Plugin File
```
POST /wp-json/openmtb/v1/file
Authorization: Bearer YOUR_PROJECT_TOKEN
Content-Type: application/json

{
  "path": "includes/helpers.php",
  "content": "<?php\n// updated code..."
}
```

**Response:**
```json
{
  "ok": true,
  "path": "includes/helpers.php",
  "bytes": 1234
}
```

#### Execute Command
```
POST /wp-json/openmtb/v1/command/run
Authorization: Bearer YOUR_PROJECT_TOKEN
Content-Type: application/json

{
  "name": "write_post",
  "payload": {
    "args": {
      "title": "My Post Title"
    },
    "ai_reply": "Post content here..."
  }
}
```

**Response:**
```json
{
  "ok": true,
  "command": "write_post",
  "result": "✨ Draft created: **My Post Title** (ID: 123)"
}
```

#### Batch File Sync (Webhook)
```
POST /wp-json/openmtb/v1/sync
x-openmtb-token: YOUR_PROJECT_TOKEN
OpenAI-Signature: t=12345,v1=abcdef...
Content-Type: application/json

{
  "files": {
    "includes/helpers.php": "<?php\n// file content",
    "admin/chat-page.php": "<?php\n// another file"
  }
}
```

### 4. Available Commands

The plugin has these commands you can execute:

- **`write_post`** - Create a WordPress post
  ```json
  {
    "name": "write_post",
    "payload": {
      "args": {"title": "Post Title"},
      "ai_reply": "Post content..."
    }
  }
  ```

- **`treweler_sync`** - Sync metadata to Treweler marker
  ```json
  {
    "name": "treweler_sync",
    "payload": {
      "args": {"post_id": 123},
      "ai_reply": "{\"description\": \"...\", \"difficulty\": \"HARD\"}"
    }
  }
  ```

- **`route_describe`** - Update route description fields
  ```json
  {
    "name": "route_describe",
    "payload": {
      "args": {"post_id": 123},
      "ai_reply": "{\"description\": \"...\", \"difficulty\": \"MEDIUM\", \"distance\": \"5 mi\"}"
    }
  }
  ```

- **`seo_optimize`** - Update Yoast SEO fields
  ```json
  {
    "name": "seo_optimize",
    "payload": {
      "args": {"post_id": 123},
      "ai_reply": "{\"title\": \"SEO Title\", \"desc\": \"Meta description\"}"
    }
  }
  ```

- **`create_markers_from_gallery`** - Create Treweler markers from gallery
- **`sync_route_weather`** - Update weather/conditions metadata
- **`nextgen_tag`** - Tag NextGEN gallery images
- **`ping`** - Health check
- **`help`** - List all commands

### 5. Setting Up OpenAI Project/Assistant

#### Option A: Using OpenAI Projects (Code Interpreter)

1. Create a new OpenAI Project
2. Add a **Code Interpreter** tool
3. Give it access to make HTTP requests
4. Provide it with this context:

```python
# WordPress REST API Configuration
WORDPRESS_URL = "https://your-site.com"
REST_BASE = f"{WORDPRESS_URL}/wp-json/openmtb/v1"
PROJECT_TOKEN = "your-project-token-here"

# Helper functions
def read_file(path):
    """Read a plugin file"""
    response = requests.get(
        f"{REST_BASE}/file",
        params={"path": path, "omtb_token": PROJECT_TOKEN}
    )
    return response.json()

def write_file(path, content):
    """Write a plugin file"""
    response = requests.post(
        f"{REST_BASE}/file",
        headers={
            "Authorization": f"Bearer {PROJECT_TOKEN}",
            "Content-Type": "application/json"
        },
        json={"path": path, "content": content}
    )
    return response.json()

def run_command(name, payload=None):
    """Execute a WordPress command"""
    response = requests.post(
        f"{REST_BASE}/command/run",
        headers={
            "Authorization": f"Bearer {PROJECT_TOKEN}",
            "Content-Type": "application/json"
        },
        json={"name": name, "payload": payload or {}}
    )
    return response.json()
```

#### Option B: Using OpenAI Assistants API

1. Create an Assistant with **Function Calling** enabled
2. Define functions for:
   - `read_plugin_file(path)`
   - `write_plugin_file(path, content)`
   - `run_command(name, payload)`
3. Use the REST endpoints above as the function implementations

#### Option C: Using OpenAI Actions (Custom GPTs)

1. Create a Custom GPT
2. Add Actions with:
   - **Read File**: `GET /wp-json/openmtb/v1/file`
   - **Write File**: `POST /wp-json/openmtb/v1/file`
   - **Run Command**: `POST /wp-json/openmtb/v1/command/run`
3. Set authentication to use Bearer token with your Project Token

### 6. Webhook Setup (Optional)

If you want OpenAI to push file updates to WordPress:

1. In your OpenAI Project, configure a webhook URL:
   ```
   https://your-site.com/wp-json/openmtb/v1/sync
   ```

2. Set webhook headers:
   - `x-openmtb-token`: Your Project Token
   - `OpenAI-Signature`: (auto-generated by OpenAI)

3. Set the Signing Secret in WordPress settings to match OpenAI's webhook secret

4. Send payload format:
   ```json
   {
     "files": {
       "relative/path/file.php": "file content here"
     }
   }
   ```

## Example Use Cases

### 1. Auto-generate and publish posts
```python
# In OpenAI Project
content = generate_post_content("Mammoth storms at Mount Baker")
result = run_command("write_post", {
    "args": {"title": "Mammoth Storms Hit Mount Baker"},
    "ai_reply": content
})
```

### 2. Update Treweler route descriptions
```python
# Generate route description
description = generate_route_description(route_data)
result = run_command("route_describe", {
    "args": {"post_id": 456},
    "ai_reply": json.dumps({
        "description": description,
        "difficulty": "HARD",
        "distance": "12 mi"
    })
})
```

### 3. Sync SEO optimization
```python
seo_data = optimize_seo(post_content)
result = run_command("seo_optimize", {
    "args": {"post_id": 789},
    "ai_reply": json.dumps({
        "title": seo_data["title"],
        "desc": seo_data["description"]
    })
})
```

## Security Notes

- **Project Token**: Keep this secret! It's used to authenticate all REST API calls
- **Signing Secret**: Required for webhook signature verification
- **HTTPS**: Always use HTTPS for production sites
- **Rate Limiting**: Consider adding rate limiting if needed

## Troubleshooting

### 401 Unauthorized
- Check that Project Token is set correctly in WordPress
- Verify the token is being sent in the request (Bearer header or `omtb_token` param)

### 403 Forbidden
- Check webhook signature verification if using `/sync` endpoint
- Verify Signing Secret matches between OpenAI and WordPress

### 404 Not Found
- Ensure REST API is enabled: `Settings → Permalinks` (just save to flush)
- Check that the plugin is activated

### Command Not Found
- Verify command name matches exactly (case-sensitive)
- Check that command file exists in `includes/commands/`

## Testing

Test your integration:

```bash
# Test file read
curl "https://your-site.com/wp-json/openmtb/v1/file?path=openmtb-assistant.php&omtb_token=YOUR_TOKEN"

# Test command execution
curl -X POST "https://your-site.com/wp-json/openmtb/v1/command/run" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"name": "ping", "payload": {}}'
```

## Next Steps

1. Set up your OpenAI Project with the REST API endpoints
2. Test with simple commands like `ping`
3. Gradually add more complex workflows
4. Monitor WordPress debug logs for any issues

For more information, check the plugin's command files in `includes/commands/` to see what each command expects.








