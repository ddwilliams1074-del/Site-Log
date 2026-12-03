# Put Site Log on Hostinger

This takes about 15 minutes. You need a Hostinger web hosting plan that runs PHP (any Premium, Business or Cloud plan does), and a domain on it. Site Log goes on **pantrio.ca**.

The plan below runs the app at its own subdomain, at `https://sitelog.pantrio.ca`.

## 1. Create the subdomain

1. In **hPanel**, open **Websites**, then **Manage** on **pantrio.ca**.
2. Go to **Domains → Subdomains**.
3. Create the subdomain `sitelog`. Turn on **Custom folder for subdomain** and name the folder `sitelog`. Its files will live in `public_html/sitelog`.

## 2. Turn on SSL

Go to **Security → SSL**. Install the free SSL certificate for `sitelog.pantrio.ca`. The app forces `https://`, and logins need it.

## 3. Check the PHP settings

Go to **Advanced → PHP Configuration**.

- **PHP version:** pick 8.2 or 8.3.
- **PHP extensions:** make sure `pdo_sqlite` and `fileinfo` are ticked. They usually are by default.
- **PHP options:** set `upload_max_filesize` to `64M` and `post_max_size` to `70M`. Phone videos and big PDFs then upload.

## 4. Deploy the code from GitHub

Go to **Advanced → GIT**.

1. Hostinger shows an **SSH key** for private repositories. Copy it.
2. In GitHub, open the `site-log` repository. Go to **Settings → Deploy keys → Add deploy key**, paste the key, and name it "Hostinger". Leave write access off.
3. Back in hPanel, create the repository:
   - Repository: `git@github.com:ddwilliams1074-del/site-log.git`
   - Branch: `main`
   - Directory: `sitelog`, the subdomain's folder. **It must be empty**, so delete Hostinger's default `index.php` or `default.php` from it first.
4. Click **Create**, then **Deploy**.
5. Optional: turn on **Auto Deployment**. Hostinger gives you a webhook URL. Add it in GitHub under **Settings → Webhooks** with content type `application/json`. Every change pushed to `main` then goes live on its own.

The `.htaccess` in the repo root sends every request into `public/`. The app code, your data and these notes can't be opened from the web.

**Without Git:** you can instead download the repository as a ZIP from GitHub (**Code → Download ZIP**). Unzip it, and upload the contents into `public_html/sitelog` with **File Manager**.

## 5. Move your data out of the website folder (recommended)

Your database and uploaded photos are kept in a `data` folder. By default that folder sits inside `public_html/sitelog`. It's blocked from the web there, but a re-deploy or a slip in File Manager could touch it. Moving it out of `public_html` is safer:

1. In **File Manager**, go to your home folder, one level above `public_html`, and create a folder named `sitelog-data`.
2. In `public_html/sitelog`, copy `config.sample.php` to `config.php`. Edit it and set the data folder:
   ```php
   'data_dir' => dirname(__DIR__, 2) . '/sitelog-data',
   ```
   `config.php` is never in GitHub, so deploys don't overwrite it.

## 6. Run setup

1. First open `https://sitelog.pantrio.ca/check.php`. It lists anything the server is missing (PHP version, extensions, missing folders) and how to fix each one. Carry on once everything shows ✓.
1. Open `https://sitelog.pantrio.ca/setup.php`.
2. Every check should show a ✓.
3. Enter your name, email and a password of 10 or more characters.
4. Leave **Load the 6129 Dansereau Crescent checklist** ticked, then **Create owner login**.

Setup locks itself as soon as a login exists.

## 7. Put it on your phone

Open `https://sitelog.pantrio.ca` on your phone and sign in.

- **iPhone (Safari):** tap Share, then **Add to Home Screen**.
- **Android (Chrome):** tap ⋮, then **Add to Home screen** (or **Install app**).

It then opens full screen like an app. Photos and files open with the phone's own viewer when you tap **Open in new window**.

## Backups

Everything is in the data folder: `sitelog.sqlite` plus `uploads/`. Hostinger's automatic backups include your home folder. For your own copy, download that folder from File Manager now and then.

## Checking it

From any computer with a terminal, run:

```
BASE=https://sitelog.pantrio.ca tests/smoke.sh
```

It confirms that sign-in is enforced and that the app code, data and config can't be opened from the web.

## If something goes wrong

| What you see | Fix |
|---|---|
| A blank page or "500" error | Open `/check.php` first: it names the problem. Otherwise: Check step 3 (PHP 8.2+, `pdo_sqlite`). In `config.php`, set `'debug' => true` and reload to see the error. Set it back to `false` after. |
| "The data folder could not be created" | The `data_dir` in `config.php` points somewhere PHP can't write to. Check the path. |
| Big uploads fail | Raise `upload_max_filesize` and `post_max_size` (step 3), and `max_upload_mb` in `config.php`. |
| Forgot your password | Ask Claude for a one-line reset script, or delete `sitelog.sqlite` to start over. Deleting it also deletes all jobs and tasks. |
