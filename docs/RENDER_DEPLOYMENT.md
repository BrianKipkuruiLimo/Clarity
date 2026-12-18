# Render Deployment Preparation

**Status:** Runtime files prepared; no Render service or production database has been created.

## Deployment shape

- Deploy the native PHP application as a Docker web service.
- Keep MySQL 8 as the application database. Render's managed relational database offering is PostgreSQL, so the MySQL host must be selected separately or operated as a custom database service.
- Keep private uploads under `/var/www/html/storage`, outside the Apache document root. Attach a Render persistent disk at that path before accepting uploads.
- Keep database credentials and provider tokens in Render environment variables, never in the repository.

## Prepared runtime

The repository now contains:

- `Dockerfile` using the PHP 8.6 Apache image, with `pdo_mysql`, `fileinfo`, `curl`, `mbstring`, and Apache URL rewriting enabled.
- `docker/apache/` templates that serve only `public/` and use the runtime `PORT` value.
- `docker/php/production.ini` with production error handling and the application's 100 MB upload limit.
- `docker/entrypoint.sh` to configure Apache for Render's port and make the persistent upload mount writable by PHP.
- `.dockerignore` to keep local secrets, private uploads, tests, and logs out of the container image.

The container uses the PHP 8.6 Apache image, matching the approved latest-PHP project decision. The current local CLI is PHP 8.4, so runtime compatibility still needs verification before production use.

Render terminates HTTPS before forwarding traffic to the container. `app/core/Session.php` uses Render's `X-Forwarded-Proto` only when Render sets its `RENDER=true` environment marker, so HTTPS requests receive secure session cookies.

## Render service settings

Create a **Web Service** from the Git repository and choose **Docker**. Use the repository root as the build context and `Dockerfile` as the Dockerfile path. The container listens on the `PORT` environment variable, which defaults to `10000`.

Use `/clarity/about` as the initial health-check path. It checks that PHP and Apache can serve a request without depending on the database; it does not check database availability.

Add a persistent disk mounted at `/var/www/html/storage`. Select a size based on expected client file volume. Render disks require a paid service, are limited to one service instance, and disable zero-downtime deploys. Back up uploaded files separately from the database.

## Required environment variables

Set these in Render's Environment settings:

| Key | Value |
| --- | --- |
| `APP_ENV` | `production` |
| `APP_NAME` | `Clarity Media Place` |
| `APP_URL` | The deployed HTTPS URL |
| `APP_TIMEZONE` | Display time zone, e.g. `Africa/Nairobi` (storage is always UTC) |
| `DB_HOST` | MySQL host name |
| `DB_PORT` | MySQL port |
| `DB_NAME` | `clarity_media_place` |
| `DB_USER` | Least-privilege application account |
| `DB_PASS` | Secret for the application account |
| `SESSION_NAME` | `clarity_session` |
| `SESSION_LIFETIME` | `7200` |
| `SESSION_IDLE_TIMEOUT` | `1800` |
| `APP_KEY` | 64 hex characters from `php -r 'echo bin2hex(random_bytes(32));'` (secret) |
| `STORAGE_PATH` | `/var/www/html/storage/private` (on the persistent disk) |
| `CLIENT_IP_HEADER` | Only after confirming which header Render sets with the real client IP |

Configure SMS and email values only after their production delivery providers and credentials have been selected. Do not copy the placeholder values from `.env.example` into production.

The SMS adapter uses PHP cURL, which the image includes. The email adapter currently calls PHP `mail()` and does not use the `SMTP_*` variables; email delivery therefore needs a sendmail-compatible transport or an approved SMTP adapter before production notifications can be relied on.

## Before the first production deploy

1. Select a MySQL 8 provider and configure network access so the Render service can reach it. Render does not provide managed MySQL. A custom MySQL service on Render requires its own persistent disk and regular `mysqldump` backups.
2. Review and approve `database/schema.sql`, then apply it once to a new production database. It is not an idempotent migration script.
3. Create the Super Administrator from the Render Shell with `php bin/create-super-admin.php` (it prompts and hashes the password). Never load `database/seed-demo.sql` in production.
4. Configure automated database and private-file backups and document restoration steps.
5. Verify the database-backed gallery, authentication, authorization, orders, uploads, and private file access before using the public URL.

The local MySQL 8 schema import is still awaiting owner approval. No production data migration, Render service creation, or deployment has been performed.

## Platform references

- [Render language support](https://render.com/docs/language-support)
- [Render Docker deployments](https://render.com/docs/docker)
- [Render web service ports](https://render.com/docs/web-services)
- [Render persistent disks](https://render.com/docs/disks)
- [Render environment variables and secrets](https://render.com/docs/configure-environment-variables)
- [PHP supported versions](https://www.php.net/supported-versions.php)
