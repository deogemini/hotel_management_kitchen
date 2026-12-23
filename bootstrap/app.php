<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Establish the tenant context (host or authenticated membership) for every web request.
        $middleware->web(append: [
            \App\Http\Middleware\IdentifyTenant::class,
        ]);

        // Route-model binding must run inside the tenant context, so that
        // /bookings/{booking} can only resolve the active tenant's records.
        // Without this, priority sorting runs SubstituteBindings first.
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\IdentifyTenant::class,
        );
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\EnsureTenantMember::class,
        );
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\ResolvePublicTenant::class,
        );

        // Snippe can't send a CSRF token; the controller checks its signature.
        $middleware->validateCsrfTokens(except: ['webhooks/snippe']);

        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
            'permission' => \App\Http\Middleware\PermissionMiddleware::class,
            'tenant' => \App\Http\Middleware\EnsureTenantMember::class,
            'tenant.public' => \App\Http\Middleware\ResolvePublicTenant::class,
            'public.visitor' => \App\Http\Middleware\TrackPublicWebsiteVisitor::class,
            'platform.admin' => \App\Http\Middleware\EnsurePlatformAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
