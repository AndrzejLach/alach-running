#!/usr/bin/env python3
"""Stamp the shared alach.pl navigation into the pages.

One source for the site menu (the brand button opens it), its CSS and script, and the footer line with every page.
Each page holds marked blocks; this script rewrites what is between the markers and nothing else:

  <!--sitenav:menu-->...<!--/sitenav:menu-->       the menu (once, just before </body>)
  <!--sitenav:footer-->...<!--/sitenav:footer-->   the footer line
  /*sitenav:css*/.../*/sitenav:css*/                inside a <style>

A brand button is any element with data-sitenav (the page writes its own: avatar + Alach<Page> + chevron).
Planets is built in the AlachAstroSoft repo (web/) and carries its own copy of the same menu.

  python3 tools/sitenav.py            # stamp astro, astrosoft, running
  python3 tools/sitenav.py --check    # exit 1 if a page is out of date
  python3 tools/sitenav.py --abs      # links as https://www.alach.pl/... (artifact copies only; run again without it before committing)
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent

# (key, label, path, line, dot colour); Work is external
PAGES = [
    ("astro", "Astro", "/astro/", "Photo gallery and sky map", "#8ED6FF"),
    ("planets", "Planets", "/planets/", "When to image each planet tonight", "#8ED6FF"),
    ("allsky", "Allsky", "/allsky/", "The sky over Gdynia from the roof", "#8ED6FF"),
    ("astrosoft", "AstroSoft", "/astrosoft/", "Planetary imaging app for Mac", "#FF7A59"),
    ("running", "Running", "/running/", "Every run since 2013 on a map", "#FFA62B"),
]
WORK = "https://www.linkedin.com/in/lachandrzej/"
# folder -> (page key, which blocks it carries); home has its own row of links under the name, no menu
TARGETS = {"astro": ("astro", "menu footer css"), "astrosoft": ("astrosoft", "menu footer css"),
           "running": ("running", "menu footer css"),
           "allsky": ("allsky", "menu footer css")}

CSS = """
/* site menu (tools/sitenav.py): the brand button opens the alach.pl pages */
:where([data-sitenav]){display:inline-flex;align-items:center;gap:0;margin:0;padding:3px 10px 3px 3px;margin-left:-3px;border:0;border-radius:999px;background:none;
  color:inherit;font:inherit;letter-spacing:inherit;text-transform:inherit;line-height:inherit;cursor:pointer;-webkit-tap-highlight-color:transparent}
[data-sitenav]:hover,[data-sitenav][aria-expanded=true]{background:color-mix(in srgb,currentColor 9%,transparent)}
[data-sitenav]:focus-visible{outline:2px solid var(--sel);outline-offset:2px}
[data-sitenav]>img{margin-right:14px}
[data-sitenav]>svg.sn-chev{width:13px;height:9px;flex:none;margin-left:9px;fill:none;stroke:var(--muted);stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round;transition:transform .2s}
[data-sitenav][aria-expanded=true]>svg.sn-chev{transform:rotate(180deg)}
.sn-menu{position:fixed;z-index:1000;width:300px;padding:8px;border-radius:12px;border:1px solid var(--line);background:var(--panel);color:var(--ink,var(--fg));
  box-shadow:0 18px 50px rgba(0,0,0,.45);font:400 14px/1.35 var(--f-body,Geist,system-ui,sans-serif);letter-spacing:0;text-transform:none;text-align:left}
.sn-menu[hidden]{display:none}
.sn-menu:not([hidden]){animation:snIn .16s cubic-bezier(.2,.7,.2,1);transform-origin:top left}
@keyframes snIn{from{opacity:0;transform:translateY(-4px) scale(.98)}}
.sn-menu a{display:grid;grid-template-columns:8px minmax(0,1fr) auto;gap:2px 12px;align-items:center;padding:9px 10px;border-radius:8px;color:inherit;text-decoration:none}
.sn-menu a:hover,.sn-menu a[aria-current=page]{background:color-mix(in srgb,currentColor 7%,transparent)}
.sn-menu a:focus-visible{outline:2px solid var(--sel);outline-offset:-2px}
.sn-menu i{width:8px;height:8px;border-radius:50%;background:var(--c)}
.sn-menu b{font-weight:600}
.sn-menu small{grid-column:2/4;font-size:12.5px;color:var(--muted)}
.sn-menu em{grid-column:3;grid-row:1;font-style:normal;font-size:12px;color:var(--muted);white-space:nowrap}
.sn-menu a[aria-current=page] em{color:var(--sn-acc,var(--muted))}
.sn-menu hr{border:0;border-top:1px solid var(--line);margin:6px 4px}
@media (max-width:700px){.sn-menu a{padding:11px 12px}}
/* footer line with every page */
.sn-foot{display:flex;flex-wrap:wrap;align-items:center;gap:8px 18px;padding:18px max(20px,env(safe-area-inset-left,0px)) max(20px,env(safe-area-inset-bottom,0px));
  border-top:1px solid var(--line);font:400 13px/1.4 var(--f-body,Geist,system-ui,sans-serif);color:var(--muted);letter-spacing:0;text-transform:none}
.sn-foot nav{display:flex;flex-wrap:wrap;gap:6px 16px}
.sn-foot a{color:var(--muted);text-decoration:none}
.sn-foot a:hover,.sn-foot a[aria-current=page]{color:var(--ink,var(--fg))}
.sn-foot .sn-wm{font-weight:700;color:var(--ink,var(--fg))}
.sn-foot .sn-c{margin-left:auto}
@media (prefers-reduced-motion:reduce){.sn-menu,[data-sitenav]>svg.sn-chev{animation:none;transition:none}}
"""

SCRIPT = """<script>
/* site menu (tools/sitenav.py): any [data-sitenav] button opens #snMenu under itself */
(()=>{const m=document.getElementById('snMenu');if(!m)return;let cur=null;
const place=b=>{const r=b.getBoundingClientRect(),w=innerWidth;
  if(w<=700){m.style.left='12px';m.style.right='12px';m.style.width='auto'}else{m.style.right='';m.style.width='';m.style.left=Math.max(8,Math.min(r.left,w-308))+'px'}
  m.style.top=Math.round(r.bottom+8)+'px'};
const close=f=>{if(!cur)return;m.hidden=true;cur.setAttribute('aria-expanded','false');if(f)cur.focus();cur=null};
const open=b=>{close();cur=b;place(b);m.hidden=false;b.setAttribute('aria-expanded','true')};
document.querySelectorAll('[data-sitenav]').forEach(b=>b.addEventListener('click',e=>{e.stopPropagation();cur===b?close():open(b)}));
m.addEventListener('click',e=>e.stopPropagation());
document.addEventListener('click',()=>close());
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&cur){e.stopPropagation();close(true)}},true);
addEventListener('resize',()=>close());addEventListener('scroll',()=>{if(cur&&innerWidth>700)place(cur)},{passive:true});
})();
</script>"""


def link(path: str, absolute: bool) -> str:
    return ("https://www.alach.pl" + path) if absolute else path


def menu(key: str, absolute: bool) -> str:
    rows = [f'<a href="{link("/", absolute)}" style="--c:var(--ink,var(--fg))"><i></i><b>Home</b><small>alach.pl</small></a><hr>']
    for k, label, path, line, dot in PAGES:
        cur = ' aria-current="page"' if k == key else ""
        here = ""
        if k == "running":
            rows.append("<hr>")   # groups: home | astro pages | running | work
        rows.append(f'<a href="{link(path, absolute)}"{cur} style="--c:{dot}"><i></i><b>{label}</b><small>{line}</small>{here}</a>')
    rows.append("<hr>")
    rows.append(f'<a href="{WORK}" target="_blank" rel="noopener" style="--c:#CBD5E1"><i></i><b>Work</b><small>LinkedIn</small>'
                '<em aria-label="opens in a new tab">↗</em></a>')
    return f'<nav class="sn-menu" id="snMenu" aria-label="alach.pl pages" hidden>{"".join(rows)}</nav>\n{SCRIPT}'


def footer(key: str, absolute: bool) -> str:
    items = [("home", "Home", "/")] + [(k, label, path) for k, label, path, _, _ in PAGES]
    cur = ' aria-current="page"'
    links = "".join(f'<a href="{link(p, absolute)}"{cur if k == key else ""}>{t}</a>' for k, t, p in items)
    links += f'<a href="{WORK}" target="_blank" rel="noopener">Work ↗</a>'
    return (f'<footer class="sn-foot"><span class="sn-wm">Alach</span><nav aria-label="alach.pl pages">{links}</nav>'
            f'<span class="sn-c">© <span class="sn-y">2026</span> Andrzej Lach · <a href="{link("/privacy/", absolute)}">Privacy</a>'
            f' · <a href="{link("/privacy/#cookies", absolute)}" data-consent-open>Cookie settings</a></span>'
            "<script>document.querySelectorAll('.sn-y').forEach(e=>e.textContent=new Date().getFullYear())</script></footer>")


def stamp(text: str, name: str, body: str, css: bool = False) -> str:
    a, b = (f"/*sitenav:{name}*/", f"/*/sitenav:{name}*/") if css else (f"<!--sitenav:{name}-->", f"<!--/sitenav:{name}-->")
    pat = re.compile(re.escape(a) + ".*?" + re.escape(b), re.S)
    if not pat.search(text):
        raise SystemExit(f"missing marker {a}")
    return pat.sub(lambda _: a + body + b, text, count=1)


def render(folder: str, text: str, absolute: bool) -> str:
    key, blocks = TARGETS[folder]
    if "css" in blocks:
        text = stamp(text, "css", CSS, css=True)
    if "menu" in blocks:
        text = stamp(text, "menu", "\n" + menu(key, absolute) + "\n")
    if "footer" in blocks:
        text = stamp(text, "footer", footer(key, absolute))
    return text


def main() -> int:
    check = "--check" in sys.argv
    absolute = "--abs" in sys.argv
    stale = []
    for folder in TARGETS:
        path = ROOT / folder / "index.html"
        old = path.read_text()
        new = render(folder, old, absolute)
        if new != old:
            stale.append(folder)
            if not check:
                path.write_text(new)
    print(("out of date: " if check else "stamped: ") + (", ".join(stale) or "nothing"))
    return 1 if check and stale else 0


if __name__ == "__main__":
    sys.exit(main())
