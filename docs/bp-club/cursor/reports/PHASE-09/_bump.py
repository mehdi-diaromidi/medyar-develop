from pathlib import Path

p = Path("wp-content/plugins/medyar-health-clubs/medyar-health-clubs.php")
t = p.read_text(encoding="utf-8")
t = t.replace("Version: 0.1.23", "Version: 0.1.24")
t = t.replace("MHC_VERSION', '0.1.23", "MHC_VERSION', '0.1.24")
p.write_text(t, encoding="utf-8")
print("ok", "0.1.24" in t)
