# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

GoDrive — self-drive car rental demo (non-commercial school project, Group 13): a customer site
(`index.html`) and an admin dashboard (`admin.html`) on plain HTML/CSS/vanilla JS, with a PHP 8 +
MySQL backend. No framework, no bundler, no package manager — but there *is* an end-to-end test
suite (see *Tests* below).

**Language convention:** code comments, commit messages and all user-facing strings are written in
Vietnamese first; English is a translation layer in the JS (see *i18n* below). Keep new comments and
strings in Vietnamese to match.

## Commands

```bash
# Run locally (serves both sites + API; PHP 8.0+, no extensions beyond defaults)
php -S localhost:8080 router.php      # customer: /  ·  admin: /admin  ·  /disclaimer.html

# First-time DB setup (MySQL/MariaDB, e.g. XAMPP)
mysql -u root < database/schema.sql   # or phpMyAdmin > Import — DROPs and recreates all tables
# Existing DB: import only the missing upgrades instead, before deploying the code that needs them
#   database/migrate_customer_login.sql    (customers.password_hash)
#   database/migrate_customer_address.sql  (customers.address, bookings.delivery_address)
php database/migrate_json.php         # loads the sample data from data/*.json into MySQL (CLI only, re-runnable)

# Run the end-to-end test suite (needs MySQL running; CLI only)
php tests/run.php                     # all cases; exit 0 = pass, 1 = failures, 2 = boot error
php tests/run.php --filter="đặt xe"   # only cases whose group/name contains this string
php tests/run.php --keep-db           # keep the throwaway test database to inspect it

# Build the hosting upload package -> ../godrive-deploy.zip
powershell -ExecutionPolicy Bypass -File .\build-deploy.ps1   # leaves out api/_config.php and api/_secret.php
```

DB credentials: `api/_config.php` (defaults to XAMPP `root` / no password), overridable via
`GODRIVE_DB_HOST/PORT/NAME/USER/PASS`. Token signing key: `GODRIVE_JWT_SECRET`, else auto-generated
into `data/.jwt_secret`. Dev admin login is `admin` / `admin123`.

Never open `index.html` as a file:// page — the API won't run and the car list stays empty.

There is no linter and no build step for the app itself. CI is only
`.github/workflows/codeql.yml`, which scans **javascript** (the PHP is not scanned) — the test suite
below does **not** run in CI, so run it locally before committing backend changes.

## Tests

`tests/` is a self-contained end-to-end suite (~131 cases in 23 groups, A–W) written on a hand-rolled
harness — no PHPUnit, no Composer. It makes real HTTP requests against a real server and then checks
the database directly. `tests/README.md` has the per-group table; read it before adding cases.

Each run of `tests/run.php` is hermetic and self-cleaning (`tests/lib.php::boot`):

1. Drops and recreates the test database (default `godrive_test`) **from `database/schema.sql`
   itself**, so the schema under test is always the real one. The harness *refuses to run* if pointed
   at `godrive` (the live database).
2. Seeds a fixed dataset — 1 admin, 6 cars, 2 customers, 6 bookings, 5 payments, 1 maintenance job.
   Sample bookings are all in the past so they never block future-dated booking tests. `T::seed()`
   is re-callable mid-run to reset state.
3. Starts its own `php -S 127.0.0.1:8111 router.php` with `GODRIVE_DB_*` pointed at the test database
   and a fixed `GODRIVE_JWT_SECRET`, so `data/.jwt_secret` is never touched.
4. Runs `tests/cases/*.php` in filename order, then drops the database and stops the server.
5. Reads the server log last: **any** PHP Warning / Notice / Fatal / Deprecated fails the whole run,
   even when every assertion passed.

Things to know before editing tests:

- Helpers live on the static `T` class: `T::req / parallel / login / customer / val / row / rows / exec / conn /
  fingerprint`, assertions `T::eq / same / truthy / code / err`, declarations `T::group / T::test`.
  `T::fingerprint()` snapshots all data to assert a rejected request wrote nothing; `T::conn()` opens
  a second connection to hold a row lock.
- Some cases deliberately pin **current** behaviour, not ideal behaviour, and say so with
  `HIỆN TRẠNG` in the name (a deleted admin's token still works until it expires; changing a password
  doesn't revoke tokens; an over-long username is truncated instead of rejected; no booking status
  transition is forbidden). If you change one of those behaviours, update the case too.
- `php -S` is single-threaded, so the "send in parallel" cases only prove the end state is correct.
  Row locking itself is proved by the two cases that hold a lock on a second connection and watch the
  other side block.
- Group U asserts the duplicated-value table below actually stays in sync (`_helpers.php` ↔ schema
  ENUMs ↔ both JS files) and that the three version strings match — so breaking that table breaks a
  test.

## Backend architecture

Five endpoint files, each dispatching on `method()` + `?action=` (no router, no classes):

| File | Covers |
|---|---|
| `api/login.php` | sign-in, `me`, change-password, admin CRUD |
| `api/auth.php` | **customer** register / login / `me` / `?action=address` (email + password, no email confirmation) |
| `api/products.php` | cars / fleet |
| `api/orders.php` | bookings: customer create and `lookup` (own bookings only), admin list, approve/cancel, `mark-rented` |
| `api/users.php` | `?action=payments`, `?action=maintenance`, `?action=reset-password` (temporary customer password), and (no action) customers |

Three shared layers, all pulled in by one `require_once __DIR__ . "/_helpers.php"`:

- **`_helpers.php`** — CORS + JSON headers, `respond()`/`fail()` (both `exit`), HMAC token
  make/verify, `require_auth()` (admin) and `require_customer()`, the input validators (`clean_str`, `valid_name`, `valid_phone`,
  `clean_image_url`, `require_enum`, …), the enum constants and `CUSTOMER_TIERS`. It `require`s the
  other two at the bottom, so including it alone is enough.
- **`_db.php`** — single lazy PDO connection (`db()`), query wrappers (`db_all`, `db_one`,
  `db_value`, `db_exec`, `db_insert`, `db_placeholders`), `db_tx($fn)`, and a global exception
  handler that logs the real error and returns a generic message. **Never interpolate values into
  SQL** — everything goes through `?` placeholders; only identifiers from fixed PHP arrays are
  concatenated (see the filter loop in `products.php`).
- **`_models.php`** — the snake_case (DB) ↔ camelCase (JSON) boundary: `car_out`, `booking_out`,
  `payment_out`, `customer_out`, `maintenance_out`, `admin_out`, plus the shared `PAYMENT_SELECT`
  JOIN and `payments_visible()` / `customers_ranked()` / `customer_find()`. **Every row returned to
  the browser must pass through an `*_out()` function** — that layer is why the JS needed no changes
  when storage moved from JSON files to MySQL.

### Business invariants worth knowing before editing

- **Approval is the money event.** `PATCH api/orders.php?id=` with `status: "confirmed"` uses
  the `payment_method` the customer chose at booking (the admin must send `paymentMethod` only for old
  bookings without one), stamps `approved_at`, creates (or reuses a pending/paid) row in `payments`, and
  adds the booking total to `customers.total_spent`. Cancelling a confirmed booking reverses all of
  it: pending payments are deleted, paid ones become `refunded`, the total is subtracted, and a
  `rented` car goes back to `available`. All of this runs inside one `db_tx` with
  `SELECT … FOR UPDATE` on the booking.
- **Admin and customer tokens share one signing key**; the `role` claim is what separates them, so every
  endpoint must go through `require_auth()` or `require_customer()`. Booking requires a customer token
  and takes the email from the account, never from the request body.
- **Delivery address lives in two places on purpose:** `bookings.delivery_address` is a snapshot,
  `customers.address` is the pre-fill for the next booking. Creating a booking writes both in one
  transaction; editing the account address never touches existing bookings.
- **The payment QR codes are fake on purpose** (`fakeQrSvg` in `js/app.js`): never put a real account,
  link or scannable payload in them, and keep the disclaimer line under them.
- **Double-booking and double-delete are prevented by row locks**, not by checks alone: booking
  creation locks the car row (`FOR UPDATE`) before the date-overlap query; admin deletion locks the
  admins table to keep at least one account.
- **Customer tier is never stored** — `customer_tier($spent)` computes it on read, so it can't drift.
  `rank` comes from a SQL `ROW_NUMBER()` window function in `customers_ranked()`.
- **`bookings.car_name` / `maintenance.car_name` are snapshots.** Deleting a car sets `car_id` to
  NULL (`ON DELETE SET NULL`) and old records keep the name they were booked under. Payments, by
  contrast, carry no names — they JOIN `bookings`, so they always match the booking.
- Never call `respond()` inside a `db_tx` callback (it `exit`s before the commit) — return the value
  and respond after.

## Frontend architecture

`js/app.js` (customer) and `js/admin.js` (admin) are two **independent, non-module scripts** — plain
`<script>` tags, everything in global scope, deliberately duplicated rather than shared. Only
`js/car-art.js` (generated SVG car illustrations for cars without a photo) and `js/brand-logos.js`
(`img/brands/*.png`) are loaded by both.

- Each file has its own fetch wrapper: `API.request()` in `app.js`; `api()` in `admin.js`, which adds
  `Authorization: Bearer <token>` from `localStorage` and force-logs-out on 401.
- **i18n is two mechanisms.** Static markup: Vietnamese lives in the HTML, English in the `EN_STATIC`
  map keyed by `data-i18n` / `data-i18n-html` / `data-i18n-aria` attributes (`applyStaticTranslations`
  caches the original Vietnamese in a `WeakMap`-like `viOriginal`). Dynamic strings: the `STR` table
  of `[vi, en]` pairs read through `t(key, vars)`; server error messages map through
  `SERVER_ERRORS_EN`. Adding UI text means touching both the HTML attribute and the matching map.
- **Cache busting:** `build-deploy.ps1` rewrites `version.json`, every `?v=` query in the three HTML
  files, and the `<meta name="app-version">`; both JS files compare that meta against a no-store fetch
  of `/version.json` to offer "load the latest version". Don't hand-edit those version strings.
- Chart.js 4 is loaded from a CDN by `admin.html` only.

## Values duplicated on purpose — keep them in sync

| Value | Locations |
|---|---|
| Payment methods | `PAYMENT_METHODS` in `api/_helpers.php` · `payments.method` ENUM in `database/schema.sql` · `PAY_METHODS` + `METHOD_EN` in `js/admin.js` · `PAY_METHOD_EN` in `js/app.js` |
| Membership tiers / thresholds | `CUSTOMER_TIERS` in `api/_helpers.php` · `TIERS` in `js/app.js` · tier list in `js/admin.js` (~line 1454) |
| Car types, statuses, colours | `CAR_TYPES` / `CAR_STATUSES` / `CAR_COLORS` in `api/_helpers.php` · the matching ENUMs in `database/schema.sql` |
| Booking & payment statuses | `BOOKING_STATUSES` / `PAYMENT_STATUSES` in `api/_helpers.php` · ENUMs in `database/schema.sql` |
| Blocking `data/`, `database/`, dotfiles and non-`/api` PHP | `.htaccess` (hosting) · `router.php` (local `php -S`) — change both |

## Known drift

`README.md` and `README.vi.md` still describe the **old JSON-file storage** (badge "Database: none
(JSON files)", a "Data files" table, "writes run behind a file lock `data/.write.lock`"). Storage is
MySQL/PDO as of commit 009df69; `data/*.json` is now only migration seed data, and `data/` holds just
`.jwt_secret` at runtime. Treat the READMEs' Tech stack / Structure / Security sections as stale, and
update them if you touch storage.
