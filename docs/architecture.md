# V1 Architecture

The application uses native PHP, MySQL, server-rendered HTML, Bootstrap 5.3.3, and vanilla JavaScript.

- Public routes: gallery and project details.
- POS routes: catalog, order submission, quotation request, and reviews.
- Account routes: OTP verification, password setup, project history, and reorder.
- Admin routes: orders, quotations, payments, files, gallery publishing, designers, and permissions.
- Private files are stored under `storage/private` and delivered only through authorization-controlled PHP routes.
- Database access is centralized in `app/core/Database.php` and uses PDO prepared statements.
