# Automated end-to-end tests

582 checks that drive the real application over HTTP: signing in, ordering, quotations, payments, files, downloads, administration, email, reviews and security (CSRF, permissions, escaping, caching). They complement the manual [docs/TEST-CHECKLIST.md](../docs/TEST-CHECKLIST.md), which also covers what only a person in a browser can judge.

## Running

```sh
tests/run.sh            # all suites, about 3 minutes
tests/run.sh 04 09      # only suites whose names start with 04 or 09
VERBOSE=1 tests/run.sh  # print every check, not just failures
KEEP_WORK=1 tests/run.sh  # keep the server log, last pages and received mail afterwards
```

**Needs:** Docker (pulls `mysql:8.0` the first time), PHP 8.2+ with `pdo_mysql`, `fileinfo` and `openssl`, and `curl`. Nothing is installed into the project.

The runner starts a throwaway MySQL container, the PHP built-in server and a stand-in mail server (`e2e/fake-smtp.php`), reloads the demo data before each suite, and removes everything when it finishes or is interrupted. It never touches your own database, files or `.env`: it uses a random database password, a temporary storage folder and its own ports (8099, 33061, 2525, 2526; change them with `E2E_APP_PORT`, `E2E_DB_PORT`, `E2E_SMTP_PORT`, `E2E_SMTP_TLS_PORT`).

It exits with status 0 only when every check passes **and** the PHP server logged no warnings or errors, so it can be used before every commit or in a CI job.

## Suites

| Suite | Checks | Covers |
|---|---|---|
| `02-accounts` | 57 | Sign-in, access codes, recovery, designer permissions, rate limits, CSRF |
| `03-showcase` | 82 | Gallery, case studies, consent, publishing, withdrawal, image access |
| `04-order-desk` | 60 | Catalog, direct and quotation orders, visitors, upload checks, spam limits |
| `05-lifecycle-quotations` | 62 | The ten stages, corrections, notes, quotation revisions, acceptance, expiry |
| `06-payments` | 42 | Payments, overpayment, voiding, receipts, lists |
| `07-continuity-files` | 67 | Client record, file versions, print specs, download requests |
| `08-administration` | 72 | Editing accounts, catalog management, staff-entered orders, verify and merge |
| `09-notifications-reviews` | 82 | Email events, failures and resending, mail-server security, reviews, escaping crawl, caching |
| `10-demo-data` | 58 | The `bin/seed-demo-orders.php` data on every page, as every role |

## Writing a check

Each suite sources `e2e/lib.sh`, which gives one cookie jar per pretend browser and these helpers:

```sh
login client client@demo.test 'DemoPass-2026!'      # sign in the "client" browser
r=$(post client /pos/order -d title=Menu -d brief=Text)  # POST with a valid CSRF token; prints "code redirect"
r=$(get admin "/admin/orders/view?id=1")             # GET; the page body is in $W/resp.html
ok "order saved" $([ "$(SQL "SELECT COUNT(*) FROM orders")" = 1 ] && echo 1) "$r"
ok "page mentions it" $(has 'Menu')                  # or: hasnt 'text'
```

`mpost` sends multipart forms (file uploads, using `--form-string` for text fields), `hdr` returns response headers, and `demo_png FILE` copies a real PNG for upload tests.
