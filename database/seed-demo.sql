-- Clarity Media Place: DEMO DATA FOR LOCAL TESTING ONLY. Never load this into production.
--
-- Load after schema.sql into an EMPTY database:
--   mysql --default-character-set=utf8mb4 -u <user> -p clarity_media_place < database/seed-demo.sql
-- Uses fixed ids, so it fails (duplicate key) instead of mixing with real data.
--
-- Every account with a password uses: DemoPass-2026!
--   admin@demo.test            Super Administrator
--   designer@demo.test         Designer with order, quotation and upload permissions
--   viewer.designer@demo.test  Designer with no permissions (view only)
--   client@demo.test           Client: Acacia Coffee Roasters
--   Baobab Fitness (+254711000002) is a pending client with no password, for testing onboarding.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

INSERT INTO companies (id, name, is_studio, contact_name, email, phone, address, status) VALUES
    (1, 'Clarity Media Studio (Demo)', TRUE, 'Sam Admin', 'studio@demo.test', '+254700000001', 'Nairobi', 'active'),
    (2, 'Acacia Coffee Roasters', FALSE, 'Amina Wanjiru', 'hello@acacia.demo.test', '+254711000001', 'Kiambu Road, Nairobi', 'active'),
    (3, 'Baobab Fitness', FALSE, 'Brian Otieno', 'brian@baobab.demo.test', '+254711000002', 'Mombasa', 'active');

INSERT INTO users (id, company_id, name, email, phone, password_hash, role, status, password_changed_at) VALUES
    (1, 1, 'Sam Admin', 'admin@demo.test', '+254700000001',
        '$2y$12$q43DsY9AS4STgRA7ufP4WODp1o9o3SyQ9K7/tV1cln7hMMxejL5Ju', 'super_admin', 'active', UTC_TIMESTAMP()),
    (2, 1, 'Dee Designer', 'designer@demo.test', '+254700000002',
        '$2y$12$q43DsY9AS4STgRA7ufP4WODp1o9o3SyQ9K7/tV1cln7hMMxejL5Ju', 'designer', 'active', UTC_TIMESTAMP()),
    (3, 1, 'Vic Viewer', 'viewer.designer@demo.test', '+254700000003',
        '$2y$12$q43DsY9AS4STgRA7ufP4WODp1o9o3SyQ9K7/tV1cln7hMMxejL5Ju', 'designer', 'active', UTC_TIMESTAMP()),
    (4, 2, 'Amina Wanjiru', 'client@demo.test', '+254711000001',
        '$2y$12$q43DsY9AS4STgRA7ufP4WODp1o9o3SyQ9K7/tV1cln7hMMxejL5Ju', 'client', 'active', UTC_TIMESTAMP()),
    (5, 3, 'Brian Otieno', 'brian@baobab.demo.test', '+254711000002', NULL, 'client', 'pending', NULL);

INSERT INTO user_permissions (user_id, permission, granted_by) VALUES
    (2, 'manage_orders', 1),
    (2, 'manage_quotations', 1),
    (2, 'upload_files', 1);

INSERT INTO catalog_categories (id, name, slug, description, sort_order) VALUES
    (1, 'Branding', 'branding', 'Logos, identities and brand guidelines.', 10),
    (2, 'Graphic design', 'graphic-design', 'Marketing and social media design.', 20),
    (3, 'Printing', 'printing', 'Printed stationery, flyers and large format.', 30),
    (4, 'Artwork & illustration', 'artwork-illustration', 'Original artwork and illustration.', 40);

INSERT INTO catalog_items (id, category_id, name, slug, description, pricing_type, unit_label, min_quantity, sort_order) VALUES
    (1, 1, 'Logo design', 'logo-design', 'A custom logo with up to three initial concepts and two revision rounds.', 'negotiated', 'project', 1, 10),
    (2, 1, 'Brand identity package', 'brand-identity-package', 'Logo, colour palette, typography and a short brand guideline document.', 'indicative', 'package', 1, 20),
    (3, 2, 'Social media graphics', 'social-media-graphics', 'Branded post templates for Instagram, Facebook and LinkedIn.', 'indicative', 'pack of 10', 1, 10),
    (4, 3, 'Business cards', 'business-cards', 'Full-colour business cards, 85 x 55 mm.', 'fixed', 'pack of 100', 1, 10),
    (5, 3, 'A5 flyers', 'a5-flyers', 'Full-colour A5 flyers.', 'fixed', 'pack of 250', 1, 20),
    (6, 3, 'Roll-up banner', 'roll-up-banner', 'Roll-up banner with carry case, print-ready artwork required.', 'fixed', 'banner', 1, 30),
    (7, 4, 'Custom illustration', 'custom-illustration', 'Original illustration for print or digital use.', 'negotiated', 'illustration', 1, 10);

INSERT INTO catalog_prices (item_id, amount, currency) VALUES
    (2, 45000.00, 'KES'),
    (3, 8000.00, 'KES'),
    (4, 2500.00, 'KES'),
    (5, 4500.00, 'KES'),
    (6, 9500.00, 'KES');

INSERT INTO catalog_specifications (item_id, label, field_type, choices, required, help_text, sort_order) VALUES
    (1, 'Business name', 'text', NULL, TRUE, 'Exactly as it should appear in the logo.', 10),
    (1, 'Preferred style', 'text', NULL, FALSE, 'For example: modern, playful, classic.', 20),
    (4, 'Paper', 'choice', JSON_ARRAY('300gsm matte', '350gsm matte', '350gsm gloss'), TRUE, NULL, 10),
    (4, 'Printed sides', 'choice', JSON_ARRAY('Single-sided', 'Double-sided'), TRUE, NULL, 20),
    (4, 'Name(s) to print', 'text', NULL, TRUE, 'One card design per name.', 30),
    (5, 'Paper', 'choice', JSON_ARRAY('130gsm gloss', '170gsm gloss'), TRUE, NULL, 10),
    (5, 'Printed sides', 'choice', JSON_ARRAY('Single-sided', 'Double-sided'), TRUE, NULL, 20),
    (6, 'Size', 'choice', JSON_ARRAY('85 x 200 cm', '100 x 200 cm'), TRUE, NULL, 10),
    (6, 'Artwork supplied', 'boolean', NULL, FALSE, 'Tick if you already have print-ready artwork.', 20),
    (7, 'Intended use', 'choice', JSON_ARRAY('Print', 'Digital', 'Both'), TRUE, NULL, 10),
    (7, 'Size or dimensions', 'text', NULL, FALSE, NULL, 20);

INSERT INTO gallery_categories (id, name, slug, sort_order) VALUES
    (1, 'Branding', 'branding', 10),
    (2, 'Graphic design', 'graphic-design', 20),
    (3, 'Artwork', 'artwork', 30),
    (4, 'Printing', 'printing', 40);

-- Gallery projects (Phase 3). Run `php bin/seed-demo-images.php` afterwards to add placeholder
-- images; the two published projects need them to look right in the gallery.
--   1 Acacia brand identity: published, client gave consent in their account, name shown.
--   2 Baobab launch flyers: published, consent recorded by staff from WhatsApp, name hidden.
--   3 Acacia coffee bag packaging: private, no consent yet (sign in as the client to give it).
INSERT INTO projects (id, company_id, gallery_category_id, title, slug, summary, case_study, completed_on,
                      gallery_status, published_at, published_by, created_by) VALUES
    (1, 2, 1, 'Acacia Coffee Roasters brand identity', 'acacia-coffee-roasters-brand-identity',
     'A warm, hand-drawn identity for a Nairobi specialty roaster: logo, colour palette and stationery.',
     'Acacia wanted a look that felt crafted rather than corporate, to match their small-batch roasting.\n\nWe developed a hand-drawn acacia tree mark, a palette taken from roasted coffee and red soil, and a simple type system that works on bags, cups and the shop sign.',
     '2026-10-15', 'published', '2026-11-01 09:00:00', 1, 1),
    (2, 3, 4, 'Gym launch flyers', 'gym-launch-flyers',
     'Bold A5 flyers for a new gym opening, printed double-sided on 170gsm gloss.',
     'The brief was simple: be impossible to miss on a matatu stage noticeboard. High-contrast colour and one clear offer did the job.',
     '2026-11-20', 'published', '2026-12-01 10:00:00', 1, 2),
    (3, 2, 1, 'Coffee bag packaging', 'coffee-bag-packaging',
     'Kraft-paper bag labels for three single-origin coffees.', NULL,
     '2026-12-05', 'private', NULL, NULL, 2);

INSERT INTO project_specifications (project_id, label, value, sort_order) VALUES
    (1, 'Deliverables', 'Logo, palette, business cards, letterhead', 0),
    (1, 'Formats', 'Print and digital', 1),
    (2, 'Size', 'A5', 0),
    (2, 'Paper', '170gsm gloss', 1),
    (2, 'Quantity', '2,000', 2),
    (3, 'Material', 'Kraft label stock', 0);

INSERT INTO gallery_consents (project_id, company_id, wording_version, wording_text, show_company_name, method, channel,
                              note, granted_by, granted_at, ip_address) VALUES
    (1, 2, 'v1-draft',
     'I permit Clarity Media Studio (Demo) to display the selected images and description of this project in its public online portfolio with our company name. I can withdraw this permission at any time from my account, and the project will then be removed from the gallery.',
     TRUE, 'client_portal', NULL, NULL, 4, '2026-10-30 14:00:00', '127.0.0.1'),
    (2, 3, 'v1-draft',
     'I permit Clarity Media Studio (Demo) to display the selected images and description of this project in its public online portfolio without our company name. I can withdraw this permission at any time from my account, and the project will then be removed from the gallery.',
     FALSE, 'staff_recorded', 'whatsapp', 'Brian confirmed on WhatsApp on 28 Nov 2026; asked that the gym name not be shown.', 1, '2026-11-28 16:30:00', NULL);
