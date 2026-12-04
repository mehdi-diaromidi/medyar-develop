#!/usr/bin/env python3
import base64
import json
import time
import urllib.request
from typing import Any, Dict, List

from websocket import create_connection


class CDP:
    def __init__(self, port: int = 9533, pick_develop: bool = True):
        self.port = port
        self.ws = None
        self._id = 0
        pages = json.loads(
            urllib.request.urlopen(f"http://127.0.0.1:{port}/json/list", timeout=20).read()
        )
        candidates = [p for p in pages if p.get("type") == "page"]
        if pick_develop:
            candidates = [p for p in candidates if "develop.medyarco.com" in (p.get("url") or "")] or candidates
        if not candidates:
            raise RuntimeError("No page target found on CDP")
        self.target = candidates[-1]
        self.ws = create_connection(self.target["webSocketDebuggerUrl"], timeout=180)
        self.call("Runtime.enable")
        self.call("Page.enable")
        self.call("Network.enable")
        self.call("Log.enable")

    def close(self) -> None:
        if self.ws:
            self.ws.close()
            self.ws = None

    def call(self, method: str, params: Dict[str, Any] | None = None) -> Dict[str, Any]:
        self._id += 1
        self.ws.send(json.dumps({"id": self._id, "method": method, "params": params or {}}))
        while True:
            data = json.loads(self.ws.recv())
            if data.get("id") == self._id:
                if "error" in data:
                    raise RuntimeError(f"{method}: {data['error']}")
                return data.get("result") or {}

    def eval(self, expr: str, await_promise: bool = False) -> Any:
        result = self.call(
            "Runtime.evaluate",
            {"expression": expr, "returnByValue": True, "awaitPromise": await_promise},
        )
        if result.get("exceptionDetails"):
            return {"_ex": str(result["exceptionDetails"])[:500]}
        return (result.get("result") or {}).get("value")

    def navigate(self, url: str, wait_sec: float = 1.8) -> None:
        self.call("Page.navigate", {"url": url})
        deadline = time.time() + 25
        while time.time() < deadline:
            state = self.eval("document.readyState")
            if state in ("interactive", "complete"):
                break
            time.sleep(0.2)
        time.sleep(wait_sec)

    def screenshot(self, out_path: str, width: int = 1440, height: int = 1000, full: bool = True) -> None:
        self.call(
            "Emulation.setDeviceMetricsOverride",
            {"width": width, "height": height, "deviceScaleFactor": 1, "mobile": width <= 500},
        )
        params: Dict[str, Any] = {"format": "png", "fromSurface": True}
        if full:
            params["captureBeyondViewport"] = True
        blob = base64.b64decode(self.call("Page.captureScreenshot", params)["data"])
        with open(out_path, "wb") as f:
            f.write(blob)

    def cookies(self, base_url: str) -> List[Dict[str, Any]]:
        return self.call("Network.getCookies", {"urls": [base_url]}).get("cookies") or []
