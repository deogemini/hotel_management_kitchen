<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Central domain
    |--------------------------------------------------------------------------
    |
    | The root domain the platform is served from, e.g. "hotelplatform.com".
    | When set, "{slug}.{central_domain}" identifies a tenant workspace.
    | Leave empty for single-domain installs (e.g. local XAMPP), where the
    | tenant is resolved from the authenticated user's membership only.
    |
    */
    'central_domain' => env('SAAS_CENTRAL_DOMAIN'),

    /*
    | Sub-domains that can never be claimed by a tenant.
    */
    'reserved_subdomains' => [
        'www', 'app', 'admin', 'api', 'mail', 'smtp', 'ftp', 'static', 'assets',
        'cdn', 'billing', 'support', 'help', 'status', 'docs', 'blog', 'dev',
        'staging', 'test', 'demo', 'portal', 'dashboard', 'login', 'register',
    ],

    /*
    |--------------------------------------------------------------------------
    | Default (legacy) tenant
    |--------------------------------------------------------------------------
    |
    | The organization that owns every record that existed before the SaaS
    | conversion. Created by the 2026_12_21 tenancy migrations. When no name
    | is configured, the migration uses the name of the first existing lodge.
    | It deliberately does not fall back to APP_NAME, which is the platform's
    | name, not the hotel's.
    |
    */
    'default_tenant' => [
        'name' => env('SAAS_DEFAULT_TENANT_NAME'),
        'slug' => env('SAAS_DEFAULT_TENANT_SLUG', 'main'),
        'email' => env('SAAS_DEFAULT_TENANT_EMAIL'),
        'country' => env('SAAS_DEFAULT_TENANT_COUNTRY', 'TZ'),
        'timezone' => env('SAAS_DEFAULT_TENANT_TIMEZONE', 'Africa/Dar_es_Salaam'),
        'currency' => env('SAAS_DEFAULT_TENANT_CURRENCY', 'TZS'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Legacy website tenant
    |--------------------------------------------------------------------------
    |
    | Before the SaaS conversion the site root was one hotel's website. Its old
    | URLs (/rooms-and-rates, /book, /reservation/..., etc.) now redirect to
    | /hotels/{this slug}/... so bookmarks and e-mailed links keep working.
    | Set to null to disable those redirects.
    |
    */
    'public_fallback_tenant' => env('SAAS_PUBLIC_FALLBACK_TENANT', env('SAAS_DEFAULT_TENANT_SLUG', 'main')),

    /*
    |--------------------------------------------------------------------------
    | Platform website
    |--------------------------------------------------------------------------
    |
    | sales_email: where "Start a free trial" on /for-hotels points. Hidden
    | when empty. New hotel registrations are e-mailed here when set.
    |
    */
    'sales_email' => env('SAAS_SALES_EMAIL'),

    // Platform support for hotels (not for a hotel's guests). Empty hides the links.
    'support_whatsapp' => env('SAAS_SUPPORT_WHATSAPP', '+255 676 994 832'),

    /*
    | Subscription plans shown on the platform website (TZS per month).
    | Prices are charged as they stand here (docs/BILLING.md); limits are checked only when paying. "features" lists only modules
    | the system has today.
    */
    'trial_days' => 14,

    'plans' => [
        'starter' => [
            'name' => 'Starter',
            'price' => 50000,
            'hotels' => 1,
            'rooms' => 15,
            'users' => 3,
            'features' => ['Reservations', 'Front desk & check-in', 'Invoicing & payments'],
        ],
        'professional' => [
            'name' => 'Professional',
            'price' => 150000,
            'hotels' => 1,
            'rooms' => 50,
            'users' => 10,
            'features' => ['Everything in Starter', 'Restaurant & POS', 'Stock & purchases', 'Expenses', 'Online booking website'],
            'highlight' => true,
        ],
        'enterprise' => [
            'name' => 'Enterprise',
            'price' => 350000,
            'hotels' => 5,
            'rooms' => null,
            'users' => null,
            'features' => ['Everything in Professional', 'Multiple hotels / branches', 'Staff assigned per hotel'],
        ],
    ],

    /*
    | Regions offered on the hotel registration form.
    */
    'regions' => [
        'Arusha', 'Dar es Salaam', 'Dodoma', 'Geita', 'Iringa', 'Kagera', 'Katavi',
        'Kigoma', 'Kilimanjaro', 'Lindi', 'Manyara', 'Mara', 'Mbeya', 'Morogoro',
        'Mtwara', 'Mwanza', 'Njombe', 'Pemba', 'Pwani', 'Rukwa', 'Ruvuma',
        'Shinyanga', 'Simiyu', 'Singida', 'Songwe', 'Tabora', 'Tanga', 'Zanzibar',
    ],

    /*
    | First platform super admin, created or updated by
    | `php artisan platform:admin`. The password is read once by that command
    | and stored hashed; remove it from .env afterwards.
    */
    'platform_admin' => [
        'name' => env('PLATFORM_ADMIN_NAME', 'Platform Admin'),
        'email' => env('PLATFORM_ADMIN_EMAIL'),
        'password' => env('PLATFORM_ADMIN_PASSWORD'),
    ],
];
