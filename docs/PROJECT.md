# Clarity Media Place — Project Scope and Goals

**Document status:** Draft for owner review  
**Project version:** Version 1 (V1)  
**Current phase:** Requirements clarification / pre-Phase-1 planning

## 1. Project purpose

Clarity Media Place is a web platform that showcases completed branding, design, artwork, and print projects in a curated public gallery. It also gives every client/company a persistent account that retains previous work and important project records, supporting continuity and repeat business.

## 2. Target users

- Creative studios and design companies.
- Designers and creative freelancers.
- Client companies and individual business clients.

## 3. Core platform areas

### 3.1 Public showcase

- Company landing page and information.
- Curated gallery of completed branding, graphic design, artwork, and printing projects.
- Individual project detail/case-study pages.
- Gallery categories and relevant project specifications.
- **Reference This Project** action: a visitor can use a published project as inspiration when submitting an order or quotation request.
- A project may be published only after the client has given permission. The Super Administrator manages publication.

### 3.2 Customer order desk / POS

- Catalog of available creative products and services.
- Direct order submission.
- Quotation requests.
- Brief and reference-material submission.
- Product/service specifications and quantities where applicable.
- Customer reviews and feedback (detailed workflow to be specified).

### 3.3 Client continuity account

- One account per client/company.
- Initial access is established using a temporary verification code issued/assigned by an administrator.
- After successful verification, the client creates a permanent password.
- Account records include:
  - Client/company details and contact information.
  - Brand logos and other brand assets.
  - Previous orders and quotations.
  - Agreed prices and payment records.
  - Original design briefs.
  - Design drafts and revision history.
  - Final approved artwork.
  - Printing specifications.
  - Important discussions, instructions, and decisions recorded by authorized staff.
- Clients can view historical records. Historical file downloads are requested through the administrator; they are not direct self-service downloads in V1.

### 3.4 Administration and design-team area

- V1 supports a Super Administrator.
- In a solo studio, the Super Administrator may also perform the designer role.
- A studio/company may have multiple designer accounts under one Super Administrator.
- Designers can view all company projects and orders.
- The Super Administrator controls what each designer is permitted to do.
- Exact permission granularity and administration screens remain to be specified.

## 4. Order and quotation model

Both direct orders and quotation requests are supported.

The designer prepares a quotation. The customer and designer discuss and agree on the amount. The platform must distinguish the initial quoted amount from the final agreed amount and preserve quotation revisions and acceptance history.

Pricing may vary by product or service; there is no assumption that all catalog items have fixed prices.

## 5. V1 order lifecycle

The following workflow was approved during requirements clarification:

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

The system should preserve a traceable status history, including the status change time and responsible account. Detailed transition rules and whether all stages apply to every service remain to be specified.

## 6. Communication

Client-designer conversations take place outside the platform, for example through WhatsApp, telephone, email, or in-person meetings. V1 does not include an internal chat system.

The platform may provide a combination of manual communication and automated notifications. The notification events, channels, provider integrations, and consent requirements remain to be specified. Important agreements and instructions should be recorded in the relevant project/order history by an authorized user.

## 7. Payments

V1 supports manual payment recording by an authorized administrator/designer. Payment records are linked to the relevant client and order and should support payment history and outstanding balances.

Actual M-Pesa integration is deferred to a future version. V1 architecture should avoid blocking a later integration.

## 8. File storage and downloads

- V1 files are stored on the same hosting server as the website.
- Where hosting configuration permits, private client files should be outside the public web root and delivered through authorized server-side access.
- Clients request historical downloads through the administrator.
- The platform should record download requests and their review/outcome.
- File version history and retention rules require detailed specification.

## 9. Technology constraints

- Backend: native PHP.
- Database: MySQL.
- Frontend: HTML5, CSS3, Bootstrap, JavaScript.
- No frameworks, build tools, or external dependencies without the project owner's explicit approval.

## 10. Out of scope for V1 unless separately approved

- Actual M-Pesa payment integration.
- Internal client-designer chat/messaging.
- Direct self-service downloads of historical files.
- Any additional roles or modules not included in the approved V1 requirements.

## 11. Success goals

V1 should provide a secure and maintainable foundation for:
- Presenting approved creative work publicly.
- Converting gallery interest into enquiries and orders.
- Managing quotations and agreed prices.
- Maintaining durable client/project continuity records.
- Supporting a solo designer or a design company with multiple permission-controlled designers.

## 12. Open specification items

The following require further definition during requirements and architecture work:
- Exact OTP delivery channel, expiry, attempt limits, and recovery process.
- Client account recovery and contact verification.
- Designer permission matrix and assignment workflow.
- Detailed notification events and delivery channels.
- Catalog structure and which services use fixed, indicative, or negotiated pricing.
- Quotation states, revision rules, expiry, and acceptance evidence.
- Payment fields, receipts, and balance calculations.
- Upload limits, allowed file types, storage quotas, retention, backup, and restore procedures.
- Consent wording, evidence, withdrawal, and permitted gallery usage.
- Reviews workflow and moderation.
- Hosting environment and supported PHP/MySQL/Bootstrap versions.
