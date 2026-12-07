<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\ImportCustomersRequest;
use App\Http\Requests\Pos\SettleDebtRequest;
use App\Http\Requests\Pos\StoreCustomerRequest;
use App\Models\CashSession;
use App\Models\Customer;
use App\Services\CashSessionService;
use App\Services\CustomerImportService;
use App\Services\DebtSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CustomerController extends Controller
{
    /**
     * Liste des clients avec filtres, tri alphabétique par défaut et statistiques.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('customers.view');

        $search = trim((string) $request->input('search', ''));
        $hasDebt = $request->boolean('has_debt');
        $debtStatus = $request->input('debt_status'); // all, with_debt, up_to_date, near_limit
        $creditFilter = $request->input('credit_filter'); // all, with_limit, no_limit
        $letter = trim((string) $request->input('letter', ''));
        $sortBy = $request->input('sort_by', 'name_asc');

        $summary = [
            'total_customers' => Customer::count(),
            'indebted_count' => Customer::where('current_debt', '>', 0)->count(),
            'total_debt' => (int) Customer::sum('current_debt'),
        ];

        $query = Customer::withCount('sales')
            ->when($hasDebt || $debtStatus === 'with_debt', fn ($q) => $q->where('current_debt', '>', 0))
            ->when($debtStatus === 'up_to_date', fn ($q) => $q->where('current_debt', '<=', 0))
            ->when($debtStatus === 'near_limit', function ($q) {
                $q->where('credit_limit', '>', 0)
                    ->whereRaw('(current_debt * 100) >= (credit_limit * 80)');
            })
            ->when($creditFilter === 'with_limit', fn ($q) => $q->where('credit_limit', '>', 0))
            ->when($creditFilter === 'no_limit', fn ($q) => $q->where('credit_limit', '<=', 0))
            ->when($letter !== '' && preg_match('/^[A-Za-z]$/', $letter), function ($q) use ($letter) {
                $q->whereRaw('UPPER(name) LIKE ?', [strtoupper($letter).'%']);
            })
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%");
                });
            });

        match ($sortBy) {
            'name_desc' => $query->orderBy('name', 'desc'),
            'debt_desc' => $query->orderByDesc('current_debt')->orderBy('name', 'asc'),
            'debt_asc' => $query->orderBy('current_debt', 'asc')->orderBy('name', 'asc'),
            'credit_limit_desc' => $query->orderByDesc('credit_limit')->orderBy('name', 'asc'),
            'recent' => $query->orderByDesc('created_at'),
            default => $query->orderBy('name', 'asc'),
        };

        $customers = $request->has('all')
            ? $query->get()
            : $query->paginate($request->integer('per_page', 25));

        return response()->json([
            'status' => 'success',
            'data' => $customers,
            'summary' => $summary,
        ]);
    }

    /**
     * Créer un nouveau client.
     */
    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $this->authorize('customers.create');

        $customer = Customer::create(array_merge(
            $request->validated(),
            ['tenant_id' => $request->user()->tenant_id]
        ));

        return response()->json([
            'status' => 'success',
            'message' => 'Client enregistré avec succès.',
            'data' => $customer,
        ], 201);
    }

    /**
     * Fiche détaillée d'un client.
     */
    public function show(Customer $customer): JsonResponse
    {
        $this->authorize('customers.view');

        $customer->load([
            'sales' => fn ($q) => $q->latest()->limit(10),
            'payments' => fn ($q) => $q->latest()->limit(10),
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $customer,
        ]);
    }

    /**
     * Mettre à jour un client.
     */
    public function update(StoreCustomerRequest $request, Customer $customer): JsonResponse
    {
        $this->authorize('customers.update');

        $customer->update($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Fiche client mise à jour avec succès.',
            'data' => $customer,
        ]);
    }

    /**
     * Enregistrer un remboursement de dette client avec imputation FIFO (F-CRM-03, RG-08).
     */
    public function settleDebt(
        SettleDebtRequest $request,
        Customer $customer,
        DebtSettlementService $debtService,
        CashSessionService $cashSessionService
    ): JsonResponse {
        $store = $request->user()->defaultStore();
        $cashSession = $request->input('cash_session_id')
            ? CashSession::find($request->input('cash_session_id'))
            : ($store ? $cashSessionService->getActiveSession($store, $request->user()) : null);

        $payment = $debtService->settleDebt(
            customer: $customer,
            amount: $request->integer('amount'),
            paymentMethod: $request->input('payment_method'),
            user: $request->user(),
            cashSession: $cashSession,
            reference: $request->input('reference'),
            notes: $request->input('notes')
        );

        return response()->json([
            'status' => 'success',
            'message' => "Remboursement de {$payment->amount} FCFA enregistré avec succès. Dette résiduelle : {$customer->fresh()->current_debt} FCFA.",
            'data' => $payment,
        ], 201);
    }

    /**
     * Historique des dettes et remboursements d'un client.
     */
    public function debtHistory(Customer $customer): JsonResponse
    {
        $this->authorize('debts.view');

        $creditSales = $customer->sales()
            ->where(function ($q) {
                $q->where('payment_method', 'credit')
                    ->orWhere('payment_method', 'mixed');
            })
            ->with(['payments', 'allocations.customerPayment'])
            ->latest()
            ->get();

        $payments = $customer->payments()
            ->with(['allocations.sale', 'user'])
            ->latest()
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'customer' => $customer,
                'credit_sales' => $creditSales,
                'payments' => $payments,
            ],
        ]);
    }

    /**
     * Importer des clients en masse depuis un fichier Excel (.xlsx) ou CSV.
     */
    public function import(ImportCustomersRequest $request, CustomerImportService $importService): JsonResponse
    {
        $result = $importService->import(
            file: $request->file('file'),
            tenantId: (int) $request->user()->tenant_id,
            onDuplicate: $request->input('on_duplicate', 'skip')
        );

        return response()->json([
            'status' => 'success',
            'message' => "{$result['imported_count']} client(s) importé(s), {$result['updated_count']} mis à jour, {$result['skipped_count']} ignoré(s).",
            'data' => $result,
        ]);
    }

    /**
     * Télécharger un modèle Excel (.xlsx) pour l'import de clients.
     */
    public function downloadTemplate(CustomerImportService $importService): BinaryFileResponse
    {
        $this->authorize('customers.view');

        $path = $importService->generateExcelTemplate();

        return response()->download(
            $path,
            'modele_import_clients_eyescomp.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }
}
