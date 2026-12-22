<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#171916">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/hotel-180.png') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}" />
    <title>{{ config('app.name', 'HOTEL TANZANIA') }}</title>
    <link href="{{ asset('adminkit/css/app.css') }}" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600&display=swap" rel="stylesheet">
    @stack('styles')
</head>

<body>
    @php
        $user = Auth::user();
        $can = fn (string $permission) => $user?->hasPermission($permission) ?? false;
    @endphp
    <div class="wrapper">
        <nav id="sidebar" class="sidebar js-sidebar">
            <div class="sidebar-content js-simplebar">
                <a class="sidebar-brand" href="{{ $can('dashboard.view') ? route('dashboard') : route('profile.edit') }}">
                    <img src="{{ asset('brand/logo-light.svg') }}" alt="{{ \App\Support\Branding::platformName() }}" width="150" height="50">
                </a>

                <ul class="sidebar-nav">
                    <li class="sidebar-header">Hotel</li>

                    @if($can('dashboard.view'))
                    <li class="sidebar-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('dashboard') }}">
                            <i class="align-middle" data-feather="sliders"></i> <span class="align-middle">Dashboard</span>
                        </a>
                    </li>
                    @endif

                    @if($can('rooms.manage'))
                    <li class="sidebar-item {{ request()->routeIs('rooms.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('rooms.index') }}">
                            <i class="align-middle" data-feather="home"></i> <span class="align-middle">Rooms</span>
                        </a>
                    </li>
                    @endif

                    @if($can('guests.manage'))
                    <li class="sidebar-item {{ request()->routeIs('guests.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('guests.index') }}">
                            <i class="align-middle" data-feather="users"></i> <span class="align-middle">Guests</span>
                        </a>
                    </li>
                    @endif
                    @if($can('companies.manage'))
                    <li class="sidebar-item {{ request()->routeIs('companies.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('companies.index') }}">
                            <i class="align-middle" data-feather="briefcase"></i> <span class="align-middle">Companies</span>
                        </a>
                    </li>
                    @endif

                    @if($can('bookings.manage') || $can('checkin.manage'))
                    <li class="sidebar-item {{ request()->routeIs('bookings.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('bookings.index') }}">
                            <i class="align-middle" data-feather="calendar"></i> <span class="align-middle">Bookings</span>
                        </a>
                    </li>
                    @endif

                    @if($can('restaurant_orders.manage') || $can('menu_items.manage'))
                    <li class="sidebar-item {{ request()->routeIs('restaurant-orders.*') || request()->routeIs('menu-items.*') ? 'active' : '' }}">
                        <a data-bs-target="#restaurant-menu" data-bs-toggle="collapse" class="sidebar-link collapsed">
                            <i class="align-middle" data-feather="coffee"></i> <span class="align-middle">Restaurant</span>
                        </a>
                        <ul id="restaurant-menu" class="sidebar-dropdown list-unstyled collapse {{ request()->routeIs('restaurant-orders.*') || request()->routeIs('menu-items.*') ? 'show' : '' }}" data-bs-parent="#sidebar">
                            @if($can('restaurant_orders.manage'))
                            <li class="sidebar-item"><a class="sidebar-link" href="{{ route('restaurant-orders.index') }}">Orders</a></li>
                            <li class="sidebar-item"><a class="sidebar-link" href="{{ route('restaurant-orders.create') }}">New Order</a></li>
                            @endif
                            @if($can('menu_items.manage'))
                            <li class="sidebar-item"><a class="sidebar-link" href="{{ route('menu-items.index') }}">Menu Items</a></li>
                            @endif
                        </ul>
                    </li>
                    @endif

                    @if($can('payments.manage'))
                    <li class="sidebar-item {{ request()->routeIs('payments.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('payments.index') }}">
                            <i class="align-middle" data-feather="credit-card"></i> <span class="align-middle">Payments</span>
                        </a>
                    </li>
                    @endif

                    @if($can('service_charges.manage'))
                    <li class="sidebar-item {{ request()->routeIs('service-charges.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('service-charges.index') }}">
                            <i class="align-middle" data-feather="shopping-bag"></i> <span class="align-middle">Guest Services</span>
                        </a>
                    </li>
                    @endif

                    @if($can('stocks.manage'))
                    <li class="sidebar-item {{ request()->routeIs('stocks.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('stocks.index') }}">
                            <i class="align-middle" data-feather="package"></i> <span class="align-middle">Stock Management</span>
                        </a>
                    </li>
                    @endif
                    @if($can('purchases.manage'))
                    <li class="sidebar-item {{ request()->routeIs('purchases.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('purchases.index') }}">
                            <i class="align-middle" data-feather="shopping-cart"></i> <span class="align-middle">Purchase Management</span>
                        </a>
                    </li>
                    @endif
                    @if($can('suppliers.manage'))
                    <li class="sidebar-item {{ request()->routeIs('suppliers.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('suppliers.index') }}">
                            <i class="align-middle" data-feather="truck"></i> <span class="align-middle">Suppliers</span>
                        </a>
                    </li>
                    @endif
                    @if($can('expenses.manage'))
                    <li class="sidebar-item {{ request()->routeIs('expenses.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('expenses.index') }}"><i class="align-middle" data-feather="minus-circle"></i> <span class="align-middle">Other Money Usage</span></a>
                    </li>
                    @endif

                    @if($can('kitchen_orders.view') || $can('kitchen_orders.update_status'))
                    <li class="sidebar-item {{ request()->routeIs('kitchen-orders.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('kitchen-orders.index') }}">
                            <i class="align-middle" data-feather="clock"></i> <span class="align-middle">Kitchen Orders</span>
                        </a>
                    </li>
                    @endif

                    @if($can('reports.view'))
                    <li class="sidebar-item {{ request()->routeIs('reports.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('reports.index') }}">
                            <i class="align-middle" data-feather="bar-chart-2"></i> <span class="align-middle">Reports</span>
                        </a>
                    </li>
                    @endif

                    @if($can('lodges.manage') || $can('users.manage') || $can('settings.invoice.manage') || $can('settings.sms.manage') || $can('audit_trails.view') || $can('website.manage'))
                    <li class="sidebar-header">Administration</li>

                    @if($can('website.manage'))
                    <li class="sidebar-item {{ request()->routeIs('website.admin.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('website.admin.index') }}">
                            <i class="align-middle" data-feather="globe"></i> <span class="align-middle">Website Content</span>
                        </a>
                    </li>
                    @endif

                    @if($can('lodges.manage'))
                    <li class="sidebar-item {{ request()->routeIs('lodges.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('lodges.index') }}">
                            <i class="align-middle" data-feather="map-pin"></i> <span class="align-middle">Lodges</span>
                        </a>
                    </li>
                    @endif

                    @if($can('users.manage'))
                    <li class="sidebar-item {{ request()->routeIs('users.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('users.index') }}">
                            <i class="align-middle" data-feather="shield"></i> <span class="align-middle">Users & Roles</span>
                        </a>
                    </li>

                    <li class="sidebar-item {{ request()->routeIs('roles.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('roles.index') }}">
                            <i class="align-middle" data-feather="key"></i> <span class="align-middle">Access Permissions</span>
                        </a>
                    </li>
                    @endif

                    @if($can('settings.invoice.manage'))
                    <li class="sidebar-item {{ request()->routeIs('settings.invoice.*') ? 'active' : '' }}"><a class="sidebar-link" href="{{ route('settings.invoice.edit') }}"><i class="align-middle" data-feather="file-text"></i> <span class="align-middle">Invoice Settings</span></a></li>
                    @endif
                    @if($can('settings.sms.manage'))
                    <li class="sidebar-item {{ request()->routeIs('settings.sms.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('settings.sms.index') }}">
                            <i class="align-middle" data-feather="message-square"></i> <span class="align-middle">SMS Settings</span>
                        </a>
                    </li>
                    @endif

                    @if($can('audit_trails.view'))
                    <li class="sidebar-item {{ request()->routeIs('audit_trails.*') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('audit_trails.index') }}">
                            <i class="align-middle" data-feather="activity"></i> <span class="align-middle">Audit Trails</span>
                        </a>
                    </li>
                    @endif
                    @endif

                    @if($user?->tenant_id && $user->hasRole('hotel_manager'))
                    <li class="sidebar-item">
                        <a class="sidebar-link" href="{{ route('billing.show') }}">
                            <i class="align-middle" data-feather="smartphone"></i> <span class="align-middle">Subscription</span>
                        </a>
                    </li>
                    @endif

                    <li class="sidebar-item {{ request()->routeIs('profile.edit') ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route('profile.edit') }}">
                            <i class="align-middle" data-feather="user"></i> <span class="align-middle">Profile</span>
                        </a>
                    </li>

                    @if($support = \App\Support\Branding::supportWhatsappUrl())
                    <li class="sidebar-item">
                        <a class="sidebar-link" href="{{ $support }}" target="_blank" rel="noopener">
                            <i class="align-middle" data-feather="message-circle"></i> <span class="align-middle">Help on WhatsApp</span>
                        </a>
                    </li>
                    @endif
                </ul>
            </div>
        </nav>

        <div class="main">
            <nav class="navbar navbar-expand navbar-light navbar-bg">
                <a class="sidebar-toggle js-sidebar-toggle"><i class="hamburger align-self-center"></i></a>
                <div class="navbar-collapse collapse">
                    <ul class="navbar-nav navbar-align">
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle d-none d-sm-inline-block" href="#" data-bs-toggle="dropdown">
                                <img src="{{ Auth::user()?->avatar ? asset(Auth::user()->avatar) : asset('adminkit/img/avatars/avatar.jpg') }}" class="avatar img-fluid rounded me-1" alt="User Avatar" />
                                <span class="text-dark">{{ Auth::user()->name ?? 'Guest' }}</span>
                            </a>
                            <div class="dropdown-menu dropdown-menu-end">
                                <a class="dropdown-item" href="{{ route('profile.edit') }}"><i class="align-middle me-1" data-feather="user"></i> Profile</a>
                                <div class="dropdown-divider"></div>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <a class="dropdown-item" href="{{ route('logout') }}" onclick="event.preventDefault(); this.closest('form').submit();">Log out</a>
                                </form>
                            </div>
                        </li>
                    </ul>
                </div>
            </nav>

            <main class="content">
                <div class="container-fluid p-0">
                    @php($billedTenant = app(\App\Support\Tenancy\TenantContext::class)->tenant())
                    @if($billedTenant && ! $billedTenant->is_demo && $billedTenant->isOperational() && ! $billedTenant->periodEnded() && $billedTenant->daysLeft() !== null && $billedTenant->daysLeft() <= 7 && \App\Services\Billing\SnippeClient::configured())
                    <div class="alert alert-warning p-3" role="status">
                        Your {{ $billedTenant->subscription_ends_at ? 'subscription' : 'free trial' }} ends on {{ $billedTenant->localDate($billedTenant->accessEndsAt()) }}.
                        @if($user?->hasRole('hotel_manager'))<a class="alert-link" href="{{ route('billing.show') }}">Pay now by mobile money</a> and keep your remaining days.@else Please remind your manager to pay.@endif
                    </div>
                    @endif
                    @if(session('success'))
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        {{ session('success') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                    @endif
                    @if($errors->any())
                    <div class="alert alert-danger">
                        @foreach($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                    @endif
                    @yield('content')
                </div>
            </main>

            <footer class="footer">
                <div class="container-fluid">
                    <div class="row text-muted">
                        <div class="col-12 text-start">
                            <p class="mb-0">{{ config('app.name', 'HOTEL TANZANIA') }} &copy; {{ date('Y') }} &nbsp; designed by <strong>EPORT SOLUTIONS LIMITED</strong></p>
                        </div>
                    </div>
                </div>
            </footer>
        </div>
    </div>

    <script src="{{ asset('adminkit/js/app.js') }}"></script>
    @stack('scripts')
    @include('partials.pwa')
</body>

</html>
