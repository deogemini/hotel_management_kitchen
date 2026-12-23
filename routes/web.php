<?php

use App\Http\Controllers\BillingController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CheckInOutController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\GuestController;
use App\Http\Controllers\HotelRegistrationController;
use App\Http\Controllers\HotelReportController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\KitchenOrderController;
use App\Http\Controllers\LodgeController;
use App\Http\Controllers\MenuItemController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PlatformAdminController;
use App\Http\Controllers\PlatformWebsiteController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicWebsiteController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\RestaurantOrderController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\ServiceChargeController;
use App\Http\Controllers\SmsSettingController;
use App\Http\Controllers\SnippeWebhookController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WebsiteAdminController;
use Illuminate\Support\Facades\Route;

// HOTEL TANZANIA platform website: home, hotel directory, page for owners.
Route::get('/', [PlatformWebsiteController::class, 'home'])->middleware('public.visitor')->name('platform.home');
Route::get('/hotels', [PlatformWebsiteController::class, 'hotels'])->middleware('public.visitor')->name('platform.hotels');
Route::get('/for-hotels', [PlatformWebsiteController::class, 'forHotels'])->middleware('public.visitor')->name('platform.for-hotels');
Route::get('/sitemap.xml', [PlatformWebsiteController::class, 'sitemap'])->name('platform.sitemap');
Route::get('/robots.txt', function (\Illuminate\Http\Request $request) {
    $tenant = app(\App\Support\Tenancy\TenantResolver::class)->fromHost($request->getHost());
    $sitemapUrl = $tenant
        ? route('public.sitemap', ['hotel' => $tenant->slug])
        : route('platform.sitemap');

    return response("User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /dashboard\nDisallow: /platform-admin\nDisallow: /login\nDisallow: /for-hotels/register\nDisallow: /reservation/\n\nSitemap: {$sitemapUrl}\n", 200, [
        'Content-Type' => 'text/plain; charset=UTF-8',
    ]);
})->name('platform.robots');

// Hotel self-registration: creates a pending organization for a super admin to review.
Route::middleware('guest')->group(function () {
    Route::get('/for-hotels/register', [HotelRegistrationController::class, 'create'])->name('platform.register');
    Route::post('/for-hotels/register', [HotelRegistrationController::class, 'store'])->middleware('throttle:5,60')->name('platform.register.store');
});
Route::get('/for-hotels/register/thanks', [HotelRegistrationController::class, 'thanks'])->name('platform.register.thanks');

// Platform super-admin area (users with no tenant and platform_role super_admin).
Route::middleware(['auth', 'platform.admin'])->prefix('platform-admin')->name('platform.admin.')->group(function () {
    Route::get('/', [PlatformAdminController::class, 'index'])->name('index');
    Route::get('/payments', [PlatformAdminController::class, 'payments'])->name('payments');
    Route::get('/hotels/{tenant}', [PlatformAdminController::class, 'edit'])->name('hotels.edit');
    Route::put('/hotels/{tenant}', [PlatformAdminController::class, 'update'])->name('hotels.update');
    Route::post('/hotels/{tenant}/approve', [PlatformAdminController::class, 'approve'])->name('hotels.approve');
    Route::post('/hotels/{tenant}/reject', [PlatformAdminController::class, 'reject'])->name('hotels.reject');
    Route::post('/hotels/{tenant}/suspend', [PlatformAdminController::class, 'suspend'])->name('hotels.suspend');
    Route::post('/hotels/{tenant}/reactivate', [PlatformAdminController::class, 'reactivate'])->name('hotels.reactivate');
});

// Each hotel's public pages, for the organization whose slug is {hotel}.
Route::prefix('hotels/{hotel}')->middleware(['tenant.public', 'public.visitor'])->group(function () {
    Route::get('/', [PublicWebsiteController::class, 'home'])->name('public.home');
    Route::get('/sitemap.xml', [PublicWebsiteController::class, 'sitemap'])->name('public.sitemap');
    Route::get('/rooms-and-rates', [PublicWebsiteController::class, 'rooms'])->name('public.rooms');
    Route::get('/rooms-and-rates/{roomType}', [PublicWebsiteController::class, 'room'])->name('public.room');
    Route::get('/facilities', [PublicWebsiteController::class, 'facilities'])->name('public.facilities');
    Route::get('/gallery', [PublicWebsiteController::class, 'gallery'])->name('public.gallery');
    Route::get('/about', [PublicWebsiteController::class, 'about'])->name('public.about');
    Route::get('/contact', [PublicWebsiteController::class, 'contact'])->name('public.contact');
    Route::post('/contact', [PublicWebsiteController::class, 'submitEnquiry'])->middleware('throttle:5,1')->name('public.contact.submit');
    Route::get('/policies/{policy}', [PublicWebsiteController::class, 'policies'])->name('public.policy');
    Route::get('/book', [PublicWebsiteController::class, 'booking'])->name('public.booking');
    Route::post('/booking-request', [PublicWebsiteController::class, 'storeBooking'])->middleware('throttle:5,1')->name('public.booking.submit');
    Route::get('/reservation/{bookingNumber}/{token}', [PublicWebsiteController::class, 'confirmation'])->name('public.confirmation');
});

// Old single-hotel URLs: 301 to the same page under /hotels/{slug}.
foreach ([
    '/rooms-and-rates' => 'public.rooms',
    '/rooms-and-rates/{roomType}' => 'public.room',
    '/facilities' => 'public.facilities',
    '/gallery' => 'public.gallery',
    '/about' => 'public.about',
    '/contact' => 'public.contact',
    '/policies/{policy}' => 'public.policy',
    '/book' => 'public.booking',
    '/reservation/{bookingNumber}/{token}' => 'public.confirmation',
] as $legacyPath => $target) {
    Route::get($legacyPath, [PlatformWebsiteController::class, 'legacyRedirect'])->defaults('target', $target);
}

Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['auth', 'verified', 'tenant'])->name('dashboard');

// Hotel subscription: stays open when the trial or paid period has ended.
Route::middleware(['auth', 'tenant:unpaid'])->prefix('billing')->name('billing.')->group(function () {
    Route::get('/', [BillingController::class, 'show'])->name('show');
    Route::post('/pay', [BillingController::class, 'pay'])->middleware('throttle:6,1')->name('pay');
    Route::get('/payments/{payment}/status', [BillingController::class, 'status'])->name('status');
    Route::post('/payments/{payment}/resend', [BillingController::class, 'resend'])->middleware('throttle:3,1')->name('resend');
});
Route::post('/webhooks/snippe', SnippeWebhookController::class)->name('webhooks.snippe');

// Hotel application: authenticated members of the active tenant only.
Route::middleware(['auth', 'tenant'])->group(function () {
    Route::middleware('permission:website.manage')->prefix('admin/website')->name('website.admin.')->group(function () {
        Route::get('/', [WebsiteAdminController::class, 'index'])->name('index');
        Route::get('/settings', [WebsiteAdminController::class, 'editSettings'])->name('settings');
        Route::put('/settings', [WebsiteAdminController::class, 'updateSettings'])->name('settings.update');
        Route::get('/items/create', [WebsiteAdminController::class, 'createEntry'])->name('entries.create');
        Route::post('/items', [WebsiteAdminController::class, 'storeEntry'])->name('entries.store');
        Route::get('/items/{entry}/edit', [WebsiteAdminController::class, 'editEntry'])->name('entries.edit');
        Route::put('/items/{entry}', [WebsiteAdminController::class, 'updateEntry'])->name('entries.update');
        Route::delete('/items/{entry}', [WebsiteAdminController::class, 'destroyEntry'])->name('entries.destroy');
        Route::get('/enquiries', [WebsiteAdminController::class, 'enquiries'])->name('enquiries');
        Route::patch('/enquiries/{enquiry}', [WebsiteAdminController::class, 'updateEnquiryStatus'])->name('enquiries.status');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::middleware('permission:rooms.manage')->group(function () {
        Route::resource('rooms', RoomController::class);
    });

    Route::middleware('permission:guests.manage')->group(function () {
        Route::resource('guests', GuestController::class);
        Route::get('guests/{guest}/invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
        Route::post('guests/{guest}/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
    });

    Route::middleware('permission:guests.manage,companies.manage')->group(function () {
        Route::get('invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
        Route::put('invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
        Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
    });

    Route::middleware('permission:companies.manage')->group(function () {
        Route::get('companies/{company}/invoices/create', [InvoiceController::class, 'createForCompany'])->name('companies.invoices.create');
        Route::post('companies/{company}/invoices', [InvoiceController::class, 'storeForCompany'])->name('companies.invoices.store');
        Route::resource('companies', \App\Http\Controllers\CompanyController::class)->except(['destroy']);
    });

    Route::middleware('permission:bookings.manage')->group(function () {
        Route::resource('bookings', BookingController::class)->except(['index', 'show']);
        Route::get('bookings/{booking}/receipt', [BookingController::class, 'receipt'])->name('bookings.receipt');
        Route::get('bookings/{booking}/invoice', [BookingController::class, 'invoice'])->name('bookings.invoice');
        Route::post('bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
    });

    Route::middleware('permission:bookings.manage,checkin.manage')->group(function () {
        Route::get('bookings', [BookingController::class, 'index'])->name('bookings.index');
        Route::get('bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
        Route::post('bookings/{booking}/check-in', [CheckInOutController::class, 'checkIn'])->name('bookings.check-in');
        Route::post('bookings/{booking}/check-out', [CheckInOutController::class, 'checkOut'])->name('bookings.check-out');
        Route::post('bookings/bulk-check-in', [CheckInOutController::class, 'bulkCheckIn'])->name('bookings.bulk-check-in');
        Route::post('bookings/bulk-check-out', [CheckInOutController::class, 'bulkCheckOut'])->name('bookings.bulk-check-out');
    });

    Route::middleware('permission:restaurant_orders.manage')->group(function () {
        Route::resource('restaurant-orders', RestaurantOrderController::class);
    });

    Route::middleware('permission:service_charges.manage')->group(function () {
        Route::resource('service-charges', ServiceChargeController::class)->parameters(['service-charges' => 'serviceCharge'])->only(['index', 'create', 'store', 'show']);
    });

    Route::middleware('permission:stocks.manage')->group(function () {
        Route::get('stocks', [StockController::class, 'index'])->name('stocks.index');
        Route::get('stocks/drinks', [StockController::class, 'drinks'])->name('stocks.drinks');
        Route::get('stocks/export/excel', [StockController::class, 'excel'])->name('stocks.export.excel');
        Route::get('stocks/export/pdf', [StockController::class, 'pdf'])->name('stocks.export.pdf');
    });

    Route::middleware('permission:purchases.manage')->group(function () {
        Route::resource('purchases', PurchaseController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
        Route::get('purchases/export/excel', [PurchaseController::class, 'excel'])->name('purchases.export.excel');
        Route::get('purchases/export/pdf', [PurchaseController::class, 'pdf'])->name('purchases.export.pdf');
    });

    Route::middleware('permission:expenses.manage')->group(function () {
        Route::resource('expenses', ExpenseController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
    });

    Route::middleware('permission:payments.manage')->group(function () {
        Route::get('payments/export/excel', [PaymentController::class, 'excel'])->name('payments.export.excel');
        Route::resource('payments', PaymentController::class)->except(['edit', 'update', 'destroy']);
        Route::delete('payments/{payment}', [PaymentController::class, 'destroy'])->name('payments.destroy');
        Route::get('payments/{payment}/receipt', [PaymentController::class, 'receipt'])->name('payments.receipt');
    });

    Route::middleware('permission:suppliers.manage')->group(function () {
        Route::resource('suppliers', SupplierController::class)->except(['show']);
    });

    Route::middleware('permission:menu_items.manage')->group(function () {
        Route::resource('menu-items', MenuItemController::class)->except(['show']);
    });

    Route::middleware('permission:lodges.manage')->group(function () {
        Route::resource('lodges', LodgeController::class)->except(['show']);
    });

    Route::middleware('permission:users.manage')->group(function () {
        Route::resource('users', UserController::class);
        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
        Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        Route::post('users/{user}/unlock-login-lock', [UserController::class, 'unlockLoginLock'])->name('users.unlock-login-lock');
    });

    Route::middleware('permission:audit_trails.view')->group(function () {
        Route::get('audit-trails', [App\Http\Controllers\AuditTrailController::class, 'index'])->name('audit_trails.index');
    });

    Route::middleware('permission:settings.sms.manage')->group(function () {
        Route::get('settings/sms', [SmsSettingController::class, 'index'])->name('settings.sms.index');
        Route::put('settings/sms', [SmsSettingController::class, 'update'])->name('settings.sms.update');
    });

    Route::middleware('permission:settings.invoice.manage')->group(function () {
        Route::get('settings/invoice', [\App\Http\Controllers\InvoiceSettingController::class, 'edit'])->name('settings.invoice.edit');
        Route::put('settings/invoice', [\App\Http\Controllers\InvoiceSettingController::class, 'update'])->name('settings.invoice.update');
    });

    Route::middleware('permission:reports.view')->group(function () {
        Route::get('reports/daily-collections', [HotelReportController::class, 'dailyCollections'])->name('reports.daily-collections');
        Route::get('reports', [HotelReportController::class, 'index'])->name('reports.index');
        Route::get('reports/room-bookings', [HotelReportController::class, 'roomBookings'])->name('reports.room-bookings');
        Route::get('reports/occupied-rooms', [HotelReportController::class, 'occupiedRooms'])->name('reports.occupied-rooms');
        Route::get('reports/available-rooms', [HotelReportController::class, 'availableRooms'])->name('reports.available-rooms');
        Route::get('reports/guests', [HotelReportController::class, 'guests'])->name('reports.guests');
        Route::get('reports/restaurant-sales', [HotelReportController::class, 'restaurantSales'])->name('reports.restaurant-sales');
        Route::get('reports/stock-movements', [HotelReportController::class, 'stockMovements'])->name('reports.stock-movements');
        Route::get('reports/purchases/export/excel', [HotelReportController::class, 'purchasesExcel'])->name('reports.purchases.export.excel');
        Route::get('reports/purchases', [HotelReportController::class, 'purchases'])->name('reports.purchases');
        Route::get('reports/food-sales', [HotelReportController::class, 'foodSales'])->name('reports.food-sales');
        Route::get('reports/drinks-sales/export/excel', [HotelReportController::class, 'drinksSalesExcel'])->name('reports.drinks-sales.export.excel');
        Route::get('reports/drinks-sales', [HotelReportController::class, 'drinksSales'])->name('reports.drinks-sales');
        Route::get('reports/accounting', [HotelReportController::class, 'accounting'])->name('reports.accounting');
        Route::get('reports/payments', [HotelReportController::class, 'payments'])->name('reports.payments');
        Route::get('reports/unpaid-bills', [HotelReportController::class, 'unpaidBills'])->name('reports.unpaid-bills');
        Route::get('reports/{report}/export/excel', [HotelReportController::class, 'reportExcel'])->name('reports.export.excel');
    });

    Route::middleware('permission:kitchen_orders.view,kitchen_orders.update_status')->group(function () {
        Route::get('kitchen-orders', [KitchenOrderController::class, 'index'])->name('kitchen-orders.index');
        Route::get('kitchen-orders/notifications', [KitchenOrderController::class, 'notifications'])->name('kitchen-orders.notifications');
    });

    Route::middleware('permission:kitchen_orders.update_status')->group(function () {
        Route::patch('kitchen-orders/{restaurantOrder}/status', [KitchenOrderController::class, 'updateStatus'])->name('kitchen-orders.update-status');
    });
});

require __DIR__.'/auth.php';
