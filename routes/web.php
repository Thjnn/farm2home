<?php

use App\Http\Controllers\Admin\BasketController;
use App\Http\Controllers\Admin\BatchController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DeliveryController as AdminDeliveryController;
use App\Http\Controllers\Admin\DeliveryZoneController;
use App\Http\Controllers\Admin\FarmerController;
use App\Http\Controllers\Admin\FeedbackController as AdminFeedbackController;
use App\Http\Controllers\Admin\ForecastController;
use App\Http\Controllers\Admin\HarvestPlanController;
use App\Http\Controllers\Admin\ListExportController;
use App\Http\Controllers\Admin\LoyaltyController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PackagingReturnController;
use App\Http\Controllers\Admin\PackingController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ReportExportController;
use App\Http\Controllers\Admin\SessionReportController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\Admin\SupplyController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WasteController;
use App\Http\Controllers\AppEntryController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Farmer\FarmerPortalController;
use App\Http\Controllers\Public\BatchPageController;
use App\Http\Controllers\Public\CatalogController;
use App\Http\Controllers\Public\ChatbotController;
use App\Http\Controllers\Public\CustomerOrderController;
use App\Http\Controllers\Public\FeedbackController as PublicFeedbackController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\OrderController as PublicOrderController;
use App\Http\Controllers\Public\OrderLookupController;
use App\Http\Controllers\Public\ProductPageController;
use App\Http\Controllers\Shipper\DeliveryController as ShipperDeliveryController;
use App\Http\Middleware\RememberListUrl;
use App\Services\ListExportService;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/app', AppEntryController::class)->name('app');

Route::get('/rau', ProductPageController::class)->name('products.index');
Route::get('/api/products', [CatalogController::class, 'products'])->name('api.products');
Route::get('/api/baskets', [CatalogController::class, 'baskets'])->name('api.baskets');

Route::get('/dat-hang', [PublicOrderController::class, 'create'])->name('orders.create');
Route::post('/dat-hang', [PublicOrderController::class, 'store'])->middleware('throttle:10,1')->name('orders.store');
Route::get('/dat-hang/cam-on', [PublicOrderController::class, 'thanks'])->name('orders.thanks');
Route::post('/hoi-dap', ChatbotController::class)->middleware('throttle:30,1')->name('chatbot.reply');

Route::get('/lo/{batch:code}/{key}', BatchPageController::class)->name('batches.public');
Route::post('/lo/{batch:code}/{key}/phan-hoi', [PublicFeedbackController::class, 'store'])->middleware('throttle:5,1')->name('feedbacks.store');

Route::get('/tra-cuu', [OrderLookupController::class, 'show'])->name('lookup.show');
Route::post('/tra-cuu', [OrderLookupController::class, 'search'])->middleware('throttle:10,1')->name('lookup.search');
Route::post('/diem-thuong', [OrderLookupController::class, 'points'])->middleware('throttle:20,1')->name('lookup.points');

Route::get('/don/{order:code}/{key}', [CustomerOrderController::class, 'show'])->name('orders.public');
Route::post('/don/{order:code}/{key}/huy', [CustomerOrderController::class, 'cancel'])->middleware('throttle:10,1')->name('orders.public.cancel');

Route::prefix('htx/{farmer:access_token}')->name('farmer.')->middleware('throttle:30,1')->group(function () {
    Route::get('/', [FarmerPortalController::class, 'show'])->name('show');
    Route::post('/san-luong', [FarmerPortalController::class, 'storeSupply'])->name('supply.store');
    Route::post('/thu-hoach/{plan}', [FarmerPortalController::class, 'confirmHarvest'])->name('harvest.confirm');
});
// Link cũ đã gửi qua Zalo trước khi đổi sang HTX.
Route::permanentRedirect('nong-ho/{token}', '/htx/{token}');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1')->name('login.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'role:shipper'])->prefix('giao-hang')->name('shipper.')->group(function () {
    Route::get('/', [ShipperDeliveryController::class, 'index'])->name('index');
    Route::post('nhan-hang', [ShipperDeliveryController::class, 'pickup'])->name('pickup');
    Route::patch('don/{order}/da-giao', [ShipperDeliveryController::class, 'delivered'])->name('delivered');
    Route::patch('don/{order}/khong-giao-duoc', [ShipperDeliveryController::class, 'issue'])->name('issue');
});

Route::middleware(['auth', 'role:admin,operator', RememberListUrl::class])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('notifications', NotificationController::class)->name('notifications');

    Route::get('delivery', [AdminDeliveryController::class, 'index'])->name('delivery.index');
    Route::post('delivery/rebalance', [AdminDeliveryController::class, 'rebalance'])->name('delivery.rebalance');
    Route::patch('delivery/shippers/{user}/day-off', [AdminDeliveryController::class, 'dayOff'])->name('delivery.day-off');
    Route::patch('delivery/zones/{zone}', [AdminDeliveryController::class, 'zone'])->name('delivery.zone');
    Route::patch('delivery/orders/{order}', [AdminDeliveryController::class, 'order'])->name('delivery.order');

    Route::patch('orders/bulk-status', [AdminOrderController::class, 'bulkTransition'])->name('orders.bulk-transition');
    Route::resource('orders', AdminOrderController::class)->only(['index', 'create', 'store', 'show']);
    Route::patch('orders/{order}/status', [AdminOrderController::class, 'transition'])->name('orders.transition');
    Route::patch('orders/{order}/paid', [AdminOrderController::class, 'markPaid'])->name('orders.paid');
    Route::post('orders/{order}/reward', [AdminOrderController::class, 'redeem'])->name('orders.redeem');

    Route::post('subscriptions/generate', [SubscriptionController::class, 'generate'])->name('subscriptions.generate');
    Route::resource('subscriptions', SubscriptionController::class)->only(['index', 'create', 'store', 'edit', 'update']);

    Route::get('supply', [SupplyController::class, 'index'])->name('supply.index');
    Route::post('supply', [SupplyController::class, 'store'])->name('supply.store');
    Route::post('supply/read-message', [SupplyController::class, 'read'])->name('supply.read');
    Route::post('supply/confirm-message', [SupplyController::class, 'confirmMessage'])->name('supply.confirm-message');

    Route::get('forecasts', [ForecastController::class, 'index'])->name('forecasts.index');
    Route::post('forecasts/run', [ForecastController::class, 'run'])->name('forecasts.run');
    Route::post('forecasts/backfill', [ForecastController::class, 'backfill'])->name('forecasts.backfill');
    Route::get('sessions', [SessionReportController::class, 'index'])->name('sessions.index');
    Route::post('sessions/unmet', [SessionReportController::class, 'storeUnmet'])->name('sessions.unmet');
    Route::get('reports/export', ReportExportController::class)->name('reports.export');
    Route::get('exports/{list}', ListExportController::class)->whereIn('list', ListExportService::LISTS)->name('exports.list');

    Route::get('harvest-plans', [HarvestPlanController::class, 'index'])->name('harvest-plans.index');
    Route::post('harvest-plans/generate', [HarvestPlanController::class, 'generate'])->name('harvest-plans.generate');
    Route::get('harvest-plans/{plan}', [HarvestPlanController::class, 'show'])->name('harvest-plans.show');
    Route::patch('harvest-plans/{plan}/items', [HarvestPlanController::class, 'updateItems'])->name('harvest-plans.items.update');
    Route::post('harvest-plans/{plan}/confirm', [HarvestPlanController::class, 'confirm'])->name('harvest-plans.confirm');
    Route::post('harvest-plans/{plan}/sent', [HarvestPlanController::class, 'sent'])->name('harvest-plans.sent');
    Route::post('harvest-plans/{plan}/complete', [HarvestPlanController::class, 'complete'])->name('harvest-plans.complete');
    Route::post('harvest-plan-items/{item}/receive', [HarvestPlanController::class, 'receive'])->name('harvest-plan-items.receive');

    Route::get('batches', [BatchController::class, 'index'])->name('batches.index');
    Route::post('batches/allocate', [BatchController::class, 'allocate'])->name('batches.allocate');
    Route::get('batches/{batch}', [BatchController::class, 'show'])->name('batches.show');
    Route::patch('batches/{batch}', [BatchController::class, 'update'])->name('batches.update');
    Route::post('batches/{batch}/photo', [BatchController::class, 'photo'])->name('batches.photo');
    Route::get('batches/{batch}/labels', [BatchController::class, 'labels'])->name('batches.labels');
    Route::get('packing', [PackingController::class, 'index'])->name('packing.index');
    Route::get('packing/slips', [PackingController::class, 'slips'])->name('packing.slips');
    Route::patch('packing/{order}/bags/{batch}', [PackingController::class, 'toggleBag'])->name('packing.bags.toggle');
    Route::patch('packing/{order}', [PackingController::class, 'packOrder'])->name('packing.orders.pack');

    Route::get('feedbacks', [AdminFeedbackController::class, 'index'])->name('feedbacks.index');
    Route::patch('feedbacks/{feedback}', [AdminFeedbackController::class, 'update'])->name('feedbacks.update');

    Route::get('waste', [WasteController::class, 'index'])->name('waste.index');
    Route::post('waste', [WasteController::class, 'store'])->name('waste.store');
    Route::get('packaging-returns', [PackagingReturnController::class, 'index'])->name('packaging-returns.index');
    Route::post('packaging-returns', [PackagingReturnController::class, 'store'])->name('packaging-returns.store');
    Route::get('loyalty', [LoyaltyController::class, 'index'])->name('loyalty.index');
    Route::get('loyalty/{customer}', [LoyaltyController::class, 'show'])->name('loyalty.show');

    Route::middleware('role:admin')->group(function () {
        $actions = ['index', 'create', 'store', 'edit', 'update'];

        Route::resource('products', ProductController::class)->only($actions);
        Route::resource('baskets', BasketController::class)->only($actions);
        Route::resource('farmers', FarmerController::class)->only($actions);
        Route::post('farmers/{farmer}/token', [FarmerController::class, 'regenerateToken'])->name('farmers.token');
        Route::resource('zones', DeliveryZoneController::class)->only($actions)->parameters(['zones' => 'zone']);
        Route::resource('users', UserController::class)->only($actions);
    });
});
