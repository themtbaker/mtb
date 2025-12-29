#!/usr/bin/env python3
"""
Download OpenMTB Assistant plugin from SFTP/FTPS server
"""
import paramiko
import ftplib
import ssl
import os
from pathlib import Path

# Server Configuration (set via environment variables; see .env.example)
HOST = os.environ.get("FTPS_HOST")
SFTP_USER = os.environ.get("SFTP_USER")  # For SFTP
FTP_USER = os.environ.get("FTPS_USER")  # For FTP/FTPS (cPanel format)
PASS = os.environ.get("FTPS_PASS")
REMOTE_PATH = os.environ.get("FTPS_REMOTE_PATH", "wp-content/plugins/openmtb-assistant")
SFTP_PORT = int(os.environ.get("SFTP_PORT", "22"))
FTPS_PORT = int(os.environ.get("FTPS_PORT", "21"))

# Default download target is the local plugin folder you sync to the server, kept
# separate from helper scripts/files in the repo root. Override with env var OPENMTB_SYNC_TARGET if desired.
SCRIPT_DIR = Path(__file__).resolve().parent
LOCAL_PATH = Path(os.environ.get("OPENMTB_SYNC_TARGET", SCRIPT_DIR / "openmtb-assistant")).expanduser()

def download_directory_ftps(ftp, remote_dir, local_dir):
    """Recursively download directory from FTPS"""
    os.makedirs(local_dir, exist_ok=True)
    
    # Save current directory
    original_dir = ftp.pwd()
    
    try:
        ftp.cwd(remote_dir)
    except ftplib.error_perm as e:
        print(f"Error: Cannot access {remote_dir}: {e}")
        ftp.cwd(original_dir)
        return
    
    items = []
    try:
        ftp.retrlines('LIST', items.append)
    except:
        items = ftp.nlst()
    
    for item in items:
        # Parse LIST output
        if isinstance(item, str):
            parts = item.split()
            if len(parts) < 9:
                filename = item
            else:
                # Check if first char is 'd' for directory
                is_dir = parts[0].startswith('d')
                filename = ' '.join(parts[8:])
        else:
            filename = item
            is_dir = False
        
        if filename in ['.', '..']:
            continue
        
        local_path = os.path.join(local_dir, filename)
        
        try:
            # Check if it's a directory from LIST output
            if is_dir or (isinstance(item, str) and len(parts) >= 1 and parts[0].startswith('d')):
                # It's a directory - use relative path from current directory
                print(f"Downloading directory: {filename}")
                download_directory_ftps(ftp, filename, local_path)
            else:
                # It's a file
                print(f"Downloading file: {filename}")
                with open(local_path, 'wb') as f:
                    ftp.retrbinary(f'RETR {filename}', f.write)
        except Exception as e:
            print(f"Error downloading {filename}: {e}")
    
    # Restore original directory
    ftp.cwd(original_dir)

def download_directory_sftp(sftp, remote_dir, local_dir):
    """Recursively download directory from SFTP"""
    os.makedirs(local_dir, exist_ok=True)
    
    try:
        items = sftp.listdir_attr(remote_dir)
    except Exception as e:
        print(f"Error: Cannot access {remote_dir}: {e}")
        return
    
    for item in items:
        filename = item.filename
        
        if filename in ['.', '..']:
            continue
        
        remote_path = f"{remote_dir}/{filename}".replace("//", "/")
        local_path = os.path.join(local_dir, filename)
        
        try:
            # Check if it's a directory (S_ISDIR)
            if item.st_mode & 0o040000:
                # It's a directory
                print(f"Downloading directory: {filename}")
                download_directory_sftp(sftp, remote_path, local_path)
            else:
                # It's a file
                print(f"Downloading file: {filename}")
                sftp.get(remote_path, local_path)
        except Exception as e:
            print(f"Error downloading {filename}: {e}")

def main():
    missing = [name for name, val in [("FTPS_HOST", HOST), ("FTPS_USER", FTP_USER), ("FTPS_PASS", PASS)] if not val]
    if missing:
        raise SystemExit(f"Missing required environment variables: {', '.join(missing)}")

    # Try SFTP first (port 22)
    print(f"Trying SFTP connection to {HOST}...")
    try:
        ssh = paramiko.SSHClient()
        ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
        if not SFTP_USER:
            raise ValueError("SFTP_USER not set")
        ssh.connect(hostname=HOST, username=SFTP_USER, password=PASS, port=SFTP_PORT, timeout=10)
        sftp = ssh.open_sftp()
        print("Connected via SFTP!")
        print(f"Downloading from {REMOTE_PATH} to {LOCAL_PATH}...")
        download_directory_sftp(sftp, REMOTE_PATH, LOCAL_PATH)
        sftp.close()
        ssh.close()
        print("Download complete!")
        return
    except Exception as e:
        print(f"SFTP failed: {e}")
        print("Trying FTPS (FTP over TLS)...")
    
    # Try FTPS (FTP over TLS) - more common for cPanel
    try:
        # Create SSL context
        context = ssl.SSLContext(ssl.PROTOCOL_TLS_CLIENT)
        context.check_hostname = False
        context.verify_mode = ssl.CERT_NONE
        
        # Connect with FTPS
        ftp = ftplib.FTP_TLS(context=context)
        ftp.connect(HOST, FTPS_PORT, timeout=10)
        ftp.login(FTP_USER, PASS)
        ftp.prot_p()  # Set secure data connection
        print("Connected via FTPS!")
        
        print(f"Downloading from {REMOTE_PATH} to {LOCAL_PATH}...")
        download_directory_ftps(ftp, REMOTE_PATH, LOCAL_PATH)
        
        ftp.quit()
        print("Download complete!")
    except Exception as e:
        print(f"FTPS also failed: {e}")
        print("\nTrying regular FTP (non-encrypted)...")
        
        # Last resort: try regular FTP
        try:
            ftp = ftplib.FTP()
            ftp.connect(HOST, FTPS_PORT, timeout=10)
            ftp.login(FTP_USER, PASS)
            print("Connected via FTP!")
            
            print(f"Downloading from {REMOTE_PATH} to {LOCAL_PATH}...")
            download_directory_ftps(ftp, REMOTE_PATH, LOCAL_PATH)
            
            ftp.quit()
            print("Download complete!")
        except Exception as e:
            print(f"All connection methods failed: {e}")
            import traceback
            traceback.print_exc()

if __name__ == "__main__":
    main()
