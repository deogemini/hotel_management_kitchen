# Migration Guide: Single Hotel → Multi-Tenant

These migrations convert the existing database in place. They preserve every record id and relationship, and assign all existing data to one default organization.

| Migration | What it does | Destructive? |
|---|---|---|
| `2026_12_21_000000_create_tenancy_platform_tables` | Creates `tenants`, `tenant_domains`; adds `users.platform_role` | No |
| `2026_12_21_000100_add_tenant_id_to_tenant_tables` | Creates the default tenant; adds nullable `tenant_id` to 25 tables; backfills in 5,000-id batches; swaps 7 global unique keys for tenant-scoped ones; adds `(tenant_id, lodge_id)` indexes; stores the original invoice defaults on the hotel's own settings row | No data removed |
| `2026_12_21_000200_enforce_tenant_id_not_null` | Refuses to run if any required row lacks `tenant_id`; otherwise sets NOT NULL | No |

## Configure the default organization (optional, before migrating)

```dotenv
SAAS_DEFAULT_TENANT_NAME="Hard Rock Executive Lodge"
SAAS_DEFAULT_TENANT_SLUG=main          # also its future sub-domain
SAAS_DEFAULT_TENANT_EMAIL=info@example.com
SAAS_DEFAULT_TENANT_TIMEZONE=Africa/Dar_es_Salaam
SAAS_DEFAULT_TENANT_CURRENCY=TZS
# SAAS_CENTRAL_DOMAIN=hotelplatform.com   # leave unset until sub-domains are live
```

If unset, the name defaults to the first existing lodge's name and the slug to `main`. It never uses `APP_NAME`: that is the platform's name (**HOTEL TANZANIA**), not the hotel's.

**Changing `APP_NAME` logs everyone out once.** The session cookie name is derived from it. To keep existing sessions when renaming in production, pin the old cookie name first: `SESSION_COOKIE=hotel-management-system-session`.

## Procedure

**Never run `migrate:fresh`, `migrate:refresh`, `db:wipe` or truncation against production.**

1. **Back up and prove the backup restores.**

   ```powershell
   C:\xampp\mysql\bin\mysqldump.exe -u root --single-transaction --routines --triggers sangu_hote > backup_pre_saas.sql
   C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE sangu_hote_restore_check"
   Get-Content backup_pre_saas.sql | C:\xampp\mysql\bin\mysql.exe -u root sangu_hote_restore_check
   ```

2. **Record baseline totals** on the live database. Keep the output.

   ```sql
   SELECT 'bookings', COUNT(*), SUM(room_total) FROM bookings
   UNION ALL SELECT 'payments', COUNT(*), SUM(amount) FROM payments
   UNION ALL SELECT 'invoices', COUNT(*), SUM(subtotal) FROM invoices
   UNION ALL SELECT 'restaurant_orders', COUNT(*), SUM(subtotal) FROM restaurant_orders
   UNION ALL SELECT 'expenses', COUNT(*), SUM(amount) FROM expenses
   UNION ALL SELECT 'purchases', COUNT(*), SUM(total_cost) FROM purchases;
   ```

3. **Rehearse on the restored copy** (`sangu_hote_restore_check`): point a copy of `.env` at it and run:

   ```powershell
   php artisan migrate --pretend      # review the SQL
   php artisan migrate --force
   php artisan tenancy:verify --counts
   ```

   Re-run the baseline query on the copy. Totals must be identical. Row counts per table in `--counts` must equal the baseline row counts. Log in, then open a booking, an invoice print, a payment receipt and two reports.

4. **Rehearse rollback on the copy** (see below), then migrate forward again.

5. **Production**: maintenance mode → migrate → verify → smoke test → live.

   ```powershell
   php artisan down
   php artisan migrate --force
   php artisan tenancy:verify
   php artisan up
   ```

   If `enforce_tenant_id_not_null` aborts, the first two migrations have still been applied safely. Inspect with `tenancy:verify`, fix the listed rows, and run `migrate` again.

6. **Sessions**: existing logged-in sessions keep working. Users already have a `tenant_id` after the backfill.

## Rollback

Rollback is supported **only while the default organization is the only tenant**. Once a second hotel reuses a room, booking or invoice number, restoring the old global unique keys is impossible, and the down migration stops with a duplicate-key error rather than losing data.

```powershell
php artisan down
php artisan migrate:rollback --step=3 --force
git checkout <commit before the SaaS merge>
php artisan optimize:clear
php artisan up
```

If the rollback itself fails, restore the backup from step 1 into a new database and repoint `.env`.

## Known differences after migration

- Room numbers are unique **per hotel (lodge)**, not across all lodges.
- Roles belong to the organization. Editing them affects only that organization.
- Invoice settings: the original hotel's invoices print the same values as before. They are now stored data instead of code defaults.
- PHP CLI on XAMPP may need `extension=pdo_sqlite` enabled to run the test suite.

## MySQL rehearsal results (2026-12-21)

Rehearsed on `sangu_hote_rehearsal`, a copy of the 25 Oct 2026 server dump (MariaDB 10.4):

- `migrate` → `tenancy:verify` OK; booking, payment, invoice, expense and purchase counts and totals identical to the baseline.
- `migrate:rollback --step=3` → schema identical to the pre-SaaS schema (`mysqldump --no-data` diff), totals identical. Then `migrate` again → verify OK.
- Rollback takes about 1 minute on this data. Do not stop MySQL while it runs.
- A MySQL-only rollback bug (error 1553, index needed by the `tenant_id` foreign key) was found and fixed here; SQLite does not enforce this, so always rehearse on MySQL.

**Do not run `db:seed` on real data.** `DatabaseSeeder` is a demo seeder: it adds an empty "Lodge One" hotel, resets the default roles' permissions, and creates `owner@hotel.test`, `manager@hotel.test` and `test@example.com` with the password `password` if they are missing.

**Security:** in the 25 Oct data those three demo accounts exist and still accept the password `password`. Change or disable them on the live server.

## Website update (HOTEL TANZANIA platform site)

1. `php artisan migrate` also runs `2026_12_21_000300_add_is_demo_to_tenants_table` (adds a boolean, default false).
2. In each hotel's **Website management → Settings**, check the contact e-mail. The old built-in fallback address (`info@hardrockexecutivelodge.co.tz`) was removed; set it there or as `WEBSITE_CONTACT_EMAIL` in `.env`.
3. Optional `.env`: `SAAS_SALES_EMAIL=` (shows "Start free trial" buttons on `/for-hotels`).
4. Optional demo hotels: `php artisan db:seed --class=DemoHotelsSeeder --force`; remove with `php artisan hotels:remove-demo`.
5. The site root is now the HOTEL TANZANIA home page. Your hotel's pages are at `/hotels/main` (or your `SAAS_DEFAULT_TENANT_SLUG`); old links redirect there.

## Super admin and hotel registration

1. `php artisan migrate` also runs `2026_12_21_000400_add_registration_fields_to_tenants_table` (adds nullable columns only).
2. Create your super admin. Either put `PLATFORM_ADMIN_EMAIL` and `PLATFORM_ADMIN_PASSWORD` (at least 10 characters, letters and numbers) in `.env`, or let the command ask:
   `php artisan platform:admin`
   Then delete `PLATFORM_ADMIN_PASSWORD` from `.env` and sign in at `/login`; you land on `/platform-admin`.
3. Optional: set `SAAS_SALES_EMAIL` to be e-mailed about each new registration (mail must be configured).
