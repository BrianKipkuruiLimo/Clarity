# Project Backlog

Items are grouped by planning status. Nothing in this backlog authorizes implementation by itself.

## Immediate — before Phase 1

- [x] Review and approve the consolidated V1 requirements.
- [x] Review and approve Phase 1 deliverables.
- [x] Confirm the initial hosting/runtime environment: latest PHP, MySQL 8.0, Bootstrap 5.3.3, UTC.
- [x] Confirm the proposed repository layout as the application layout.

## Phase 1 — requirements and architecture (proposed)

- [x] Produce a complete Software Requirements Specification.
- [x] Define system context and module architecture.
- [ ] Define company/studio, Super Administrator, designer, and client account relationships.
- [ ] Define designer permission matrix and assignment rules.
- [x] Design the MySQL entity relationship model.
- [x] Specify OTP issuance, SMS delivery, expiry, throttling, verification, and account recovery.
- [x] Specify quotation negotiation, revision, acceptance, and order conversion.
- [x] Specify order status transitions and audit history.
- [ ] Execute and verify project/gallery consent controls.
- [x] Specify file storage, private delivery, versioning, and download requests.
- [ ] Implement backup and restoration procedure if future approved.
- [x] Specify manual payment recording and future M-Pesa extension points.
- [x] Specify notification channels and provider-independent delivery adapters.
- [x] Specify unmoderated customer ratings and comments.
- [ ] Execute and verify page-by-page UI/UX behavior.
- [x] Produce security and privacy requirements.
- [x] Update architecture and decision documentation after approval.

## Later implementation planning

- [ ] Define database migration and deployment process.
- [ ] Define test strategy and acceptance criteria.
- [ ] Define backup and restoration test procedure.
- [ ] Define production monitoring and operational logging.
- [ ] Define accessibility and responsive-browser test coverage.

## Deferred / future versions

- [ ] Actual M-Pesa Daraja integration.
- [ ] Consider additional roles and finer-grained team administration if required.
- [ ] Revisit gallery consent and publishing workflow if business policy changes.
- [ ] Revisit self-service historical file downloads if approved.
- [ ] Consider internal messaging only if the project owner later requests it.
