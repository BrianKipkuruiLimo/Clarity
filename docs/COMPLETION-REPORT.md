# Clarity Media Place: V1 Completion Report

**Date:** 2026-12-18
**Status:** All ten phases are built and tested locally, awaiting the project owner's review. Nothing has been deployed and nothing is committed: every change is in the working tree of `main`, so you can review it.

## 1. Summary

The four core areas of PROJECT.md and the ten-stage order lifecycle work end to end, on native PHP, MySQL 8 and Bootstrap 5.3.3, with no frameworks, build tools or packages.

| Area | Where to look |
|---|---|
| Public showcase: landing page, gallery, case studies, Reference This Project, consent-controlled publishing | `/`, `/gallery`, `/project`, Studio → Projects |
| Order desk: catalog with fixed, indicative and negotiated pricing; direct orders; quotation requests; briefs and files; reviews | `/pos/catalog`, `/pos/order`, `/pos/reviews` |
| Client continuity account: orders, quotations, agreed prices, payments, briefs, drafts and versions, final artwork, print specs, staff notes, brand assets; downloads by request only | `/account/...` |
| Administration: Super Administrator plus permission-controlled designers; accounts, access codes, catalog, orders, quotations, payments, download requests, reviews, notifications | `/admin/...` |

How to check it yourself: [docs/TEST-CHECKLIST.md](TEST-CHECKLIST.md). Load the demo data first (README, *Local setup*).

## 2. What each phase delivered

| Phase | Delivered |
|---|---|
| 0 Baseline | Code review. Decisions D-034 to D-045 on every open specification item, approved by the owner. |
| 1 Foundation | V1 schema with keys, checks and indexes; demo and production seeds; shared code for config, PDO, CSRF, escaping, sessions, rate limiting, audit log and private file storage. Fixed a CSRF bypass in the earlier code. |
| 2 Accounts | Sign-in by email or phone, admin-issued access codes, password setup, account recovery, Super Admin reset script, designer permissions, session hardening. |
| 3 Showcase | Landing page, gallery, case studies, Reference This Project, gallery images served by the application, consent records with withdrawal, publishing by the Super Admin. |
| 4 Order desk | Catalog with three pricing types, specification questions, direct orders, quotation requests from clients and visitors, file uploads checked by content, studio order inbox. |
| 5 Lifecycle and quotations | All ten stages with allowed moves, correction rules and full history; staff notes; designer assignment; numbered, unchangeable quotation revisions; initial amount kept separate from the agreed amount; expiry; acceptance evidence from the client or recorded by staff. |
| 6 Payments | Manual payments linked to the client and order, with balances, credit, voiding (never deletion), receipts and lists. Leaves room for M-Pesa later. |
| 7 Continuity | Full client order record, file versions, print specs, brand assets, download requests (3 downloads in 7 days once approved), studio client record. |
| 8 Administration | Editing client and designer details, verifying or merging visitor records, catalog management with price history, orders entered by staff. |
| 9 Notifications, reviews, hardening | Built-in SMTP email for the D-037 events, with resending of failures; moderated reviews; no-store on private pages and HSTS; security sweep; backup script with a tested restore. |
| 10 Verification | Demo order dataset (`bin/seed-demo-orders.php`), manual test checklist, this report. |

## 3. Decisions made on the open specification items

Each decision is recorded in full in [docs/DECISIONS.md](DECISIONS.md).

| PROJECT.md §12 item | Decision |
|---|---|
| OTP delivery, expiry, attempts, recovery | D-034, D-035. Only an admin issues codes. A code is 6 digits, lasts 24 hours and is burned after 5 wrong tries. It is shown once to the admin, and also sent by SMS if a provider is configured. Recovery is through the studio. The Super Admin resets from the server. |
| Client account recovery and contact verification | D-035, D-044, D-050. Staff verify the person off-platform, then issue a recovery code, or verify or merge a visitor record. |
| Designer permission matrix | D-036. Designers can view everything. Seven grantable permissions; account, code, permission and publishing actions stay with the Super Admin. |
| Notification events and channels | D-037, D-051. Email for seven events; SMS for access codes only; failures kept for resending. |
| Catalog structure and pricing | D-039, D-046, D-050. Categories, items and specification questions. Fixed, indicative or negotiated pricing, with price history. |
| Quotation states, revisions, expiry, acceptance | D-038, D-047. States: draft, sent, accepted, rejected, expired. Revisions are unchangeable. The initial amount is never overwritten. Quotes are valid for 14 days by default. Acceptance is clicked in the portal or recorded by staff with evidence. |
| Payment fields, receipts, balances | D-039, D-048. Fields: amount, date, method, reference, proof, notes. Receipt numbers look like RCP-year-number. Balance is the agreed amount minus confirmed payments. Payments are voided, never deleted. |
| Uploads, retention, backup | D-040, D-049, D-051. Client uploads: 20 MB each. Staff uploads: 100 MB each. The file contents must match the extension. Files are kept for the life of the account and only soft-deleted. There's a backup script, and the restore steps were tested. |
| Consent wording, evidence, withdrawal | D-041. Each project keeps the wording version and text, how consent was given, and any evidence. Withdrawal unpublishes immediately. **The wording is still a draft.** |
| Reviews workflow and moderation | D-042, D-051. Completed orders only, one review per order, pending until approved, can be hidden later. |
| Hosting and versions | D-043. PHP 8.2+, MySQL 8.0+, Bootstrap 5.3.3 with integrity hashes, UTC storage. **Some hosting details are still open** (section 6). |

Implementation details decided during the build are recorded as D-046 to D-051, marked *awaiting owner review*.

## 4. Deviations from PROJECT.md and earlier decisions

None of these were silent. Each was approved in Phase 0, or is recorded as a decision awaiting your review.

1. **Not every stage applies to every order** (D-047). Direct orders at a catalog price skip "Quotation sent". An order reaches that stage only when a quotation is actually sent. PROJECT.md §5 left this "to be specified".
2. **Reviews are moderated** (D-042), replacing D-029's unmoderated reviews. This follows your V1 instructions.
3. **Gallery consent is recorded** (D-041), replacing D-030, which had no consent record.
4. **Backups are provided** (D-040), replacing D-031's "no backup tooling".
5. **Email uses a built-in SMTP sender** (D-037), replacing D-028's `mail()`, which cannot work in the Docker image.
6. **Visitors can request quotations without an account** (D-044). One account per company is kept by verifying or merging the visitor's record (D-050).
7. **The blog, video and podcast module was removed from V1** (D-045). It is kept on the `cms-module` branch because PROJECT.md §10 excludes extra modules.

## 5. How it was verified

**Automated end-to-end checks** ([tests/README.md](../tests/README.md)). The checks run over real HTTP against a disposable MySQL 8.0 database, each suite starting from fresh data. `tests/run.sh` runs them all with one command and cleans up afterwards. The final run passed every check, with no PHP warnings or errors in the server log.

| Suite | Checks | Covers |
|---|---|---|
| Phase 2 | 57 | Sign-in, access codes, recovery, permissions, rate limits, CSRF |
| Phase 3 | 82 | Gallery, case studies, consent, publishing, withdrawal, image access |
| Phase 4 | 60 | Catalog, direct and quotation orders, visitors, uploads, spam limits |
| Phase 5 | 62 | Stages, corrections, notes, quotations, acceptance, expiry |
| Phase 6 | 42 | Payments, overpayment, voiding, receipts, lists |
| Phase 7 | 67 | Client record, file versions, print specs, download requests |
| Phase 8 | 72 | Account editing, catalog management, staff orders, verify/merge |
| Phase 9 | 82 | Email events and failures, mail-server security, reviews, escaping crawl, caching |
| Phase 10 | 58 | Demo dataset on every page, as every role |
| **Total** | **582** | |

**Other checks:**
- **Without email settings:** the order and payment suites were re-run without SMTP settings. The site worked, and the messages were kept as failed.
- **Backup and restore:** a backup was restored into an empty database. Every table's checksum matched, and the restored files were identical.
- **Out-of-scope search:** the code was searched for M-Pesa connections, chat, client self-service downloads, extra roles and outside dependencies. Nothing was found beyond the approved Bootstrap from its CDN and the provider-neutral SMS sender.

**What was not verified:**
- **No real browser:** the automated checks use HTTP requests, so they don't test page layout on phones, accessibility with a screen reader, or the small confirmation script in `app.js`. Checklist items 0–17 cover these by hand.
- **No real providers:** email was tested against a stand-in mail server, and SMS only in its "not configured" state.
- **Docker untested:** the Docker image was not built, and nothing was deployed to Render.

## 6. Still open: needs the owner

1. **Consent wording** (D-041): approve or change the draft. Ideally have it checked against Kenya's Data Protection Act, 2019. Edit `app/config/consent.php` and bump the version when it changes.
2. **Hosting** (D-043):
   - where MySQL will run;
   - the Render persistent disk for `STORAGE_PATH`;
   - ~~whether the `php:8.6-apache` Docker tag exists~~: confirmed on Docker Hub on 2026-12-18;
   - whether to serve Bootstrap locally instead of from the CDN.
3. **Providers:** SMTP details for email, and optionally an SMS provider for access codes.
4. **Backups:** schedule `bin/backup.php` daily and copy the files off the server (docs/BACKUP.md).
5. **Implementation details to confirm** (D-046 to D-051), especially:
   - clients request copies even of files they uploaded themselves;
   - editing client and designer details is Super Admin only;
   - merges can't be undone from the screen;
   - clients with only a phone number get no email;
   - reviews can't be edited after sending.
6. **Commit:** review the working tree and decide how to commit it. Nothing has been committed.

## 7. Known limitations (by design in V1)

- **Gallery images may stay visible briefly:** browsers may keep a withdrawn project's images for up to 5 minutes. The pages themselves disappear immediately (D-041).
- **Email can make an action a little slower:** emails are sent at the end of the request. On hosting without PHP-FPM, the person waits for the mail server, up to 10 seconds per message if it's slow. The action itself has already been saved.
- **Long admin lists are capped:** the notification log shows the latest 200 messages, and the reviews list the latest 300.
- **No storage quotas** (D-040).
- **No self-service password reset by email** (D-035).
- **SMS is used only for access codes** (D-037).

## 8. Confirmation of scope

Nothing listed as out of scope in PROJECT.md §10 was built:
- **M-Pesa:** payments are recorded manually only. The "M-Pesa" method stores the transaction code staff type in. A future integration would add a new payment source to the same payment history.
- **Chat:** there is no internal chat or messaging. Conversations stay off-platform, and staff record the important ones as notes.
- **Downloads:** clients cannot download historical files themselves. Downloads need an approved request, and each decision is recorded.
- **Roles and modules:** there are no roles beyond Super Administrator, designer and client, and no modules beyond the four core areas.
