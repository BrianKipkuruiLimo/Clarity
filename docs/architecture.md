# V1 Architecture

Native PHP, MySQL 8.0, server-rendered HTML with Bootstrap 5.3.3, and vanilla JavaScript. No frameworks or packages.

## Request flow

1. Apache serves `public/`. Real files (CSS, JS) are served directly. Everything else is rewritten to `public/index.php` (`public/.htaccess`).
2. `public/index.php` loads `app/bootstrap.php`, then:
   - sends the security headers
   - starts the session
   - rejects oversized POSTs and checks the CSRF token on every POST
   - dispatches the route table
3. `app/core/Router.php` maps the path to a page script in `app/pages/`. Page scripts are outside the web root, so they can't be requested directly.
4. A page script checks access (`Auth::require*`), handles its POST (redirecting after success), then renders HTML between `View::start()` and `View::end()`.

## Layout

| Path | Contents |
|---|---|
| `app/bootstrap.php` | Shared start-up for web and CLI: helpers, class autoloader, UTC, error handler |
| `app/config/` | `app`, `database`, `security`, `files` settings, read with `Config::get('file.key')` |
| `app/core/` | Auth, Config, CSRF, Database, ErrorHandler, FileStorage, Permissions, RateLimiter, AuditLog, Router, Session, View |
| `app/models/`, `app/services/` | Data access and multi-step workflows (filled in from Phase 2) |
| `app/pages/` | Page scripts per area: `clarity` (showcase), `pos` (order desk), `account` (client), `admin` (studio) |
| `app/views/` | Shared layout and error pages |
| `bin/` | Command-line tools, e.g. `create-super-admin.php` |
| `database/` | `schema.sql`, `seed.sql` (first Super Administrator), `seed-demo.sql` (local testing only) |
| `storage/private/` | Default private file storage; set `STORAGE_PATH` in production |

## Private files

Files are stored under `STORAGE_PATH`, never under `public/`, by `FileStorage::store()`. They are served by `FileStorage::send()` only after the calling page has checked authorization. Clients cannot download historical files directly. They request them, and staff approve or reject the request (D-005, D-040).
