# Tenant Isolation

Every hotel organization (tenant) shares one application and one database. Isolation is enforced in layers, so that a single mistake in a controller cannot expose another tenant's data.

```mermaid
sequenceDiagram
    participant B as Browser
    participant S as StartSession / Authenticate
    participant I as IdentifyTenant
    participant E as EnsureTenantMember
    participant R as SubstituteBindings
    participant C as Controller / Eloquent
    B->>S: GET org-a.domain/bookings/42
    S->>I: user restored from session
    I->>I: forget(); host -> tenant, else user's tenant
    I->>E: TenantContext = Org A
    E->>E: user.tenant_id == Org A? tenant operational?
    E->>R: ok (else 403)
    R->>C: Booking::find(42) WHERE tenant_id = A (else 404)
```

## 1. Resolving the tenant: trusted sources only

`App\Http\Middleware\IdentifyTenant` is appended to the `web` group. It runs before route-model binding (see `bootstrap/app.php`, `prependToPriorityList`).

1. **Host.** `TenantResolver::fromHost()` resolves `{slug}.{SAAS_CENTRAL_DOMAIN}` to a tenant by `tenants.slug`. A verified `tenant_domains.domain` also resolves. Reserved sub-domains (`www`, `app`, `admin`, … in `config/saas.php`) never resolve.
2. **Membership.** When there is no tenant host, the authenticated user's `tenant_id` is used.

The tenant id is **never** read from query strings, form fields or custom headers.

Route middleware:

| Alias | Class | Used on | Effect |
|---|---|---|---|
| `tenant` | `EnsureTenantMember` | dashboard and every authenticated hotel route | 403 unless a tenant is active, the user belongs to it, and its status is `trial`, `active` or `past_due`. |
| `tenant.public` | `ResolvePublicTenant` | public website | Uses the host tenant, else `SAAS_PUBLIC_FALLBACK_TENANT` (default: the original hotel). 404 if none or not operational. |

## 2. The TenantContext

`App\Support\Tenancy\TenantContext` is registered with `$app->scoped()`, so it is discarded between Octane requests and between queued jobs. It has three states:

| State | Reads of tenant models | Creating tenant models |
|---|---|---|
| Tenant set | `WHERE tenant_id = ?` | `tenant_id` assigned automatically |
| None | **No rows** (fail closed) | `MissingTenantContextException` |
| Bypassed (`withoutTenancy()`) | All tenants | Allowed (caller sets `tenant_id`) |

Helpers:

- `runAs($tenant, fn () => ...)` runs code as a tenant and restores the previous state. Use it for commands, seeders and platform tools.
- `withoutTenancy(fn () => ...)` runs with isolation off. Reserved for platform administration and maintenance. The caller must authorize and audit.

## 3. Models: `BelongsToTenant`

Applied to the 25 models listed in `TenantTables`. The trait:

- adds `TenantScope` (global scope);
- assigns `tenant_id` from the context on `creating`. `tenant_id` is not in any `$fillable`;
- throws if a record is created for, or moved to, a different tenant than the active one;
- provides `Model::acrossTenants()` (scope removed) for platform code and tests.

Exceptions by design:

- `User`: readable without a context, because sessions, login and password reset happen before a tenant is known. Scoped as soon as a context exists. `tenant_id` may be null for platform staff.
- `AuditTrail`: may be written without a tenant (platform-level events). `AuditService` sets `tenant_id` from the context or from the acting user.

## 4. Validation rules

`TenantAwarePresenceVerifier` replaces Laravel's presence verifier. Every `exists:` and `unique:` rule on a tenant table is narrowed to the active tenant:

- `exists:rooms,id` rejects another tenant's room id;
- `unique:guests,phone_number` only conflicts within the tenant.

`users` is excluded, because e-mail and phone are platform-wide login identifiers.

## 5. Database constraints

- `tenant_id` foreign key → `tenants.id` with `RESTRICT`. A tenant can never be deleted while it owns data.
- NOT NULL on all required tenant tables.
- Tenant-scoped unique keys:
  - `(tenant_id, name)` on `lodges`
  - `(tenant_id, name)` on `roles`
  - `(tenant_id, lodge_id, room_number)` on `rooms`
  - `(tenant_id, booking_number)`, `(tenant_id, order_number)`, `(tenant_id, invoice_number)` and `(tenant_id, payment_number)` on the document tables
- `(tenant_id, lodge_id)` indexes on high-volume tables.
- Planned in phase 10: composite foreign keys `(tenant_id, x_id) → parent(tenant_id, id)`, which make cross-tenant links impossible even with raw SQL. Until then, `php artisan tenancy:verify` detects them.

## 6. Queues

`AppServiceProvider` adds `tenant_id` to every job payload dispatched inside a tenant context. On `JobProcessing` the context is cleared and then restored from the payload. A job dispatched without a tenant runs without one, and its tenant queries return nothing.

## 7. Rules for new code

1. A new table holding customer data gets `tenant_id` (NOT NULL, FK, indexed). Its model uses `BelongsToTenant`, and the table is added to `TenantTables`.
2. Do not use `DB::table()` or raw SQL on tenant tables in request code. If unavoidable, add `where('tenant_id', app(TenantContext::class)->id())` explicitly.
3. Cache keys for tenant data must include the tenant id: `"t{$tenantId}:..."`.
4. Never accept `tenant_id` from input. Never add it to `$fillable`.
5. Platform features that span tenants use `withoutTenancy()` or `acrossTenants()` behind platform-role authorization, and write an audit entry.
6. Write a cross-tenant test (see `tests/Feature/Tenancy/TenantIsolationTest.php`) for every new resource route.

## 8. Known gaps (tracked for later phases)

- File paths are not yet tenant-prefixed. Uploaded names are random hashes and are served only through the tenant's own records, but private per-tenant storage is phase 10.
- Public-website text and `config/website.php` still carry the original hotel's name for every tenant (phase 8).
- Hotel switching / multi-hotel staff assignment (phase 4).
- Platform staff currently have no UI; support access is phase 5.
