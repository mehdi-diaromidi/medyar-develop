# Renders build/*.html to png/*.png at 1440px wide, full page height (two passes with headless Chrome).
# Usage: python -I render.py [name-prefix ...]
import glob, os, re, subprocess, sys

HERE = os.path.dirname(os.path.abspath(__file__))
BUILD, PNG = os.path.join(HERE, 'build'), os.path.join(HERE, 'png')
os.makedirs(PNG, exist_ok=True)
CHROME = r'C:\Program Files\Google\Chrome\Application\chrome.exe'
W = 1440
PROBE = '<script>addEventListener("load",function(){document.fonts.ready.then(function(){document.title="H="+document.documentElement.scrollHeight})})</script>'

only = sys.argv[1:]
for src in sorted(glob.glob(os.path.join(BUILD, '*.html'))):
    name = os.path.splitext(os.path.basename(src))[0]
    if only and not any(name.startswith(o) for o in only):
        continue
    html = open(src, encoding='utf-8').read()
    probe = src.replace('.html', '.probe.html')
    open(probe, 'w', encoding='utf-8').write(html.replace('</body>', PROBE + '</body>'))
    url = 'file:///' + probe.replace('\\', '/')
    dom = subprocess.run([CHROME, '--headless=new', '--disable-gpu', '--hide-scrollbars', '--window-size=%d,1000' % W,
                          '--virtual-time-budget=4000', '--dump-dom', url], capture_output=True, text=True, encoding='utf-8').stdout
    os.remove(probe)
    m = re.search(r'H=(\d+)', dom)
    h = int(m.group(1)) + 24 if m else 2400
    out = os.path.join(PNG, name + '.png')
    subprocess.run([CHROME, '--headless=new', '--disable-gpu', '--hide-scrollbars', '--window-size=%d,%d' % (W, h),
                    '--virtual-time-budget=4000', '--screenshot=' + out, 'file:///' + src.replace('\\', '/')], capture_output=True)
    print(name, h)
