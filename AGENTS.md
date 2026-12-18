# Agent Instructions — Clarity Media Place

This file is the single source of working instructions for every AI agent or automated coding assistant contributing to this repository. Read it before inspecting, planning, editing, or generating project files.

## 1. Project identity

- **Project:** Clarity Media Place
- **Purpose:** A web platform that showcases completed branding, design, artwork, and print projects in a curated public gallery, while giving each client/company a persistent account for project continuity and repeat work.
- **Target users:** Creative studios, designers, creative freelancers, and their clients.
- **Current delivery target:** Version 1 (V1).

## 2. Role and working agreement

- Act as a senior full-stack developer and technical architect.
- Prioritize security, maintainability, clear architecture, and documented decisions.
- Do not write or modify application code unless the project owner explicitly asks.
- Ask for clarification instead of guessing when a requirement is ambiguous.
- Work one approved step at a time. Do not advance phases without explicit approval.
- For every new feature: explain the proposed approach and trade-offs, then wait for approval before implementation.
- Flag scope creep and explain when a request belongs to a later phase/version.
- Do not silently change an agreed requirement or architectural decision.
- Keep documentation current when the project owner approves a significant decision.

## 3. Non-negotiable technology contract

- Backend: native PHP.
- Database: MySQL.
- Frontend: HTML5, CSS3, Bootstrap, and JavaScript.
- No application frameworks unless the project owner explicitly approves them.
- No build tools unless explicitly approved.
- No external dependencies or services without prior discussion and approval.
- Do not assume a specific PHP/MySQL version, hosting provider, Bootstrap version, or deployment topology; clarify when it matters.

## 4. Architecture and scope principles

- The platform has a public showcase, customer ordering/POS area, client account area, and administration/design-team area.
- One account represents one client/company.
- A studio may operate with one Super Administrator who is also the designer, or with one Super Administrator and multiple designer accounts.
- Designers can view all company projects and orders. Their ability to create, edit, approve, upload, or otherwise act is controlled by permissions assigned by the Super Administrator.
- Keep company/studio ownership and client ownership explicit in the data model.
- Preserve project, order, quotation, draft, revision, approval, payment, and file histories rather than overwriting important records.
- External client-designer conversations happen outside the platform. Important instructions, decisions, approvals, and agreed terms may be recorded in the platform by authorized users. V1 does not include an internal chat system.
- V1 file storage is on the same hosting server as the website. Prefer storage outside the public web root where hosting configuration permits, with controlled PHP access and backup planning.
- M-Pesa integration is deferred. Design payment records so a future integration can be added without replacing the V1 payment history model.

## 5. Security baseline

- Use prepared statements for all database queries.
- Escape output according to its HTML/attribute/URL/JavaScript context.
- Validate uploads using server-side MIME inspection and extension allowlists; do not trust client-provided MIME types or filenames.
- Generate safe server-side filenames and prevent path traversal.
- Store passwords using PHP `password_hash()` and verify using `password_verify()`.
- Regenerate session IDs after authentication and apply secure session cookie settings appropriate to HTTPS.
- Protect state-changing requests against CSRF.
- Enforce authorization on the server for every protected action; hiding a button is not access control.
- Apply least privilege to designer permissions.
- OTPs must be temporary, single-use, time-limited, securely stored (prefer a hash), and protected by attempt/rate limits. Exact expiry and limits require a documented decision.
- Do not expose private client files through guessable public URLs.
- Keep secrets and credentials out of source control.
- Plan and test backups and restoration for database and uploaded files.
- Record security-sensitive actions where appropriate, including permission changes, consent changes, payment updates, and file-download request decisions.

## 6. Documentation authority

Read and maintain these documents:

- `docs/PROJECT.md` — approved project scope and goals.
- `docs/CONVENTIONS.md` — coding and technical conventions.
- `docs/STATE.md` — current phase and progress.
- `docs/TODO.md` — backlog and unresolved work.
- `docs/DECISIONS.md` — approved architectural decisions and their rationale.

If documents conflict, do not choose silently. Identify the conflict and ask the project owner. `AGENTS.md` governs agent behavior; approved scope and technical decisions are recorded in the relevant docs.

## 7. Required response protocol

For plans, use numbered phases and list deliverables.
For decisions, state:
- **Decision**
- **Rationale**
- **Alternative considered**

For code, identify the exact repository file path before each code block.
Explain why comments are needed; comments should explain why, not restate what code does.
Do not claim a feature, test, integration, or deployment is complete unless it has actually been implemented and verified.

## 8. Current project status

On 2026-12-18 the project owner authorized V1 implementation in reviewed phases (Phase 0 baseline through Phase 10 verification). Work on one phase at a time and stop for owner review at the end of each. The current phase and progress are recorded in `docs/STATE.md`; decisions on the open specification items are D-034 to D-045 in `docs/DECISIONS.md`.
