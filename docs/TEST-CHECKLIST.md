# V1 Manual Test Checklist

Use this to check every V1 requirement yourself. Each check lists where the requirement comes from (PROJECT.md section or decision), what to do, and what should happen. Tick each box as you go. Anything that does not behave as written is a defect: note the check number.

Allow about two to three hours for the full list. Sections 1–3 set things up; after that the sections can be done in any order.

## 0. Before you start

- [ ] **0.1 Load the demo database** (README, *Local setup*): `schema.sql`, then `seed-demo.sql`, then `php bin/seed-demo-images.php`, then `php bin/seed-demo-orders.php`. The last command lists six orders, ORD-000001 to ORD-000006.
- [ ] **0.2 Start the site** and open it in two browsers, or in one normal and one private window, so you can be staff and client at the same time.

**Demo accounts** (password `DemoPass-2026!` for all):

| Account | Role |
|---|---|
| `admin@demo.test` | Super Administrator |
| `designer@demo.test` | Designer: orders, quotations, uploads |
| `viewer.designer@demo.test` | Designer with no permissions (view only) |
| `client@demo.test` | Client: Acacia Coffee Roasters |
| Baobab Fitness (`+254711000002`) | Pending client with no password yet |

**Demo orders:**

| Order | Situation |
|---|---|
| ORD-000001 | Coffee bag redesign: finished job with full history and an approved review |
| ORD-000002 | Business cards, a direct order: a draft is waiting for the client's review |
| ORD-000003 | Cafe menu boards: a quotation is waiting for the client's decision |
| ORD-000004 | Baobab gym flyer: entered by the studio, brief under review |
| ORD-000005 | Wedding invitations: from a new visitor, waiting to be verified |
| ORD-000006 | Gift boxes: a visitor used Acacia's phone number (for testing a merge) |

## 1. Public showcase (PROJECT.md 3.1)

- [ ] **1.1 Landing page.** Open `/`. It shows an introduction, "How it works", recent work, client reviews and gallery categories.
- [ ] **1.2 Gallery.** Open **Gallery**. Only published projects appear. Filter by a category, and use the page numbers if there are enough projects.
- [ ] **1.3 Case study.** Open a project. It shows the images, description, specifications and related work. The private demo project (project 3) does not appear anywhere, and opening `/project?slug=` with its slug gives "not found".
- [ ] **1.4 Reference This Project.** On a project page, click **Reference this project**. The quote form opens with the project shown as the reference.
- [ ] **1.5 Images are not guessable files.** Right-click a gallery image and open it in a new tab. The address is `/media/gallery?...`, served by the application, not a file path.
- [ ] **1.6 About page.** Open `/clarity/about`.

## 2. Accounts, sign-in and access codes (3.3, 3.4, D-034, D-035)

- [ ] **2.1 Sign in and out.** As `admin@demo.test`, sign in, then sign out using the menu. Signing out works only from the button: opening `/account/logout` in the address bar does not sign you out.
- [ ] **2.2 Wrong password.** Try a wrong password 6 times. Sign-in is blocked for a while and the message does not reveal whether the account exists.
- [ ] **2.3 New client onboarding.**
  1. As the admin, go to **Accounts → Add client** and create a client with your own test phone number.
  2. Go to **Access codes** and issue a code. It is shown once only.
  3. In the other browser, open `/account/access-code` and enter the phone number and the code.
  4. Set a password.
  - Result: you are signed in to the client account.
  - Using the same code again fails.
  - A wrong code 5 times burns the code (D-034).
- [ ] **2.4 Code expiry.** Under **Access codes**, the history shows each code's issuer, reason, and its state: used, cancelled or expired.
- [ ] **2.5 Account recovery (D-035).** Issue a "recovery" code for the demo client and use it to set a new password.
  - Result: the client's other signed-in browser is signed out, and the old password stops working.
- [ ] **2.6 Super Admin recovery.** On the server, run `php bin/create-super-admin.php --reset`. It lets you set a new Super Admin password. The Access codes page refuses to issue a code to the Super Admin.
- [ ] **2.7 Disabling an account.** Disable `viewer.designer@demo.test` while it is signed in elsewhere.
  - Result: on its next click it is signed out and cannot sign back in.
  - Enable it again afterwards.
- [ ] **2.8 Editing details (D-050).** As the admin:
  1. Open the Acacia client record and choose **Edit details**. Change the email.
  2. The client can now sign in with the new email.
  3. Try to use `designer@demo.test` as the client's email. It is refused.
  4. Under **Accounts → Designers**, open **Edit** and correct a designer's name.

## 3. Designer permissions (3.4, D-036)

- [ ] **3.1 View everything.** Sign in as `viewer.designer@demo.test`. You can open every order, client record, payment, project, catalog item and review.
- [ ] **3.2 But change nothing.** As the view-only designer:
  - the order page has no stage, quotation, payment or upload controls;
  - **New order for a client** is missing;
  - the Catalog shows no edit forms.
- [ ] **3.3 Super Admin areas hidden and blocked.** As any designer:
  - **Accounts**, **Access codes**, **Designer permissions** and **Gallery categories** are missing from the menu;
  - typing their addresses, such as `/admin/permissions`, gives "access denied".
- [ ] **3.4 Granting.** As the admin, on **Designer permissions**, tick "Record and void payments" for the view-only designer.
  - Result: on that designer's next page load, the payment form appears on orders.
  - The change appears in the audit log; check the database table `audit_log` if needed.
- [ ] **3.5 Solo studio.** The admin account can do everything a designer can (D-008).

## 4. Order desk (3.2, D-039, D-044, D-046)

- [ ] **4.1 Catalog.** Open **Services**. Items show "KES x per unit" (fixed), "From KES x" (indicative) or "Price on quotation" (negotiated).
- [ ] **4.2 Direct order.** As the client, order business cards.
  - Answer the specification questions and enter a quantity below the minimum: it is refused.
  - Then use a valid quantity. The total is price × quantity.
  - The confirmation page shows the order number once; refreshing it goes back to the catalog.
- [ ] **4.3 Quotation request with files.** As the client, request a quote for "Something else". Attach a PDF and an image.
  - Then attach a text file renamed to `.pdf`. It is refused, and no order is created.
- [ ] **4.4 Negotiated items.** For a negotiated item (Logo design), only a quotation request is possible, even when signed in.
- [ ] **4.5 Visitor request (D-044).** Signed out, request a quote giving a name, company, phone and email.
  - Result: it is accepted.
  - Signed out, a direct order asks you to sign in.
  - Six requests in a row from the same connection: the sixth is refused for an hour.
- [ ] **4.6 Staff-entered order (D-050).** As `designer@demo.test`, go to **Orders → New order for a client** and enter an order for Acacia.
  - Its history says "Entered by the studio on the client's behalf".
  - The client sees it in their account.
- [ ] **4.7 Prices stay as ordered.** As the admin, change the business card price under **Catalog**. ORD-000002 still shows the original price.

## 5. Order lifecycle (PROJECT.md 5, D-010, D-047)

- [ ] **5.1 Ten stages.** On any order, the stage card lists the next allowed stages only. Take a new direct order through every stage to "Completed / delivered":
  1. Brief under review
  2. Awaiting approval/payment
  3. Design in progress
  4. Draft submitted
  5. Revision requested
  6. Design in progress
  7. Draft submitted
  8. Client approval
  9. Production/printing
  10. Completed
- [ ] **5.2 Traceable history.** The order's history lists every change, with the time and the account that made it.
- [ ] **5.3 Price before work.** On a quotation request with no agreed price, "Design in progress" is refused with an explanation.
- [ ] **5.4 Two people at once.** Open the same order in two tabs and change the stage in one. Changing it in the other tab is refused with "Someone else changed this order".
- [ ] **5.5 Corrections.**
  - A designer cannot move an order backwards outside the normal path.
  - The admin can, but only with a note. The history shows it as a correction.
- [ ] **5.6 Recorded conversations (PROJECT.md 6).** Add an "agreement" note with channel WhatsApp, visible to the client, and a staff-only note.
  - The client sees only the first one.
  - Notes cannot be edited or deleted.

## 6. Quotations (PROJECT.md 4, D-038)

- [ ] **6.1 Initial vs agreed amount.** Open ORD-000001. The quotation shows the initial quote (KES 45,000) and the final agreed amount (KES 40,000) separately, with both revisions and the acceptance.
- [ ] **6.2 Drafts are private.** On a new quotation request, save a quotation as a draft. The client cannot see it until you send it.
- [ ] **6.3 Revisions.**
  1. Send revision 1.
  2. As the client, decline it.
  3. Send revision 2. The initial amount stays at revision 1's figure.
  4. As the client, accept revision 2. Accepting needs the confirmation box.
  - Result: the order moves to "Awaiting approval/payment" and the agreed amount is set.
- [ ] **6.4 Acceptance evidence.**
  - **Client acceptance:** the decision shows who accepted it, when, and from which IP address.
  - **Staff-recorded acceptance:** on another order, record the client's acceptance as staff with channel "Phone", a note and an optional evidence file. It shows as recorded by staff.
- [ ] **6.5 Expiry.** In the database, set a sent quotation's `valid_until` to yesterday.
  - The client can no longer accept it and it shows as expired.
  - Sending a new revision reopens it.
- [ ] **6.6 Waiting list.** As the client, the dashboard lists ORD-000003 under "Quotations waiting for your decision".

## 7. Payments (PROJECT.md 7, D-039, D-048)

- [ ] **7.1 Record a payment.** On ORD-000003 (after accepting its quotation) or a new order, record a part payment by M-Pesa, with the transaction code and a proof image.
  - The balance updates.
  - A receipt number such as RCP-2026-000004 is assigned.
- [ ] **7.2 Validation.**
  - A zero amount, a future date, or a missing M-Pesa code is refused.
  - The same M-Pesa code twice is refused, naming the receipt that already has it.
- [ ] **7.3 Overpayment.** Paying more than the balance needs the "record the extra as credit" box. The extra then shows as credit.
- [ ] **7.4 Voiding.** Void a payment with a reason.
  - It stays in the history, struck through and marked void.
  - The balance goes back up.
  - It cannot be deleted.
- [ ] **7.5 Receipts.** Open a receipt from the studio and from the client account, and print it. A voided receipt is clearly marked VOID.
- [ ] **7.6 Lists.** **Studio → Payments** filters by method and status. Its **Balances due** tab lists unpaid orders.
- [ ] **7.7 Client view.** As the client, **Payments** lists their payments and receipts only.

## 8. Client continuity account (3.3, D-049)

As `client@demo.test`, open ORD-000001 and check that it shows each of these:

- [ ] **8.1** Company details, with brand assets under **Brand assets**: the logo is at v2 and v1 is listed under earlier versions.
- [ ] **8.2** Previous orders and quotations: the **Orders** list and **Quotation history**.
- [ ] **8.3** Agreed price and payment records, with receipts.
- [ ] **8.4** The original brief and specifications.
- [ ] **8.5** Drafts and revision history: "Bag concepts" at version 2 with version 1 listed, and the stage history showing "Revision requested".
- [ ] **8.6** Final approved artwork and print-ready files.
- [ ] **8.7** Print specifications: size, material, colours and bleed.
- [ ] **8.8** Notes recorded by staff (client-visible only).
- [ ] **8.9 Other companies' records are hidden.** Change the address to `/account/orders/view?id=4`, Baobab's order. It says "not found".
- [ ] **8.10 Staff-only files.** As a designer, upload a file to an order with "Show in the client's account" unticked. The client does not see it.

## 9. Files and download requests (PROJECT.md 8, D-040, D-049)

- [ ] **9.1 No self-service downloads.** As the client, files have a **Request a copy** button, not a download link. Copying a staff download link (`/admin/files/download?id=…`) into the client's browser is refused.
- [ ] **9.2 Request and approve.**
  1. As the admin, open **Download requests**. The demo request for "Final bag artwork" is waiting. Approve it.
  2. As the client, the file now has a download button. It works 3 times within 7 days, then stops.
- [ ] **9.3 Other outcomes.**
  - Decline a request with a reason: the client sees the reason.
  - Mark another request "sent another way": no download button appears.
- [ ] **9.4 Recorded outcomes.** Each request shows who reviewed it, when, the outcome, and how many times the file was downloaded.
- [ ] **9.5 Upload checks.**
  - A file whose contents don't match its extension is refused.
  - Client uploads over 20 MB are refused.
  - SVG, AI, PSD and EPS are accepted from staff only.
- [ ] **9.6 Removing a file.** As the admin, remove a file with a reason.
  - It disappears for the client.
  - Its open requests are declined.
  - Its stored copy is kept on disk.
  - Designers cannot remove files.
- [ ] **9.7 Private storage.** On the server, the files live under `STORAGE_PATH`, outside `public/`, with random file names.

## 10. Gallery publication and consent (3.1, D-041)

- [ ] **10.1 No consent, no publishing.** As the admin, open the private project "Coffee bag packaging". **Publish** is refused because there is no consent.
- [ ] **10.2 Client consent.** As the client, open **My projects**, then that project, then give permission (with or without the company name).
  - The exact wording and its version are recorded.
  - The admin can now publish it, and it appears in the gallery.
- [ ] **10.3 Withdrawal.** As the client, withdraw permission.
  - The project leaves the gallery immediately.
  - The consent history keeps both records.
- [ ] **10.4 Staff-recorded consent.** As the admin, record permission given by WhatsApp, with an evidence file. It shows as recorded by staff.

## 11. Visitors: verify or merge (D-044, D-050)

- [ ] **11.1 Merge.** As the admin, open ORD-000006. A warning says the phone matches Acacia Coffee Roasters, with a link to merge. Follow it, check that Acacia is selected, and merge.
  - The order now belongs to Acacia and appears in the client's account.
  - The visitor record is archived.
- [ ] **11.2 Verify.** Open ORD-000005, then the client record, then **Verify as a new client**.
  - The record becomes active.
  - Issuing an access code (2.3) then gives Wanjiku an account.
- [ ] **11.3 Designers can't merge or verify.** As a designer, these controls are not shown, and posting them directly is refused.

## 12. Catalog management (3.2, D-050)

- [ ] **12.1** As the admin, add a category and an item with fixed pricing.
  - Without a price it is refused.
  - With a price it is created.
- [ ] **12.2** Change its price twice. The price history lists all three prices with dates and who changed them.
- [ ] **12.3** Add a choice question with options, one per line. It appears on the order form.
  - Untick **Active** and it disappears from the form.
  - Past orders keep their answers.
- [ ] **12.4** Deactivate the item. It disappears from **Services**, and its order page says "not found".
- [ ] **12.5** A designer without "manage catalog" can view the Catalog but sees no forms.

## 13. Reviews (3.2, D-042)

- [ ] **13.1 Review a completed order.** Only completed orders can be reviewed. As the client, use the dashboard's "Completed work you can review" link, or the link on a completed order. Opening the review page for ORD-000002 says you can review once it is completed.
- [ ] **13.2 Leave one.** Leave a 4-star anonymous review on a newly completed order.
  - It is not public yet.
  - A second review for the same order is refused.
- [ ] **13.3 Moderation.** As the admin, open **Reviews**.
  - Rejecting needs a note.
  - Approve it: it appears on **Reviews** and the home page as "A client", without the company name.
- [ ] **13.4 Hiding.** Hide an approved review. It leaves the public page, and the client sees it as not published.
- [ ] **13.5 Permission.** A designer needs "Moderate reviews" to approve or reject.

## 14. Notifications (PROJECT.md 6, D-037, D-051)

You need SMTP settings for real delivery. Without them, the checks still work, but every message shows as failed with "not configured".

- [ ] **14.1 Which events send email.** Each of these creates an email under **Studio → Notifications**:
  - a new order (one to the client, one to the studio);
  - sending or revising a quotation;
  - moving an order to "Awaiting approval/payment", "Draft submitted" or "Completed";
  - recording a payment;
  - approving or declining a download request.
  - Other stage changes send nothing.
- [ ] **14.2 Contents.** Open a message. It names the order, and links to the client's account (or the studio order page for studio alerts).
- [ ] **14.3 Failures are visible.** With SMTP off, or set to a wrong host:
  - the action still completes;
  - the message shows as failed with the reason;
  - the overview shows a warning.
- [ ] **14.4 Resending.** Fix the settings and press **Resend failed**. The messages are sent. A view-only designer cannot resend.
- [ ] **14.5 Who gets nothing.** No email goes to a disabled client or to a client with no email address.

## 15. Security checks (AGENTS.md 5)

- [ ] **15.1 CSRF.** Use the browser's developer tools to delete the hidden `_csrf` field from any form, then submit. It is refused.
- [ ] **15.2 Authorization on the server.** As the client, open `/admin/dashboard`: refused. As the view-only designer, post a stage change using the developer tools: refused (HTTP 403).
- [ ] **15.3 Escaping.** Create a visitor request whose company name is `<b>bold</b><script>alert(1)</script>`. Every page shows the text literally; nothing turns bold and no alert appears.
- [ ] **15.4 Sessions.**
  - The session cookie is `HttpOnly`, and `Secure` over HTTPS.
  - After signing in, the session id changes.
  - After signing out, the Back button does not show private pages.
- [ ] **15.5 Passwords.** In the database, `users.password_hash` starts with `$2y$`. No passwords or codes appear in `audit_log` or the server log.
- [ ] **15.6 Secrets.** `git ls-files` shows no `.env` file. All secrets come from environment variables.
- [ ] **15.7 Audit log.** `audit_log` contains entries for:
  - permission changes and account changes;
  - access codes;
  - consent and publication;
  - payments and voids;
  - download decisions and file downloads;
  - merges;
  - catalog changes and review moderation.

## 16. Backup and restore (D-040, docs/BACKUP.md)

- [ ] **16.1** Run `php bin/backup.php --dir=/some/folder`. Three files appear, readable only by you, and `sha256sum -c` passes.
- [ ] **16.2** Restore into an empty database and storage folder by following docs/BACKUP.md. Point the site at them: orders, files and gallery images all work.
- [ ] **16.3** `php bin/backup.php --dir=public/x` is refused, and creates nothing.

## 17. Nothing out of scope (PROJECT.md 10)

- [ ] **17.1** There is no M-Pesa connection: payments are recorded manually only. The "M-Pesa" method just stores the code that was typed in.
- [ ] **17.2** There is no chat or messaging between clients and the studio.
- [ ] **17.3** Clients cannot download historical files without an approved request.
- [ ] **17.4** The only roles are Super Administrator, designer and client. The blog, video and podcast module is not in the site; it is kept on the `cms-module` branch.
