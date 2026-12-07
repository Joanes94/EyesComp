<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CashSessionController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\StockMovementController;
use App\Http\Controllers\Api\StoreController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - EyesComp SaaS
|--------------------------------------------------------------------------
*/

// Routes publiques d'authentification
Route::prefix('auth')->group(function () {
    Route::post('register-owner', [AuthController::class, 'registerOwner']);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('pin-login', [AuthController::class, 'pinLogin']);

    // Routes protégées par Sanctum
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::match(['put', 'post'], 'profile', [AuthController::class, 'updateProfile']);
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

// Routes protégées de l'application
Route::middleware('auth:sanctum')->group(function () {
    // 0. Tableau de bord KPI Propriétaire
    Route::get('dashboard/kpis', [DashboardController::class, 'index']);

    // 1. Module Catégories (F-PROD-02)
    Route::apiResource('categories', CategoryController::class);

    // 2. Module Catalogue Produits (F-PROD-01 à F-PROD-05)
    Route::get('products/search', [ProductController::class, 'search']);
    Route::post('products/{product}/archive', [ProductController::class, 'archive']);
    Route::post('products/{product}/restore', [ProductController::class, 'restore']);
    Route::apiResource('products', ProductController::class);

    // 3. Module Gestion de Stock (F-STK-01 à F-STK-04, RG-01, F-STK-08)
    Route::prefix('stock')->group(function () {
        Route::get('overview', [StockMovementController::class, 'overview']);
        Route::get('movements', [StockMovementController::class, 'index']);
        Route::post('adjust', [StockMovementController::class, 'adjust']);
        Route::get('alerts', [StockMovementController::class, 'alerts']);
        Route::get('reasons', [StockMovementController::class, 'reasons']);
    });

    // 4. Module Inventaires Physiques (F-STK-05)
    Route::prefix('inventories')->group(function () {
        Route::get('/', [InventoryController::class, 'index']);
        Route::post('/', [InventoryController::class, 'store']);
        Route::get('/{inventory}', [InventoryController::class, 'show']);
        Route::put('/{inventory}/lines/{line}', [InventoryController::class, 'updateLine']);
        Route::post('/{inventory}/complete', [InventoryController::class, 'complete']);
        Route::post('/{inventory}/cancel', [InventoryController::class, 'cancel']);
    });

    // 5. Module Sessions de Caisse (F-CSH-01 à F-CSH-03)
    Route::prefix('cash-sessions')->group(function () {
        Route::get('current', [CashSessionController::class, 'current']);
        Route::post('open', [CashSessionController::class, 'open']);
        Route::get('history', [CashSessionController::class, 'history']);
        Route::get('{cashSession}', [CashSessionController::class, 'show']);
        Route::post('{cashSession}/movements', [CashSessionController::class, 'addMovement']);
        Route::post('{cashSession}/close', [CashSessionController::class, 'close']);
    });

    // 6. Module Ventes & Caisse POS (F-POS-01 à F-POS-05, RG-03, RG-04)
    Route::prefix('sales')->group(function () {
        Route::get('/', [SaleController::class, 'index']);
        Route::post('/', [SaleController::class, 'store']);
        Route::get('/{sale}', [SaleController::class, 'show']);
        Route::post('/{sale}/cancel', [SaleController::class, 'cancel']);
    });

    // 7. Module Clients & Crédits (F-CRM-01 à F-CRM-03, RG-08)
    Route::get('customers/import-template', [CustomerController::class, 'downloadTemplate']);
    Route::post('customers/import', [CustomerController::class, 'import']);
    Route::post('customers/{customer}/settle-debt', [CustomerController::class, 'settleDebt']);
    Route::get('customers/{customer}/debt-history', [CustomerController::class, 'debtHistory']);
    Route::apiResource('customers', CustomerController::class);

    // 8. Module Fournisseurs (F-PUR-01)
    Route::apiResource('suppliers', SupplierController::class);

    // 9. Module Achats & Approvisionnements (F-PUR-02 à F-PUR-04, RG-01, RG-02)
    Route::post('purchases/{purchase}/receive', [PurchaseController::class, 'receive']);
    Route::apiResource('purchases', PurchaseController::class)->only(['index', 'store', 'show']);

    // 10. Module Boutiques & Équipe / Employés (F-ORG-01, F-ORG-02)
    Route::post('stores/{store}/switch', [StoreController::class, 'switchStore']);
    Route::apiResource('stores', StoreController::class)->only(['index', 'store', 'update']);
    Route::apiResource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
});
