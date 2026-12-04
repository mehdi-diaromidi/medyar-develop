#!/usr/bin/env python3
import argparse
import os
import sys
from pathlib import Path

from cdp_lib import CDP


def parse_env(path: Path) -> dict:
    out = {}
    for line in path.read_text(encoding="utf-8").splitlines():
        if not line or line.strip().startswith("#") or "=" not in line:
            continue
        k, v = line.split("=", 1)
        out[k.strip()] = v.strip().strip('"').strip("'")
    return out


def who(cdp: CDP) -> dict:
    return cdp.eval(
        """(() => ({
  url: location.href,
  user: (document.querySelector('#wpadminbar .display-name')||{}).innerText||'',
  login: !!document.querySelector('#loginform, input#user_login')
}))()"""
    )


def clear_wp_cookies(cdp: CDP, base_url: str) -> None:
    cks = cdp.cookies(base_url)
    for c in cks:
        name = c.get("name", "")
        if name.startswith("wordpress") or name.startswith("wp-") or "switch" in name:
            try:
                cdp.call(
                    "Network.deleteCookies",
                    {
                        "name": name,
                        "domain": c.get("domain", ""),
                        "path": c.get("path", "/"),
                    },
                )
            except Exception:
                pass


def login(cdp: CDP, env: dict) -> None:
    url = env["WP_URL"].rstrip("/") + "/" + env.get("WP_LOGIN_PATH", "medlogin/").lstrip("/")
    cdp.navigate(url, 1.5)
    cdp.eval(
        f"""(() => {{
  const u=document.querySelector('#user_login,input[name=log],input[name=username],input[type=email]');
  const p=document.querySelector('#user_pass,input[name=pwd],input[type=password]');
  if(!u||!p) return false;
  u.focus(); u.value={env["WP_USER"]!r}; u.dispatchEvent(new Event('input',{{bubbles:true}}));
  p.focus(); p.value={env["WP_PASS"]!r}; p.dispatchEvent(new Event('input',{{bubbles:true}}));
  const f=u.closest('form') || p.closest('form') || document.querySelector('form');
  if(!f) return false;
  const s=f.querySelector('[type=submit],button');
  if(s) s.click(); else f.submit();
  return true;
}})()""",
        await_promise=False,
    )
    cdp.navigate(env["WP_URL"].rstrip("/") + "/wp-admin/", 2.0)


def main() -> int:
    ap = argparse.ArgumentParser(description="Ensure CDP browser is logged in as admin.")
    ap.add_argument("--port", type=int, default=9533)
    ap.add_argument("--env", default=r"C:\Users\M.Mehdi\.mhc\develop.env")
    args = ap.parse_args()

    env_path = Path(args.env)
    if not env_path.exists():
        print("env_missing")
        return 2
    env = parse_env(env_path)
    required = ("WP_URL", "WP_LOGIN_PATH", "WP_USER", "WP_PASS")
    if any(k not in env for k in required):
        print("env_invalid")
        return 2

    cdp = CDP(port=args.port)
    try:
        cdp.navigate(env["WP_URL"].rstrip("/") + "/wp-admin/", 1.6)
        state = who(cdp)
        if (not state.get("login")) and ("M.Mehdi" in (state.get("user") or "")):
            print("ok_already")
            return 0
        clear_wp_cookies(cdp, env["WP_URL"])
        login(cdp, env)
        state2 = who(cdp)
        if (not state2.get("login")) and ("M.Mehdi" in (state2.get("user") or "")):
            print("ok_login")
            return 0
        print("login_failed")
        return 1
    finally:
        cdp.close()


if __name__ == "__main__":
    sys.exit(main())
