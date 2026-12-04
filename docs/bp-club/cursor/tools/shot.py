#!/usr/bin/env python3
import argparse
import hashlib
import re
import sys
from pathlib import Path

from cdp_lib import CDP

PAGE_SELECTORS = {
    "P-04": "[data-mhc-pay-btn], [data-mhc-pay-test], .mns-invd__paybtn",
    "P-06": "[data-mhc-schedule-submit], [data-mhc-start-hour], [data-mhc-schedule-err]",
    "P-07": "[data-mhc-slots-table], [data-mhc-record-card]",
    "P-08": "[data-mhc-start-phase2], .bp-now-card--ok, .bp-card .bp-now",
    "P-09": "[data-mhc-rx-sheet], .bp-rx-sheet, [data-mhc-rx-print]",
    "P-11": "[data-mhc-rate-submit], .bp-rating-cards, .bp-course-closed .bp-stars",
    "D-05": "[data-mhc-decision-submit], [data-mhc-decision-card]",
    "D-06": "[data-mhc-rx-submit], [data-mhc-rx-form]",
}

CODE_RE = re.compile(r"\b([PD]-\d{2})\b")


def file_md5(path: Path) -> str:
    h = hashlib.md5()
    with path.open("rb") as f:
        for chunk in iter(lambda: f.read(1024 * 64), b""):
            h.update(chunk)
    return h.hexdigest()


def extract_code(path: Path) -> str:
    m = CODE_RE.search(path.name)
    return m.group(1) if m else ""


def main() -> int:
    ap = argparse.ArgumentParser(description="Take screenshot only if page-specific selector exists.")
    ap.add_argument("--page", required=True, help="Page code, e.g. P-07")
    ap.add_argument("--url", required=True)
    ap.add_argument("--out", required=True)
    ap.add_argument("--width", type=int, default=1440)
    ap.add_argument("--height", type=int, default=1000)
    ap.add_argument("--port", type=int, default=9533)
    args = ap.parse_args()

    selector = PAGE_SELECTORS.get(args.page)
    if not selector:
        print(f"unknown_page:{args.page}")
        return 2

    cdp = CDP(port=args.port)
    try:
        cdp.navigate(args.url, 1.8)
        ok = cdp.eval(f"!!document.querySelector({selector!r})")
        if not ok:
            print(f"selector_missing:{args.page}")
            return 3
        out = Path(args.out)
        out.parent.mkdir(parents=True, exist_ok=True)
        cdp.screenshot(str(out), width=args.width, height=args.height, full=True)
        current_code = args.page.strip().upper()
        current_hash = file_md5(out)
        # Guard against accidentally capturing the same screen for different page codes.
        for peer in out.parent.glob("*.png"):
            if peer.resolve() == out.resolve():
                continue
            if peer.name.startswith("_invalid_"):
                continue
            peer_code = extract_code(peer).upper()
            if not peer_code or peer_code == current_code:
                continue
            if file_md5(peer) == current_hash:
                print(f"duplicate_shot:{current_code}=same_as:{peer.name}")
                return 4
        print("ok")
        return 0
    finally:
        cdp.close()


if __name__ == "__main__":
    sys.exit(main())
