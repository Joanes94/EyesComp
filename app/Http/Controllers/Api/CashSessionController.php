<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\CashMovementRequest;
use App\Http\Requests\Pos\CloseCashSessionRequest;
use App\Http\Requests\Pos\OpenCashSessionRequest;
use App\Models\CashSession;
use App\Models\Store;
use App\Services\CashSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CashSessionController extends Controller
{
    public function __construct(
        protected CashSessionService $cashSessionService
    ) {}

    /**
     * Obtenir la session de caisse actuellement ouverte pour la boutique (F-CSH-01).
     */
    public function current(Request $request): JsonResponse
    {
        $this->authorize('cash_session.open_close');

        $storeId = $request->input('store_id') ?? $request->user()->defaultStore()?->id;
        $store = Store::findOrFail($storeId);

        $session = $this->cashSessionService->getActiveSession($store, $request->user());

        if ($session) {
            $session->load(['user', 'movements', 'sales']);
            $session->theoretical_cash = $session->theoretical_cash;
        }

        return response()->json([
            'status' => 'success',
            'data' => $session,
        ]);
    }

    /**
     * Ouvrir une session de caisse avec fond initial (F-CSH-01).
     */
    public function open(OpenCashSessionRequest $request): JsonResponse
    {
        $store = Store::findOrFail($request->input('store_id'));

        $session = $this->cashSessionService->openSession(
            store: $store,
            user: $request->user(),
            openingAmount: $request->integer('opening_amount'),
            notes: $request->input('notes')
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Session de caisse ouverte avec succès.',
            'data' => $session->load(['user', 'store']),
        ], 201);
    }

    /**
     * Enregistrer une entrée ou sortie d'espèces en cours de journée (F-CSH-03).
     */
    public function addMovement(CashMovementRequest $request, CashSession $cashSession): JsonResponse
    {
        $movement = $this->cashSessionService->addMovement(
            session: $cashSession,
            user: $request->user(),
            type: $request->input('type'),
            amount: $request->integer('amount'),
            reason: $request->input('reason'),
            notes: $request->input('notes')
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Mouvement de caisse enregistré.',
            'data' => [
                'movement' => $movement,
                'session' => $cashSession->fresh(['movements']),
            ],
        ], 201);
    }

    /**
     * Clôturer la session de caisse (F-CSH-02).
     */
    public function close(CloseCashSessionRequest $request, CashSession $cashSession): JsonResponse
    {
        $session = $this->cashSessionService->closeSession(
            session: $cashSession,
            user: $request->user(),
            closingAmountCash: $request->integer('closing_amount_cash'),
            notes: $request->input('notes')
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Session de caisse clôturée avec succès. Bilan et écart enregistrés.',
            'data' => $session,
        ]);
    }

    /**
     * Historique des sessions de caisse d'une boutique avec filtres et statistiques.
     */
    public function history(Request $request): JsonResponse
    {
        $this->authorize('cash_session.open_close');

        $storeId = $request->input('store_id') ?? $request->user()->defaultStore()?->id;
        $status = $request->input('status');
        $userId = $request->input('user_id');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $search = trim((string) $request->input('search', ''));

        $baseQuery = CashSession::query()
            ->whereHas('store')
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->when($status && in_array($status, ['open', 'closed'], true), fn ($q) => $q->where('status', $status))
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->when($dateFrom, fn ($q) => $q->whereDate('opened_at', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('opened_at', '<=', $dateTo))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('notes', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"));
                });
            });

        $summary = [
            'open_count' => (clone $baseQuery)->where('status', 'open')->count(),
            'closed_count' => (clone $baseQuery)->where('status', 'closed')->count(),
            'total_sales_amount' => (int) (clone $baseQuery)->sum('total_sales_amount'),
            'total_cash_in' => (int) (clone $baseQuery)->sum('total_cash_in'),
            'total_cash_out' => (int) (clone $baseQuery)->sum('total_cash_out'),
            'total_cash_gap' => (int) (clone $baseQuery)->where('status', 'closed')->sum('cash_gap'),
        ];

        $sessions = (clone $baseQuery)
            ->with(['user:id,name,phone', 'store:id,name,code', 'movements'])
            ->withCount(['sales', 'movements', 'customerPayments'])
            ->orderBy('opened_at', 'desc')
            ->paginate($request->integer('per_page', 20));

        $sessions->getCollection()->transform(function (CashSession $session) {
            $session->theoretical_cash = $session->theoretical_cash;

            return $session;
        });

        return response()->json([
            'status' => 'success',
            'data' => $sessions,
            'summary' => $summary,
        ]);
    }

    /**
     * Détail complet d'une session de caisse (ventes, dépenses, recettes, recouvrements).
     */
    public function show(Request $request, CashSession $cashSession): JsonResponse
    {
        $this->authorize('cash_session.open_close');

        $cashSession->load('store');
        if (! $cashSession->store || $cashSession->store->tenant_id !== $request->user()->tenant_id) {
            abort(403, 'Accès non autorisé à cette session de caisse.');
        }

        $cashSession->load([
            'store:id,name,code,address,phone',
            'user:id,name,phone,email',
            'movements' => fn ($q) => $q->with('user:id,name')->orderBy('created_at', 'desc'),
            'sales' => fn ($q) => $q->with([
                'user:id,name',
                'customer:id,name,phone',
                'payments',
                'items.product:id,name,sku',
            ])->orderBy('created_at', 'desc'),
            'customerPayments' => fn ($q) => $q->with([
                'customer:id,name,phone',
                'user:id,name',
            ])->orderBy('created_at', 'desc'),
        ]);

        $cashSession->theoretical_cash = $cashSession->theoretical_cash;

        return response()->json([
            'status' => 'success',
            'data' => $cashSession,
        ]);
    }
}
