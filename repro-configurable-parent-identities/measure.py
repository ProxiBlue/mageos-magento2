#!/usr/bin/env python3
"""Measure one storefront listing page: time to first byte on full-page-cache misses, the SQL
queries it runs, and how many of them come from the configurable ProductIdentitiesExtender plugin.

Runs on the host against a DDEV project (uses `ddev exec` for Magento's own query logger).
usage: measure.py <magento-root> <base-url> <path?query> <label> [--runs 15]
Writes results/<label>.json next to this script and prints a one-line summary.
"""
import argparse, json, random, re, ssl, statistics, subprocess, time, urllib.request
from pathlib import Path

ap = argparse.ArgumentParser()
ap.add_argument("root"); ap.add_argument("base"); ap.add_argument("path"); ap.add_argument("label")
ap.add_argument("--runs", type=int, default=15)
a = ap.parse_args()
root, ctx = Path(a.root), ssl._create_unverified_context()


def fetch(tag):
    sep = "&" if "?" in a.path else "?"
    url = f"{a.base.rstrip('/')}/{a.path.lstrip('/')}{sep}repro={tag}-{random.randrange(1 << 30)}"
    t0 = time.perf_counter()
    with urllib.request.urlopen(url, context=ctx, timeout=120) as r:
        r.read(1)
        ttfb = time.perf_counter() - t0
        body = r.read().decode("utf-8", "replace")
    return ttfb * 1000, body


def ddev(*cmd):
    subprocess.run(["ddev", "exec", *cmd], cwd=root, check=True, capture_output=True)


for i in range(3):  # warm config, layout and block caches; every request still misses the page cache
    fetch(f"warm{i}")
times = [fetch(f"t{i}")[0] for i in range(a.runs)]

log = root / "var/debug/db.log"
ddev("bin/magento", "dev:query-log:enable", "--include-all-queries=true", "--query-time-threshold=0",
     "--include-call-stack=true")
time.sleep(3)
log.unlink(missing_ok=True)
_, body = fetch("querylog")
ddev("bin/magento", "dev:query-log:disable")
text = log.read_text(errors="replace") if log.exists() else ""
entries = [e for e in re.split(r"\n(?=## \d)", text) if "SQL:" in e]
plugin = [e for e in entries if "ProductIdentitiesExtender" in e]
names = re.findall(r'class="product-item-link"[^>]*>\s*([^<]+?)\s*</a>', body)

res = {
    "label": a.label, "path": a.path, "runs": a.runs,
    "ttfb_ms_median": round(statistics.median(times), 1), "ttfb_ms_min": round(min(times), 1),
    "ttfb_ms_all": [round(t, 1) for t in times],
    "products_listed": len(names),
    "sql_queries": len(entries), "sql_from_plugin": len(plugin),
    "plugin_tables": sorted({m for e in plugin for m in re.findall(r"FROM `?(\w+)`?", e)}),
}
out = Path(__file__).parent / "results" / f"{a.label}.json"
out.parent.mkdir(exist_ok=True)
out.write_text(json.dumps(res, indent=2))
print(f"{a.label}: ttfb median {res['ttfb_ms_median']} ms (min {res['ttfb_ms_min']}), "
      f"{res['products_listed']} products, {res['sql_queries']} SQL queries, "
      f"{res['sql_from_plugin']} from ProductIdentitiesExtender -> results/{out.name}")
