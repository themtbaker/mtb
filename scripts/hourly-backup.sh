#!/usr/bin/env bash
# Hourly backup helper.
# While running, it will pull the latest from the server (download) and then
# create a timestamped tarball of openmtb-assistant into backups/.
# Stop with Ctrl+C when you finish your session.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKUP_DIR="$ROOT/backups"
mkdir -p "$BACKUP_DIR"

log() { printf "[%s] %s\n" "$(date -u +"%Y-%m-%dT%H:%M:%SZ")" "$*"; }

while true; do
  TS="$(date -u +"%Y%m%d-%H%M%S")"
  log "Starting hourly backup loop at $TS"
  if "$ROOT/scripts/connect.sh" download; then
    ARCHIVE="$BACKUP_DIR/hourly-$TS.tar.gz"
    log "Creating archive $ARCHIVE"
    tar -czf "$ARCHIVE" -C "$ROOT" openmtb-assistant
    log "Backup complete -> $ARCHIVE"
  else
    log "Download failed; skipping archive this round"
  fi
  sleep 3600
done
