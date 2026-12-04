#!/usr/bin/env python3
import argparse
import time
import urllib.error
import urllib.request


def fetch(url: str, retries: int = 4, delay: float = 1.8, user_agent: str = "") -> str:
    ua = user_agent or (
        "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 "
        "(KHTML, like Gecko) Chrome/158 Safari/537.36"
    )
    last = ""
    for i in range(retries):
        req = urllib.request.Request(url, headers={"User-Agent": ua})
        try:
            with urllib.request.urlopen(req, timeout=45) as r:
                text = r.read().decode("utf-8", "replace")
                if "Upstream Error" in text:
                    last = text
                else:
                    return text
        except urllib.error.HTTPError as e:
            try:
                body = e.read().decode("utf-8", "replace")
            except Exception:
                body = str(e)
            if "Upstream Error" not in body:
                return body
            last = body
        except Exception as e:
            last = str(e)
        time.sleep(delay * (i + 1))
    return last


def main() -> int:
    ap = argparse.ArgumentParser(description="Retry URL fetch when Upstream Error appears.")
    ap.add_argument("url")
    ap.add_argument("--retries", type=int, default=4)
    args = ap.parse_args()
    text = fetch(args.url, args.retries)
    print(text[:1200])
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
