# Site Log

Construction job tracker: jobs, staged task lists, photos and files per task, logins. Owner: Devin (acts as his own general contractor). Goal: grow it into a full Jobber-style field-service app (see docs/ROADMAP.md).

- Live address: https://sitelog.pantrio.ca (subdomain of pantrio.ca, its own folder public_html/sitelog; the main pantrio.ca site is a separate project).
- Hosting: Hostinger shared hosting (PHP 8.2/8.3, LiteSpeed, hPanel Git deploy). See docs/DEPLOY-HOSTINGER.md.
- Stack: plain PHP 8 (no framework, no Composer), SQLite via PDO, vanilla JS/HTML/CSS (no build step). Keep it that way unless Devin agrees otherwise: it must deploy by copying files.
- GitHub: ddwilliams1074-del/site-log. `main` is what Hostinger deploys; work on a branch and open a PR.

## Layout

- `public/` is the only web-served folder. `index.html` (all screens), `js/api.js` (API client + the db/assets/downloads adapter the screens use), `api/index.php` (router), `setup.php` (first owner login), `vendor/pdfjs/` (PDF.js 3.11.174, served locally).
- `app/` PHP code: `bootstrap.php`, `src/Db.php` (connection + auto migrations), `src/Auth.php`, `src/Resources.php` (generic record types), `src/Files.php` (uploads).
- `app/migrations/NNN_name.sql` run automatically in order. Never edit one that has shipped; add a new file.
- `data/` (gitignored): `sitelog.sqlite`, `uploads/`, `sessions/`. On Hostinger it should live outside `public_html` via `config.php`.
- `artifact/site-log.html` is the older claude.ai version (saves through the claude.ai runtime). Live at https://claude.ai/artifact/KpWrayrg7ZLevym8hPJbkB. Not deployed to Hostinger.
- `task-lists/` importable checklists (6129 Dansereau Crescent basement suite, 73 tasks).
- Deploy: Devin uploads by hand with Hostinger File Manager, no zip files. After any change run `tools/build-upload.sh` (fresh `_Upload/` = exactly the site files; guide goes beside it as `HOW TO UPLOAD.txt`), replace `_Upload/` in his PC folder with it, and give him the full numbered upload steps (from tools/HOW-TO-UPLOAD.txt) every time.

## Run and check

```
php -S 127.0.0.1:8099 -t public      # then open /setup.php once
tests/smoke.sh                        # API + security checks (BASE=... for another host)
php -l <file>                         # syntax check after PHP edits
```

## Adding a feature (Jobber modules)

1. New migration in `app/migrations/` (tables have `id TEXT PRIMARY KEY`, `created_at`, `updated_at`).
2. Add the record type to `Resources::defs()` mapping camelCase API fields to columns. That alone gives list/get/put/patch/delete at `api/?r=<type>`.
3. Custom logic (PDFs, email, payments) gets its own route in `public/api/index.php`.
4. Screens in `public/` (split into more files under `public/js/` as it grows).
5. Update docs/ROADMAP.md.

## Rules

- Every API route except `auth/*` requires a signed-in user; writes require header `X-SiteLog: 1` (CSRF guard). Keep both.
- Uploaded files are served only through `Files::serve` with a whitelisted content type, `nosniff`, and a sandbox CSP (PDF excepted). Never serve user files directly from a web folder, never accept HTML/SVG/PHP uploads.
- Escape every user value before it goes into HTML (`esc()` in index.html).
- Never commit `config.php`, anything in `data/`, passwords or keys.
- Write user-facing text in plain language for a homeowner/contractor, not developer terms.
