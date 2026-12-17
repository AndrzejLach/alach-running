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
- **mrucz/** – medicine tracker behind a PIN, not linked or indexed. `meds.php` is the medicine list, `api.php` saves the
  ticks in `data/`. To reset the PIN, delete `mrucz/data/auth.php` on the server; the ticks stay.
- **home/** – the landing page linking to Astro, Running and Work.
