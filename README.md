# alach.pl

Source of Andrzej Lach's site. One folder per page; each maps to a folder on the server.

| Folder | Live at | Server folder (under `public_html/alach`) |
|---|---|---|
| `home/` | https://www.alach.pl/ | `.` (only the files in this folder; old projects there are left alone) |
| `astro/` | https://www.alach.pl/astro/ | `astro/` |
| `running/` | https://www.alach.pl/running/ | `running/` (`sat/` and `avatar.jpg` live only on the server) |
| `astrosoft/` | https://www.alach.pl/astrosoft/ | `astrosoft/` |
| `planets/` | https://www.alach.pl/planets/ | `planets/` |
| `mrucz/` | https://www.alach.pl/mrucz/ | `mrucz/` (`data/` is created by `api.php` and lives only on the server) |
| `allsky/` | https://www.alach.pl/allsky/ | `allsky/` (`live/` is uploaded by the camera and lives only on the server) |
| `gnomerunner/` | https://www.alach.pl/gnomerunner/ | `gnomerunner/` |
| `gnomescape/` | https://www.alach.pl/gnomescape/ | `gnomescape/` |
| `family/` | https://www.alach.pl/family/… | `family/` |

## Publishing

Every push to `main` uploads the files that changed in that push, over FTP with TLS
(`.github/workflows/deploy.yml`). Each folder's `index.html` goes last, so a page never points at files that
are not there yet. Deleted files are not removed from the server. A commit whose message contains
`[no upload]` is not uploaded.

Secrets (Settings → Secrets and variables → Actions): `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`.

## Pages

- **running/** – every run since 2013 on a map. `runs.js` holds all run data, one run per line, and is updated daily
  from MapMyRun. The other `.js`/`.json` files are map, flag and star data.
- **astro/** – astrophotography gallery with a live sky map. Photos in `astro/img/`; originals stay on Andrzej's Mac
  (`Documents/Astrophotgraphy`).
- **astrosoft/** – AlachAstroSoft (macOS planetary imaging app): key features and an invitation to download and test.
  Screenshots in `astrosoft/img/`; downloads link to the app's GitHub releases.
- **planets/** – AlachPlanets: when each planet can be imaged tonight from the visitor's site, moon events, the disc
  at any moment. Built by `uv run derot web build` in the AlachAstroSoft repo (`out/web/`, copied here as is); data
  2020–2032 in `planets/data/`.
- **mrucz/** – medicine tracker, open to anyone with the address, not linked or indexed. `meds.php` is the medicine list, `api.php` saves the
  ticks in `data/` (works on the server's PHP 5.2: no newer syntax).
- **allsky/** – live all-sky camera: the newest picture, refreshed every minute, and last night's timelapse,
  keogram and star trails, all read from `allsky/live/` on the server. The camera (for now a test feed from the Mac,
  `tools/allsky_upload.py`; later Allsky on the roof Pi) uploads `image.jpg` and `status.json` there over FTP.
  Unlisted and `noindex` until the station is on the roof.
- **gnomerunner/** – Gnome Runner, a browser game made with Godot. Built files only: made by `tools/build_site.py` in the game's source
  and copied here as is. `engine.bin` and `game-1.bin` to `game-5.bin` are gzip files that the page unpacks.
- **gnomescape/** – the page about that game, The Great Gnomescape, with a Play link to `gnomerunner/` and the live top ten from its score
  board. Built by `build.py` in the project files (`game-page/`) and copied here as is. `consent.js` as on the other pages; the page makes
  room for the banner so that it never covers the Play sign.
- **family/** – private pages, not linked and `noindex`. `ski2027/` is encrypted (AES-256-GCM, key from the password by PBKDF2):
  the `.bin` files hold the page and its pictures and open only with the password, which is never kept here. Built files only.
- **home/** – the landing page: cards for Astro, Running and Work, footer links to
  Planets and AstroSoft. Also `404.html` (needs an `ErrorDocument 404 /404.html` line in the server's root
  `.htaccess`, added by the "Server .htaccess lines" workflow from `server/htaccess-lines.txt`), `sitemap.xml` and `robots.txt`.

## Navigation

Every page except home opens the same site menu from its brand (avatar + Alach<Page> + chevron): Home, Astro, Planets,
AstroSoft, Running, Work ↗. Every page ends with the same footer line of links. The menu, its CSS and script and the
footer live once in `tools/sitenav.py`, which writes them into astro, astrosoft and running between markers
(`<!--sitenav:menu-->`, `<!--sitenav:footer-->`, `/*sitenav:css*/`):

    python3 tools/sitenav.py           # after changing the menu
    python3 tools/sitenav.py --check   # exit 1 if a page is out of date

Planets is built in the AlachAstroSoft repo (`web/`) and carries its own copy of the menu; change both together.
Home links to every page through its cards (no menu).
