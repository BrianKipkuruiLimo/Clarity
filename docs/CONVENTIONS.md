# Technical and Coding Conventions

**Status:** Baseline conventions; implementation-specific details require approval.

## 1. Approved stack

- Native PHP for server-side functionality.
- MySQL for persistence.
- HTML5, CSS3, Bootstrap, and vanilla JavaScript for the frontend.
- No frameworks, build tools, package managers, or external dependencies unless the project owner approves them first.

Do not assume specific runtime or library versions. Confirm supported PHP, MySQL, and Bootstrap versions before relying on version-specific features.

## 2. PHP conventions

- Use clear, descriptive names and consistent formatting.
- Separate request handling, business rules, database access, and presentation responsibilities.
- Keep configuration and secrets outside publicly accessible directories where possible.
- Use strict input validation at trust boundaries.
- Do not trust request parameters, cookies, uploaded filenames, or client-provided MIME types.
- Handle errors without exposing stack traces, SQL, filesystem paths, credentials, or other sensitive details to users.
- Log operational errors securely without logging passwords, OTPs, session tokens, or unnecessary personal data.

## 3. Database conventions

- Use prepared statements for every query containing variable input.
- Use transactions for multi-step operations that must succeed or fail together.
- Define primary keys, foreign keys, indexes, and appropriate unique constraints.
- Use explicit relationships for studio/company, designer, client, project, order, quotation, payment, file, consent, and status-history records as appropriate.
- Preserve important history. Do not overwrite prior quotations, agreed prices, draft versions, approvals, or payment events when an audit trail is required.
- Use consistent timestamp handling and document the chosen timezone strategy.
- Database schema changes must be documented and reviewed before execution.

## 4. HTML, CSS, Bootstrap, and JavaScript

- Use semantic HTML5.
- Build responsive layouts with the approved Bootstrap version after it is selected.
- Keep styles organized and avoid unnecessary inline CSS.
- Use vanilla JavaScript unless an additional library is approved.
- Validate important data on the server even when client-side validation exists.
- Ensure forms have labels, clear validation feedback, and keyboard accessibility.

## 5. Security baseline

- Prepared statements for SQL queries.
- Context-appropriate output escaping.
- CSRF protection for state-changing requests.
- Server-side authorization checks for every protected action.
- Secure password storage with `password_hash()` and verification with `password_verify()`.
- Regenerate session IDs after login and configure secure session cookies for HTTPS.
- OTPs must be temporary, single-use, time-limited, rate-limited, and stored securely. Never log or expose active OTP values.
- Upload validation must inspect actual MIME type and enforce an extension allowlist. Generate server-side filenames.
- Prevent path traversal and unauthorized file access.
- Store private files outside the public web root where possible; otherwise apply server-level access restrictions and controlled PHP delivery.
- Keep secrets out of source control.
- Record sensitive administrative actions where appropriate.
- Plan backup and restoration for both MySQL data and uploaded files.

## 6. File and asset handling

- Keep public static assets separate from private client uploads.
- Never use a user-supplied filename as a storage path.
- Maintain metadata linking each file to its owner and relevant project/order/version.
- Define file size, type, retention, and quota policies before implementation.
- Do not overwrite a prior approved artwork or draft when a new version is uploaded.

## 7. Naming and comments

- Use descriptive, consistent names for files, functions, variables, tables, and columns.
- Avoid ambiguous abbreviations.
- Comments should explain why a non-obvious decision exists, not narrate what the code does.
- Document security assumptions and non-obvious business rules close to the relevant implementation.

## 8. Change and review process

- Discuss proposed features and technical changes before coding.
- Wait for explicit approval before implementation.
- Update relevant documentation when an approved decision changes.
- Identify affected modules, database structures, security controls, and migration needs before changing architecture.
- Do not introduce dependencies or change the agreed stack without approval.
