# DwiAssets MySQL and UKK Verification

## Transaction QR revision status

The transaction-specific borrower QR and six-digit fallback workflow was added after the historical MySQL/performance runs documented below. Those prior MySQL suite counts and benchmark timings do **not** verify the revised workflow and must not be presented as current results. The MySQL suite, concurrency test, and performance benchmark have not yet been rerun for this revision.

Current verification performed for the QR revision:

- `php artisan test --compact tests/Feature/LoanWorkflowTest.php` — passed **23 tests and 169 assertions** against the SQLite `:memory:` test database.
- The test file covers loan and return credential issuance/display, Staff fallback-code lookup, invalid-code rate limiting, QR expiry renewal, type mismatch rejection, borrower denial, and existing partial-return behavior.
- `php artisan test --compact` — passed **54 tests and 299 assertions**, with **5 MySQL-only tests skipped** by the configured SQLite `:memory:` test database.
- `vendor/bin/pint --dirty --format agent` and `npm run build` passed. Vite emitted only the existing optional `fontaine` package notice.
- Full MySQL suite against `dwiassets_test` — passed **59 tests and 337 assertions**, with no skips. The existing independent-connection handoff race test also passed: one success, one rejection, and no duplicate handoff/audit state.
- The revised benchmark ran against 1,000 physical units and 100 pending loans, using ten local PHP workers and 100 samples per endpoint. See the current results below.

## Current transaction QR revision benchmark

PRD KPI-06 sets a local p95 limit of **2,000 ms** for catalog-list and QR-validation requests. The benchmark used ten local PHP workers on loopback, with ten concurrent requests in each of ten rounds. Lookup and physical-unit handoff were timed separately; each returned the expected redirect (HTTP 302). The fixture was limited to `dwiassets_test`.

| Endpoint | Samples | Min (ms) | Median (ms) | p95 (ms) | Max (ms) | HTTP results |
|---|---:|---:|---:|---:|---:|---|
| Catalog list | 100 | 466.27 | 569.28 | **807.51** | 821.92 | 100 × 200 |
| Borrower transaction-QR lookup | 100 | 444.90 | 573.38 | **718.82** | 855.41 | 100 × 302 |
| Unit handoff after transaction-QR lookup | 100 | 481.80 | 572.70 | **1,513.01** | 1,810.70 | 100 × 302 |

All three measured p95 values were below 2,000 ms in the ten-worker local setup. The benchmark does not represent a school LAN or a single-worker deployment. `tests/Support/mysql_performance_verify.php` confirmed 1,000 units, 900 available units, 100 borrowed units, 100 handed-over loans, 100 loan-unit links, and 100 handoff audit entries after the run.

## Scope and isolation

- The application database in `.env.example` is `dwiassets`; the isolated verification database was `dwiassets_test`.
- MySQL connectivity was checked against `127.0.0.1:3306` using the local `.env` credentials before testing. The server reported MySQL 8.4.3.
- `dwiassets_test` was created with `utf8mb4` and `utf8mb4_unicode_ci`. All MySQL migrations, tests, and performance fixtures below targeted that schema only.
- The main `dwiassets` database was not migrated, seeded, wiped, or otherwise modified. `.env` was left unchanged; credentials were supplied only as process environment overrides and are intentionally not recorded here.
- `phpunit.xml` keeps the standard suite on SQLite `:memory:`. MySQL test commands override those settings for the current process only.

PowerShell setup used the host, port, username, and password from the local `.env`, while explicitly overriding the database name:

```powershell
$env:DB_CONNECTION = 'mysql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_DATABASE = 'dwiassets_test'
$env:DB_USERNAME = '<local .env DB_USERNAME>'
$env:DB_PASSWORD = '<local .env DB_PASSWORD>'
$env:DB_URL = ''

php artisan migrate:fresh --force --no-interaction
```

The database creation settings were:

```sql
CREATE DATABASE dwiassets_test
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
```

## MySQL migration, routines, and constraints

The clean migration completed successfully on MySQL 8.4.3. The full MySQL-backed suite then passed **54 tests and 276 assertions** with no skips.

The suite exercised:

- Functions `fn_stok_tersedia`, `fn_hari_terlambat`, and `fn_hitung_denda`, including normal and boundary/late-fee cases.
- All four loan/return audit triggers (`trg_loans_ai`, `trg_loans_au`, `trg_returns_ai`, `trg_returns_au`).
- All seven stored procedures: `sp_setujui_peminjaman`, `sp_tolak_peminjaman`, `sp_ajukan_pengembalian`, `sp_proses_pengembalian`, `sp_tolak_pengembalian`, `sp_koreksi_unit`, and `sp_tetapkan_unit_hilang`. Tests covered successful paths and invalid/rejected operations, including return processing, administrative correction, and lost-unit handling.
- An unknown but well-formed QR in a return request was rejected by the MySQL procedure without creating a return batch or changing the borrowed unit. Repeating an already-completed return rejection was also rejected without changing its original decision.
- Database uniqueness for QR tokens: inserting a second physical unit with an existing `qr_token` raised a `QueryException` on MySQL.

The handoff procedure originally allowed a stale status read during simultaneous handoffs. It now locks the matching physical units in stable QR-token order with `SELECT ... FOR UPDATE`. A forward migration applies this correction to already-migrated databases; the clean migration also drops the existing lost-unit procedure before recreating it, so `migrate:fresh` is repeatable.

## Concurrent approval / handoff race

Two independent PHP worker processes and MySQL connections attempted to hand off the same physical unit concurrently. The test confirmed:

- Exactly **one success** and **one clean rejection** (MySQL signal code `1644`).
- Exactly one loan became `dipinjam`; the competing loan remained `diajukan`.
- Exactly one `loan_units` association and one `loan.handed_over` audit entry were created.

No double-lending, duplicate audit entry, or deadlock was observed.

## Historical local performance benchmark (pre-transaction QR revision)

PRD KPI-06 requires that, with up to 1,000 physical units and 10 concurrent users, the 95th percentile for catalog-list and QR-validation requests is **at most 2,000 ms**.

**Device and runtime:** Windows; Intel Core i5-13420H (13th Gen); 15.6 GiB RAM; PHP 8.4.24; Node 24.14.0; MySQL 8.4.3. The application and database were accessed over loopback (`127.0.0.1`), not over a school LAN.

**Fixture and method:** `tests/Support/mysql_performance_seed.php` created 10 asset types, 1,000 physical units, 10 Petugas, and 100 pending one-unit loans in `dwiassets_test`. The Node runner logged in 10 users, then made 10 batches of 10 concurrent catalog requests and 10 batches of 10 concurrent QR handoff POSTs. Thus each endpoint has 100 measured samples. Login and setup are excluded from request timings. The QR measurement is the actual handoff POST, including server-side token validation and transaction commit. Percentiles use the nearest-rank implementation in the runner.

| Local server setup | Endpoint | Samples | Min (ms) | Median (ms) | p95 (ms) | Max (ms) | HTTP results |
|---|---|---:|---:|---:|---:|---:|---|
| One `artisan serve` process | Catalog list | 100 | 230.89 | 1,477.80 | 2,642.73 | 3,427.50 | 100 × 200 |
| One `artisan serve` process | QR handoff validation | 100 | 230.30 | 1,463.21 | 2,651.77 | 4,149.06 | 100 × 302 |
| Ten local `artisan serve` processes (one per user) | Catalog list | 100 | 774.49 | 924.86 | **1,108.47** | 1,139.08 | 100 × 200 |
| Ten local `artisan serve` processes (one per user) | QR handoff validation | 100 | 818.24 | 989.59 | **1,373.24** | 1,400.83 | 100 × 302 |

The one-process run exceeded the PRD limit because the PHP built-in server serializes concurrent requests. With the ten-process local worker pool, both p95 values met the ≤2,000 ms target. The result is therefore **met with the ten-worker setup, not met with a single worker**; the worker configuration must be representative of the intended demo deployment.

After the pooled run, `tests/Support/mysql_performance_verify.php` confirmed exactly 1,000 units, 900 available units, 100 borrowed units, 100 handed-over loans, 100 loan-unit links, and 100 handoff audit entries.

Reproduction commands (after applying the process-local DB overrides above):

```powershell
# Only while DB_DATABASE is explicitly set to dwiassets_test:
php artisan migrate:fresh --force --no-interaction

$env:DWIA_BENCH_DATA_PATH = Join-Path $env:TEMP 'dwiassets-benchmark-pooled.json'
php tests/Support/mysql_performance_seed.php

# Start ten separate workers on ports 8765 through 8774, all with the same
# process-local dwiassets_test DB overrides.
$env:DWIA_BENCH_BASE_URLS = (8765..8774 | ForEach-Object { "http://127.0.0.1:$_" }) -join ','
node tests/Support/mysql_performance_benchmark.mjs
php tests/Support/mysql_performance_verify.php
```

The benchmark schema was freshly migrated before seeding. The test data remains in `dwiassets_test` for inspection; it is not production data.
After the full MySQL suite ran, `dwiassets_test` was freshly migrated and seeded again for inspection. Its final state has 1,000 units and 100 pending one-unit loans; the 100-loan post-handoff counts above were verified immediately after the pooled benchmark, before the suite reset.

The current benchmark runner now measures catalog listing, Staff transaction-QR lookup, and unit handoff after lookup as separate endpoints. Re-run it against `dwiassets_test` before using any performance result for the revised workflow.

## Historical full validation summary (pre-transaction QR revision)

Commands run:

```powershell
# With the process-local dwiassets_test MySQL overrides above:
php artisan test --compact

# In a clean/default shell; phpunit.xml selects SQLite :memory:
php artisan test --compact

vendor\bin\pint --format agent database\migrations\2026_12_31_052950_create_dwiassets_mysql_functions_and_audit_triggers.php database\migrations\2026_12_31_054247_add_lost_unit_mysql_procedure.php database\migrations\2026_12_31_063054_harden_mysql_handoff_unit_locking.php tests\Feature\LoanWorkflowTest.php tests\Feature\MySqlRoutineTest.php tests\Support\mysql_approve_process.php tests\Support\mysql_performance_seed.php tests\Support\mysql_performance_verify.php

npm run build
```

| Check | Result |
|---|---|
| Full MySQL suite against `dwiassets_test` | Passed: 55 tests, 283 assertions |
| Full default SQLite suite | Passed: 50 tests, 246 assertions; 5 MySQL-only tests skipped |
| Pint on the changed PHP migrations and test/support files | Passed |
| `npm run build` | Passed; Vite 8.4.6 built production assets |

Vite printed a non-blocking notice that the optional `fontaine` package is not installed for optimized font fallbacks; the build completed successfully.

## Manual UKK evidence still required

Automated tests do not replace physical/browser evidence. Capture and attach the following before the UKK demonstration:

- Browser screenshots of the relevant role-based flows and visible success/rejection states.
- A real camera scan on the target browser/device (served from `localhost` or HTTPS as required by browser secure-context rules).
- A real USB keyboard-wedge QR scanner test, if that hardware will be used.
- A printed QR label check for human-readable inventory code, physical legibility, and successful scanning.
- Browser/device compatibility evidence for the actual demonstration machines and network.
