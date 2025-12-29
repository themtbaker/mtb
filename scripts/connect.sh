#!/usr/bin/env bash
# Convenience wrapper to sync the plugin via FTPS/SFTP using .env variables.
# Usage:
#   scripts/connect.sh          # upload local -> server
#   scripts/connect.sh upload   # upload (default)
#   scripts/connect.sh download # download server -> local

set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
STATUS_FILE="$ROOT/backups/sync-status.json"
ALERT_FILE="$ROOT/backups/SYNC_ALERT.md"
mkdir -p "$ROOT/backups"

log_success() {
  local mode="$1"
  local stamp
  stamp="$(date -u +"%Y-%m-%dT%H:%M:%SZ")"
  cat > "$STATUS_FILE" <<JSON
{
  "mode": "$mode",
  "timestamp": "$stamp"
}
JSON
  rm -f "$ALERT_FILE"
  echo "Sync ($mode) succeeded at $stamp"
}

log_failure() {
  local mode="$1"
  local reason="$2"
  cat > "$ALERT_FILE" <<EOF
🚨🚨🚨🚨🚨🚨🚨
SYNC FAILURE DETECTED
Mode: $mode
Reason: $reason
Review SYNC_PROTOCOL.md immediately and request network approval to rerun scripts/connect.sh.
🚨🚨🚨🚨🚨🚨🚨
EOF
  printf '🚨🚨🚨 Sync %s failed: %s 🚨🚨🚨\n' "$mode" "$reason" >&2
}

# Load env vars if present (FTPS_HOST, FTPS_USER, FTPS_PASS, etc.)
if [[ -f "$ROOT/.env" ]]; then
  set -a
  # shellcheck source=/dev/null
  source "$ROOT/.env"
  set +a
fi

mode="${1:-upload}"
case "$mode" in
  upload)
    if (cd "$ROOT" && python3 upload_plugin.py); then
      log_success "upload"
    else
      log_failure "upload" "upload_plugin.py exited with error"
      exit 1
    fi
    ;;
  download)
    if (cd "$ROOT" && python3 download_plugin.py); then
      log_success "download"
    else
      log_failure "download" "download_plugin.py exited with error"
      exit 1
    fi
    ;;
  *)
    log_failure "$mode" "unknown mode (use upload or download)"
    exit 1
    ;;
esac
