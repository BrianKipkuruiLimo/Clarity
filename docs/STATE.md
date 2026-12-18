# Project State

**Last updated:** 2026-12-18
**Project:** Clarity Media Place
**Current phase:** V1 implementation complete (Phases 0–10); awaiting owner review. See docs/COMPLETION-REPORT.md.

## Phase progress

| Phase | Scope | Status |
|---|---|---|
| 0 | Baseline review and open-item decisions | Done; decisions D-034 to D-045 |
| 1 | Schema, seeds, shared foundation | Done |
| 2 | Authentication and roles | Done |
| 3 | Public showcase | Done |
| 4 | Order desk / POS | Done |
| 5 | Order lifecycle and quotations | Done |
| 6 | Manual payments | Done |
| 7 | Client continuity account | Done |
| 8 | Administration and design team | Done |
| 9 | Notifications, reviews, hardening | Done |
| 10 | Verification checklist and demo data | Done; awaiting owner review |

## Known temporary breakage

`database/schema.sql` was rewritten for V1 in Phase 1. Pages still written against the old schema are listed below.

None. Every page is rewritten for the V1 schema and routed.

## Phase 10 delivered

- `bin/seed-demo-orders.php`: six demo orders created through the real services (finished job with full history and review, draft awaiting client, quotation awaiting decision, staff-entered order for a pending client, two visitor enquiries) plus brand assets and a pending download request.
- `docs/TEST-CHECKLIST.md`: manual checks for every V1 requirement, mapped to PROJECT.md and the decisions.
- `docs/COMPLETION-REPORT.md`: what was built, decisions on open items, deviations, verification (582 automated end-to-end checks), open owner items and scope confirmation.
- Out-of-scope search: no M-Pesa connection, chat, self-service downloads, extra roles or new dependencies.
- Automated end-to-end tests in `tests/`: one command (`tests/run.sh`) runs all 582 checks against a throwaway MySQL container, PHP server and stand-in mail server, then cleans up.

## Open owner items

Consent wording approval; MySQL host, Render persistent disk and Docker PHP tag (D-043); SMTP/SMS credentials; backup schedule; confirmation of D-046 to D-051; commit of the working tree. Details in docs/COMPLETION-REPORT.md section 6.

## Phase 9 delivered

- Email notifications (D-037) through a built-in SMTP client (`app/core/Mailer.php`: STARTTLS or TLS, certificate verification, AUTH LOGIN, header-injection safe). Events: order received (client and studio), quotation sent or revised, stage changed to Awaiting approval/payment, Draft submitted or Completed, payment recorded, download request approved or declined. Messages are queued in the same transaction as the action and sent after it; a rolled-back action sends nothing. Studio *Notifications* page lists messages and resends failures (`manage_orders`); the overview warns about failures.
- Reviews (D-042): clients review completed orders (rating, comment, named or anonymous), one per order; pending until approved by the Super Administrator or `moderate_reviews`; approved reviews can later be hidden. Public *Reviews* page with average rating, and the latest three on the home page.
- Hardening: `Cache-Control: private, no-store` on every signed-in page; HSTS over HTTPS; review of SQL building (all dynamic fragments are fixed strings or integers), output escaping (verified by injecting an HTML payload into every client-supplied text field and crawling staff, client and public pages) and per-page authorization. Unused `gallery.js`, `pos.js`, `otp-auth.js` and the old `EmailService` removed.
- Backups: `bin/backup.php` (consistent database dump and file-store archive with checksums, pure PHP) and restore steps in `docs/BACKUP.md`, verified by a full restore.

## Phase 8 delivered

- Super Administrator edits client details (company and sign-in contact kept in step) and designer details; duplicate emails or phones refused; audited.
- Unverified visitor records: verify as a new client, or merge into an existing client (orders, their files and payments, company files and download requests move; the visitor record is archived and any visitor login disabled). The order page links to the merge when the visitor's contact matches a client.
- Catalog management (`/admin/catalog`): categories, items, pricing type, unit, minimum quantity, active flag; price changes keep full history and never alter past orders; ordering questions (text, number, yes/no, choice list) with retire-instead-of-delete. All designers can view; changes need `manage_catalog`.
- Staff-entered orders (`/admin/orders/new`, `manage_orders`): direct orders and quotation requests on a client's behalf, with file uploads; recorded as source *staff* with the entering staff member in the history.
- Schema: the order–company foreign keys on `files` and `payments` now cascade on update so a merge moves them with their order (D-050).

## Phase 7 delivered

- Staff uploads to orders (drafts, final artwork, print files) and to companies (brand assets), with version chains and client-visible/staff-only flags; Super Administrator soft-removal with reason.
- Versioned print specifications per order.
- Client account: *Orders* list and full order record (progress, brief, specifications, files and versions, print specs, notes, prices, payments, quotation history, order again), *Brand assets*, and an account menu.
- Download requests: client asks; staff approve (3 downloads in 7 days), record "sent another way" or decline with a reason; downloads counted and audited. Studio *Download requests* page.
- Studio client record page with orders, balance due, projects and brand assets.
- Old `account/project-history`, `account/reorder` and `admin/file-requests` pages removed.

## Phase 6 delivered

- Record payments on the order page (amount, date received, method, reference, notes, optional proof); validation of M-Pesa codes and duplicate references; overpayment needs confirmation and shows as credit.
- Void with a reason; payments are never edited or deleted.
- Paid, balance due and credit on the order page, calculated from confirmed payments.
- Printable receipts `RCP-<year>-<id>` for staff and the paying client; voided receipts marked.
- Studio *Payments* page: payments received (filter by date, method, status; confirmed total) and balances due. Client *Payments* page: balances due and history.
- `source` and `provider_transaction_id` kept for a future M-Pesa integration (D-048).

## Phase 5 delivered

- All ten stages with the allowed moves of D-047, a stage strip on the order page, and full history (time, account, note). Super Administrator corrections need a note.
- Quotations: line items or a single total, scope notes, validity; drafts and sent revisions, never edited after saving. First amount sent is kept as `initial_amount`; acceptance sets `final_agreed_amount` and the order's agreed price.
- Client page `/account/quotation?order=…` to accept (with confirmation) or decline; the dashboard lists quotations waiting for a decision. Staff can record decisions made off-platform with channel, note and evidence.
- Lapsed quotations become *expired* when next viewed; a new revision reopens them.
- Order notes (instruction, agreement, decision, general; client-visible or staff-only; never edited) and an informational assigned designer.
- Old `admin/orders-queue` and `admin/quotation-manager` pages removed.

## Phase 4 delivered

- Catalog (`/pos/catalog`) showing fixed ("KES 2,500.00 per pack of 100"), indicative ("From …") and negotiated ("Price on quotation") items.
- Order form (`/pos/order?item=…`, `?reference=…`, or free-form): quantity, specification questions per item (text, number, yes/no, choice), brief, up to 10 reference files, and Reference This Project (only projects currently in the gallery).
- Signed-in clients can order fixed-price items directly; the agreed amount is set from the catalog price. Everything else is a quotation request.
- Guests send quotation requests (D-044): an unverified company and pending client account are created; matching contact details are flagged for staff, not merged (D-046). Rate limit and honeypot against spam.
- Every order starts at *Order received* with a first history entry (time and account).
- Studio: Orders inbox with stage and type filters, a read-only order page (items, specifications, brief, files, client, price, history), staff file download (audited), and a "new orders" count on the overview. Status changes and quotations come in Phase 5.

## Phase 3 delivered

- Public landing page (`/`), gallery with category filter and pagination (`/gallery`), case-study pages (`/project?slug=…`) with images, specifications, related work and **Reference this project** (links to `/pos/order?reference=ID`, which Phase 4 builds).
- Gallery images are served from private storage by `/media/gallery?id=…`: to everyone only while the project is published with active consent, otherwise only to staff and the owning client.
- Studio: Projects list, create/edit (any designer with `upload_files`), images with descriptions, captions and order (removing an image keeps the file record), staff preview of private projects. Super Administrator: record or withdraw consent, publish/unpublish, gallery categories.
- Client: *My projects* and a consent page to give permission (with or without the company name) or withdraw it, which unpublishes immediately.
- `gallery_consents.note` column added. Demo projects in `seed-demo.sql`; `bin/seed-demo-images.php` adds placeholder images.

## Phase 2 delivered

- Sign in with email or phone. Rate limits: 5 attempts per account and 30 per IP address, per 15 minutes. Sign-out is POST only.
- Every request re-checks the account. Disabling, a password reset or a role change signs the account out everywhere immediately.
- Administrator-issued access codes (D-034), for first sign-in and recovery (D-035). Codes are shown to the administrator once, optionally sent by SMS, stored as an HMAC, and limited to 24 hours and 5 attempts. 10 code attempts per IP address per 15 minutes.
- Super Administrator screens: Accounts (create clients and designers, disable, enable), Access codes (issue, cancel, history), Designer permissions (grant/revoke grid, D-036).
- All security-sensitive actions are written to `audit_log`.

## Not yet done

- Schema not yet executed against a production database. It has been tested on a local MySQL 8.0 container.
- No deployment has been performed.
- Hosting items open in D-043: MySQL host, Render persistent disk, Docker PHP tag.
