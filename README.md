# DwiAssets

DwiAssets is a Laravel application for tracking school IT equipment by physical unit. Its initial foundation includes username-based session authentication, role-protected dashboards, an inventory schema, and a searchable availability catalog.

## Requirements

- PHP 8.3 or later
- Composer
- Node.js and npm
- MySQL 8.x (InnoDB)

## Local setup

1. Copy `.env.example` to `.env` and set the MySQL connection values. The default application timezone is `Asia/Jakarta`; change `APP_TIMEZONE` only if the school operates in another timezone.
2. Set `DWIASSETS_INITIAL_ADMIN_NAME`, `DWIASSETS_INITIAL_ADMIN_USERNAME`, and `DWIASSETS_INITIAL_ADMIN_PASSWORD` in `.env` to provision the first local administrator. Do not commit these values.
3. Run:

   ```sh
   composer install
   php artisan key:generate
   php artisan migrate
   php artisan db:seed
   npm install
   npm run build
   php artisan serve
   ```

The database seeder creates the administrator only when all three initial-admin environment values are present. It does not create an account with a built-in password.
Run `php artisan schedule:work` in a separate local terminal so requests not handled on their submission day are marked expired. Production should invoke `php artisan schedule:run` every minute.

## Implemented foundation

- Login/logout with session regeneration, login throttling, and activity records.
- Admin, Petugas, and Peminjam role checks enforced on the server.
- Admin user management with role assignment, activation controls, and audit records.
- Admin inventory management for categories, asset types, and physical units.
- Admin inventory unit search and filters for category, asset type, status, and condition.
- Unit-first categories, assets, and inventory with opaque QR tokens.
- Loan, per-unit handoff, partial-return batch, return-item, and activity-log schema.
- Availability catalog showing only active assets and counting units that are both `tersedia` and `baik`.
- Borrower loan requests and staff handoff/rejection with same-day enforcement.
- Partial borrower returns and staff QR-token re-verification, condition recording, and late-fee snapshots.
- Petugas transaction monitoring, date/status/borrower/asset filters, print-ready reports, and per-unit return history.
- Administrator audit-log viewing with newest-first pagination.
- Admin QR labels with opaque-token SVG codes, single/bulk printing, and readable inventory codes.
- User-started camera scanning on handoff and both return steps, with scan deduplication and manual token entry fallback.
- Petugas/Admin lost-unit exception processing with reason, audit history, and loan status reconciliation.
- Admin oversight pages for all loans and return batches, including read-only transaction and unit details.
- MySQL-only migrations install stock/late-fee functions, loan/return audit triggers, and stored procedures for handoff, return processing, administrative unit correction, and lost-unit exceptions. Loan request creation, cancellation, and expiry still use Laravel transactions.

The automated suite uses SQLite, so it verifies the Laravel transaction path but does not execute MySQL routines. Validate the MySQL migration and procedures against a dedicated test database before deploying; the local MySQL database was not changed during implementation.

## Tests

Run the focused feature tests with:

```sh
php artisan test --compact tests/Feature/Admin/QrLabelTest.php tests/Feature/LoanWorkflowTest.php
```
