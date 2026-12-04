#!/usr/bin/env python3
import argparse
import os
import sys
from pathlib import Path

from cdp_lib import CDP


def admin_user(cdp: CDP) -> str:
    return cdp.eval("(document.querySelector('#wpadminbar .display-name')||{}).innerText||''") or ""


def switch_back(cdp: CDP, base: str) -> bool:
    href = cdp.eval(
        "(document.querySelector('a[href*=\"switch_to_olduser\"],a[href*=\"switch_back\"]')||{}).href||''"
    )
    if href:
        cdp.navigate(href, 2.0)
        return True
    cdp.navigate(base.rstrip("/") + "/wp-admin/", 1.2)
    href2 = cdp.eval(
        "(document.querySelector('a[href*=\"switch_to_olduser\"],a[href*=\"switch_back\"]')||{}).href||''"
    )
    if href2:
        cdp.navigate(href2, 2.0)
        return True
    return False


def main() -> int:
    ap = argparse.ArgumentParser(description="Switch to user, open URL, screenshot, return to admin.")
    ap.add_argument("uid", type=int)
    ap.add_argument("url")
    ap.add_argument("--base", default="https://develop.medyarco.com")
    ap.add_argument("--out", default="")
    ap.add_argument("--port", type=int, default=9533)
    ap.add_argument("--width", type=int, default=1440)
    ap.add_argument("--height", type=int, default=1000)
    args = ap.parse_args()

    cdp = CDP(port=args.port)
    try:
        before = admin_user(cdp)
        if "M.Mehdi" not in before:
            print("admin_not_active")
            return 2
        cdp.navigate(f"{args.base.rstrip('/')}/wp-admin/user-edit.php?user_id={args.uid}", 1.6)
        href = cdp.eval("(document.querySelector('a[href*=\"switch_to_user\"]')||{}).href||''") or ""
        if not href:
            print("switch_link_missing")
            return 3
        cdp.navigate(href, 2.3)
        cdp.navigate(args.url, 1.8)
        if args.out:
            out = Path(args.out)
            out.parent.mkdir(parents=True, exist_ok=True)
            cdp.screenshot(str(out), args.width, args.height, True)
        switched = cdp.eval("(document.querySelector('#wpadminbar .display-name')||{}).innerText||''") or ""
        print(f"switched:{switched}")
        switch_back(cdp, args.base)
        after = admin_user(cdp)
        if "M.Mehdi" not in after:
            print("return_failed")
            return 4
        print("ok")
        return 0
    finally:
        cdp.close()


if __name__ == "__main__":
    sys.exit(main())
