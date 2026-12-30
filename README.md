# DwiAssets

DwiAssets is a Laravel application for tracking school IT equipment by physical unit. Its initial foundation includes username-based session authentication, role-protected dashboards, an inventory schema, and a searchable availability catalog.

## Requirements

- PHP 8.3 or later
- Composer
- Node.js and npm
- MySQL 8.x (InnoDB)

## Local setup

1. Copy `.env.example` to `.env` and set the MySQL connection values.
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

## Implemented foundation

- Login/logout with session regeneration, login throttling, and activity records.
- Admin, Petugas, and Peminjam role checks enforced on the server.
- Admin user management with role assignment, activation controls, and audit records.
- Admin inventory management for categories, asset types, and physical units.
- Unit-first categories, assets, and inventory with opaque QR tokens.
- Loan, per-unit handoff, partial-return batch, return-item, and activity-log schema.
- Availability catalog showing only active assets and counting units that are both `tersedia` and `baik`.

Loan approval, QR rendering/scanning, and the two-party return workflow are not implemented yet.

## Tests

Run the focused feature tests with:

```sh
php artisan test --compact tests/Feature/AuthAndDashboardTest.php tests/Feature/AssetCatalogTest.php
```
