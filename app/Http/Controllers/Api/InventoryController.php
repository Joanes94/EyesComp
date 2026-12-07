<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\CreateInventoryRequest;
use App\Http\Requests\Stock\UpdateInventoryLineRequest;
use App\Models\Inventory;
use App\Models\Store;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    public function __construct(
        protected StockService $stockService
    ) {}

    /**
     * Liste des sessions d'inventaire (F-STK-05).
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('stock.inventory');

        $storeId = $request->input('store_id') ?? $request->user()->defaultStore?->id;
        $status = $request->input('status');

        $query = Inventory::with(['store', 'user'])
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderBy('created_at', 'desc');

        $inventories = $query->paginate($request->integer('per_page', 15));

        return response()->json([
            'status' => 'success',
            'data' => $inventories,
        ]);
    }

    /**
     * Démarrer une nouvelle session d'inventaire physique.
     */
    public function store(CreateInventoryRequest $request): JsonResponse
    {
        $store = Store::findOrFail($request->input('store_id'));

        // Vérifier s'il n'y a pas déjà un inventaire en cours pour cette boutique
        $activeInventory = Inventory::where('store_id', $store->id)
            ->where('status', 'in_progress')
            ->first();

        if ($activeInventory) {
            throw ValidationException::withMessages([
                'inventory' => "Un inventaire physique (#{$activeInventory->reference}) est déjà en cours pour cette boutique. Veuillez le finaliser ou l'annuler d'abord.",
            ]);
        }

        $inventory = $this->stockService->createInventory(
            store: $store,
            user: $request->user(),
            notes: $request->input('notes')
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Session d’inventaire créée avec succès.',
            'data' => $inventory,
        ], 201);
    }

    /**
     * Consulter le détail d'une session d'inventaire avec ses lignes et écarts.
     */
    public function show(Inventory $inventory): JsonResponse
    {
        $this->authorize('stock.inventory');

        $inventory->load(['store', 'user', 'lines.product.category']);

        return response()->json([
            'status' => 'success',
            'data' => $inventory,
        ]);
    }

    /**
     * Mettre à jour la quantité comptée pour un produit dans l'inventaire.
     */
    public function updateLine(
        UpdateInventoryLineRequest $request,
        Inventory $inventory,
        int $lineId
    ): JsonResponse {
        $line = $this->stockService->updateInventoryLine(
            inventory: $inventory,
            lineId: $lineId,
            countedQuantity: $request->integer('counted_quantity'),
            notes: $request->input('notes')
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Ligne d’inventaire mise à jour.',
            'data' => $line->load('product'),
        ]);
    }

    /**
     * Clôturer et valider l'inventaire : génère les mouvements de régularisation (F-STK-05).
     */
    public function complete(Request $request, Inventory $inventory): JsonResponse
    {
        $this->authorize('stock.inventory');

        $inventory = $this->stockService->completeInventory(
            inventory: $inventory,
            user: $request->user()
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Inventaire validé avec succès. Les écarts ont été régularisés dans les mouvements de stock.',
            'data' => $inventory,
        ]);
    }

    /**
     * Annuler une session d'inventaire en cours sans impact sur le stock.
     */
    public function cancel(Request $request, Inventory $inventory): JsonResponse
    {
        $this->authorize('stock.inventory');

        if ($inventory->status !== 'in_progress') {
            throw ValidationException::withMessages([
                'inventory' => 'Seul un inventaire en cours peut être annulé.',
            ]);
        }

        $inventory->update([
            'status' => 'cancelled',
            'notes' => $request->input('reason') ? ($inventory->notes."\n[Annulé] : ".$request->input('reason')) : $inventory->notes,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Session d’inventaire annulée.',
            'data' => $inventory,
        ]);
    }
}
