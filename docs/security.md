# V1 Security Baseline

| Control | Where |
|---|---|
| Prepared statements with native (non-emulated) prepares | `app/core/Database.php` |
| Output escaping with `esc()` | `app/helpers/functions.php` |
| CSRF token checked on every POST, centrally; an empty token is always rejected | `public/index.php`, `app/core/CSRF.php` |
| Session: strict mode, HttpOnly, SameSite=Lax, Secure over HTTPS, ID regenerated at login and every 15 minutes, 30-minute idle and 2-hour absolute timeout | `app/core/Session.php` |
| Role and permission checks: `Auth::requireStaff()`, `requireSuperAdmin()`, `requireClient()`, `requirePermission()` | `app/core/Auth.php` |
| Page scripts outside the web root | `app/pages/` (D-045) |
| Security headers: CSP, `X-Frame-Options`, `nosniff`, `Referrer-Policy` | `public/index.php` |
| Bootstrap loaded with Subresource Integrity | `app/views/layouts/` |
| Uploads: size limit, extension allow-list, server-detected type must match the extension, random server names, private storage refused inside `public/` | `app/core/FileStorage.php`, `app/config/files.php` |
| Downloads always sent as attachments with `nosniff` and a sandbox CSP; storage paths re-validated before disk access | `app/core/FileStorage.php` |
| Rate limiting for logins, access codes and enquiries | `app/core/RateLimiter.php`, `app/config/security.php` |
| Audit log of sensitive actions | `app/core/AuditLog.php`, `audit_log` table |
| Generic error page; details only when `APP_ENV=local` | `app/core/ErrorHandler.php` |
| Access codes: administrator-issued, HMAC-stored and bound to the user, 24 hours, 5 attempts, row-locked verification (D-034) | `app/services/AccessCodeService.php` |
| Every request re-checks account status, role and `session_version`, so disabling or resetting signs out everywhere | `Auth::refresh()` |
| Login responses and timing identical for unknown accounts and wrong passwords | `app/pages/account/login.php` |
