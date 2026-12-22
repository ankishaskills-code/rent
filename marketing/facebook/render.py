"""Render Facebook post images (1080x1350) from a posts JSON file.

Usage: python3 render.py batch.json OUTDIR
Each post: {"date","kind":"rows|steps|big|greet","theme":"teal|cream|amber",
            "tag","title"(may contain <em>),"sub","items":[[icon,title,small]],"caption"}
"""
import json, sys, os, html, subprocess, pathlib

HERE = pathlib.Path(__file__).resolve().parent
THEMES = {
    "teal":  dict(bg="linear-gradient(160deg,#0f766e 0%,#115e59 55%,#134e4a 100%)", fg="#fff", acc="#fbbf24", card="rgba(255,255,255,.10)", line="rgba(255,255,255,.18)", ic="#fbbf24", icfg="#422006", c1="rgba(255,255,255,.06)", c2="rgba(251,191,36,.13)", pill="rgba(255,255,255,.12)"),
    "cream": dict(bg="linear-gradient(160deg,#fffbeb 0%,#fef3c7 100%)", fg="#134e4a", acc="#0f766e", card="#ffffff", line="rgba(15,118,110,.18)", ic="#0f766e", icfg="#fff", c1="rgba(15,118,110,.06)", c2="rgba(251,191,36,.25)", pill="rgba(15,118,110,.08)"),
    "amber": dict(bg="linear-gradient(160deg,#f59e0b 0%,#d97706 100%)", fg="#1c1917", acc="#134e4a", card="rgba(255,255,255,.55)", line="rgba(28,25,23,.12)", ic="#134e4a", icfg="#fff", c1="rgba(255,255,255,.14)", c2="rgba(19,78,74,.12)", pill="rgba(255,255,255,.4)"),
}

def is_hindi(text):
    return any("\u0900" <= ch <= "\u097f" for ch in text)

def page(p):
    t = THEMES[p.get("theme", "teal")]
    hi = is_hindi(p["title"] + p.get("tag", ""))
    kind = p["kind"]
    items = p.get("items", [])
    body = ""
    if kind in ("rows", "steps"):
        rows = []
        for i, it in enumerate(items):
            icon = str(i + 1) if kind == "steps" else it[0]
            small = f"<small>{html.escape(it[2])}</small>" if len(it) > 2 and it[2] else ""
            rows.append(f'<div class="row"><div class="ic">{icon}</div><div>{html.escape(it[1])}{small}</div></div>')
        body = f'<div class="list n{len(items)}">{"".join(rows)}</div>'
    elif kind in ("big", "greet"):
        body = f'<div class="sub">{html.escape(p.get("sub",""))}</div>'
    n = len(items)
    fs = 34 if n <= 4 else (30 if n <= 5 else 27)
    if hi:
        fs += 4 if n <= 4 else 1
    pad = 20 if n <= 4 else (16 if n <= 5 else 13)
    gap = 18 if n <= 4 else 13
    if hi and n >= 5:
        pad -= 4
    tsize = p.get("tsize", 80 if kind != "big" else 96)
    if kind == "greet":
        tsize = p.get("tsize", 104)
    if hi and "tsize" not in p:
        tsize = int(tsize * 0.9)
    font = "'Plus Jakarta Sans','Mukta'" if hi else "'Plus Jakarta Sans'"
    lh, ls = ("1.22", "0") if hi else ("1.06", "-2px")
    foot = p.get("foot", "📱 मुफ़्त एंड्रॉयड ऐप" if hi else "📱 Free Android app")
    return f"""<!doctype html><html><head><meta charset="utf-8">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;700;800&family=Mukta:wght@500;700;800&display=swap" rel="stylesheet">
<style>*{{margin:0;box-sizing:border-box}}
body{{width:1080px;height:1350px;font-family:{font},sans-serif;background:{t['bg']};color:{t['fg']};overflow:hidden;position:relative;padding:80px}}
.c1{{position:absolute;left:-200px;top:-220px;width:600px;height:600px;border-radius:50%;background:{t['c1']}}}
.c2{{position:absolute;right:-220px;bottom:-240px;width:700px;height:700px;border-radius:50%;background:{t['c2']}}}
.brand{{position:relative;display:inline-flex;align-items:center;gap:16px;background:{t['pill']};border:2px solid {t['line']};padding:10px 26px 10px 12px;border-radius:999px;font-weight:800;font-size:32px}}
.brand img{{width:52px;height:52px;border-radius:12px}}
.tag{{position:relative;margin-top:{44 if hi else 56}px;font-size:32px;font-weight:800;color:{t['acc']};letter-spacing:1px;text-transform:uppercase}}
h1{{position:relative;margin-top:18px;font-size:{tsize}px;line-height:{lh};font-weight:800;letter-spacing:{ls}}}
h1 em{{font-style:normal;color:{t['acc']}}}
.sub{{position:relative;margin-top:44px;font-size:42px;line-height:1.35;font-weight:500;opacity:.92;max-width:900px}}
.list{{position:relative;margin-top:{34 if hi else 46}px;display:flex;flex-direction:column;gap:{gap}px}}
.row{{display:flex;align-items:center;gap:26px;background:{t['card']};border:2px solid {t['line']};border-radius:28px;padding:{pad}px 30px;font-size:{fs}px;font-weight:700;line-height:1.25}}
.ic{{width:68px;height:68px;border-radius:20px;background:{t['ic']};color:{t['icfg']};display:flex;align-items:center;justify-content:center;font-size:36px;font-weight:800;flex:none}}
.row small{{display:block;font-size:{fs-8}px;font-weight:500;opacity:.85;margin-top:{0 if hi else 4}px}}
.foot{{position:absolute;left:80px;right:80px;bottom:70px;display:flex;justify-content:space-between;align-items:center}}
.cta{{background:{t['ic']};color:{t['icfg']};font-weight:800;font-size:36px;padding:22px 40px;border-radius:999px}}
.url{{font-size:30px;font-weight:700;opacity:.92}}
</style></head><body><div class="c1"></div><div class="c2"></div>
<div class="brand"><img src="logo.svg">RentMyGhar</div>
<div class="tag">{html.escape(p.get('tag',''))}</div>
<h1>{p['title']}</h1>
{body}
<div class="foot"><div class="cta">rentmyghar.com</div><div class="url">{html.escape(foot)}</div></div>
</body></html>"""

def main():
    batch, out = sys.argv[1], pathlib.Path(sys.argv[2])
    out.mkdir(parents=True, exist_ok=True)
    (out / "logo.svg").write_bytes((HERE / "logo.svg").read_bytes())
    posts = json.load(open(batch))
    names = []
    for p in posts:
        name = p["date"]
        (out / f"{name}.html").write_text(page(p))
        names.append(name)
    subprocess.run(["node", str(HERE / "shot.js"), str(out), *names], check=True)

if __name__ == "__main__":
    main()
