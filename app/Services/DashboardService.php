<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class DashboardService
{
    public function __construct(
        protected StockService $stockService
    ) {}

    /**
     * Construire le tableau de bord KPI complet pour le propriétaire (et gérant).
     *
     * @return array<string, mixed>
     */
    public function getDashboardData(User $user, ?int $storeId = null, string $period = 'day'): array
    {
        $validPeriods = ['day', 'week', 'month', 'year', 'all'];
        if (! in_array($period, $validPeriods, true)) {
            $period = 'day';
        }

        $stores = Store::where('tenant_id', $user->tenant_id)
            ->orderBy('name')
            ->get(['id', 'tenant_id', 'name', 'code', 'is_active']);

        $selectedStore = $storeId ? $stores->firstWhere('id', $storeId) : null;
        $targetStoreIds = $selectedStore
            ? [$selectedStore->id]
            : $stores->pluck('id')->all();

        $canViewMargins = $user->can('reports.cost_and_margin');

        // 1. Synthèse comparative des 5 périodes (Jour, Semaine, Mois, Année, Général)
        $periods = [];
        foreach ($validPeriods as $p) {
            $periods[$p] = $this->computePeriodMetrics($targetStoreIds, $p, $canViewMargins);
        }

        // 2. Détails approfondis sur la période active sélectionnée
        [$start, $end, $periodLabel] = $this->resolveDateRange($period);

        $activeDetails = [
            'period' => $period,
            'label' => $periodLabel,
            'payment_breakdown' => $this->computePaymentBreakdown($targetStoreIds, $start, $end),
            'chart' => $this->computeTimeSeries($targetStoreIds, $period, $start, $end, $canViewMargins),
            'top_products' => $this->computeTopProducts($targetStoreIds, $start, $end, $canViewMargins),
            'recent_sales' => $this->getRecentSales($targetStoreIds, $start, $end),
        ];

        // 3. Instantané global temps réel (caisses ouvertes, valeur stock, créances, alertes)
        $globalSnapshot = $this->computeGlobalSnapshot(
            $user->tenant_id,
            $stores,
            $selectedStore,
            $targetStoreIds,
            $canViewMargins
        );

        return [
            'can_view_margins' => $canViewMargins,
            'stores' => $stores,
            'selected_store_id' => $selectedStore?->id,
            'active_period' => $period,
            'periods' => $periods,
            'active_details' => $activeDetails,
            'global_snapshot' => $globalSnapshot,
        ];
    }

    /**
     * Calculer les KPIs clés pour une période donnée + évolution % vs période précédente.
     *
     * @param  array<int, int>  $storeIds
     * @return array<string, mixed>
     */
    protected function computePeriodMetrics(array $storeIds, string $period, bool $canViewMargins): array
    {
        [$start, $end, $label] = $this->resolveDateRange($period);

        $salesStats = $this->aggregateSales($storeIds, $start, $end, $canViewMargins);
        $purchasesTotal = $this->aggregatePurchases($storeIds, $start, $end);
        $cashExpenses = $this->aggregateCashExpenses($storeIds, $start, $end);
        $debtCollections = $this->aggregateDebtCollections($storeIds, $start, $end);

        // Comparaison avec la période précédente pour le % d'évolution
        $growthPercent = null;
        if ($period !== 'all') {
            [$prevStart, $prevEnd] = $this->resolvePreviousDateRange($period);
            $prevSales = $this->aggregateSales($storeIds, $prevStart, $prevEnd, false);
            $prevRev = $prevSales['revenue'];
            $currRev = $salesStats['revenue'];

            if ($prevRev > 0) {
                $growthPercent = round((($currRev - $prevRev) / $prevRev) * 100, 1);
            } elseif ($currRev > 0) {
                $growthPercent = 100.0;
            } else {
                $growthPercent = 0.0;
            }
        }

        $marginRate = ($canViewMargins && $salesStats['revenue'] > 0)
            ? round(($salesStats['gross_margin'] / $salesStats['revenue']) * 100, 1)
            : 0.0;

        $netProfitEstimate = $canViewMargins
            ? (int) ($salesStats['gross_margin'] - $cashExpenses)
            : null;

        return [
            'period' => $period,
            'label' => $label,
            'revenue' => $salesStats['revenue'],
            'tickets_count' => $salesStats['tickets_count'],
            'average_basket' => $salesStats['average_basket'],
            'gross_margin' => $canViewMargins ? $salesStats['gross_margin'] : null,
            'margin_rate' => $canViewMargins ? $marginRate : null,
            'purchases_total' => $purchasesTotal['total'],
            'purchases_count' => $purchasesTotal['count'],
            'cash_expenses' => $cashExpenses,
            'debt_collections' => $debtCollections,
            'net_profit_estimate' => $netProfitEstimate,
            'growth_percent' => $growthPercent,
        ];
    }

    /**
     * @param  array<int, int>  $storeIds
     * @return array{revenue: int, tickets_count: int, average_basket: int, gross_margin: int}
     */
    protected function aggregateSales(array $storeIds, ?Carbon $start, ?Carbon $end, bool $includeMargin): array
    {
        if (empty($storeIds)) {
            return ['revenue' => 0, 'tickets_count' => 0, 'average_basket' => 0, 'gross_margin' => 0];
        }

        $salesQuery = Sale::whereIn('store_id', $storeIds)
            ->where('status', 'completed')
            ->when($start && $end, fn ($q) => $q->whereBetween('created_at', [$start, $end]));

        $revenue = (int) (clone $salesQuery)->sum('total_amount');
        $count = (int) (clone $salesQuery)->count();
        $averageBasket = $count > 0 ? (int) round($revenue / $count) : 0;

        $grossMargin = 0;
        if ($includeMargin && $count > 0) {
            $grossMargin = (int) SaleItem::whereHas('sale', function ($q) use ($storeIds, $start, $end) {
                $q->whereIn('store_id', $storeIds)
                    ->where('status', 'completed')
                    ->when($start && $end, fn ($sq) => $sq->whereBetween('created_at', [$start, $end]));
            })
                ->selectRaw('COALESCE(SUM(total_price - (quantity * unit_cost)), 0) as margin')
                ->value('margin');
        }

        return [
            'revenue' => $revenue,
            'tickets_count' => $count,
            'average_basket' => $averageBasket,
            'gross_margin' => $grossMargin,
        ];
    }

    /**
     * @param  array<int, int>  $storeIds
     * @return array{total: int, count: int}
     */
    protected function aggregatePurchases(array $storeIds, ?Carbon $start, ?Carbon $end): array
    {
        if (empty($storeIds)) {
            return ['total' => 0, 'count' => 0];
        }

        $query = Purchase::whereIn('store_id', $storeIds)
            ->where('status', '!=', 'cancelled')
            ->when($start && $end, fn ($q) => $q->whereBetween('created_at', [$start, $end]));

        return [
            'total' => (int) (clone $query)->sum('total_amount'),
            'count' => (int) (clone $query)->count(),
        ];
    }

    /**
     * @param  array<int, int>  $storeIds
     */
    protected function aggregateCashExpenses(array $storeIds, ?Carbon $start, ?Carbon $end): int
    {
        if (empty($storeIds)) {
            return 0;
        }

        return (int) CashMovement::where('type', 'out')
            ->whereHas('cashSession', fn ($q) => $q->whereIn('store_id', $storeIds))
            ->when($start && $end, fn ($q) => $q->whereBetween('created_at', [$start, $end]))
            ->sum('amount');
    }

    /**
     * @param  array<int, int>  $storeIds
     */
    protected function aggregateDebtCollections(array $storeIds, ?Carbon $start, ?Carbon $end): int
    {
        $tenantId = Store::whereIn('id', $storeIds)->value('tenant_id');
        if (! $tenantId) {
            return 0;
        }

        return (int) CustomerPayment::where('tenant_id', $tenantId)
            ->when($start && $end, fn ($q) => $q->whereBetween('created_at', [$start, $end]))
            ->sum('amount');
    }

    /**
     * Répartition des ventes par mode de paiement (Espèces, Mobile Money, Carte, Crédit).
     *
     * @param  array<int, int>  $storeIds
     * @return array<int, array<string, mixed>>
     */
    protected function computePaymentBreakdown(array $storeIds, ?Carbon $start, ?Carbon $end): array
    {
        $buckets = [
            'cash' => ['key' => 'cash', 'label' => 'Espèces (Cash)', 'amount' => 0, 'count' => 0, 'color' => 'emerald'],
            'momo' => ['key' => 'momo', 'label' => 'Mobile Money', 'amount' => 0, 'count' => 0, 'color' => 'amber'],
            'card' => ['key' => 'card', 'label' => 'Carte Bancaire', 'amount' => 0, 'count' => 0, 'color' => 'sky'],
            'credit' => ['key' => 'credit', 'label' => 'À Crédit (Dette)', 'amount' => 0, 'count' => 0, 'color' => 'indigo'],
        ];

        if (! empty($storeIds)) {
            $payments = SalePayment::whereHas('sale', function ($q) use ($storeIds, $start, $end) {
                $q->whereIn('store_id', $storeIds)
                    ->where('status', 'completed')
                    ->when($start && $end, fn ($sq) => $sq->whereBetween('created_at', [$start, $end]));
            })->get(['payment_method', 'amount']);

            foreach ($payments as $pay) {
                $method = (string) $pay->payment_method;
                $groupKey = match (true) {
                    $method === 'cash' => 'cash',
                    str_starts_with($method, 'momo') => 'momo',
                    $method === 'card' => 'card',
                    $method === 'credit' => 'credit',
                    default => 'cash',
                };
                $buckets[$groupKey]['amount'] += (int) $pay->amount;
                $buckets[$groupKey]['count']++;
            }
        }

        $total = array_sum(array_column($buckets, 'amount'));

        return array_values(array_map(function (array $b) use ($total): array {
            $b['percentage'] = $total > 0 ? round(($b['amount'] / $total) * 100, 1) : 0.0;

            return $b;
        }, $buckets));
    }

    /**
     * Série chronologique multi-bases (SQLite + MySQL compatible via groupement Carbon).
     *
     * @param  array<int, int>  $storeIds
     * @return array<int, array<string, mixed>>
     */
    protected function computeTimeSeries(array $storeIds, string $period, ?Carbon $start, ?Carbon $end, bool $canViewMargins): array
    {
        $sales = empty($storeIds)
            ? collect()
            : Sale::with('items')
                ->whereIn('store_id', $storeIds)
                ->where('status', 'completed')
                ->when($start && $end, fn ($q) => $q->whereBetween('created_at', [$start, $end]))
                ->get();

        $purchases = empty($storeIds)
            ? collect()
            : Purchase::whereIn('store_id', $storeIds)
                ->where('status', '!=', 'cancelled')
                ->when($start && $end, fn ($q) => $q->whereBetween('created_at', [$start, $end]))
                ->get(['created_at', 'total_amount']);

        $buckets = [];

        if ($period === 'day') {
            for ($h = 6; $h <= 23; $h++) {
                $key = sprintf('%02d', $h);
                $buckets[$key] = ['label' => "{$key}h", 'revenue' => 0, 'margin' => 0, 'purchases' => 0, 'tickets' => 0];
            }
            foreach ($sales as $sale) {
                $h = $sale->created_at->format('H');
                if (! isset($buckets[$h])) {
                    $buckets[$h] = ['label' => "{$h}h", 'revenue' => 0, 'margin' => 0, 'purchases' => 0, 'tickets' => 0];
                }
                $buckets[$h]['revenue'] += (int) $sale->total_amount;
                $buckets[$h]['tickets']++;
                if ($canViewMargins) {
                    $buckets[$h]['margin'] += $this->calculateSaleMargin($sale);
                }
            }
            foreach ($purchases as $purchase) {
                $h = $purchase->created_at->format('H');
                if (isset($buckets[$h])) {
                    $buckets[$h]['purchases'] += (int) $purchase->total_amount;
                }
            }
            ksort($buckets);
        } elseif ($period === 'week') {
            $dayNames = [1 => 'Lun', 2 => 'Mar', 3 => 'Mer', 4 => 'Jeu', 5 => 'Ven', 6 => 'Sam', 7 => 'Dim'];
            $cursor = $start->copy();
            for ($d = 1; $d <= 7; $d++) {
                $key = $cursor->format('Y-m-d');
                $buckets[$key] = [
                    'label' => $dayNames[$d].' '.$cursor->format('d'),
                    'revenue' => 0,
                    'margin' => 0,
                    'purchases' => 0,
                    'tickets' => 0,
                ];
                $cursor->addDay();
            }
            foreach ($sales as $sale) {
                $key = $sale->created_at->format('Y-m-d');
                if (isset($buckets[$key])) {
                    $buckets[$key]['revenue'] += (int) $sale->total_amount;
                    $buckets[$key]['tickets']++;
                    if ($canViewMargins) {
                        $buckets[$key]['margin'] += $this->calculateSaleMargin($sale);
                    }
                }
            }
            foreach ($purchases as $purchase) {
                $key = $purchase->created_at->format('Y-m-d');
                if (isset($buckets[$key])) {
                    $buckets[$key]['purchases'] += (int) $purchase->total_amount;
                }
            }
        } elseif ($period === 'month') {
            $daysInMonth = $start->daysInMonth;
            for ($d = 1; $d <= $daysInMonth; $d++) {
                $key = sprintf('%02d', $d);
                $buckets[$key] = ['label' => $key, 'revenue' => 0, 'margin' => 0, 'purchases' => 0, 'tickets' => 0];
            }
            foreach ($sales as $sale) {
                $key = $sale->created_at->format('d');
                if (isset($buckets[$key])) {
                    $buckets[$key]['revenue'] += (int) $sale->total_amount;
                    $buckets[$key]['tickets']++;
                    if ($canViewMargins) {
                        $buckets[$key]['margin'] += $this->calculateSaleMargin($sale);
                    }
                }
            }
            foreach ($purchases as $purchase) {
                $key = $purchase->created_at->format('d');
                if (isset($buckets[$key])) {
                    $buckets[$key]['purchases'] += (int) $purchase->total_amount;
                }
            }
        } elseif ($period === 'year') {
            $monthsFr = [1 => 'Jan', 2 => 'Fév', 3 => 'Mar', 4 => 'Avr', 5 => 'Mai', 6 => 'Juin', 7 => 'Juil', 8 => 'Aoû', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Déc'];
            for ($m = 1; $m <= 12; $m++) {
                $key = sprintf('%02d', $m);
                $buckets[$key] = ['label' => $monthsFr[$m], 'revenue' => 0, 'margin' => 0, 'purchases' => 0, 'tickets' => 0];
            }
            foreach ($sales as $sale) {
                $key = $sale->created_at->format('m');
                if (isset($buckets[$key])) {
                    $buckets[$key]['revenue'] += (int) $sale->total_amount;
                    $buckets[$key]['tickets']++;
                    if ($canViewMargins) {
                        $buckets[$key]['margin'] += $this->calculateSaleMargin($sale);
                    }
                }
            }
            foreach ($purchases as $purchase) {
                $key = $purchase->created_at->format('m');
                if (isset($buckets[$key])) {
                    $buckets[$key]['purchases'] += (int) $purchase->total_amount;
                }
            }
        } else {
            // Vue générale : 12 derniers mois glissants
            $monthsFr = [1 => 'Jan', 2 => 'Fév', 3 => 'Mar', 4 => 'Avr', 5 => 'Mai', 6 => 'Juin', 7 => 'Juil', 8 => 'Aoû', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Déc'];
            $cursor = now()->startOfMonth()->subMonths(11);
            for ($i = 0; $i < 12; $i++) {
                $key = $cursor->format('Y-m');
                $buckets[$key] = [
                    'label' => $monthsFr[$cursor->month].' '.$cursor->format('y'),
                    'revenue' => 0,
                    'margin' => 0,
                    'purchases' => 0,
                    'tickets' => 0,
                ];
                $cursor->addMonth();
            }
            foreach ($sales as $sale) {
                $key = $sale->created_at->format('Y-m');
                if (isset($buckets[$key])) {
                    $buckets[$key]['revenue'] += (int) $sale->total_amount;
                    $buckets[$key]['tickets']++;
                    if ($canViewMargins) {
                        $buckets[$key]['margin'] += $this->calculateSaleMargin($sale);
                    }
                }
            }
            foreach ($purchases as $purchase) {
                $key = $purchase->created_at->format('Y-m');
                if (isset($buckets[$key])) {
                    $buckets[$key]['purchases'] += (int) $purchase->total_amount;
                }
            }
        }

        return array_values($buckets);
    }

    /**
     * Top 5 des produits les plus vendus sur la période.
     *
     * @param  array<int, int>  $storeIds
     * @return array<int, array<string, mixed>>
     */
    protected function computeTopProducts(array $storeIds, ?Carbon $start, ?Carbon $end, bool $canViewMargins): array
    {
        if (empty($storeIds)) {
            return [];
        }

        $items = SaleItem::with('product:id,name,sku')
            ->whereHas('sale', function ($q) use ($storeIds, $start, $end) {
                $q->whereIn('store_id', $storeIds)
                    ->where('status', 'completed')
                    ->when($start && $end, fn ($sq) => $sq->whereBetween('created_at', [$start, $end]));
            })
            ->get();

        $grouped = [];
        foreach ($items as $item) {
            $pid = $item->product_id;
            if (! isset($grouped[$pid])) {
                $grouped[$pid] = [
                    'product_id' => $pid,
                    'name' => $item->product?->name ?? 'Article supprimé',
                    'sku' => $item->product?->sku,
                    'quantity_sold' => 0,
                    'revenue' => 0,
                    'margin' => 0,
                ];
            }
            $grouped[$pid]['quantity_sold'] += (int) $item->quantity;
            $grouped[$pid]['revenue'] += (int) $item->total_price;
            if ($canViewMargins) {
                $grouped[$pid]['margin'] += (int) ($item->total_price - ($item->quantity * $item->unit_cost));
            }
        }

        usort($grouped, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);

        return array_slice($grouped, 0, 5);
    }

    /**
     * Dernières ventes de la période sélectionnée.
     *
     * @param  array<int, int>  $storeIds
     * @return array<int, array<string, mixed>>
     */
    protected function getRecentSales(array $storeIds, ?Carbon $start, ?Carbon $end): array
    {
        if (empty($storeIds)) {
            return [];
        }

        return Sale::with(['customer:id,name', 'user:id,name'])
            ->whereIn('store_id', $storeIds)
            ->where('status', 'completed')
            ->when($start && $end, fn ($q) => $q->whereBetween('created_at', [$start, $end]))
            ->latest()
            ->limit(6)
            ->get()
            ->map(fn (Sale $sale) => [
                'id' => $sale->id,
                'receipt_number' => $sale->receipt_number,
                'total_amount' => (int) $sale->total_amount,
                'payment_method' => $sale->payment_method,
                'customer_name' => $sale->customer?->name ?? 'Client comptant',
                'cashier_name' => $sale->user?->name ?? 'Caissier',
                'created_at' => $sale->created_at?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * Indicateurs généraux en temps réel (caisses ouvertes, valeur stock, créances, alertes).
     *
     * @param  Collection<int, Store>  $stores
     * @param  array<int, int>  $targetStoreIds
     * @return array<string, mixed>
     */
    protected function computeGlobalSnapshot(
        int $tenantId,
        Collection $stores,
        ?Store $selectedStore,
        array $targetStoreIds,
        bool $canViewMargins
    ): array {
        $openSessions = empty($targetStoreIds)
            ? collect()
            : CashSession::with('user:id,name')
                ->whereIn('store_id', $targetStoreIds)
                ->where('status', 'open')
                ->get();

        $openCashTotal = (int) $openSessions->sum(fn (CashSession $s) => $s->theoretical_cash);

        // Valorisation des stocks actifs
        $products = Product::where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->get(['id', 'purchase_price', 'sale_price']);

        $stockMap = empty($targetStoreIds)
            ? collect()
            : StockMovement::whereIn('store_id', $targetStoreIds)
                ->selectRaw('product_id, COALESCE(SUM(quantity), 0) as qty')
                ->groupBy('product_id')
                ->pluck('qty', 'product_id');

        $totalStockUnits = 0;
        $stockValuationCost = 0;
        $stockValuationSale = 0;

        foreach ($products as $prod) {
            $qty = max(0, (int) ($stockMap[$prod->id] ?? 0));
            $totalStockUnits += $qty;
            $stockValuationCost += $qty * (int) $prod->purchase_price;
            $stockValuationSale += $qty * (int) $prod->sale_price;
        }

        // Alertes de stock bas sur la boutique sélectionnée (ou la première boutique active)
        $alertStore = $selectedStore ?? $stores->first();
        $lowStockAlerts = $alertStore ? $this->stockService->getLowStockAlerts($alertStore) : collect();

        // Clients & Dettes
        $customersCount = Customer::where('tenant_id', $tenantId)->count();
        $indebtedQuery = Customer::where('tenant_id', $tenantId)->where('current_debt', '>', 0);
        $indebtedCount = (clone $indebtedQuery)->count();
        $totalCustomerDebt = (int) (clone $indebtedQuery)->sum('current_debt');
        $topDebtors = (clone $indebtedQuery)
            ->orderByDesc('current_debt')
            ->limit(5)
            ->get(['id', 'name', 'phone', 'current_debt', 'credit_limit']);

        // Fournisseurs & Dettes fournisseurs
        $suppliersCount = Supplier::where('tenant_id', $tenantId)->count();
        $totalSupplierDebt = (int) Supplier::where('tenant_id', $tenantId)->sum('current_debt');

        return [
            'open_sessions_count' => $openSessions->count(),
            'open_sessions_theoretical_cash' => $openCashTotal,
            'open_sessions' => $openSessions->map(fn (CashSession $s) => [
                'id' => $s->id,
                'cashier_name' => $s->user?->name,
                'theoretical_cash' => $s->theoretical_cash,
                'opening_amount' => $s->opening_amount,
            ])->values(),
            'products_count' => $products->count(),
            'total_stock_units' => $totalStockUnits,
            'stock_valuation_cost' => $canViewMargins ? $stockValuationCost : null,
            'stock_valuation_sale' => $stockValuationSale,
            'low_stock_count' => $lowStockAlerts->count(),
            'low_stock_alerts' => $lowStockAlerts->take(5)->values(),
            'customers_count' => $customersCount,
            'indebted_customers_count' => $indebtedCount,
            'total_customer_debt' => $totalCustomerDebt,
            'top_debtors' => $topDebtors,
            'suppliers_count' => $suppliersCount,
            'total_supplier_debt' => $totalSupplierDebt,
        ];
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon, 2: string}
     */
    protected function resolveDateRange(string $period): array
    {
        return match ($period) {
            'day' => [now()->startOfDay(), now()->endOfDay(), "Aujourd'hui (".now()->format('d/m/Y').')'],
            'week' => [now()->startOfWeek(), now()->endOfWeek(), 'Cette semaine'],
            'month' => [now()->startOfMonth(), now()->endOfMonth(), ucfirst(now()->translatedFormat('F Y'))],
            'year' => [now()->startOfYear(), now()->endOfYear(), 'Année '.now()->format('Y')],
            default => [null, null, 'Cumul Général (Depuis le début)'],
        };
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function resolvePreviousDateRange(string $period): array
    {
        return match ($period) {
            'day' => [now()->subDay()->startOfDay(), now()->subDay()->endOfDay()],
            'week' => [now()->subWeek()->startOfWeek(), now()->subWeek()->endOfWeek()],
            'month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            'year' => [now()->subYear()->startOfYear(), now()->subYear()->endOfYear()],
            default => [now()->startOfDay(), now()->endOfDay()],
        };
    }

    protected function calculateSaleMargin(Sale $sale): int
    {
        return (int) $sale->items->sum(fn (SaleItem $it) => $it->total_price - ($it->quantity * $it->unit_cost));
    }
}
