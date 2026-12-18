# Project Backlog

Items are grouped by planning status. Nothing in this backlog authorizes implementation by itself.

## V1 — done (awaiting owner review)

- [x] Requirements, architecture and decisions on every open specification item (D-034 to D-051).
- [x] Phases 1–10 implemented and verified locally (docs/COMPLETION-REPORT.md).
- [x] Gallery consent controls implemented and tested (D-041).
- [x] Backup script and restore procedure, restore tested (docs/BACKUP.md).
- [x] Manual acceptance checklist (docs/TEST-CHECKLIST.md).
- [x] Automated end-to-end tests (`tests/run.sh`, 582 checks).

## V1 — needs the project owner

- [ ] Approve or change the gallery consent wording; ideally a Data Protection Act check (D-041).
- [ ] Confirm the MySQL host and the Render persistent disk for `STORAGE_PATH` (D-043). The `php:8.6-apache` image tag exists (checked 2026-12-18).
- [ ] Provide SMTP credentials (email) and, optionally, an SMS provider (access codes).
- [ ] Confirm implementation details D-046 to D-051.
- [ ] Walk through docs/TEST-CHECKLIST.md, including the browser-only checks (layout on phones, accessibility).
- [ ] Review and commit the working tree.

## Before going live

- [ ] Build the Docker image and deploy to a staging environment; run the checklist there over HTTPS.
- [ ] Create the real Super Administrator with `php bin/create-super-admin.php` (never load the demo seeds).
- [ ] Schedule `bin/backup.php` daily with off-server copies; test one restore.
- [ ] Decide on production monitoring and where PHP error logs go.
- [ ] Optionally run `tests/run.sh` in a CI job on every push (needs a runner with Docker).

## Deferred / future versions

- [ ] Actual M-Pesa Daraja integration (payments already record a source and reference, so an integration adds a new source).
- [ ] Self-service password reset by email, if wanted.
- [ ] Self-service historical file downloads, if approved.
- [ ] Internal messaging only if the project owner later requests it.
- [ ] Additional roles or finer-grained team administration if required.
- [ ] Blog/video/podcast content module (kept on the `cms-module` branch, D-045).
