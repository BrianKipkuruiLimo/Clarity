# V1 Database Design

The MySQL schema is in `database/schema.sql`.

It includes studio/client companies, accounts and permissions, OTP codes, folders and polymorphic content, catalog categories/items/specifications/prices, projects and private assets, orders and status history, quotations and revisions, payments, download requests, notifications, and reviews.

All timestamps use UTC. Foreign keys use controlled cascade or set-null behavior so persistent history is not silently destroyed.
