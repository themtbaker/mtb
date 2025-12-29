## 🚨 OpenMTB Sync Protocol

These are mandatory instructions for every agent/contributor working inside this repo:

1. **Default assumption:** This workspace is already synced with the live server unless `backups/SYNC_ALERT.md` exists or a maintainer explicitly says otherwise.
2. **When asked to sync (upload/download):**
   - Run `scripts/connect.sh upload` (or `download`) from the repo root.
   - If network approval is required, ask for it rather than skipping the sync.
3. **On failure:**  
   - The script now emits a loud 🚨 message and writes `backups/SYNC_ALERT.md`.  
   - DO NOT argue with the user—acknowledge the alert, request network approval, and rerun the script.  
   - 🚨🚨🚨🚨🚨🚨🚨 IF UNSYNCED, ANNOUNCE IN ALL CAPS THAT WE ARE NOT LIVE UNTIL A SUCCESSFUL UPLOAD.
4. **On success:**  
   - The script updates `backups/sync-status.json` with the timestamp of the last sync and removes the alert file.  
   - After any local changes, default to uploading so we stay live; only skip with explicit instruction.
5. **Before claiming “not synced” or “cannot sync”:**
   - Check `backups/SYNC_ALERT.md`. If it exists, follow the instructions inside.  
   - If it does not exist, assume the repo matches production.
6. **Always mention 🚨🚨🚨🚨🚨🚨🚨 when a sync attempt fails** so the user sees the state immediately.

## Quick command (loads .env + longer timeout)
From repo root:
```bash
set -a; source .env; set +a; timeout 60s python3 upload_plugin.py
```
This preloads FTPS creds and gives the FTPS connection more time. Use this if `scripts/connect.sh upload` looks stuck or times out early.

Memorize this protocol. Each new chat must reread it so we never regress again.
