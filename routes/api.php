<?php

use App\Http\Controllers\Api\V1\AnalyticsExportController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\ForecastController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| IntelliShop REST API Routes (/api/intellishop/*)
|--------------------------------------------------------------------------
| All REST API endpoints sit under /api/intellishop/* and share the same
| Service layer as the Blade web controllers.
*/

Route::prefix('intellishop')->name('api.intellishop.')->group(function () {
    // API service index / health metadata
    Route::get('/', fn () => response()->json([
        'data' => [
            'service' => 'IntelliShop REST API',
            'prefix' => '/api/intellishop',
            'status' => 'ok',
        ],
    ]))->name('index');

    // Public authentication endpoints
    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware('login.throttle')
        ->name('auth.login');
    Route::post('auth/register', [AuthController::class, 'register'])->name('auth.register');

    // Authenticated endpoints (accepts stateless Sanctum Bearer tokens OR same-origin browser sessions)
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::get('auth/tokens', [AuthController::class, 'tokens'])->name('auth.tokens.index');
        Route::delete('auth/tokens/{tokenId}', [AuthController::class, 'revokeToken'])->name('auth.tokens.destroy');

        // Personal Profile & Password Management (All authenticated roles)
        Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::patch('profile', [ProfileController::class, 'update']);
        Route::put('profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

        // Dashboard workspace metadata
        Route::get('dashboard', [\App\Http\Controllers\Api\V1\DashboardController::class, 'index'])->name('dashboard');
        Route::get('dashboard/{role}', [\App\Http\Controllers\Api\V1\DashboardController::class, 'show'])
            ->middleware('role')
            ->name('dashboard.role');

        // User management CRUD (Administrator only — matches Web RBAC)
        Route::middleware('role:admin,super-admin')->group(function () {
            Route::apiResource('users', UserController::class)->names('users');
            Route::post('users/{user}/toggle-status', [UserController::class, 'toggleStatus'])
                ->name('users.toggle-status');
        });

        Route::middleware('role:admin,super-admin,system-analyst,branch-manager,inventory-manager,purchase-manager')->group(function () {
            Route::post('anomalies/run', [\App\Http\Controllers\Api\V1\AnomalyController::class, 'run'])->name('anomalies.run');
            Route::get('anomalies', [\App\Http\Controllers\Api\V1\AnomalyController::class, 'index'])->name('anomalies.index');
            Route::get('anomalies/{anomaly}', [\App\Http\Controllers\Api\V1\AnomalyController::class, 'show'])->name('anomalies.show');
            Route::post('anomalies/{anomaly}/review', [\App\Http\Controllers\Api\V1\AnomalyController::class, 'review'])->name('anomalies.review');
            Route::post('basket/run', [\App\Http\Controllers\Api\V1\MarketBasketController::class, 'run'])->name('basket.run');
            Route::get('basket/rules', [\App\Http\Controllers\Api\V1\MarketBasketController::class, 'index'])->name('basket.rules');
        });

        Route::middleware('role:admin,super-admin,branch-manager,inventory-manager')->group(function () {
            Route::post('markdown/run', [\App\Http\Controllers\Api\V1\MarkdownController::class, 'run'])->name('markdown.run');
            Route::get('markdown/recommendations', [\App\Http\Controllers\Api\V1\MarkdownController::class, 'index'])->name('markdown.index');
            Route::post('markdown/{recommendation}/approve', [\App\Http\Controllers\Api\V1\MarkdownController::class, 'approve'])->name('markdown.approve');
            Route::post('markdown/{recommendation}/reject', [\App\Http\Controllers\Api\V1\MarkdownController::class, 'reject'])->name('markdown.reject');
            Route::post('phantom/run', [\App\Http\Controllers\Api\V1\PhantomInventoryController::class, 'run'])->name('phantom.run');
            Route::get('phantom/candidates', [\App\Http\Controllers\Api\V1\PhantomInventoryController::class, 'candidates'])->name('phantom.candidates');
            Route::get('cycle-counts', [\App\Http\Controllers\Api\V1\CycleCountController::class, 'index'])->name('cycle-counts.index');
            Route::get('cycle-counts/{id}', [\App\Http\Controllers\Api\V1\CycleCountController::class, 'show'])->name('cycle-counts.show');
            Route::post('cycle-counts/{id}/count', [\App\Http\Controllers\Api\V1\CycleCountController::class, 'recordCount'])->name('cycle-counts.count');
            Route::post('cycle-counts/{id}/approve', [\App\Http\Controllers\Api\V1\CycleCountController::class, 'approve'])->name('cycle-counts.approve');
            Route::post('cycle-counts/{id}/reject', [\App\Http\Controllers\Api\V1\CycleCountController::class, 'reject'])->name('cycle-counts.reject');
        });

        Route::middleware('role:admin,branch-manager')->group(function () {
            Route::get('branches', [BranchController::class, 'index'])->name('branches.index');
            Route::get('branches/{branch}', [BranchController::class, 'show'])->name('branches.show');
        });
        Route::middleware('role:admin')->group(function () {
            Route::post('branches', [BranchController::class, 'store'])->name('branches.store');
            Route::put('branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
            Route::patch('branches/{branch}', [BranchController::class, 'update']);
            Route::delete('branches/{branch}', [BranchController::class, 'destroy'])->name('branches.destroy');
        });

        Route::middleware('role:admin,super-admin,branch-manager,inventory-manager,purchase-manager,sales-employee,cashier,system-analyst')->group(function () {
            Route::get('products', [ProductController::class, 'index'])->name('products.index');
            Route::get('products/{product}', [ProductController::class, 'show'])->name('products.show');
            Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
            Route::get('crosssell/{product}', [\App\Http\Controllers\Api\V1\CrossSellController::class, 'show'])->name('crosssell');
            Route::get('pos/substitutes/{product}', [\App\Http\Controllers\Api\V1\ProductSubstitutionController::class, 'show'])->name('pos.substitutes');
            Route::get('products/{product}/intelligence', [\App\Http\Controllers\Api\V1\ProductIntelligenceController::class, 'show'])->name('products.intelligence');
            Route::get('quick-search', [\App\Http\Controllers\Api\V1\ProductIntelligenceController::class, 'quickSearch'])->name('quick-search');
        });
        Route::middleware('role:admin,super-admin,inventory-manager,purchase-manager,branch-manager')->group(function () {
            Route::post('products', [ProductController::class, 'store'])->name('products.store');
            Route::put('products/{product}', [ProductController::class, 'update'])->name('products.update');
            Route::patch('products/{product}', [ProductController::class, 'update']);
            Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
        });
        Route::middleware('role:admin,super-admin,inventory-manager,branch-manager')->group(function () {
            Route::post('inventory/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');
        });

        Route::middleware('role:admin,super-admin,branch-manager,sales-employee,cashier')->group(function () {
            Route::get('pos/products', [\App\Http\Controllers\Api\V1\PosSaleController::class, 'products'])->name('pos.products');
            Route::get('pos/premium/plans', [\App\Http\Controllers\Api\V1\PosSaleController::class, 'premiumPlans'])->name('pos.premium.plans');
            Route::post('pos/customers', [\App\Http\Controllers\Api\V1\PosSaleController::class, 'registerCustomer'])->name('pos.customers.store');
            Route::post('pos/customers/{customer}/premium', [\App\Http\Controllers\Api\V1\PosSaleController::class, 'enrollPremium'])->name('pos.customers.premium');
            Route::post('pos/barcode/decode', [\App\Http\Controllers\Api\V1\PosScanController::class, 'decodeFrame'])->name('pos.barcode.decode');
            Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
            Route::get('customers/{customer}/history', [\App\Http\Controllers\Api\V1\CustomerHistoryController::class, 'show'])->name('customers.history');
            Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
            Route::post('customers/{customer}/premium', [\App\Http\Controllers\Api\V1\PosSaleController::class, 'enrollPremium'])->name('customers.premium');
        });
        Route::middleware('role:admin,super-admin,branch-manager,sales-employee')->group(function () {
            Route::get('promotions', [\App\Http\Controllers\Api\V1\PromotionController::class, 'index'])->name('promotions.index');
            Route::post('promotions/send', [\App\Http\Controllers\Api\V1\PromotionController::class, 'send'])->name('promotions.send');
            Route::post('promotions/ai-draft', [\App\Http\Controllers\Api\V1\PromotionController::class, 'aiDraft'])->name('promotions.ai-draft');
        });
        Route::middleware('role:admin,branch-manager,sales-employee')->group(function () {
            Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
            Route::put('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
            Route::patch('customers/{customer}', [CustomerController::class, 'update']);
            Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
        });

        // Supplier Evaluation & Fulfillment endpoints (#47, #48, #67, #68)
        Route::middleware('role:admin,super-admin,branch-manager,inventory-manager,purchase-manager,system-analyst')->group(function () {
            Route::get('suppliers/ranking', [\App\Http\Controllers\Api\V1\SupplierRankingController::class, 'index'])->name('suppliers.ranking.index');
            Route::post('suppliers/ranking/override', [\App\Http\Controllers\Api\V1\SupplierRankingController::class, 'override'])->name('suppliers.ranking.override');
            Route::get('suppliers/evaluate', [\App\Http\Controllers\Api\V1\SupplierEvaluationController::class, 'index'])->name('suppliers.evaluate.index');
            Route::post('suppliers/evaluate', [\App\Http\Controllers\Api\V1\SupplierEvaluationController::class, 'evaluate'])->name('suppliers.evaluate');
            Route::post('suppliers/fulfillment', [\App\Http\Controllers\Api\V1\SupplierEvaluationController::class, 'recalculateFulfillment'])->name('suppliers.fulfillment');
        });

        Route::middleware('role:admin,super-admin,branch-manager,inventory-manager,purchase-manager,system-analyst')->group(function () {
            Route::get('suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
            Route::get('suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show');
        });
        Route::middleware('role:admin,purchase-manager')->group(function () {
            Route::post('suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
            Route::put('suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
            Route::patch('suppliers/{supplier}', [SupplierController::class, 'update']);
            Route::delete('suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');
        });

        // Purchase Orders (#24)
        Route::middleware('role:admin,super-admin,branch-manager,inventory-manager,purchase-manager,system-analyst')->group(function () {
            Route::get('purchase-orders', [\App\Http\Controllers\Api\V1\PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
            Route::get('purchase-orders/{purchaseOrder}', [\App\Http\Controllers\Api\V1\PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
        });
        Route::middleware('role:admin,super-admin,purchase-manager')->group(function () {
            Route::post('purchase-orders', [\App\Http\Controllers\Api\V1\PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
            Route::put('purchase-orders/{purchaseOrder}', [\App\Http\Controllers\Api\V1\PurchaseOrderController::class, 'update'])->name('purchase-orders.update');
            Route::patch('purchase-orders/{purchaseOrder}', [\App\Http\Controllers\Api\V1\PurchaseOrderController::class, 'update']);
            Route::post('purchase-orders/{purchaseOrder}/status', [\App\Http\Controllers\Api\V1\PurchaseOrderController::class, 'updateStatus'])->name('purchase-orders.status');
            Route::post('purchase-orders/{purchaseOrder}/items', [\App\Http\Controllers\Api\V1\PurchaseOrderItemController::class, 'store'])->name('purchase-orders.items.store');
            Route::put('purchase-orders/{purchaseOrder}/items/{item}', [\App\Http\Controllers\Api\V1\PurchaseOrderItemController::class, 'update'])->name('purchase-orders.items.update');
            Route::patch('purchase-orders/{purchaseOrder}/items/{item}', [\App\Http\Controllers\Api\V1\PurchaseOrderItemController::class, 'update']);
            Route::delete('purchase-orders/{purchaseOrder}/items/{item}', [\App\Http\Controllers\Api\V1\PurchaseOrderItemController::class, 'destroy'])->name('purchase-orders.items.destroy');
        });
        Route::middleware('role:admin,super-admin,inventory-manager,branch-manager')->group(function () {
            Route::post('purchase-orders/{purchaseOrder}/receive', [\App\Http\Controllers\Api\V1\ReceivingController::class, 'store'])->name('purchase-orders.receive');
            Route::get('receiving/products', [\App\Http\Controllers\Api\V1\ReceivingController::class, 'products'])->name('receiving.products');
            Route::post('receiving/products', [\App\Http\Controllers\Api\V1\ReceivingController::class, 'registerProduct'])->name('receiving.products.store');
            Route::post('receiving/suppliers', [\App\Http\Controllers\Api\V1\ReceivingController::class, 'registerSupplier'])->name('receiving.suppliers.store');
            Route::post('receiving/direct', [\App\Http\Controllers\Api\V1\ReceivingController::class, 'receiveDirect'])->name('receiving.direct');
            Route::post('receiving/barcode/decode', [\App\Http\Controllers\Api\V1\PosScanController::class, 'decodeFrame'])->name('receiving.barcode.decode');
        });
        Route::middleware('role:admin')->group(function () {
            Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
            Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
        });

        // System Audit Logs endpoints (Administrator only)
        Route::get('audit-logs', [\App\Http\Controllers\Api\V1\AuditLogController::class, 'index'])
            ->middleware('role:admin,super-admin')
            ->name('audit-logs.index');
        Route::get('audit-logs/{id}', [\App\Http\Controllers\Api\V1\AuditLogController::class, 'show'])
            ->middleware('role:admin,super-admin')
            ->name('audit-logs.show');

        // Demand Forecasting endpoints
        Route::middleware('role:admin,super-admin,system-analyst,branch-manager,inventory-manager,purchase-manager')->group(function () {
            Route::get('forecasts', [ForecastController::class, 'index'])->name('forecasts.index');
        });
        Route::middleware('role:admin,super-admin,system-analyst,purchase-manager,branch-manager')->group(function () {
            Route::post('forecasts/run', [ForecastController::class, 'run'])->name('forecasts.run');
            Route::post('forecasts/run-all', [ForecastController::class, 'runAll'])->name('forecasts.run-all');
        });

        // Stock-Out Risk Classification endpoints (#44)
        Route::middleware('role:admin,super-admin,system-analyst,branch-manager,inventory-manager,purchase-manager')->group(function () {
            Route::get('stock-risk', [\App\Http\Controllers\Api\V1\StockRiskController::class, 'index'])->name('stock-risk.index');
        });
        Route::middleware('role:admin,super-admin,system-analyst,purchase-manager,branch-manager')->group(function () {
            Route::post('stock-risk/run', [\App\Http\Controllers\Api\V1\StockRiskController::class, 'run'])->name('stock-risk.run');
        });

        // Dynamic Replenishment & Safety Stock endpoints (#45, #46)
        Route::middleware('role:admin,super-admin,system-analyst,branch-manager,inventory-manager,purchase-manager')->group(function () {
            Route::get('reorder', [\App\Http\Controllers\Api\V1\ReorderController::class, 'index'])->name('reorder.index');
        });
        Route::middleware('role:admin,super-admin,purchase-manager,branch-manager,system-analyst')->group(function () {
            Route::post('reorder/calculate', [\App\Http\Controllers\Api\V1\ReorderController::class, 'calculate'])->name('reorder.calculate');
            Route::post('reorder/{id}/review', [\App\Http\Controllers\Api\V1\RecommendationReviewController::class, 'reviewReorder'])->name('reorder.review');
        });
        Route::middleware('role:admin,super-admin,purchase-manager,branch-manager')->group(function () {
            Route::post('reorder/approve', [\App\Http\Controllers\Api\V1\ReorderController::class, 'approve'])->name('reorder.approve');
        });

        // Slow-Moving & Overstock Detection endpoints (#50, #51)
        Route::middleware('role:admin,super-admin,system-analyst,branch-manager,inventory-manager,purchase-manager')->group(function () {
            Route::post('overstock/run', [\App\Http\Controllers\Api\V1\OverstockController::class, 'run'])->name('overstock.run');
            Route::get('overstock/alerts', [\App\Http\Controllers\Api\V1\OverstockController::class, 'alerts'])->name('overstock.alerts');
        });

        // Sales & Inventory Reports and Chart.js Visualizations (#33, #34)
        Route::middleware('role:admin,super-admin,branch-manager,inventory-manager,purchase-manager,sales-employee,system-analyst')->group(function () {
            Route::get('reports/sales', [\App\Http\Controllers\Api\V1\ReportController::class, 'sales'])->name('reports.sales');
            Route::get('reports/inventory', [\App\Http\Controllers\Api\V1\ReportController::class, 'inventory'])->name('reports.inventory');
            Route::get('reports/charts/{type?}', [\App\Http\Controllers\Api\V1\ReportController::class, 'charts'])->name('reports.charts');
        });

        // Rule-Based Recommendation Engine & Priority Queueing (#57, #58, #59)
        Route::middleware('role:admin,super-admin,branch-manager,inventory-manager,purchase-manager,system-analyst')->group(function () {
            Route::post('recommendations/run', [\App\Http\Controllers\Api\V1\RecommendationController::class, 'run'])->name('recommendations.run');
            Route::get('recommendations', [\App\Http\Controllers\Api\V1\RecommendationController::class, 'index'])->name('recommendations.index');
            Route::post('recommendations/{id}/review', [\App\Http\Controllers\Api\V1\RecommendationReviewController::class, 'review'])->name('recommendations.review');
        });

        // Natural-Language Business Queries Intent Classification & Slot Filling (#60, #61, #62, #63)
        Route::middleware('role:admin,super-admin,branch-manager,inventory-manager,purchase-manager,sales-employee,system-analyst')->group(function () {
            Route::post('nlq/resolve', [\App\Http\Controllers\Api\V1\NlqController::class, 'resolve'])->name('nlq.resolve');
            Route::post('nlq/ask', [\App\Http\Controllers\Api\V1\NlqController::class, 'ask'])->name('nlq.ask');
            Route::post('nlq/chat', [\App\Http\Controllers\Api\V1\NlqController::class, 'chat'])->name('nlq.chat');
        });
    });

    // POS Machine Sales Ingestion API (accepts authenticated cashier session OR X-POS-TOKEN header)
    Route::post('pos/sales', [\App\Http\Controllers\Api\V1\PosSaleController::class, 'store'])
        ->name('pos.sales.store');

    // Analytics Data Extraction API
    Route::prefix('analytics/export')->middleware('analytics.token')->group(function () {
        Route::get('sales', [AnalyticsExportController::class, 'sales'])->name('analytics.export.sales');
        Route::get('inventory', [AnalyticsExportController::class, 'inventory'])->name('analytics.export.inventory');
        Route::get('batches', [AnalyticsExportController::class, 'batches'])->name('analytics.export.batches');
        Route::get('purchases', [AnalyticsExportController::class, 'purchases'])->name('analytics.export.purchases');
    });
});
