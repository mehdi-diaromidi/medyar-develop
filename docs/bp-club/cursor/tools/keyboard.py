#!/usr/bin/env python3
"""Tab through a page and record focus sequence (tag/role/label/outline)."""
from __future__ import annotations

import argparse
import json
import sys
import time
from pathlib import Path

from cdp_lib import CDP


FOCUS_SCRIPT = r"""
(() => {
  const el = document.activeElement;
  if (!el || el === document.body) {
    return {tag:'BODY', role:'', label:'', outline:'', visible:true, id:'', className:''};
  }
  const cs = getComputedStyle(el);
  const label = (
    el.getAttribute('aria-label')
    || el.getAttribute('title')
    || (el.labels && el.labels[0] && el.labels[0].innerText)
    || el.getAttribute('placeholder')
    || el.innerText
    || el.value
    || ''
  ).toString().trim().replace(/\s+/g,' ').slice(0,120);
  const outline = `${cs.outlineStyle} ${cs.outlineWidth} ${cs.outlineColor}`.trim();
  const rect = el.getBoundingClientRect();
  return {
    tag: el.tagName,
    role: el.getAttribute('role') || '',
    label,
    outline,
    outlineVisible: cs.outlineStyle !== 'none' && parseFloat(cs.outlineWidth||'0') > 0,
    id: el.id || '',
    className: (el.className || '').toString().slice(0,80),
    tabIndex: el.tabIndex,
    visible: !!(rect.width || rect.height) && cs.visibility !== 'hidden' && cs.display !== 'none'
  };
})()
"""


def switch_to_user(cdp: CDP, base: str, uid: int) -> None:
    cdp.navigate(f"{base.rstrip('/')}/wp-admin/user-edit.php?user_id={uid}", 1.4)
    href = cdp.eval("(document.querySelector('a[href*=\"switch_to_user\"]')||{}).href||''") or ""
    if not href:
        raise RuntimeError("switch_link_missing")
    cdp.navigate(href, 2.0)


def switch_back(cdp: CDP, base: str) -> None:
    href = cdp.eval(
        "(document.querySelector('a[href*=\"switch_to_olduser\"],a[href*=\"switch_back\"]')||{}).href||''"
    )
    if href:
        cdp.navigate(href, 1.8)
        return
    cdp.navigate(base.rstrip("/") + "/wp-admin/", 1.2)
    href2 = cdp.eval(
        "(document.querySelector('a[href*=\"switch_to_olduser\"],a[href*=\"switch_back\"]')||{}).href||''"
    )
    if href2:
        cdp.navigate(href2, 1.8)


def main() -> int:
    ap = argparse.ArgumentParser(description="Keyboard Tab sequence probe for MHC pages.")
    ap.add_argument("--uid", type=int, required=True)
    ap.add_argument("--url", required=True)
    ap.add_argument("--page", required=True, help="Page code e.g. P-07")
    ap.add_argument("--steps", type=int, default=25)
    ap.add_argument("--out", required=True)
    ap.add_argument("--base", default="https://develop.medyarco.com")
    ap.add_argument("--port", type=int, default=9533)
    args = ap.parse_args()

    cdp = CDP(port=args.port)
    try:
        admin = cdp.eval("(document.querySelector('#wpadminbar .display-name')||{}).innerText||''") or ""
        if "M.Mehdi" not in admin:
            print("admin_not_active")
            return 2
        switch_to_user(cdp, args.base, args.uid)
        cdp.navigate(args.url, 1.8)
        # Focus body so Tab starts from top.
        cdp.eval("document.body && document.body.focus && document.body.focus(); true")
        steps = []
        issues = []
        for i in range(1, args.steps + 1):
            cdp.call("Input.dispatchKeyEvent", {"type": "keyDown", "key": "Tab", "code": "Tab", "windowsVirtualKeyCode": 9})
            cdp.call("Input.dispatchKeyEvent", {"type": "keyUp", "key": "Tab", "code": "Tab", "windowsVirtualKeyCode": 9})
            time.sleep(0.12)
            info = cdp.eval(FOCUS_SCRIPT) or {}
            row = {"step": i, **info}
            steps.append(row)
            interactive = (info.get("tag") or "").upper() in {"A", "BUTTON", "INPUT", "SELECT", "TEXTAREA"} or info.get("role") in {"button", "link", "tab", "checkbox", "radio"}
            if interactive and not (info.get("label") or "").strip():
                issues.append({"step": i, "issue": "missing_label", "tag": info.get("tag"), "id": info.get("id")})
            if interactive and not info.get("outlineVisible") and (info.get("outline") or "").startswith("none"):
                # Only flag if browser reports no outline at all; some themes use box-shadow focus.
                box = cdp.eval(
                    "(()=>{const e=document.activeElement; if(!e) return ''; const s=getComputedStyle(e); return s.boxShadow||'';})()"
                )
                if not box or box == "none":
                    issues.append({"step": i, "issue": "no_visible_focus", "tag": info.get("tag"), "id": info.get("id")})

        switch_back(cdp, args.base)
        out = {
            "page": args.page,
            "url": args.url,
            "uid": args.uid,
            "steps": steps,
            "issues": issues,
        }
        Path(args.out).parent.mkdir(parents=True, exist_ok=True)
        Path(args.out).write_text(json.dumps(out, ensure_ascii=False, indent=2), encoding="utf-8")
        print(f"ok steps={len(steps)} issues={len(issues)}")
        return 0
    finally:
        cdp.close()


if __name__ == "__main__":
    sys.exit(main())
