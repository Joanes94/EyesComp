<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\CancelSaleRequest;
use App\Http\Requests\Pos\ProcessSaleRequest;
use App\Models\Sale;
use App\Models\Store;
use App\Services\CashSessionService;
use App\Services\SaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SaleController extends Controller
{
    public function __construct(
        protected SaleService $saleService,
        protected CashSessionService $cashSessionService
    ) {}

    /**
     * Liste des ventes de la boutique avec filtres et pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('sales.view');

        $storeId = $request->input('store_id') ?? $request->user()->defaultStore()?->id;
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $status = $request->input('status');
        $search = trim((string) $request->input('search', ''));

        $query = Sale::with(['user:id,name', 'cancelledBy:id,name', 'customer:id,name,phone', 'items.product:id,name,sku', 'payments', 'store:id,name,code'])
            ->whereHas('store')
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->when($status && in_array($status, ['completed', 'cancelled'], true), fn ($q) => $q->where('status', $status))
            ->when($dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('receipt_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderBy('created_at', 'desc');

        $sales = $query->paginate($request->integer('per_page', 25));

        return response()->json([
            'status' => 'success',
            'data' => $sales,
        ]);
    }

    /**
     * Traiter et finaliser une vente de caisse (F-POS-01 à F-POS-05).
     */
    public function store(ProcessSaleRequest $request): JsonResponse
    {
        $store = Store::findOrFail($request->input('store_id'));

        // Récupérer la session de caisse ouverte du caissier
        $cashSession = $this->cashSessionService->getActiveSession($store, $request->user());

        $sale = $this->saleService->processSale(
            store: $store,
            user: $request->user(),
            itemsData: $request->input('items'),
            paymentMethod: $request->input('payment_method'),
            paidAmount: $request->integer('paid_amount'),
            cashSession: $cashSession,
            customerId: $request->input('customer_id'),
            splitPayments: $request->input('split_payments'),
            notes: $request->input('notes')
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Vente enregistrée avec succès. Stock déduit.',
            'data' => $sale,
        ], 201);
    }

    /**
     * Consulter le détail d'une vente pour réimpression du ticket.
     */
    public function show(Request $request, Sale $sale): JsonResponse
    {
        $this->authorize('sales.view');

        $sale->load(['store', 'user', 'cancelledBy', 'customer', 'items.product.category', 'payments']);
        if (! $sale->store || $sale->store->tenant_id !== $request->user()->tenant_id) {
            abort(403, 'Accès non autorisé à cette vente.');
        }

        return response()->json([
            'status' => 'success',
            'data' => $sale,
        ]);
    }

    /**
     * Annuler une vente et générer les écritures inverses (RG-04).
     */
    public function cancel(CancelSaleRequest $request, Sale $sale): JsonResponse
    {
        $sale->load('store');
        if (! $sale->store || $sale->store->tenant_id !== $request->user()->tenant_id) {
            abort(403, 'Accès non autorisé à cette vente.');
        }

        $activeSession = $this->cashSessionService->getActiveSession($sale->store, $request->user())
            ?? $this->cashSessionService->getActiveSession($sale->store);

        $cancelledSale = $this->saleService->cancelSale(
            sale: $sale,
            user: $request->user(),
            reason: $request->input('reason'),
            activeCashSession: $activeSession
        );

        return response()->json([
            'status' => 'success',
            'message' => "Ticket #{$cancelledSale->receipt_number} annulé. Articles remis en stock.",
            'data' => $cancelledSale,
        ]);
    }
}
