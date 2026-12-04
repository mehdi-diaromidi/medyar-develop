#!/usr/bin/env python3
import argparse
import json
import secrets
import subprocess
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

from waf_retry import fetch


ROOT = Path(__file__).resolve().parents[4]


def deploy(rel_path: str) -> None:
    cmd = [
        "powershell",
        "-NoProfile",
        "-ExecutionPolicy",
        "Bypass",
        "-File",
        ".\\deploy.ps1",
        rel_path,
    ]
    subprocess.run(cmd, cwd=str(ROOT), check=True)


def make_wrapper(payload_php: str, token: str) -> str:
    return f"""<?php
require __DIR__ . '/wp-load.php';
if (!isset($_GET['k']) || $_GET['k'] !== {token!r}) {{
  status_header(403);
  header('Content-Type:text/plain; charset=utf-8');
  echo 'forbidden';
  exit;
}}
header('Content-Type: application/json; charset=utf-8');
{payload_php}
@unlink(__FILE__);
"""


def main() -> int:
    ap = argparse.ArgumentParser(description="Upload temporary PHP to server, execute, self-delete, verify 404.")
    ap.add_argument("--host", default="https://develop.medyarco.com")
    ap.add_argument("--name", default="mhc-p10-e2e.php")
    ap.add_argument("--payload-file", required=True, help="Local PHP payload body (no <?php)")
    ap.add_argument("--out", default="")
    ap.add_argument("--retries", type=int, default=4)
    ap.add_argument("--query", default="", help="Extra query string, e.g. scenario=a")
    args = ap.parse_args()

    payload = Path(args.payload_file).read_text(encoding="utf-8")
    token = secrets.token_hex(16)
    temp = ROOT / args.name
    temp.write_text(make_wrapper(payload, token), encoding="utf-8")
    try:
        deploy(args.name)
        extra = ("&" + args.query.lstrip("&?")) if args.query else ""
        run_url = f"{args.host.rstrip('/')}/{args.name}?k={urllib.parse.quote(token)}{extra}"
        text = fetch(run_url, retries=args.retries)
        if args.out:
            Path(args.out).write_text(text, encoding="utf-8")
        print(text[:500])
        # 404 check after self-delete
        try:
            urllib.request.urlopen(run_url, timeout=30)
            print("delete_check:unexpected_non_404")
        except urllib.error.HTTPError as e:
            print(f"delete_check:http_{e.code}")
    finally:
        if temp.exists():
            temp.unlink()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
