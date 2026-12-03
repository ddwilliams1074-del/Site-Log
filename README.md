# Site Log

A construction job tracker for phone and desktop:

- jobs with staged task lists
- photos and files on every task
- a built-in viewer
- logins for you and your crew

It runs on ordinary PHP hosting such as Hostinger and stores everything in a single SQLite database file plus an uploads folder.

It's built to grow into a full field-service app (quotes, scheduling, invoicing) one module at a time. See [docs/ROADMAP.md](docs/ROADMAP.md).

**Install on Hostinger:** [docs/DEPLOY-HOSTINGER.md](docs/DEPLOY-HOSTINGER.md)

## What it does

- **Jobs and tasks**
  - Task lists grouped by construction stage, with progress per stage and per job.
  - Tick tasks off, edit them, add, move and delete them, and keep notes on each one.
  - Import a task list by pasting it or loading a `.txt` / `.csv` file (`stage, task, who`).
- **Photos and files on each task**
  - Take a photo or upload one.
  - Upload PDFs, videos, Word, Excel, CSV and text files.
  - Add captions, rename files, move them to another task, replace them, or delete them.
- **Viewer**
  - Photos zoom. PDFs show page by page. Videos play. Text and CSV files display as text or a table.
  - Previous and Next move between a task's files.
  - **Open in new window** (or double-click) opens the file in the phone's or computer's own app. **Download** saves it for Adobe, Word or Excel.
- **Logins**
  - Email and password sign-in for the owner, admins and members.
  - Repeated wrong passwords are throttled, and sessions last 30 days.
- **Installs on a phone** as a home-screen app.

## Layout

```
public/              the website (the only folder served)
  index.html         the app screens
  js/api.js          talks to the API
  api/index.php      JSON API: api/?r=<route>
  setup.php          one-time owner login setup
  vendor/pdfjs/      PDF viewer (Mozilla PDF.js 3.11.174, Apache-2.0)
app/
  bootstrap.php      config, helpers
  src/               Db (SQLite + migrations), Auth, Resources (generic records), Files (uploads)
  migrations/        numbered .sql files, applied automatically
data/                created on first run: sitelog.sqlite, uploads/, sessions/ (never committed)
task-lists/          ready-to-import checklists (6129 basement suite)
artifact/            the earlier claude.ai version (saves to claude.ai instead of a server)
docs/                deploy guide, roadmap
tests/smoke.sh       quick API and security check against any copy
config.sample.php    copy to config.php to change settings
.htaccess            routes everything into public/ when the repo root is the web folder
```

## Run it on your own computer

You need PHP 8.1 or newer with `pdo_sqlite`. Run:

```
php -S 127.0.0.1:8099 -t public
```

Then open http://127.0.0.1:8099/setup.php.

## API

All routes are `api/?r=...` and need a signed-in session. Requests that change data must send the header `X-SiteLog: 1`.

| Route | Methods |
|---|---|
| `auth/me`, `auth/login`, `auth/logout` | GET, POST, POST |
| `jobs`, `tasks`, `photos`, `clients` | GET list (filter with `?jobId=...` and similar) |
| `<type>/<id>` | GET, PUT (create or update), PATCH, DELETE |
| `files` | POST multipart `file` and `name` |
| `files/<id>` | GET (`&download=1` to save), DELETE |
| `auth/password` | POST {current, new} |
| `org` | GET, PATCH (owner or admin) |
| `users`, `users/<id>` | GET, POST, PATCH, DELETE (owner or admin) |
| `templates`, `templates/<id>` | GET, POST, DELETE (job types) |
| `jobs/new` | POST (job and all its tasks) |

Deleting a job or task also deletes its attachments and their stored files.
