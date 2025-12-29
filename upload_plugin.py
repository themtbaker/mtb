#!/usr/bin/env python3
"""
Upload local OpenMTB Assistant plugin to FTPS server.
Keeps helper scripts out of the upload by targeting the ./openmtb-assistant folder only.
"""
import ftplib
import ssl
import os
from pathlib import Path

# Server Configuration (set via environment variables; see .env.example)
HOST = os.environ.get("FTPS_HOST")
FTP_USER = os.environ.get("FTPS_USER")  # cPanel username
PASS = os.environ.get("FTPS_PASS")
REMOTE_PATH = os.environ.get("FTPS_REMOTE_PATH", "wp-content/plugins/openmtb-assistant")
PORT = int(os.environ.get("FTPS_PORT", "21"))

# Local plugin folder (only this is uploaded)
SCRIPT_DIR = Path(__file__).resolve().parent
LOCAL_ROOT = SCRIPT_DIR / "openmtb-assistant"


def ensure_remote_dir(ftp: ftplib.FTP, remote_dir: str):
    """Ensure remote_dir exists, creating parts as needed (absolute paths)."""
    start_cwd = ftp.pwd()
    parts = remote_dir.strip("/").split("/")
    prefix = ""
    for part in parts:
        prefix += "/" + part
        try:
            ftp.cwd(prefix)
        except ftplib.error_perm:
            try:
                ftp.mkd(prefix)
            except ftplib.error_perm:
                # Directory may already exist or cannot be created
                pass
    ftp.cwd(start_cwd)


def upload_directory(ftp: ftplib.FTP, local_dir: Path, remote_dir: str):
    """Recursively upload a directory to FTPS."""
    target = "/" + remote_dir.strip("/")
    ensure_remote_dir(ftp, target)
    original_cwd = ftp.pwd()
    ftp.cwd(target)

    for entry in local_dir.iterdir():
        if entry.name.startswith("."):
            continue  # skip hidden files

        remote_path = f"{remote_dir}/{entry.name}".replace("//", "/")
        if entry.is_dir():
            upload_directory(ftp, entry, remote_path)
        else:
            with entry.open("rb") as f:
                print(f"Uploading file: {remote_path}")
                ftp.storbinary(f"STOR {entry.name}", f)

    ftp.cwd(original_cwd)


def main():
    if not LOCAL_ROOT.is_dir():
        raise SystemExit(f"Local plugin folder not found: {LOCAL_ROOT}")

    missing = [name for name, val in [("FTPS_HOST", HOST), ("FTPS_USER", FTP_USER), ("FTPS_PASS", PASS)] if not val]
    if missing:
        raise SystemExit(f"Missing required environment variables: {', '.join(missing)}")

    context = ssl.SSLContext(ssl.PROTOCOL_TLS_CLIENT)
    context.check_hostname = False
    context.verify_mode = ssl.CERT_NONE

    ftp = ftplib.FTP_TLS(context=context)
    ftp.connect(HOST, PORT, timeout=60)
    ftp.login(FTP_USER, PASS)
    ftp.prot_p()  # secure data channel
    print(f"Connected to {HOST} via FTPS. Uploading {LOCAL_ROOT} -> {REMOTE_PATH}")

    upload_directory(ftp, LOCAL_ROOT, REMOTE_PATH)

    ftp.quit()
    print("Upload complete.")


if __name__ == "__main__":
    main()
