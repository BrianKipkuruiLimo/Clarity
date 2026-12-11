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

- **Status:** Confirmed working agreement
- **Decision:** Do not begin Phase 1 or write application code until the project owner approves the consolidated requirements and Phase 1 deliverables.
- **Rationale:** Ensures document-first, approval-led development.
- **Alternative considered:** Starting implementation while requirements remain unapproved; not permitted.

## D-017 — Runtime versions

- **Status:** Confirmed
- **Decision:** Use the latest available PHP, MySQL 8.0, and Bootstrap 5.3.3; store timestamps in UTC.
- **Rationale:** Matches the owner's latest-tool preference while retaining the documented MySQL baseline.
- **Alternative considered:** Pinned older PHP or Bootstrap versions; rejected for this implementation.

## D-018 — Polymorphic content model

- **Status:** Confirmed
- **Decision:** Use one `content` table with a `content_type` discriminator for blogs, videos, and podcasts.
- **Rationale:** Provides shared metadata and content-management behavior with one table.
- **Alternative considered:** Three separate content tables or a hybrid shared/type-specific model.

## D-019 — OTP policy

- **Status:** Confirmed
- **Decision:** OTP codes expire after ten minutes and permit five failed attempts; SMS is the delivery channel.
- **Rationale:** Provides bounded, temporary first-time access and matches the approved security parameters.
- **Alternative considered:** Longer expiry, higher attempt limits, email-only delivery, or manual code delivery.

## D-020 — Designer permissions

- **Status:** Confirmed
- **Decision:** Permit broad create, edit, approve, upload, payment, and gallery actions through assigned server-enforced permissions.
- **Rationale:** Supports the owner's preferred broad-permission model while retaining super-administrator control.
- **Alternative considered:** A strict role-only checklist or permanently read-only designers.

## D-021 — Manual payment model

- **Status:** Confirmed
- **Decision:** Record amount, date, method, reference, receipt, calculated balance, and recorder.
- **Rationale:** Preserves enough evidence for V1 payment history and future M-Pesa extension.
- **Alternative considered:** Amount/date-only or less detailed manual records.

## D-022 — Private upload limits

- **Status:** Confirmed
- **Decision:** Limit uploads to 100 MB and PDF, JPG, PNG, SVG, DOCX, XLSX, and ZIP files.
- **Rationale:** Covers stated creative-file needs while keeping storage validation explicit.
- **Alternative considered:** 10 MB or 25 MB limits and narrower file-type allowlists.

## D-023 — SMS integration

- **Status:** Confirmed
- **Decision:** Use a provider-independent HTTP SMS adapter configured by environment variables.
- **Rationale:** Avoids an approved third-party dependency while preserving provider replacement.
- **Alternative considered:** Direct Africa's Talking or Twilio integration.

## D-024 — Catalog structure

- **Status:** Confirmed
- **Decision:** Implement categories, catalog items, specifications, and price history separately.
- **Rationale:** Supports fixed, indicative, and negotiated pricing plus product specifications.
- **Alternative considered:** A flat catalog or category/item-only catalog.

## D-025 — Quotation workflow

- **Status:** Confirmed
- **Decision:** Use draft, sent, under discussion, accepted, and rejected quotation states.
- **Rationale:** Captures negotiation and final acceptance without adding an unapproved expiry state.
- **Alternative considered:** A shorter lifecycle or a separate revision-only state.

## D-026 — Notification channels

- **Status:** Confirmed
- **Decision:** Support email and SMS notification records and delivery adapters.
- **Rationale:** Covers the approved automated notification channels.
- **Alternative considered:** Email-only, SMS-only, or in-app-only notification.

## D-027 — File retention

- **Status:** Confirmed
- **Decision:** Retain project files permanently for the lifetime of the client account.
- **Rationale:** Matches the owner's continuity requirement.
- **Alternative considered:** Seven-year retention or project-completion-plus-two-years retention.

## D-028 — Email delivery

- **Status:** Confirmed
- **Decision:** Use PHP `mail()` for V1 email delivery.
- **Rationale:** Requires no external package or provider integration.
- **Alternative considered:** SMTP adapter, Brevo, SendGrid, or no email integration.

## D-029 — Reviews

- **Status:** Confirmed
- **Decision:** Permit ratings and comments without public-review moderation.
- **Rationale:** Matches the owner's approved V1 workflow.
- **Alternative considered:** Admin moderation or no public reviews.

## D-030 — Gallery publication

- **Status:** Confirmed
- **Decision:** Record no separate gallery-consent record; publication remains an administrator approval controlled by the project flags.
- **Rationale:** Implements the owner's explicit no-consent-record choice.
- **Alternative considered:** Consent text/evidence/withdrawal history or a simple consent boolean.

## D-031 — Backup scope

- **Status:** Confirmed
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
