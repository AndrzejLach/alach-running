#!/usr/bin/env python3
"""Allsky test feed: send camera frames from this Mac to alach.pl/allsky/, the way the roof Pi will.

Every INTERVAL seconds it takes the newest image in WATCH_DIR (where ASICap saves its frames), makes a
JPEG at most 1500 px wide, and uploads it over FTP with TLS as live/image.jpg, then live/status.json with
the time. The page at alach.pl/allsky/ reloads both. When no new frame has arrived, nothing is sent, and
after 10 minutes the page says the camera is offline, exactly as it will for the real station.

Only the Python that ships with macOS is needed (plus the built-in `sips` for resizing). The FTP password
is read from the macOS Keychain, never from this file. One-time setup:

    security add-generic-password -s alach-allsky-ftp -a FTP_USER -w
    (it asks for the password; FTP_USER is the account's user name)

Then fill in FTP_HOST and FTP_USER below (or pass --host and --user) and run:

    python3 allsky_upload.py --watch ~/ASICAP            # newest frame every 60 s
    python3 allsky_upload.py --image test.png --once     # one picture, one upload
    python3 allsky_upload.py --watch ~/ASICAP --dry-run  # everything except the upload
    python3 allsky_upload.py --watch ~/ASICAP --local    # no FTP: the page runs on this Mac,
                                                         # at http://localhost:8080 (index.html beside this script)

Stop it with Ctrl+C.
"""
from __future__ import annotations

import argparse
import ftplib
import io
import json
import os
import platform
import shutil
import ssl
import subprocess
import sys
import tempfile
import threading
import time
import webbrowser
from datetime import datetime, timezone
from pathlib import Path

# --- settings -------------------------------------------------------------------------------------------
FTP_HOST = ""          # the FTP server name from the cyber_Folks panel
FTP_USER = ""          # best: an account that can reach only the allsky/live folder
REMOTE_DIR = "."       # "." for such an account; otherwise the path to .../public_html/alach/allsky/live
INTERVAL = 60          # seconds between uploads
MAX_WIDTH = 1500       # pixels
JPEG_QUALITY = 80
KEYCHAIN_SERVICE = "alach-allsky-ftp"
IMAGE_TYPES = {".png", ".jpg", ".jpeg", ".tif", ".tiff", ".bmp"}
# ---------------------------------------------------------------------------------------------------------


def log(msg: str) -> None:
    print(time.strftime("%H:%M:%S"), msg, flush=True)


def password(user: str) -> str:
    """The FTP password: from the Keychain on a Mac, else from ALLSKY_FTP_PASSWORD (for testing elsewhere)."""
    if os.environ.get("ALLSKY_FTP_PASSWORD"):
        return os.environ["ALLSKY_FTP_PASSWORD"]
    if platform.system() != "Darwin":
        sys.exit("No password: set ALLSKY_FTP_PASSWORD (this is not a Mac, so there is no Keychain).")
    r = subprocess.run(["security", "find-generic-password", "-s", KEYCHAIN_SERVICE, "-a", user, "-w"],
                       capture_output=True, text=True)
    if r.returncode != 0:
        sys.exit(f"No Keychain entry for {user}. Add it once with:\n"
                 f"  security add-generic-password -s {KEYCHAIN_SERVICE} -a {user} -w")
    return r.stdout.strip()


def newest_frame(folder: Path) -> Path | None:
    """The most recently written image anywhere under folder (ASICap makes a sub-folder per session)."""
    best, best_t = None, 0.0
    for p in folder.rglob("*"):
        if p.suffix.lower() in IMAGE_TYPES and p.is_file() and not p.name.startswith("."):
            t = p.stat().st_mtime
            if t > best_t:
                best, best_t = p, t
    return best


def make_jpeg(src: Path) -> bytes:
    """A JPEG of src, at most MAX_WIDTH wide. Uses macOS sips; elsewhere Pillow if present, else the file as is."""
    if shutil.which("sips"):
        with tempfile.TemporaryDirectory() as d:
            out = Path(d) / "image.jpg"
            r = subprocess.run(["sips", "-s", "format", "jpeg", "-s", "formatOptions", str(JPEG_QUALITY),
                                "-Z", str(MAX_WIDTH), str(src), "--out", str(out)], capture_output=True, text=True)
            if r.returncode != 0 or not out.exists():
                raise RuntimeError(f"sips could not convert {src.name}: {r.stderr.strip()[:200]}")
            return out.read_bytes()
    try:
        from PIL import Image
    except ImportError:
        return src.read_bytes()
    im = Image.open(src)
    im = im.convert("L") if im.mode in ("I;16", "I", "F") else im.convert("RGB") if im.mode not in ("L", "RGB") else im
    im.thumbnail((MAX_WIDTH, MAX_WIDTH))
    buf = io.BytesIO()
    im.save(buf, "JPEG", quality=JPEG_QUALITY)
    return buf.getvalue()


def upload(host: str, port: int, user: str, pw: str, files: list[tuple[str, bytes]], insecure: bool = False) -> None:
    """Send each (name, data) to REMOTE_DIR: first as name.part, then renamed, so the page never sees half a file."""
    ctx = ssl.create_default_context()
    if insecure:  # only for the local test server, which has a self-signed certificate
        ctx.check_hostname = False
        ctx.verify_mode = ssl.CERT_NONE
    with ftplib.FTP_TLS(context=ctx, timeout=30) as ftp:
        ftp.connect(host, port)
        ftp.login(user, pw)
        ftp.prot_p()
        if REMOTE_DIR not in ("", "."):
            try:
                ftp.cwd(REMOTE_DIR)
            except ftplib.error_perm:  # first run: make the folder, one level at a time
                for part in REMOTE_DIR.strip("/").split("/"):
                    try:
                        ftp.cwd(part)
                    except ftplib.error_perm:
                        ftp.mkd(part)
                        ftp.cwd(part)
        for name, data in files:
            tmp = name + ".part"
            ftp.storbinary(f"STOR {tmp}", io.BytesIO(data))
            try:
                ftp.delete(name)
            except ftplib.error_perm:
                pass
            ftp.rename(tmp, name)


def serve_here(folder: Path, port: int) -> None:
    """Serve folder at http://localhost:port, for this Mac only, never cached, quietly."""
    from functools import partial
    from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer

    class Quiet(SimpleHTTPRequestHandler):
        def end_headers(self):
            self.send_header("Cache-Control", "no-store")
            super().end_headers()

        def log_message(self, *args):
            pass

    httpd = ThreadingHTTPServer(("127.0.0.1", port), partial(Quiet, directory=str(folder)))
    threading.Thread(target=httpd.serve_forever, daemon=True).start()


def save_local(live: Path, files: list[tuple[str, bytes]]) -> None:
    """Write each file whole (a temporary name, then a rename), so the page never reads half a file."""
    live.mkdir(parents=True, exist_ok=True)
    for name, data in files:
        tmp = live / (name + ".part")
        tmp.write_bytes(data)
        os.replace(tmp, live / name)


def main() -> int:
    global REMOTE_DIR, INTERVAL
    ap = argparse.ArgumentParser(description="Send camera frames from this Mac to alach.pl/allsky/.")
    src = ap.add_mutually_exclusive_group(required=True)
    src.add_argument("--watch", type=Path, help="folder where ASICap saves frames")
    src.add_argument("--image", type=Path, help="send this one picture (again every interval)")
    ap.add_argument("--host", default=FTP_HOST)
    ap.add_argument("--user", default=FTP_USER)
    ap.add_argument("--remote-dir", default=REMOTE_DIR)
    ap.add_argument("--port", type=int, default=21)
    ap.add_argument("--interval", type=int, default=INTERVAL)
    ap.add_argument("--once", action="store_true", help="upload once and stop")
    ap.add_argument("--dry-run", action="store_true", help="do everything except connect")
    ap.add_argument("--local", action="store_true",
                    help="no upload: write live/ beside this script and show the page at http://localhost:8080")
    ap.add_argument("--http-port", type=int, default=8080, help=argparse.SUPPRESS)
    ap.add_argument("--insecure", action="store_true", help=argparse.SUPPRESS)
    a = ap.parse_args()
    REMOTE_DIR, INTERVAL = a.remote_dir, max(10, a.interval)

    here = Path(__file__).resolve().parent
    if a.local:
        if not (here / "index.html").exists():
            sys.exit(f"--local needs the allsky page (index.html) in {here}.")
        serve_here(here, a.http_port)
        url = f"http://localhost:{a.http_port}/"
        log(f"Page: {url}")
        webbrowser.open(url)
    elif not a.dry_run and not (a.host and a.user):
        sys.exit("Set FTP_HOST and FTP_USER at the top of this script, or pass --host and --user.")
    pw = "" if a.dry_run or a.local else password(a.user)

    folder = a.watch.expanduser() if a.watch else None
    if folder and not folder.is_dir():
        sys.exit(f"No such folder: {folder}")
    last_sent: tuple[str, float] | None = None
    log(f"Sending {'the newest frame in ' + str(folder) if folder else a.image} every {INTERVAL} s"
        f"{' (dry run)' if a.dry_run else ' to this Mac' if a.local else ' to ' + a.host}. Ctrl+C stops.")
    while True:
        started = time.time()
        try:
            frame = newest_frame(folder) if folder else a.image.expanduser()
            if frame is None or not frame.exists():
                log("No frame yet: save one from ASICap into the folder.")
            else:
                key = (str(frame), frame.stat().st_mtime)
                if folder and key == last_sent:
                    log(f"No new frame since {frame.name}; nothing sent (the page goes offline after 10 min).")
                else:
                    jpg = make_jpeg(frame)
                    status = {"time": datetime.now(timezone.utc).isoformat(timespec="seconds"),
                              "taken": datetime.fromtimestamp(frame.stat().st_mtime, timezone.utc).isoformat(timespec="seconds"),
                              "source": "test", "camera": "ZWO ASI178MM", "file": frame.name, "bytes": len(jpg)}
                    files = [("image.jpg", jpg), ("status.json", json.dumps(status).encode())]
                    if a.local:
                        save_local(here / "live", files)
                        log(f"Shown {frame.name}, {len(jpg) // 1024} KB")
                    elif a.dry_run:
                        Path("image.jpg").write_bytes(jpg)
                        log(f"Dry run: {frame.name} -> image.jpg here, {len(jpg) // 1024} KB")
                    else:
                        upload(a.host, a.port, a.user, pw, files, a.insecure)
                        log(f"Sent {frame.name}, {len(jpg) // 1024} KB")
                    last_sent = key
        except ftplib.all_errors + (RuntimeError, OSError) as e:  # keep going: the next round tries again
            log(f"Upload failed, will retry: {e}")
        if a.once:
            return 0
        time.sleep(max(1, INTERVAL - (time.time() - started)))


if __name__ == "__main__":
    try:
        sys.exit(main())
    except KeyboardInterrupt:
        print()
        log("Stopped.")
