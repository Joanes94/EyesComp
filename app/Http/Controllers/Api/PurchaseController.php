<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Purchases\StorePurchaseRequest;
use App\Models\Purchase;
use App\Models\Store;
use App\Models\Supplier;
use App\Services\PurchaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseController extends Controller
{
    /**
     * Liste des achats / approvisionnements avec filtres et pagination (F-PUR-02).
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('purchases.view');

        $storeId = $request->input('store_id') ?? $request->user()->defaultStore()?->id;
        $supplierId = $request->input('supplier_id');
        $status = $request->input('status');
        $search = $request->input('search');

        $query = Purchase::with(['store', 'supplier', 'user'])
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search, function ($q, $search) {
                $q->where('purchase_number', 'like', "%{$search}%")
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$search}%"));
            })
            ->latest();

        $purchases = $query->paginate($request->integer('per_page', 25));

        return response()->json([
            'status' => 'success',
            'data' => $purchases,
        ]);
    }

    /**
     * Enregistrer un nouvel achat ou bon de réception (F-PUR-02, F-PUR-03, RG-01, RG-02).
     */
    public function store(StorePurchaseRequest $request, PurchaseService $purchaseService): JsonResponse
    {
        $store = Store::findOrFail($request->input('store_id'));
        $supplier = Supplier::findOrFail($request->input('supplier_id'));

        $purchase = $purchaseService->createPurchase(
            store: $store,
            supplier: $supplier,
            user: $request->user(),
            itemsData: $request->input('items'),
            paidAmount: $request->integer('paid_amount', 0),
            paymentMethod: $request->input('payment_method', 'cash'),
            status: $request->input('status', 'received'),
            deliveryDate: $request->input('delivery_date'),
            notes: $request->input('notes')
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Approvisionnement enregistré avec succès. Stock et CMUP mis à jour.',
            'data' => $purchase,
        ], 201);
    }

    /**
     * Détails complets d'un achat avec lignes d'articles et fournisseur.
     */
    public function show(Purchase $purchase): JsonResponse
    {
        $this->authorize('purchases.view');

        $purchase->load(['store', 'supplier', 'user', 'items.product.category', 'items.productUnit']);

        return response()->json([
            'status' => 'success',
            'data' => $purchase,
        ]);
    }

    /**
     * Réceptionner un bon de commande commandé au préalable (F-PUR-03).
     */
    public function receive(Purchase $purchase, PurchaseService $purchaseService, Request $request): JsonResponse
    {
        $this->authorize('purchases.create');

        $purchase = $purchaseService->receivePurchase($purchase, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Marchandise réceptionnée avec succès. Stock et CMUP mis à jour.',
            'data' => $purchase,
        ]);
    }
}
