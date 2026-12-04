# -*- coding: utf-8 -*-
"""Deploy MHC files via curl --resolve (DNS bypass). Does not print secrets."""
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


def main(files: list[str]) -> int:
    cfg = load_env()
    host = cfg["FTP_HOST"]
    user = cfg["FTP_USER"]
    password = cfg["FTP_PASS"]
    ftp_root = (cfg.get("FTP_ROOT") or "").rstrip("/")
    port = cfg.get("FTP_PORT") or "21"
    ok = 0
    fail = 0
    for rel in files:
        rel = rel.replace("\\", "/").lstrip("./")
        local = ROOT / rel.replace("/", "\\")
        if not local.is_file():
            print("MISSING", rel)
            fail += 1
            continue
        remote = f"ftp://{host}:{port}{ftp_root}/{rel}"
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
            print("OK", rel)
            ok += 1
        else:
            err = (r.stderr or r.stdout or "").strip()
            # scrub password if echoed
            err = err.replace(password, "***")
            print("FAIL", rel, err[:200])
            fail += 1
    print(f"done ok={ok} fail={fail}")
    return 0 if fail == 0 else 1


if __name__ == "__main__":
    raise SystemExit(main(sys.argv[1:]))
