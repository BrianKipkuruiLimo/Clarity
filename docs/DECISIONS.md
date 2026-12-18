# Architectural Decision Register

This register captures decisions confirmed by the project owner during requirements clarification. Items marked **Proposed** are not approved decisions.

## D-001 — Technology stack

- **Status:** Confirmed
- **Decision:** Use native PHP, MySQL, HTML5, CSS3, Bootstrap, and JavaScript.
- **Rationale:** This is the project owner's non-negotiable technology contract.
- **Alternative considered:** Framework-based application or a build-tool-driven frontend; not permitted without explicit approval.

## D-002 — Client authentication

- **Status:** Confirmed at policy level; detailed security parameters open
- **Decision:** Administrator issues a temporary verification code. After successful verification, the client creates a permanent password.
- **Rationale:** Establishes controlled initial access and then gives the client a persistent login credential.
- **Alternative considered:** Reusable access code or OTP-only login; not selected.
- **Open details:** Delivery channel, expiry, attempt limits, storage, resend, recovery, and account verification.

## D-003 — Client account ownership

- **Status:** Confirmed
- **Decision:** One account per client/company.
- **Rationale:** Client records and project continuity belong to the client/company.
- **Alternative considered:** Multiple individual client users under one company account; not selected for V1.

## D-004 — Persistent client records

- **Status:** Confirmed
- **Decision:** Retain company/contact details, brand assets, orders, quotations, agreed prices, payment records, briefs, drafts, revisions, approved artwork, print specifications, and important recorded instructions/discussions.
- **Rationale:** The platform is a long-term client continuity and creative records system.
- **Alternative considered:** Retaining only current orders; rejected as inconsistent with the platform purpose.

## D-005 — Historical file downloads

- **Status:** Confirmed
- **Decision:** Clients request historical file downloads through the administrator.
- **Rationale:** Allows controlled release of client assets and records.
- **Alternative considered:** Direct self-service downloads; not selected for V1.

## D-006 — Order intake

- **Status:** Confirmed
- **Decision:** Support both direct orders and quotation requests.
- **Rationale:** Some products/services can be ordered directly while custom creative work needs quotation and discussion.
- **Alternative considered:** Quotation-only or direct-order-only intake; neither covers the agreed use cases.

## D-007 — Pricing and quotation negotiation

- **Status:** Confirmed
- **Decision:** The designer prepares a quotation; designer and customer discuss and agree the amount. Pricing approach may vary by product/service.
- **Rationale:** Creative work can require custom scoping and negotiation.
- **Alternative considered:** Fixed catalog pricing for all work; not selected.
- **Technical consequence:** Preserve quoted amount, revisions, and final agreed amount separately.

## D-008 — Studio administration and designer accounts

- **Status:** Confirmed
- **Decision:** Support a solo setup where the Super Administrator is also the designer, and a company setup with one Super Administrator and multiple designer accounts.
- **Rationale:** Supports both freelancers and larger design teams.
- **Alternative considered:** Permanently limiting the platform to one administrator/designer; not selected.

## D-009 — Designer visibility and permissions

- **Status:** Confirmed at policy level; detailed matrix open
- **Decision:** Designers can view all company projects and orders. The Super Administrator controls what actions each designer may perform.
- **Rationale:** Enables team-wide awareness while retaining centralized control.
- **Alternative considered:** Restricting designers to viewing only assigned projects; not selected.
- **Technical consequence:** Use server-enforced, configurable permissions; do not rely only on hidden UI controls.

## D-010 — V1 order lifecycle

- **Status:** Confirmed
- **Decision:** Use the approved ten-stage workflow:
  1. Order received.
  2. Brief under review.
  3. Quotation sent.
  4. Awaiting client approval/payment.
  5. Design in progress.
  6. Draft submitted for review.
  7. Revision requested, if applicable.
  8. Client approval.
  9. Production/printing.
  10. Completed/delivered.
- **Rationale:** Provides a shared view of progress from intake to delivery.
- **Alternative considered:** Unstructured status updates; not selected.
- **Open details:** Transition rules and applicability of stages to different service types.

## D-011 — Gallery publication consent

- **Status:** Confirmed
- **Decision:** Obtain client permission before publishing a completed project in the public gallery. The Super Administrator manages publication.
- **Rationale:** Protects client confidentiality and respects client approval.
- **Alternative considered:** Automatic publication after completion; not selected.
- **Future note:** The workflow may be reconsidered in a future version.

## D-012 — Reference This Project

- **Status:** Confirmed
- **Decision:** Include a Reference This Project action in V1.
- **Rationale:** Lets visitors use a published project as inspiration when submitting an enquiry/order.
- **Technical consequence:** Store a reference to the source project record on the resulting enquiry/order.

## D-013 — V1 payment handling

- **Status:** Confirmed
- **Decision:** Record payments manually in V1. Prepare the architecture for future M-Pesa integration, but do not implement the integration in V1.
- **Rationale:** Keeps V1 scope manageable while preserving a path to payment automation.
- **Alternative considered:** Full M-Pesa integration in V1; deferred.

## D-014 — Client communication

- **Status:** Confirmed
- **Decision:** Client-designer conversations happen outside the platform. Combine manual communication with automated notifications. Record important agreements and instructions in the platform.
- **Rationale:** Avoids building an internal chat feature while retaining important project decisions.
- **Alternative considered:** Internal platform messaging; not included in V1.
- **Open details:** Notification events, delivery channels, and service integrations.

## D-015 — V1 file storage location

- **Status:** Confirmed
- **Decision:** Store project files on the same hosting server as the website.
- **Rationale:** Matches the initial hosting approach.
- **Security recommendation:** Keep private files outside the public web root where hosting configuration permits and deliver them through authorized server-side access.
- **Alternative considered:** Separate object/file-storage service; not selected for V1.

## D-016 — Phase gate and code authorization

- **Status:** Satisfied: the owner authorized phased V1 implementation on 2026-12-18. Previously: Confirmed working agreement
- **Decision:** Do not begin Phase 1 or write application code until the project owner approves the consolidated requirements and Phase 1 deliverables.
- **Rationale:** Ensures document-first, approval-led development.
- **Alternative considered:** Starting implementation while requirements remain unapproved; not permitted.

## D-017 — Runtime versions

- **Status:** Confirmed
- **Decision:** Use the latest available PHP, MySQL 8.0, and Bootstrap 5.3.3; store timestamps in UTC.
- **Rationale:** Matches the owner's latest-tool preference while retaining the documented MySQL baseline.
- **Alternative considered:** Pinned older PHP or Bootstrap versions; rejected for this implementation.

## D-018 — Polymorphic content model

- **Status:** Parked outside V1 by D-045 (2026-12-18). Previously: Confirmed
- **Decision:** Use one `content` table with a `content_type` discriminator for blogs, videos, and podcasts.
- **Rationale:** Provides shared metadata and content-management behavior with one table.
- **Alternative considered:** Three separate content tables or a hybrid shared/type-specific model.

## D-019 — OTP policy

- **Status:** Superseded by D-034 (2026-12-18). Previously: Confirmed
- **Decision:** OTP codes expire after ten minutes and permit five failed attempts; SMS is the delivery channel.
- **Rationale:** Provides bounded, temporary first-time access and matches the approved security parameters.
- **Alternative considered:** Longer expiry, higher attempt limits, email-only delivery, or manual code delivery.

## D-020 — Designer permissions

- **Status:** Superseded by D-036 (2026-12-18). Previously: Confirmed
- **Decision:** Permit broad create, edit, approve, upload, payment, and gallery actions through assigned server-enforced permissions.
- **Rationale:** Supports the owner's preferred broad-permission model while retaining super-administrator control.
- **Alternative considered:** A strict role-only checklist or permanently read-only designers.

## D-021 — Manual payment model

- **Status:** Refined by D-039 (2026-12-18). Previously: Confirmed
- **Decision:** Record amount, date, method, reference, receipt, calculated balance, and recorder.
- **Rationale:** Preserves enough evidence for V1 payment history and future M-Pesa extension.
- **Alternative considered:** Amount/date-only or less detailed manual records.

## D-022 — Private upload limits

- **Status:** Superseded by D-040 (2026-12-18). Previously: Confirmed
- **Decision:** Limit uploads to 100 MB and PDF, JPG, PNG, SVG, DOCX, XLSX, and ZIP files.
- **Rationale:** Covers stated creative-file needs while keeping storage validation explicit.
- **Alternative considered:** 10 MB or 25 MB limits and narrower file-type allowlists.

## D-023 — SMS integration

- **Status:** Confirmed
- **Decision:** Use a provider-independent HTTP SMS adapter configured by environment variables.
- **Rationale:** Avoids an approved third-party dependency while preserving provider replacement.
- **Alternative considered:** Direct Africa's Talking or Twilio integration.

## D-024 — Catalog structure

- **Status:** Refined by D-039 (2026-12-18). Previously: Confirmed
- **Decision:** Implement categories, catalog items, specifications, and price history separately.
- **Rationale:** Supports fixed, indicative, and negotiated pricing plus product specifications.
- **Alternative considered:** A flat catalog or category/item-only catalog.

## D-025 — Quotation workflow

- **Status:** Superseded by D-038 (2026-12-18). Previously: Confirmed
- **Decision:** Use draft, sent, under discussion, accepted, and rejected quotation states.
- **Rationale:** Captures negotiation and final acceptance without adding an unapproved expiry state.
- **Alternative considered:** A shorter lifecycle or a separate revision-only state.

## D-026 — Notification channels

- **Status:** Superseded by D-037 (2026-12-18). Previously: Confirmed
- **Decision:** Support email and SMS notification records and delivery adapters.
- **Rationale:** Covers the approved automated notification channels.
- **Alternative considered:** Email-only, SMS-only, or in-app-only notification.

## D-027 — File retention

- **Status:** Confirmed
- **Decision:** Retain project files permanently for the lifetime of the client account.
- **Rationale:** Matches the owner's continuity requirement.
- **Alternative considered:** Seven-year retention or project-completion-plus-two-years retention.

## D-028 — Email delivery

- **Status:** Superseded by D-037 (2026-12-18). Previously: Confirmed
- **Decision:** Use PHP `mail()` for V1 email delivery.
- **Rationale:** Requires no external package or provider integration.
- **Alternative considered:** SMTP adapter, Brevo, SendGrid, or no email integration.

## D-029 — Reviews

- **Status:** Superseded by D-042 (2026-12-18). Previously: Confirmed
- **Decision:** Permit ratings and comments without public-review moderation.
- **Rationale:** Matches the owner's approved V1 workflow.
- **Alternative considered:** Admin moderation or no public reviews.

## D-030 — Gallery publication

- **Status:** Superseded by D-041 (2026-12-18). Previously: Confirmed
- **Decision:** Record no separate gallery-consent record; publication remains an administrator approval controlled by the project flags.
- **Rationale:** Implements the owner's explicit no-consent-record choice.
- **Alternative considered:** Consent text/evidence/withdrawal history or a simple consent boolean.

## D-031 — Backup scope

- **Status:** Superseded by D-040 (2026-12-18). Previously: Confirmed
- **Decision:** Do not implement backup automation in V1.
- **Rationale:** The owner deferred backup implementation while retaining documented hosting responsibilities.
- **Alternative considered:** Manual database/file backup scripts or hosting-only backups.

## D-032 — Private file delivery

- **Status:** Confirmed
- **Decision:** Store private files outside the public web root and deliver them only through authorized PHP paths.
- **Rationale:** Prevents direct URL access and supports least-privilege download control.
- **Alternative considered:** Public storage with web-server denial or guessable public URLs.

## D-033 — Render deployment target

- **Status:** Confirmed for deployment preparation; database provider remains open
- **Decision:** Prepare the application for Render as a Docker-based PHP web service. Continue using MySQL 8 and store private uploads on persistent storage outside the public document root.
- **Rationale:** Render runs PHP applications through Docker, while the project technology contract requires PHP and MySQL. The service needs persistent storage for client uploads.
- **Alternative considered:** A native PHP runtime or replacing MySQL with Render-managed PostgreSQL; neither fits the current Render/runtime and database decisions.
- **Open details:** MySQL host/provider, persistent-disk size, production credentials, and the initial Super Administrator setup process.

---

The decisions below were approved by the project owner on 2026-12-18. The owner's V1 build instructions reopened the earlier entries as open specification items, and the owner approved these defaults to replace them.

## D-034 — Access codes (OTP)

- **Status:** Confirmed (2026-12-18); supersedes D-019
- **Decision:** Only an administrator can issue a code; the public login page cannot request one. When a code is issued it is shown once to the administrator, so it can be relayed by WhatsApp or phone, and it is also sent by SMS when an SMS provider is configured. Codes are 6 digits, valid for 24 hours, and burned after 5 wrong attempts. Verification attempts are rate-limited per IP address. Codes are stored as an HMAC keyed with `APP_KEY`. Disabled or locked accounts cannot use codes. Each issue records who issued it, for whom, why and when.
- **Rationale:** Communication is off-platform (D-014), so the administrator must be able to relay a code by hand. A self-service public code request allowed brute-force account takeover, a critical issue found in the code review.
- **Alternative considered:** The 10-minute, SMS-only code of D-019, which fails whenever SMS is not configured or delivery is slow.

## D-035 — Account recovery

- **Status:** Confirmed (2026-12-18)
- **Decision:** A client contacts the studio, an administrator checks who they are off-platform, then issues a code with purpose "recovery". Using the code lets the client set a new password and signs out their other sessions. There is no self-service email reset in V1. The Super Administrator recovers designer accounts. The Super Administrator's own account is recovered with `php bin/create-super-admin.php --reset` on the server.
- **Rationale:** Mail delivery is not yet confirmed, and identity checks already happen off-platform.
- **Alternative considered:** An emailed reset link; deferred until email delivery is confirmed.

## D-036 — Designer permission matrix

- **Status:** Confirmed (2026-12-18); supersedes D-020
- **Decision:** Designers can always view every project and order. Grantable permissions: `manage_orders`, `manage_quotations`, `manage_payments`, `upload_files`, `review_download_requests`, `manage_catalog`, `moderate_reviews`. Reserved for the Super Administrator: client accounts, designer accounts, permissions, access codes, gallery publication and consent. Each order can show an optional "assigned designer", for information only. Grants and revocations are recorded in `audit_log`.
- **Rationale:** Least privilege (AGENTS.md section 5), with permissions that map to real screens.
- **Alternative considered:** The broad create/edit/approve/gallery grants of D-020.

## D-037 — Notifications

- **Status:** Confirmed (2026-12-18); supersedes D-026 and D-028
- **Decision:** Event notifications go by email, through a small built-in SMTP sender that reads the `SMTP_*` settings (no external package). SMS is used for access codes. Events: order received (to studio and client); quotation sent or revised; status changed to Awaiting approval/payment, Draft submitted or Completed; payment recorded; download request approved or rejected. Messages are queued in `notifications` and attempted straight away. Failures are listed for staff to retry. Messages are transactional only.
- **Rationale:** PHP `mail()` (D-028) does not work in the Docker image, which has no sendmail (docs/RENDER_DEPLOYMENT.md).
- **Alternative considered:** `mail()` with a sendmail relay, or a third-party email API (an external dependency).

## D-038 — Quotations

- **Status:** Confirmed (2026-12-18); supersedes D-025
- **Decision:** One quotation per order, with statuses draft, sent, accepted, rejected and expired. Every revision is immutable and numbered. The first revision sent sets `initial_amount`, which is never changed. Acceptance copies the accepted revision's amount to `final_agreed_amount` and `orders.agreed_amount`. Validity defaults to 14 days. Acceptance evidence is either the client clicking Accept in their account (user, time, IP address, revision) or staff recording it with a channel, a note and optional evidence file. Fixed-price direct orders do not need a quotation.
- **Rationale:** Meets the requirement to keep the initial quote, the final agreed amount and acceptance history separate. The previous code overwrote the initial amount.
- **Alternative considered:** D-025's states, which have no expiry and no acceptance evidence.

## D-039 — Catalog pricing and payments

- **Status:** Confirmed (2026-12-18); refines D-021 and D-024
- **Decision (catalog):** Each item is fixed (price shown, can be ordered directly with a quantity), indicative ("from" price, ordering creates a quotation request) or negotiated (quotation only). Items can have specification fields (text, number, choice, yes/no), and the client's answers are saved with the order. KES only; no tax calculation.
- **Decision (payments):** Each payment records amount (above zero), date paid (may be in the past), method (cash, M-Pesa recorded manually, bank transfer, cheque, card, other), reference (unique per method among confirmed payments), notes and an optional proof file. The company comes from the order, and the database enforces that. Payments are never deleted; mistakes are voided with a reason. Balance = agreed amount minus confirmed payments, calculated rather than stored. Overpayment shows as credit. Receipts are printable pages numbered `RCP-<year>-<payment id>`. `source`, `provider_transaction_id` and `provider_payload` are reserved so M-Pesa can be added later as another source.
- **Rationale:** Avoids the stored `balance_after` going stale and allows future integration without a new payment table (D-013).
- **Alternative considered:** Storing a running balance per payment.

## D-040 — Files, downloads and backups

- **Status:** Confirmed (2026-12-18); supersedes D-022 and D-031
- **Decision:** Client uploads: PDF, JPG, PNG, DOCX and ZIP, up to 20 MB each, 10 per submission. Staff uploads: those plus SVG, XLSX, AI, PSD and EPS, up to 100 MB each. Gallery images: JPG, PNG and WebP, up to 10 MB each. The extension and the type detected by the server must agree. Files are kept outside the web root and served only through authorizing PHP, always as downloads except gallery images. Every upload is a new version; deletion is a Super Administrator-only soft delete. Files are retained for the life of the account (D-027). No storage quotas in V1. An approved download request lets the client download the file at most 3 times within 7 days, or staff can mark it as sent off-platform. A backup script and restore steps will be provided.
- **Rationale:** Narrower client limits reduce risk; staff need design formats. Backups are needed for a continuity platform.
- **Alternative considered:** A single 100 MB policy for everyone (D-022); no backup tooling (D-031).

## D-041 — Gallery consent

- **Status:** Confirmed (2026-12-18); supersedes D-030
- **Decision:** Consent is recorded per project: wording version and exact text, whether the company name may be shown, how it was given (client in their account, or staff recording off-platform permission with channel and evidence), who gave it and when. A project cannot be published without active consent. Withdrawal by the client is possible at any time and unpublishes the project immediately; the record is kept. Draft wording, awaiting owner approval and ideally a Data Protection Act check: *"I permit Clarity Media Place to display the selected images and description of this project in its public online portfolio [with / without our company name]. I can withdraw this permission at any time from my account, and the project will then be removed from the gallery."*
- **Rationale:** PROJECT.md section 3.1 requires client permission before publication, and the owner's V1 instructions require it to be recorded.
- **Alternative considered:** No consent record (D-030).
- **Implementation notes (Phase 3, 2026-12-18):** The wording lives in `app/config/consent.php` with a version string (`v1-draft`); `{studio}` is replaced by the studio company's name. Changing the wording means changing the version; existing consents keep the text they agreed to. Giving consent never publishes by itself: the Super Administrator still decides. Staff-recorded consent needs a channel, a note of who agreed and when, and a confirmation tick; an evidence file is optional and is never shown to the client. Public pages require *both* `gallery_status = 'published'` and an active consent, so a project is hidden even if some path failed to unpublish it. Public gallery images may be cached by browsers for up to 5 minutes, so a withdrawn project's images can linger that long in a visitor's browser cache.

## D-042 — Reviews

- **Status:** Confirmed (2026-12-18); supersedes D-029
- **Decision:** Only a client with a completed order can leave a review, one per order. Reviews start as pending. The Super Administrator, or a designer with `moderate_reviews`, approves or rejects them. Only approved reviews are public, shown with the company name unless the client chose to stay anonymous.
- **Rationale:** Prevents spam and reviews of other clients' work. The owner's V1 instructions call for moderation.
- **Alternative considered:** Unmoderated public reviews (D-029).

## D-043 — Runtime and hosting details

- **Status:** Confirmed (2026-12-18); refines D-017 and D-033
- **Decision:** PHP 8.2 or newer with `pdo_mysql` and `fileinfo`; `curl` for SMS. The code does not require `mbstring`. MySQL 8.0 or newer. Bootstrap 5.3.3 from jsDelivr with Subresource Integrity hashes. Storage is UTC; dates are shown in `APP_TIMEZONE`. Private storage path is `STORAGE_PATH`, which must be outside `public/`.
- **Open details:** MySQL host, the Render persistent disk, whether to serve a local copy of Bootstrap, and confirmation that the `php:8.6-apache` Docker tag exists. It could not be verified from the development machine.

## D-044 — Guest enquiries

- **Status:** Confirmed (2026-12-18)
- **Decision:** Visitors without an account can submit a quotation request with name, company, phone and email. This creates an unverified company, a pending client account and the order. Staff confirm the contact off-platform, then issue an access code or merge the request into an existing company, keeping one account per company. Direct orders require a signed-in client.
- **Rationale:** D-012 lets visitors reference a project when enquiring.
- **Alternative considered:** Requiring an account before any enquiry.

## D-045 — Code layout and out-of-scope content module

- **Status:** Confirmed (2026-12-18)
- **Decision:** Page scripts live in `app/pages/` and are reached only through `public/index.php`, so they cannot be requested directly whatever the web server configuration. Shared code is in `app/core`, `app/models` and `app/services`, and the shared layout is in `app/views`. The blog/video/podcast content module (D-018) is kept on the `cms-module` branch and is not part of V1 (PROJECT.md section 10).
- **Rationale:** Defence in depth for deployments where `.htaccess` is ignored or the docroot is the repository root.
- **Alternative considered:** Keeping page scripts in `public/` behind an `.htaccess` deny rule.

## D-046 — Order desk details (Phase 4)

- **Status:** Implemented 2026-12-18; awaiting owner review
- **Decision:**
  - Each order or quotation request covers **one catalog item** (with quantity and specification answers) or a free-form request with no catalog item. A client wanting several items sends several requests. The `order_items` table already allows several lines, so a basket can be added later without a schema change.
  - Guest enquiries (D-044) require name, company and phone; **email is optional**, because phone/WhatsApp is the main channel and not every small client uses email.
  - If a guest's phone or email already belongs to an account, the request is saved under a new unverified company with no account, and staff see a warning naming the matching client. It is not attached to the existing account automatically, because anyone can type someone else's number. The visitor sees the same confirmation either way, so the form does not reveal who has an account.
  - Spam protection: 5 guest submissions per IP address per hour (existing `guest_enquiry_per_ip` limit) and a hidden honeypot field. No CAPTCHA, which would need an external service.
  - A direct order at a fixed price records the agreed amount (quantity × current catalog price) when it is placed; later price changes do not alter it. A fixed-price item with no current price is treated as needing a quotation.
  - Staff can download any client file from the order page; every download is written to the audit log. Studio staff cannot submit orders through the public order desk; entering orders on a client's behalf belongs with the Phase 8 client pages.
- **Rationale:** Smallest design that meets PROJECT.md 3.2 and D-039/D-044 without new dependencies.
- **Alternative considered:** A multi-item basket; attaching guest requests to a matching account automatically.

## D-047 — Order stage moves, notes and quotation workflow (Phase 5)

- **Status:** Implemented 2026-12-18; awaiting owner review
- **Decision (stages):** Normal moves, available to anyone with `manage_orders`:
  - Order received → Brief under review
  - Brief under review → Awaiting approval/payment, or Design in progress
  - Awaiting approval/payment → Design in progress
  - Design in progress → Draft submitted
  - Draft submitted → Revision requested, or Client approval
  - Revision requested → Design in progress, or Draft submitted
  - Client approval → Production/printing, or Completed/delivered (digital-only work)
  - Production/printing → Completed/delivered
  
  *Quotation sent* is entered and left only through the quotation: sending moves the order there, acceptance moves it to *Awaiting approval/payment*, and declining moves it back to *Brief under review*. No order can reach *Awaiting approval/payment* or later without an agreed price. Any other move is a **correction**: Super Administrator only, with a required note, shown in the history as "Correction: …". Each change checks that the order is still at the stage the person saw, so two people acting at once cannot overwrite each other.
- **Decision (quotations):** Staff with `manage_quotations` create revisions as line items (description, quantity, unit price; total calculated) or as a single total, with scope notes and a validity date (default 14 days). A revision can be saved as a draft or sent; once saved it is never changed. Revisions can be sent while the order is at *Order received*, *Brief under review* or *Quotation sent*, until a revision is accepted. Expiry is applied when the quotation is next viewed, so no scheduled job is needed; a new revision reopens an expired or declined quotation. The client accepts in their account (ticking a confirmation box; the user, time, IP address, browser and exact revision are stored) or staff record a decision with a channel, a note and optional evidence. Decisions are always about the newest sent revision; an older one is refused.
- **Decision (notes):** Order notes (instruction, agreement, decision, general), with the channel where it was said and a client-visible or staff-only flag, are never edited or deleted. The assigned designer is informational and can be changed by `manage_orders`.
- **Not in this phase:** Staff upload of drafts, final artwork and print files, and recorded print specifications, come with the client continuity account (Phase 7). No notifications are sent yet (Phase 9), so staff tell the client a quotation is ready.
- **Rationale:** Keeps the order stage and the quotation consistent, and preserves the first quote, every revision and every decision (D-038).
- **Alternative considered:** Letting staff move freely between any stages, or a fixed linear sequence with no corrections.

## D-048 — Manual payment details (Phase 6)

- **Status:** Implemented 2026-12-18; awaiting owner review
- **Decision:**
  - Payments are recorded on the order page by the Super Administrator or a designer with `manage_payments`. The company always comes from the order, and the database refuses a mismatch.
  - A reference is required for M-Pesa (8–12 letters and numbers), bank transfers and cheques; it is stored upper-case without spaces, and the same method and reference cannot be confirmed twice. Proof files (e.g. an M-Pesa message screenshot) are staff-only.
  - The payment date cannot be in the future. Payments can be recorded before a price is agreed (e.g. a deposit); then no balance is shown.
  - Paying more than the balance needs an extra confirmation and then shows as credit.
  - Payments are never edited or deleted. Voiding needs a reason, keeps the row and removes it from the balance; a voided reference can be recorded again.
  - Receipts are printable pages numbered `RCP-<year recorded>-<payment id>`, visible to all staff and to the paying client. Voided receipts are clearly marked. Clients see their payment history and balances due under *Payments* in their account.
  - Balances are calculated from confirmed payments every time, in whole cents.
  - For M-Pesa later: an integration inserts rows with a new `source` value and its `provider_transaction_id` (unique per source) into the same table, so balances, receipts and history need no change.
- **Rationale:** D-039, with the details needed to prevent double entry and silent edits.
- **Alternative considered:** Editable payments; a stored running balance.

## D-049 — Client continuity record, files and download requests (Phase 7)

- **Status:** Implemented 2026-12-18; awaiting owner review
- **Decision:**
  - Staff with `upload_files` upload drafts, final artwork and print-ready files to an order, and brand assets to the client company. Each upload can be a new version of an earlier file of the same kind on the same record; versions form a chain (v1, v2, v3…) and none is overwritten. Each file is marked client-visible or staff-only (staff-only by default only for evidence and proof files; the upload forms default to visible).
  - Print specifications (size, material, colours, sides, finish, quantity, bleed, notes) are recorded by `manage_orders`; a change is a new version and earlier versions stay visible.
  - Removing a file is Super Administrator only, needs a reason, hides it everywhere and keeps the stored copy. Pending download requests for it are declined automatically and an approved download stops working.
  - Clients see, per order: status history, brief and specifications, client-visible files with their versions, print specifications, client-visible notes, first quoted and agreed price, payments and receipts, and quotation history. Brand assets have their own page. "Order this again" links back to the catalog item.
  - Clients never download directly. They request a copy of a file (one open request per file); staff with `review_download_requests` approve (3 downloads within 7 days), record it as sent another way, or decline with a reason the client sees. Downloads are counted atomically and audited. This also applies to files the client uploaded themselves, for consistency with D-005.
  - A studio-side client record page (`/admin/clients/view`) shows the company's details, account, orders with balance due, projects and brand assets.
- **Rationale:** PROJECT.md 3.3 and D-005/D-040.
- **Alternative considered:** Letting clients download their own uploads and final artwork directly.

## D-050 — Studio administration: editing, visitor merges, catalog and staff-entered orders (Phase 8)

- **Status:** Implemented 2026-12-18; awaiting owner review
- **Decision:**
  - Editing client and designer details is Super Administrator only, because it changes what they sign in with. A client's company contact and account email/phone are updated together.
  - A visitor's unverified record is either verified (becomes an active client; an access code is issued as usual) or merged into an existing active client. A merge moves the visitor's orders (files and payments follow through `ON UPDATE CASCADE` on the order–company foreign keys), company-level files and download requests, archives the visitor record (never deleted), disables any visitor login and revokes its open codes, and is audited. It is refused if the visitor record has gallery projects, and only unverified records can be merged. Merging is not reversible from the screen.
  - The catalog is managed by `manage_catalog`; every designer can view it. Items, categories and ordering questions are deactivated, never deleted. A price change closes the current price and adds a new one, so the history is kept and past orders keep their snapshot prices. A negotiated item may have no price; fixed and indicative items must have one.
  - Staff with `manage_orders` can enter an order or quotation request for a client (for requests received by phone, WhatsApp, email or in person). It uses the same validation as the public form, is recorded with source `staff` and `created_by` = the staff member, and the first history entry names them. Direct orders follow the same rule as for clients (fixed price only).
- **Rationale:** PROJECT.md 3.4 (Super Administrator controls accounts) and 3.2 (catalog, orders); D-046 left merging and catalog management to this phase.
- **Alternative considered:** Deleting duplicate visitor records instead of merging (loses the request history), and letting designers edit client contact details (weaker control over sign-in identities).

## D-051 — Notification delivery, review moderation details and backups (Phase 9)

- **Status:** Implemented 2026-12-18; awaiting owner review
- **Decision:**
  - Emails go to the client account's address, or the company contact's when there is no account. Disabled accounts, archived records and phone-only clients get no email. New-order alerts go to `STUDIO_NOTIFY_EMAIL`, or every active Super Administrator.
  - Messages are written in the same database transaction as the action, then sent after the page's work is done (after the response where the server supports it). If sending fails or SMTP is not configured, the action still succeeds and the message is kept as failed with the server's reason; staff with `manage_orders` resend it. A message is never sent twice.
  - Unencrypted SMTP is only allowed to a relay on the same machine; otherwise STARTTLS or TLS with certificate verification is required.
  - Reviews: rating 1–5, optional comment up to 2,000 characters, shown with the company name or anonymously. Clients cannot edit a review after sending it. Rejecting needs a studio-only note. An approved review can be hidden later and a rejected one approved; each change is audited.
  - Backups are a pure-PHP script (the Docker image has no `mysqldump`) run on a schedule by the host; copying them off the server is the operator's responsibility (docs/BACKUP.md).
- **Rationale:** D-037, D-040 and D-042, with the details they left open.
- **Alternative considered:** Sending email inside the transaction (holds database locks during a network call and can email about an action that is then rolled back); a background worker process (needs a process manager the hosting may not provide).

