# HOTEL TANZANIA: SaaS Architecture, Assessment and Phased Plan

**HOTEL TANZANIA** is the platform (product) name, set by `APP_NAME`. It appears on platform-level pages: the staff layout, login, and later sign-up, the Super Admin portal and platform e-mails. Each hotel organization keeps its own name on its invoices, receipts, reports and public website.

Status as of 2026-12-21: **Phases 1–3 implemented** on branch `SAAS`. Phases 4–10 planned below.

## 1. Current system (assessment)

| Area | Finding |
|---|---|
| Stack | Laravel 12, PHP 8.2+, Blade + Tailwind (AdminKit layout), MySQL/MariaDB (XAMPP), `maatwebsite/excel`. Database sessions, cache and queue. |
| Auth | Breeze-derived login by email **or** phone, custom lockout (`LoginSecurityService`, `login_ip_attempts`), password reset. Public self-registration controller exists but is **not routed**. |
| Authorization | `roles` / `permissions` / `permission_role` tables + `permission:` route middleware. `Owner` role bypasses all checks. `hotel_manager` sees all lodges; other roles see only `users.lodge_id`. |
| Branches | A **`lodges`** table already exists and most operational tables carry `lodge_id`. It is effectively "hotel / branch". |
| Modules (routed) | Rooms, guests, companies, bookings, check-in/out, restaurant orders + kitchen display, menu items, stock, purchases, suppliers, expenses, payments, invoices, guest services (other charges), reports (16 hotel reports + Excel), users & roles, audit trails, SMS / invoice settings, public booking website + website admin. |
| Legacy, unrouted | A church-contribution system (`Kanda`, `Jumuiya`, `Mwanajumuiya`, `Zaka`, `Watoto`, `Shukrani`, their controllers, exports, views, `SendZakaSmsJob`). Not reachable from any route. Left untouched; see "Cleanup". |
| Jobs / schedule | Only the legacy `SendZakaSmsJob`; no scheduled commands. |
| Files | Room images and website images on the `public` disk; invoice logos on the `local` disk (served inline as data URIs). |

### Single-hotel assumptions found

1. **Settings singletons**: `InvoiceSetting::find(1)` / `updateOrCreate(['id' => 1])`, `WebsiteSetting::firstOrCreate(['id' => 1])`, `SmsSetting::first()`.
2. **Hard-coded hotel identity**: invoice defaults ("HARD ROCK LODGE", TIN, merchant number) in `InvoiceSetting`; `config/website.php` name/e-mail; "Hard Rock" text in about 12 Blade views (login, receipts, reports, public website).
3. **Global unique constraints**: `rooms.room_number`, `bookings.booking_number`, `invoices.invoice_number`, `payments.payment_number`, `restaurant_orders.order_number`, `lodges.name`, `roles.name`.
4. **Global roles**: one `cashier` role row for the whole install. In a SaaS, one hotel editing its cashier permissions would have changed them for every hotel.
5. **Validation rules** (`exists:rooms,id`, `unique:guests,phone_number`, …) query tables directly, bypassing any model scope.

### Cross-tenant exposure risks identified (and how they are closed)

| Risk | Mitigation (implemented) |
|---|---|
| Listing/reading another tenant's rows | `TenantScope` global scope on every tenant model. Fails closed without a tenant. |
| Opening `/bookings/{id}` of another tenant | Route-model binding runs **after** tenant identification (middleware priority), so binding is scoped → 404. |
| Posting another tenant's `room_id` / `guest_id` | `TenantAwarePresenceVerifier` scopes every `exists`/`unique` rule. |
| Spoofing `tenant_id` in a form | `tenant_id` is never fillable; it is assigned from context; mismatches throw. |
| Re-using a session cookie on another hotel's sub-domain | `EnsureTenantMember` compares user tenant with host tenant → 403. |
| Logging in on another hotel's sub-domain | User lookup is scoped to the host tenant → "invalid credentials". |
| Queued jobs running in the wrong tenant | Tenant id stored in the job payload; restored (or cleared) before each job. `TenantContext` is a scoped binding. |
| One tenant editing another's role permissions | Roles are tenant-owned (`roles.tenant_id`). |

## 2. Target architecture

```mermaid
flowchart TD
    A[SaaS Platform] --> B[Super Admin Portal<br/>admin.domain - phase 5]
    A --> C[Hotel workspaces<br/>slug.domain or central login]
    C --> G[IdentifyTenant middleware<br/>host -> tenant, else user membership]
    G --> T[TenantContext - scoped per request/job]
    T --> S[TenantScope on 25 models<br/>+ tenant-aware validation]
    S --> L[Rooms, bookings, front desk]
    S --> M[Restaurant, kitchen, stock]
    S --> N[Payments, invoices, reports]
    S --> O[Users, roles, audit]
    L & M & N & O --> Q[(Shared DB, tenant_id on every tenant table)]
```

### Hierarchy

```
Platform
  Tenant (organization)            tenants
    Hotel / branch                 lodges (existing table, now tenant-owned)
      Staff                        users.tenant_id + users.lodge_id
        Operational records        tenant_id + lodge_id
```

**Decision: `lodges` is the hotel entity.** The prompt's `hotels` table maps to the existing `lodges` table instead of creating a duplicate. Renaming it would touch about 60 references for no functional gain. Hotel-level columns from the spec (code, currency, timezone, TIN/VRN, check-in/out times, status, logo) are added to `lodges` in phase 8. In UI text, "Lodge" can be relabeled "Hotel" without a schema change.

**Decision: one organization per user.** `users.tenant_id` (nullable: platform staff have none). E-mail and phone stay globally unique because they are login identifiers. Multi-hotel access inside an organization is phase 4 (`lodge_user` pivot + hotel switcher). A `tenant_users` pivot for one person in several organizations is deferred: it is rarely needed in hotel software and complicates every authorization check.

### Data classification

| Level | Tables |
|---|---|
| Platform | `tenants`, `tenant_domains`, `permissions` (reference), `login_ip_attempts`, `sessions`, `cache`, `jobs`, `password_reset_tokens`, `migrations`. Future: plans, subscriptions, subscription invoices/payments. |
| Tenant (NOT NULL `tenant_id`) | `lodges`, `roles`, `rooms`, `room_images`, `guests`, `companies`, `bookings`, `menu_items`, `restaurant_orders`, `restaurant_order_items`, `other_charges`, `invoices`, `invoice_items`, `payments`, `purchases`, `stock_movements`, `expenses`, `suppliers`, `invoice_settings`, `sms_settings`, `website_settings`, `website_entries`, `website_enquiries` |
| Tenant (nullable) | `users` (platform staff), `audit_trails` (platform events) |
| Hotel-level | All of the above that carry `lodge_id` |
| Legacy, unrouted | `kandas`, `jumuiyas`, `mwanajumuiyas`, `zakas`, `watotos`, `shukranis`, `sms_settings` usage by `SendZakaSmsJob` |

The canonical list lives in `app/Support/Tenancy/TenantTables.php`.

## 3. Implementation phases

| # | Phase | Status |
|---|---|---|
| 1 | Analysis and architecture (this document) | Done |
| 2 | Tenancy schema and migrations (`tenants`, `tenant_domains`, `users.platform_role`, `tenant_id` on 25 tables, scoped uniques, backfill) | Done |
| 3 | Tenant identification, authentication and isolation (context, scope, middleware, validation, queue propagation, `tenancy:verify`) | Done |
| 4 | Operational modules: per-hotel access pivot and hotel switcher, `lodges` hotel columns, per-hotel room/booking uniqueness review, report currency/timezone | Next |
| 5 | Super Admin portal (`admin.` host, platform roles, tenant list/suspend/reactivate, audited time-limited support access with banner) | Planned |
| 6 | Self-service registration and onboarding wizard (transactional tenant + hotel + owner + role cloning) | Planned |
| 7 | Subscriptions by USSD push, pay-first lock, reminders ([BILLING.md](BILLING.md)) | Built; needs Snippe keys. Platform invoices and limit enforcement still planned |
| 8 | Branding and configuration: replace hard-coded "Hard Rock" text and `config/website.php` with tenant/hotel settings; per-hotel concurrency-safe document numbering | Planned |
| 9 | Reporting levels, notifications, payment gateway abstraction (webhooks, idempotency) | Planned |
| 10 | Security hardening (composite FKs, 2FA), performance, tenant-path file storage, deployment | Planned |

### What phases 2–3 changed

New:

- `config/saas.php`
- `app/Support/Tenancy/*`: `TenantContext`, `TenantScope`, `TenantResolver`, `TenantAwarePresenceVerifier`, `TenantTables`, `MissingTenantContextException`
- `app/Models/Concerns/BelongsToTenant.php`, `app/Models/Tenant.php`, `app/Models/TenantDomain.php`
- `app/Http/Middleware/IdentifyTenant.php`, `EnsureTenantMember.php` (`tenant`), `ResolvePublicTenant.php` (`tenant.public`)
- `app/Console/Commands/VerifyTenancy.php` (`php artisan tenancy:verify`)
- 3 migrations dated `2026_12_21_*`
- `tests/Feature/Tenancy/TenantIsolationTest.php` (21 tests)

Changed:

- 25 models gained `use BelongsToTenant`.
- `bootstrap/app.php`: middleware registration and priority.
- `AppServiceProvider`: scoped context, validation verifier, queue hooks.
- `routes/web.php`: `tenant.public` on the public site, `tenant` on the app.
- Settings singletons now resolve per tenant.
- `InvoiceSetting` defaults are neutral; the original hotel's values were moved into its own settings row by the migration.
- `AuditService` records `tenant_id` and redacts more secrets.
- `RoomController`: room number unique per hotel.
- `DatabaseSeeder`: runs inside the default tenant; `WithoutModelEvents` removed so tenant assignment fires.
- `tests/TestCase.php`: tests act as the default tenant; each simulated request must resolve its own tenant.

### Test results (executed 2026-12-21)

`php -d extension=pdo_sqlite vendor/bin/phpunit`: **85 tests, 480 assertions, all passing**. That is the 64 pre-existing tests, unchanged, plus 21 tenancy tests.

The migration lifecycle was rehearsed on a scratch SQLite database: `migrate:fresh --seed` → `tenancy:verify` OK → `migrate:rollback --step=3` → `migrate` → `tenancy:verify` OK. **It has not yet been rehearsed on MySQL/MariaDB with a copy of production data.** See `MIGRATION_GUIDE.md`.

Note: PHP CLI on this machine does not load `pdo_sqlite` by default. Run tests with `-d extension=pdo_sqlite`, or enable it in `C:\xampp\php\php.ini`.

## 4. Cleanup candidates (need owner confirmation)

- The unrouted church-contribution module (models, controllers, exports, imports, views, job, 6 tables). Recommend removing the code. Keep the tables until an export is archived.
- `node-installer.msi` (31 MB) and `nvm-setup.exe` (6 MB) are in the repository root.
- `RegisteredUserController` (unrouted; lets a registrant pick any lodge). It will be replaced by phase 6 tenant registration.

## Public website (HOTEL TANZANIA)

| URL | What it is |
|---|---|
| `/` | Platform home: hotel search, featured hotels, how booking works, owners band |
| `/hotels?q=&check_in_date=&check_out_date=` | Directory of operational hotel organizations, searchable by name, location or region |
| `/for-hotels` | Features and plans (`config/saas.php` → `plans`, `trial_days`, `sales_email`) |
| `/hotels/{slug}/…` | One hotel's pages: overview, rooms & rates, facilities, gallery, about, contact, policies, booking request, confirmation |
| `/sitemap.xml` | Platform pages plus every hotel's home and rooms pages |
| Old `/rooms-and-rates`, `/book`, `/reservation/…`, … | 301 to the same page of `SAAS_PUBLIC_FALLBACK_TENANT` (the original hotel), or of the hotel whose domain it is |

- `ResolvePublicTenant` (`tenant.public`) picks the hotel from `{hotel}`, 404s unknown or non-operational hotels, and on a hotel's own domain accepts only that hotel.
- The directory reads only public website fields of other organizations (`PlatformWebsiteController::directory`).
- Branding: platform name from `APP_NAME` via `App\Support\Branding`; hotel pages, receipts and reports use the hotel's own name. No hotel name is hard-coded any more.
- Hotel contact e-mail: Website management setting → organization e-mail → `WEBSITE_CONTACT_EMAIL`. If none is set, enquiries are still saved, but no e-mail is sent.

### Demo hotels

`php artisan db:seed --class=DemoHotelsSeeder --force` adds 9 sample hotels (Dar es Salaam, Arusha, Zanzibar, Moshi, Dodoma, Mwanza, Mbeya, Songea, Sumbawanga) with rooms, rates and services. They are `tenants.is_demo = true`: labelled "Demo listing", listed after real hotels, and their booking and contact forms are off. They have no logins, e-mails or phone numbers. Remove them with `php artisan hotels:remove-demo` (refuses if a demo hotel holds bookings, guests, payments or other activity).

## Hotel self-registration and the super-admin area

- `/for-hotels/register` (guests only, 5 submissions per hour per IP, honeypot) creates a **pending** organization with its first property, the Owner / Hotel Manager / Cashier roles, and the owner's login (password hashed). E-mail and phone must not already belong to any account. If `SAAS_SALES_EMAIL` is set, the platform team is e-mailed.
- Pending organizations are hidden from the website. Their owner can sign in but sees "waiting for approval" instead of the application.
- `/platform-admin` (`platform.admin` middleware: users with no tenant and `platform_role = super_admin`) lists requests and all organizations. The super admin can edit the name, contact, region, address, plan and trial end, and can approve (starts the `trial_days` trial and e-mails the owner), reject (status cancelled), suspend or reactivate. No action deletes data. Every action is written to the audit trail.
- Create the super admin with `php artisan platform:admin`. It reads `PLATFORM_ADMIN_EMAIL` / `PLATFORM_ADMIN_NAME` / `PLATFORM_ADMIN_PASSWORD` from `.env`, or prompts. There is no default password. It refuses an e-mail that belongs to hotel staff. Running it again resets that admin's password.
