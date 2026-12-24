<?php

use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\IngredientPurchaseController;
use App\Http\Controllers\Api\KitchenOrderController;
use App\Http\Controllers\Api\RoleFeaturesController;
use App\Http\Controllers\Api\AccountingController;
use App\Http\Controllers\Api\BottleDepositController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DamageReportController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\GoldBuybackController;
use App\Http\Controllers\Api\GoldRateController;
use App\Http\Controllers\Api\GrnController;
use App\Http\Controllers\Api\OpenBottleController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReportExportController;
use App\Http\Controllers\Api\RestaurantSettingController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\ScrapItemController;
use App\Http\Controllers\Api\StockMovementController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\SupplierReturnController;
use App\Http\Controllers\Api\TableController;
use App\Http\Controllers\Api\TaxSettingController;
use App\Http\Controllers\Api\CashierShiftController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Auth\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn() => response()->json(['status' => 'ok']));

// Tenant management — protected by X-Tenant-Key header (see TENANT_MASTER_KEY in .env)
Route::post('/tenants', [\App\Http\Controllers\Api\TenantController::class, 'create']);

// Public — no auth required (used by login page)
Route::get('/public/settings', function () {
    $branch = \App\Models\Branch::first();
    return response()->json([
        'name'     => $branch?->name ?? config('app.name'),
        'logo_url' => $branch?->logo_url,
    ]);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        $user = $request->user()->load('branch:id,name,code');
        $user->allowed_features = $user->isSuperAdmin()
            ? \App\Models\RoleFeature::ALL_FEATURES
            : \App\Models\RoleFeature::featuresForRole($user->role);
        return $user;
    });
    Route::get('/role-features',          [RoleFeaturesController::class, 'index']);
    Route::put('/role-features/{role}',   [RoleFeaturesController::class, 'update']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::put('/profile',  [AuthController::class, 'updateProfile']);

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Opening balances
    Route::get('/opening-balance/stock',      [\App\Http\Controllers\Api\OpeningBalanceController::class, 'stockIndex']);
    Route::post('/opening-balance/stock',     [\App\Http\Controllers\Api\OpeningBalanceController::class, 'stockSave']);
    Route::get('/opening-balance/accounts',   [\App\Http\Controllers\Api\OpeningBalanceController::class, 'accountIndex']);
    Route::post('/opening-balance/accounts',  [\App\Http\Controllers\Api\OpeningBalanceController::class, 'accountSave']);

    // Reference selects (no pagination)
    Route::get('/categories/all',  [CategoryController::class, 'all']);
    Route::get('/suppliers/all',   [SupplierController::class, 'all']);
    Route::get('/customers/all',   [CustomerController::class, 'all']);
    Route::get('/tables/all',          [TableController::class, 'all']);
    Route::get('/tables/floor-plan',   [TableController::class, 'floorPlan']);
    Route::patch('/tables/positions',  [TableController::class, 'updatePositions']);
    Route::get('/waiters', function (Request $request) {
        $user = $request->user();
        return \App\Models\User::where('role', 'waiter')
            ->when(!$user->isAdmin(), fn($q) => $q->where('branch_id', $user->branch_id))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);
    });

    // CRUD resources
    Route::apiResource('categories', CategoryController::class);

    // Kitchen stock: ingredients, recipes and usage
    Route::get('/ingredients',                      [\App\Http\Controllers\Api\IngredientController::class, 'index']);
    Route::post('/ingredients',                     [\App\Http\Controllers\Api\IngredientController::class, 'store']);
    Route::put('/ingredients/{ingredient}',         [\App\Http\Controllers\Api\IngredientController::class, 'update']);
    Route::post('/ingredients/{ingredient}/stock',  [\App\Http\Controllers\Api\IngredientController::class, 'stock']);
    Route::delete('/ingredients/{ingredient}',      [\App\Http\Controllers\Api\IngredientController::class, 'destroy']);
    Route::get('/recipes',                          [\App\Http\Controllers\Api\RecipeController::class, 'index']);
    Route::put('/recipes/{product}',                [\App\Http\Controllers\Api\RecipeController::class, 'update']);
    Route::get('/reports/ingredient-usage',         [\App\Http\Controllers\Api\IngredientReportController::class, 'usage']);
    Route::apiResource('ingredient-purchases', IngredientPurchaseController::class)->only(['index', 'store', 'show']);
    Route::get('/ingredient-wastage',               [\App\Http\Controllers\Api\IngredientWastageController::class, 'index']);
    Route::post('/ingredient-wastage',              [\App\Http\Controllers\Api\IngredientWastageController::class, 'store']);
    Route::apiResource('suppliers',  SupplierController::class);
    Route::apiResource('products',   ProductController::class);
    Route::apiResource('customers',  CustomerController::class);
    Route::apiResource('tables',     TableController::class);
    Route::get('/cashier-shifts/current',           [CashierShiftController::class, 'current']);
    Route::get('/cashier-shifts/report',            [CashierShiftController::class, 'report']);
    Route::get('/cashier-shifts/suggested-opening', [CashierShiftController::class, 'suggestedOpening']);
    Route::get('/cashier-shifts/my-shifts',         [CashierShiftController::class, 'myShifts']);
    Route::get('/cashier-shifts/my-summary/{shift}',[CashierShiftController::class, 'myShiftSummary']);
    Route::post('/cashier-shifts/open',             [CashierShiftController::class, 'open']);
    Route::post('/cashier-shifts/close',            [CashierShiftController::class, 'close']);
    Route::post('/cashier-shifts/cash-out',         [CashierShiftController::class, 'cashOut']);
    Route::get('/cashier-shifts/cash-outs',         [CashierShiftController::class, 'cashOuts']);

    Route::apiResource('sales',      SaleController::class)->except(['update']);
    Route::put('/sales/{sale}',                     [SaleController::class, 'update']);
    Route::patch('/sales/{sale}/payment',           [SaleController::class, 'updatePayment']);
    Route::patch('/sales/{sale}/delivery-status',   [SaleController::class, 'updateDeliveryStatus']);
    Route::post('/sales/{sale}/transfer',           [SaleController::class, 'transfer']);
    Route::post('/sales/{sale}/merge',              [SaleController::class, 'merge']);
    Route::post('/sales/{sale}/split',              [SaleController::class, 'split']);
    Route::post('/sales/{sale}/send-to-kitchen',    [\App\Http\Controllers\Api\KitchenOrderController::class, 'sendToKitchen']);
    Route::apiResource('purchases',  PurchaseController::class)->except(['update']);
    Route::patch('/purchases/{purchase}/status', [PurchaseController::class, 'updateStatus']);

    // Gold rates
    Route::get('/gold-rates',           [GoldRateController::class, 'index']);
    Route::post('/gold-rates',          [GoldRateController::class, 'store']);
    Route::get('/gold-rates/today',     [GoldRateController::class, 'todayRate']);
    Route::post('/gold-rates/calculate',[GoldRateController::class, 'calculate']);

    // Tax settings
    Route::apiResource('tax-settings', TaxSettingController::class);

    // Restaurant settings
    Route::get('/settings/restaurant', [RestaurantSettingController::class, 'show']);
    Route::post('/settings/restaurant', [RestaurantSettingController::class, 'update']);

    // User management (admin)
    Route::get('/users',              [UserController::class, 'index']);
    Route::post('/users',             [UserController::class, 'store']);
    Route::put('/users/{user}',       [UserController::class, 'update']);
    Route::delete('/users/{user}',    [UserController::class, 'destroy']);
    Route::get('/branches',           [UserController::class, 'branches']);

    // Reports
    Route::get('/reports/metal-balance',       [ReportController::class, 'metalBalance']);
    Route::get('/reports/rate-pnl',            [ReportController::class, 'ratePnl']);
    Route::get('/reports/day-end',             [ReportController::class, 'dayEnd']);
    Route::post('/reports/day-end',            [ReportController::class, 'storeDayEnd']);
    Route::get('/reports/sales-summary',       [ReportController::class, 'salesSummary']);
    Route::get('/reports/top-products',        [ReportController::class, 'topProducts']);
    Route::get('/reports/category-sales',      [ReportController::class, 'categorySales']);
    Route::get('/reports/table-performance',   [ReportController::class, 'tablePerformance']);
    Route::get('/reports/payment-methods',     [ReportController::class, 'paymentMethods']);
    Route::get('/reports/cashier-performance', [ReportController::class, 'cashierPerformance']);
    Route::get('/reports/pending-bills',       [ReportController::class, 'pendingBills']);
    Route::get('/reports/stock-summary',       [ReportController::class, 'stockSummary']);
    Route::get('/reports/daily-revenue',       [ReportController::class, 'dailyRevenue']);
    Route::get('/reports/daily-pos',           [ReportController::class, 'dailyPosReport']);
    Route::get('/reports/kot-log',             [ReportController::class, 'kotLog']);
    Route::post('/reports/export/pdf',         [ReportExportController::class, 'pdf']);

    // Accounting / GL reports
    Route::get('/accounting/journal-entries',  [AccountingController::class, 'journalEntries']);
    Route::get('/reports/trial-balance',       [AccountingController::class, 'trialBalance']);
    Route::get('/reports/profit-loss',         [AccountingController::class, 'profitLoss']);
    Route::get('/reports/balance-sheet',       [AccountingController::class, 'balanceSheet']);

    // Audit log
    Route::get('/audit-logs', [AuditLogController::class, 'index']);

    // Finance (employees, salaries, income/expense)
    Route::get('/finance/employees', [FinanceController::class, 'employees']);
    Route::post('/finance/employees', [FinanceController::class, 'storeEmployee']);
    Route::put('/finance/employees/{employee}', [FinanceController::class, 'updateEmployee']);

    Route::get('/finance/salary-payments', [FinanceController::class, 'salaryPayments']);
    Route::post('/finance/salary-payments', [FinanceController::class, 'paySalary']);

    Route::get('/finance/advances', [FinanceController::class, 'advances']);
    Route::post('/finance/advances', [FinanceController::class, 'storeAdvance']);

    Route::get('/finance/income-expenses', [FinanceController::class, 'incomeExpenses']);
    Route::post('/finance/income-expenses', [FinanceController::class, 'storeIncomeExpense']);

    // Stock movement ledger
    Route::get('/stock-movements', [StockMovementController::class, 'index']);

    // GRN and supplier returns
    Route::get('/grns', [GrnController::class, 'index']);
    Route::post('/grns', [GrnController::class, 'store']);
    Route::delete('/grns/{grn}', [GrnController::class, 'destroy']);
    Route::get('/supplier-returns', [SupplierReturnController::class, 'index']);
    Route::post('/supplier-returns', [SupplierReturnController::class, 'store']);

    // Damage management
    Route::get('/damage-reports', [DamageReportController::class, 'index']);
    Route::post('/damage-reports', [DamageReportController::class, 'store']);
    Route::put('/damage-reports/{damageReport}', [DamageReportController::class, 'update']);

    // Open bottle tracking
    Route::get('/open-bottles', [OpenBottleController::class, 'index']);
    Route::get('/open-bottles/available', [OpenBottleController::class, 'available']);
    Route::post('/open-bottles/open', [OpenBottleController::class, 'open']);
    Route::post('/open-bottles/{openBottle}/pour', [OpenBottleController::class, 'pour']);
    Route::post('/open-bottles/{openBottle}/close', [OpenBottleController::class, 'close']);

    // Bottle deposit management
    Route::get('/bottle-deposits', [BottleDepositController::class, 'index']);
    Route::get('/bottle-deposits/summary', [BottleDepositController::class, 'summary']);
    Route::get('/bottle-deposits/available', [BottleDepositController::class, 'available']);
    Route::post('/bottle-deposits', [BottleDepositController::class, 'store']);
    Route::post('/bottle-deposits/return', [BottleDepositController::class, 'processReturn']);
    Route::post('/bottle-deposits/supplier-return', [BottleDepositController::class, 'returnToSupplier']);

    // Buy-back (purchasing gold from customers)
    Route::get('/gold-buybacks',                [GoldBuybackController::class, 'index']);
    Route::post('/gold-buybacks',               [GoldBuybackController::class, 'store']);
    Route::put('/gold-buybacks/{goldBuyback}',  [GoldBuybackController::class, 'update']);
    Route::delete('/gold-buybacks/{goldBuyback}',[GoldBuybackController::class, 'destroy']);

    // Scrap management
    Route::get('/scrap-items',                          [ScrapItemController::class, 'index']);
    Route::post('/scrap-items/convert-product',         [ScrapItemController::class, 'convertProduct']);
    Route::put('/scrap-items/{scrapItem}',              [ScrapItemController::class, 'update']);
    Route::delete('/scrap-items/{scrapItem}',           [ScrapItemController::class, 'destroy']);

    // Kitchen Orders (KOT)
    Route::get('/kitchen/orders',                                                   [KitchenOrderController::class, 'index']);
    Route::get('/kitchen/orders/{kitchenOrder}',                                    [KitchenOrderController::class, 'show']);
    Route::patch('/kitchen/orders/{kitchenOrder}/status',                           [KitchenOrderController::class, 'updateStatus']);
    Route::post('/kitchen/orders/{kitchenOrder}/priority',                          [KitchenOrderController::class, 'togglePriority']);
    Route::post('/kitchen/orders/{kitchenOrder}/reprint',                           [KitchenOrderController::class, 'reprint']);
    Route::delete('/kitchen/orders/{kitchenOrder}/items/{item}',                    [KitchenOrderController::class, 'voidItem']);

    // Hotel / Room rental (separate from POS)
    Route::prefix('hotel')->group(function () {
        Route::apiResource('rooms', \App\Http\Controllers\Api\RoomController::class);

        Route::get('/reports', [\App\Http\Controllers\Api\HotelReportController::class, 'index']);

        Route::get('/bookings/guest-lookup',                           [\App\Http\Controllers\Api\RoomBookingController::class, 'guestLookup']);
        Route::get('/bookings',                                        [\App\Http\Controllers\Api\RoomBookingController::class, 'index']);
        Route::post('/bookings',                                       [\App\Http\Controllers\Api\RoomBookingController::class, 'store']);
        Route::get('/bookings/{roomBooking}',                          [\App\Http\Controllers\Api\RoomBookingController::class, 'show']);
        Route::put('/bookings/{roomBooking}',                          [\App\Http\Controllers\Api\RoomBookingController::class, 'update']);
        Route::post('/bookings/{roomBooking}/check-in',                [\App\Http\Controllers\Api\RoomBookingController::class, 'checkIn']);
        Route::post('/bookings/{roomBooking}/checkout',                [\App\Http\Controllers\Api\RoomBookingController::class, 'checkout']);
        Route::post('/bookings/{roomBooking}/cancel',                  [\App\Http\Controllers\Api\RoomBookingController::class, 'cancel']);
        Route::post('/bookings/{roomBooking}/charges',                 [\App\Http\Controllers\Api\RoomBookingController::class, 'addCharge']);
        Route::delete('/bookings/{roomBooking}/charges/{charge}',      [\App\Http\Controllers\Api\RoomBookingController::class, 'removeCharge']);
    });
});
