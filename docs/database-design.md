# V1 Database Design

The schema is in `database/schema.sql` (MySQL 8.0, baseline version `0001_v1_baseline`). Later changes go in `database/migrations/` and are recorded in `schema_migrations`.

## Principles

- All timestamps are UTC (D-017).
- History is never deleted. Foreign keys default to RESTRICT, so deleting a company, order or file that other records point to fails. Accounts are disabled, catalog items deactivated, files soft-deleted, payments voided.
- Business rules are enforced in the database where possible:
  - one studio company
  - one client login per company (D-003)
  - one current catalog price per item
  - one active consent per project
  - a payment's company must match its order's company (composite foreign key), and the same for files, consents and reviews
  - no duplicate payment references among confirmed payments
  - positive payment amounts and ratings from 1 to 5

## Tables by area

| Area | Tables |
|---|---|
| Accounts | `companies`, `users`, `user_permissions`, `otp_codes`, `rate_limits`, `audit_log` |
| Catalog | `catalog_categories`, `catalog_items`, `catalog_prices` (history), `catalog_specifications` |
| Showcase | `gallery_categories`, `projects`, `project_specifications`, `project_images`, `gallery_consents` |
| Orders | `orders`, `order_items`, `order_status_history`, `order_notes`, `order_print_specs` |
| Quotations | `quotations`, `quotation_revisions`, `quotation_decisions` |
| Payments | `payments` |
| Files | `files` (all categories, versioned), `download_requests` |
| Other | `notifications`, `reviews`, `schema_migrations` |

## Client continuity records

| Record | Where it lives |
|---|---|
| Company details | `companies` |
| Brand assets | `files` with category `brand_asset`, linked to the company |
| Orders and quotations | `orders`, `order_items`, `quotations`, `quotation_revisions` |
| Agreed prices | `orders.agreed_amount`, `quotations.initial_amount` / `final_agreed_amount` |
| Payments and balance | `payments`; balance = `orders.agreed_amount` minus confirmed payments |
| Briefs and references | `orders.brief`, `files` with category `brief` / `reference` |
| Drafts and revision history | `files` with category `draft` (versioned), `order_status_history`, `order_notes` |
| Final artwork | `files` with category `final_artwork` |
| Print specifications | `order_print_specs` (versioned) |
| Staff notes and decisions | `order_notes` |
