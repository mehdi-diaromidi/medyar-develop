#!/usr/bin/env python3
import argparse
import json
import subprocess
import tempfile
from pathlib import Path

from cdp_lib import CDP


def cdp_errors(port: int) -> dict:
    cdp = CDP(port=port)
    try:
        # Snapshot recent browser console errors directly from page context.
        logs = cdp.eval(
            """(() => {
  const errs = [];
  const p = performance.getEntriesByType('resource')
    .filter(e => /mhc|bp-club|medyar-health-clubs/i.test(e.name) && e.transferSize===0 && e.decodedBodySize===0)
    .map(e => e.name);
  return {resourceLikelyFailed: p};
})()"""
        )
        return {"cdp": logs}
    finally:
        cdp.close()


def debug_log_via_srv(host: str, root: Path) -> str:
    payload = """$f = WP_CONTENT_DIR . '/debug.log';
$tail = '';
if (is_file($f)) {
  $data = file_get_contents($f);
  if ($data !== false) { $tail = substr($data, -8000); }
}
echo wp_json_encode(array('debug_tail' => $tail), JSON_UNESCAPED_UNICODE);"""
    with tempfile.NamedTemporaryFile("w", delete=False, suffix=".php", encoding="utf-8") as tf:
        tf.write(payload)
        payload_path = tf.name
    out_path = root / "docs" / "bp-club" / "cursor" / "reports" / "PHASE-10" / "_debug_log_tail.json"
    cmd = [
        "python",
        str(root / "docs" / "bp-club" / "cursor" / "tools" / "srv.py"),
        "--host",
        host,
        "--payload-file",
        payload_path,
        "--out",
        str(out_path),
    ]
    subprocess.run(cmd, cwd=str(root), check=True)
    return out_path.read_text(encoding="utf-8")


def main() -> int:
    ap = argparse.ArgumentParser(description="Collect JS and debug.log errors.")
    ap.add_argument("--host", default="https://develop.medyarco.com")
    ap.add_argument("--port", type=int, default=9533)
    args = ap.parse_args()
    root = Path(__file__).resolve().parents[4]
    out = {"js": cdp_errors(args.port)}
    try:
        out["debug"] = json.loads(debug_log_via_srv(args.host, root))
    except Exception as e:
        out["debug"] = {"error": str(e)}
    report_path = root / "docs" / "bp-club" / "cursor" / "reports" / "PHASE-10" / "errors-v3.json"
    report_path.write_text(json.dumps(out, ensure_ascii=False, indent=2), encoding="utf-8")
    print(str(report_path))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
