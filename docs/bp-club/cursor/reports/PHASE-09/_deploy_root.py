# -*- coding: utf-8 -*-
"""Upload a file to WP web root (FTP_ROOT parent of wp-content)."""
from __future__ import annotations

import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve()
ROOT = next(p for p in [HERE] + list(HERE.parents) if (p / ".ftp.env").is_file())
ENV = ROOT / ".ftp.env"
IP = "185.164.72.158"


def load_env() -> dict[str, str]:
    cfg: dict[str, str] = {}
    for line in ENV.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        k, v = line.split("=", 1)
        cfg[k.strip()] = v.strip()
    return cfg


def main(local_rel: str, remote_name: str) -> int:
    cfg = load_env()
    host = cfg["FTP_HOST"]
    user = cfg["FTP_USER"]
    password = cfg["FTP_PASS"]
    ftp_root = (cfg.get("FTP_ROOT") or "").rstrip("/")
    port = cfg.get("FTP_PORT") or "21"
    # FTP_ROOT typically ends at public_html or site root already.
    local = ROOT / local_rel.replace("/", "\\")
    if not local.is_file():
        print("MISSING", local)
        return 1
    remote = f"ftp://{host}:{port}{ftp_root}/{remote_name}"
    cmd = [
        "curl",
        "-sS",
        "--ftp-create-dirs",
        "--resolve",
        f"{host}:{port}:{IP}",
        "-u",
        f"{user}:{password}",
        "-T",
        str(local),
        remote,
    ]
    r = subprocess.run(cmd, capture_output=True, text=True)
    if r.returncode == 0:
        print("OK", remote_name)
        return 0
    err = (r.stderr or r.stdout or "").replace(password, "***")
    print("FAIL", err[:300])
    return 1


if __name__ == "__main__":
    raise SystemExit(main(sys.argv[1], sys.argv[2]))
