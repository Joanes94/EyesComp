<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StockAdjustmentRequest;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockMovementController extends Controller
{
    public function __construct(
        protected StockService $stockService
    ) {}

    /**
     * Vue synthétique des stocks par produit pour une boutique (F-STK-01).
     */
    public function overview(Request $request): JsonResponse
    {
        $this->authorize('stock.view');

        $storeId = $request->input('store_id') ?? $request->user()->defaultStore?->id;
        $store = Store::findOrFail($storeId);

        $overview = $this->stockService->getStockOverviewForStore(
            store: $store,
            search: $request->input('search'),
            categoryId: $request->integer('category_id') ?: null,
            filter: $request->input('filter'),
            perPage: $request->integer('per_page', 20)
        );

        return response()->json([
            'status' => 'success',
            'data' => $overview,
        ]);
    }

    /**
     * Journal détaillé de tous les mouvements de stock (F-STK-02).
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('stock.view');

        $storeId = $request->input('store_id') ?? $request->user()->defaultStore?->id;
        $productId = $request->input('product_id');
        $type = $request->input('type');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');

        $query = StockMovement::with(['store', 'product', 'user'])
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->when($productId, fn ($q) => $q->where('product_id', $productId))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->orderBy('created_at', 'desc');

        $movements = $query->paginate($request->integer('per_page', 25));

        return response()->json([
            'status' => 'success',
            'data' => $movements,
        ]);
    }

    /**
     * Enregistrer un ajustement manuel de stock avec motif obligatoire (F-STK-03).
     */
    public function adjust(StockAdjustmentRequest $request): JsonResponse
    {
        $store = Store::findOrFail($request->input('store_id'));
        $product = Product::findOrFail($request->input('product_id'));

        $movement = $this->stockService->recordAdjustment(
            store: $store,
            product: $product,
            quantity: $request->getSignedQuantity(),
            reason: $request->input('reason'),
            notes: $request->input('notes'),
            user: $request->user()
        );

        $movement->load(['store', 'product', 'user']);

        return response()->json([
            'status' => 'success',
            'message' => 'Ajustement de stock enregistré avec succès.',
            'data' => [
                'movement' => $movement,
                'new_stock' => $this->stockService->getCurrentStock($store, $product),
            ],
        ], 201);
    }

    /**
     * Alertes de stock bas en temps réel (F-STK-04).
     */
    public function alerts(Request $request): JsonResponse
    {
        $this->authorize('stock.view');

        $storeId = $request->input('store_id') ?? $request->user()->defaultStore?->id;
        $store = Store::findOrFail($storeId);

        $alerts = $this->stockService->getLowStockAlerts($store);

        return response()->json([
            'status' => 'success',
            'data' => [
                'count' => $alerts->count(),
                'items' => $alerts,
            ],
        ]);
    }

    /**
     * Liste des motifs valides d'ajustement pour les formulaires.
     */
    public function reasons(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => StockService::VALID_ADJUSTMENT_REASONS,
        ]);
    }
}
