# -*- coding: utf-8 -*-
from __future__ import annotations
import subprocess
import sys
from pathlib import Path

ROOT = next(p for p in [Path(__file__).resolve()] + list(Path(__file__).resolve().parents) if (p / ".ftp.env").is_file())
cfg = {}
for line in (ROOT / ".ftp.env").read_text(encoding="utf-8").splitlines():
    line = line.strip()
    if not line or line.startswith("#") or "=" not in line:
        continue
    k, v = line.split("=", 1)
    cfg[k.strip()] = v.strip()
host, user, password = cfg["FTP_HOST"], cfg["FTP_USER"], cfg["FTP_PASS"]
ftp_root = (cfg.get("FTP_ROOT") or "").rstrip("/")
port = cfg.get("FTP_PORT") or "21"
name = sys.argv[1]
# curl -Q 'DELE path'
remote_path = f"{ftp_root}/{name}".replace("//", "/")
cmd = [
    "curl", "-sS", "--resolve", f"{host}:{port}:185.164.72.158",
    "-u", f"{user}:{password}",
    f"ftp://{host}:{port}/",
    "-Q", f"DELE {remote_path}",
]
r = subprocess.run(cmd, capture_output=True, text=True)
print("exit", r.returncode)
print((r.stderr or r.stdout or "").replace(password, "***")[:400])
