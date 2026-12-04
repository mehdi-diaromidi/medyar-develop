# -*- coding: utf-8 -*-
import base64, json, os, time, urllib.request
from websocket import create_connection
from PIL import Image

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-08"
MOCK = r"c:\Projects\medyar-develop\docs\bp-club\mockups\png"
BASE = "https://develop.medyarco.com"
pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
cands = [t for t in pages if t.get("type") == "page"]
page = next((t for t in cands if "develop" in t.get("url", "")), cands[0])
ws = create_connection(page["webSocketDebuggerUrl"], timeout=90)
n = 0


def call(m, p=None):
    global n
    n += 1
    ws.send(json.dumps({"id": n, "method": m, "params": p or {}}))
    while True:
        d = json.loads(ws.recv())
        if d.get("id") == n:
            return d.get("result") or {}


def ev(e):
    r = call("Runtime.evaluate", {"expression": e, "returnByValue": True})
    return (r.get("result") or {}).get("value")


def nav(u, w=2.3):
    call("Page.navigate", {"url": u})
    time.sleep(w)


def shot(name, w=1440, h=1200, mobile=False):
    call(
        "Emulation.setDeviceMetricsOverride",
        {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": mobile},
    )
    time.sleep(0.4)
    data = base64.b64decode(
        call(
            "Page.captureScreenshot",
            {"format": "png", "fromSurface": True, "captureBeyondViewport": True},
        )["data"]
    )
    path = os.path.join(OUT, name)
    open(path, "wb").write(data)
    print("SHOT", name, len(data))
    return path


def side(mock, built, out):
    a = Image.open(os.path.join(MOCK, mock)).convert("RGB")
    b = Image.open(built).convert("RGB")
    h = max(a.height, b.height)

    def fit(im):
        if im.height == h:
            return im
        return im.resize((int(im.width * (h / im.height)), h), Image.Resampling.LANCZOS)

    a2, b2 = fit(a), fit(b)
    c = Image.new("RGB", (a2.width + b2.width + 24, h), (245, 245, 245))
    c.paste(a2, (0, 0))
    c.paste(b2, (a2.width + 24, 0))
    p = os.path.join(OUT, out)
    c.save(p)
    print("COMPARE", out)


call("Runtime.enable")
call("Page.enable")
nav(BASE + "/bp-club/?mhc_panel=patient&mhc_page=course&course=12", 2.5)
print(
    ev(
        "({hasStats:!!document.querySelector('.bp-stats'), hasFacts:!!document.querySelector('.bp-facts')})"
    )
)
p = shot("v2-P-11-1440.png", 1440, 1500)
shot("v2-P-11-375.png", 375, 1100, True)
side("p11-course-detail.png", p, "v2-compare-P-11-1440.png")
nav(BASE + "/bp-club/?mhc_panel=doctor&mhc_page=ratings", 2.3)
print(ev("(document.body.innerText||'').match(/[0-9۰-۹]+[٫.][0-9۰-۹]/)"))
p = shot("v2-D-08-1440.png", 1440, 1100)
shot("v2-D-08-375.png", 375, 900, True)
side("d08-ratings.png", p, "v2-compare-D-08-1440.png")
ws.close()
print("OK")
