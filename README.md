# Clarity Media Place

Clarity Media Place is a creative studio web platform for showcasing completed branding, design, artwork, and print projects, and supporting long-term client relationships through persistent project records.

## Repository guidance

- Project instructions for AI agents and coding assistants: [`AGENTS.md`](AGENTS.md)
- Project scope: [`docs/PROJECT.md`](docs/PROJECT.md)
- Technical conventions: [`docs/CONVENTIONS.md`](docs/CONVENTIONS.md)
- Current status: [`docs/STATE.md`](docs/STATE.md)
- Backlog: [`docs/TODO.md`](docs/TODO.md)
- Architecture decisions: [`docs/DECISIONS.md`](docs/DECISIONS.md)
- Render deployment preparation: [`docs/RENDER_DEPLOYMENT.md`](docs/RENDER_DEPLOYMENT.md)

## Current status

All V1 phases (0–10) are built and tested locally and are awaiting owner review. See [`docs/COMPLETION-REPORT.md`](docs/COMPLETION-REPORT.md) for what was built, decisions and open items, and [`docs/TEST-CHECKLIST.md`](docs/TEST-CHECKLIST.md) to verify every requirement yourself. Nothing has been deployed.

## Run it on your computer

The quickest way, with Docker and PHP 8.2+ installed:

```sh
bin/local.sh start    # first run creates the database and demo data; then open http://127.0.0.1:8080
bin/local.sh stop     # stop the local database (data is kept)
bin/local.sh reset    # start again from fresh demo data
```

Settings, passwords and uploaded files are kept in `.local/` (not committed). Add SMTP details to `.local/env` to try real email. The manual steps below do the same thing by hand.

## Local setup

Requirements: PHP 8.2 or newer with `pdo_mysql` and `fileinfo` (plus `curl` for SMS), and MySQL 8.0 or newer.

1. Create a database and load the schema:
   ```sh
   mysql -u root -p -e "CREATE DATABASE clarity_media_place CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   mysql --default-character-set=utf8mb4 -u root -p clarity_media_place < database/schema.sql
   ```
2. Add data, choosing one option:
   - **Local testing:** `mysql ... clarity_media_place < database/seed-demo.sql`. This adds demo accounts with the password `DemoPass-2026!`; the file header lists them. Never use it in production. Then run `php bin/seed-demo-images.php` and `php bin/seed-demo-orders.php` (with the same environment variables as the app) to add gallery images and six demo orders at different stages, used by the test checklist.
   - **Real installation:** `php bin/create-super-admin.php`. It prompts for the studio name and your details, then hashes the password.
3. Set environment variables, using `.env.example` as a reference. The application reads real environment variables and does not load a `.env` file. Generate `APP_KEY` with `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`.
4. Start the development server:
   ```sh
   DB_USER=... DB_PASS=... APP_KEY=... APP_ENV=local \
     php -S 127.0.0.1:8080 -t public public/index.php
   ```
   Then open http://127.0.0.1:8080.

To recover the Super Administrator account, run `php bin/create-super-admin.php --reset` on the server.

### Automated tests

`tests/run.sh` runs 582 end-to-end checks against a throwaway MySQL container and the PHP built-in server, then removes everything it started. It needs Docker, PHP and curl. See [`tests/README.md`](tests/README.md).

### Email

Notification emails go through the built-in SMTP client (D-037). Set `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS` and `SMTP_FROM` (and optionally `SMTP_ENCRYPTION`: `tls` for STARTTLS on 587, `ssl` on 465). New-order alerts go to `STUDIO_NOTIFY_EMAIL` (comma-separated), or to every active Super Administrator when it is empty. Without SMTP settings the site works normally and each message is listed as failed under **Studio → Notifications**, where it can be resent once email is set up.

### Backups

Run `php bin/backup.php` (same environment variables as the app; optional `--dir=/path` or `BACKUP_PATH`). It writes a compressed database dump, an archive of the private file store and a checksum list. Schedule it daily and copy the files off the server. Restore steps are in [`docs/BACKUP.md`](docs/BACKUP.md).

## Technology contract

Native PHP, MySQL, HTML5, CSS3, Bootstrap, and JavaScript. Frameworks, build tools, and external dependencies require prior approval.
