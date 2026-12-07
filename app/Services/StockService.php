<?php

namespace App\Services;

use App\Models\Inventory;
use App\Models\InventoryLine;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    /**
     * Motifs valides pour un ajustement manuel (F-STK-03).
     */
    public const VALID_ADJUSTMENT_REASONS = [
        // Entrées courantes
        'approvisionnement' => 'Approvisionnement / Réception directe',
        'retour_client' => 'Retour marchandise client',
        'surplus' => 'Surplus physique constaté',

        // Sorties courantes
        'casse' => 'Casse / Dégradation',
        'vol' => 'Vol constaté en magasin',
        'perte' => 'Perte / Disparition',
        'peremption' => 'Péremption / Date limite dépassée',
        'consommation_interne' => 'Consommation interne / Test',
        'vente_directe' => 'Vente directe / Sortie exceptionnelle',

        // Mixtes / Autres
        'don' => 'Don / Échantillon (offert ou reçu)',
        'erreur' => 'Erreur de saisie / Correction comptage',
        'autre' => 'Autre motif exceptionnel',
    ];

    /**
     * Types de mouvements valides (RG-01).
     */
    public const VALID_MOVEMENT_TYPES = [
        'sale',
        'purchase',
        'adjustment',
        'inventory',
        'transfer_in',
        'transfer_out',
        'return',
    ];

    /**
     * Obtenir le stock actuel d'un produit dans une boutique (RG-01).
     */
    public function getCurrentStock(Store|int $store, Product|int $product): int
    {
        $storeId = $store instanceof Store ? $store->id : $store;
        $productId = $product instanceof Product ? $product->id : $product;

        return (int) StockMovement::where('store_id', $storeId)
            ->where('product_id', $productId)
            ->sum('quantity');
    }

    /**
     * Vérifier si un déstockage est autorisé pour cette boutique (F-STK-08).
     */
    public function canDeduct(Store $store, Product $product, int $quantityToDeduct): bool
    {
        if ($store->allow_negative_stock) {
            return true;
        }

        $currentStock = $this->getCurrentStock($store, $product);

        return ($currentStock - $quantityToDeduct) >= 0;
    }

    /**
     * Enregistrer un mouvement de stock atomique (RG-01).
     *
     * @throws ValidationException
     */
    public function recordMovement(
        Store $store,
        Product $product,
        int $quantity,
        string $type,
        ?int $unitCost = null,
        ?string $reason = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $referenceNumber = null,
        ?string $notes = null,
        ?User $user = null
    ): StockMovement {
        if (! in_array($type, self::VALID_MOVEMENT_TYPES, true)) {
            throw ValidationException::withMessages([
                'type' => "Type de mouvement [{$type}] invalide.",
            ]);
        }

        // Si ajustement manuel, motif obligatoire (F-STK-03)
        if ($type === 'adjustment') {
            if (empty($reason) || ! array_key_exists($reason, self::VALID_ADJUSTMENT_REASONS)) {
                throw ValidationException::withMessages([
                    'reason' => 'Le motif est obligatoire pour un ajustement manuel (casse, vol, perte, erreur, don, autre).',
                ]);
            }
        }

        // Si sortie de stock et stocks négatifs interdits (F-STK-08)
        if ($type !== 'inventory' && $quantity < 0 && ! $store->allow_negative_stock) {
            $currentStock = $this->getCurrentStock($store, $product);
            if (($currentStock + $quantity) < 0) {
                throw ValidationException::withMessages([
                    'quantity' => "Stock insuffisant ({$currentStock} disponibles) et les stocks négatifs sont désactivés pour cette boutique.",
                ]);
            }
        }

        $effectiveUnitCost = $unitCost ?? (int) $product->purchase_price;

        return StockMovement::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'user_id' => $user?->id ?? auth()->id(),
            'type' => $type,
            'quantity' => $quantity,
            'unit_cost' => $effectiveUnitCost,
            'reason' => $reason,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'reference_number' => $referenceNumber,
            'notes' => $notes,
        ]);
    }

    /**
     * Enregistrer un ajustement manuel de stock (F-STK-03).
     */
    public function recordAdjustment(
        Store $store,
        Product $product,
        int $quantity,
        string $reason,
        ?string $notes = null,
        ?User $user = null
    ): StockMovement {
        $referenceNumber = 'AJUST-'.date('Ym').'-'.str_pad((string) (StockMovement::where('type', 'adjustment')->count() + 1), 4, '0', STR_PAD_LEFT);

        return $this->recordMovement(
            store: $store,
            product: $product,
            quantity: $quantity,
            type: 'adjustment',
            unitCost: (int) $product->purchase_price,
            reason: $reason,
            referenceType: 'adjustment',
            referenceNumber: $referenceNumber,
            notes: $notes,
            user: $user
        );
    }

    /**
     * Obtenir la liste paginée des produits avec leur stock actuel et seuil d'alerte pour une boutique.
     */
    public function getStockOverviewForStore(
        Store $store,
        ?string $search = null,
        ?int $categoryId = null,
        ?string $filter = null, // 'all', 'low_stock', 'out_of_stock'
        int $perPage = 20
    ): LengthAwarePaginator {
        $query = Product::where('tenant_id', $store->tenant_id)
            ->with(['category', 'storeProducts' => function ($q) use ($store) {
                $q->where('store_id', $store->id);
            }]);

        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%");
            });
        }

        // Sous-requête pour calculer la somme des mouvements de stock
        $query->addSelect([
            'products.*',
            'current_stock' => StockMovement::selectRaw('COALESCE(SUM(quantity), 0)')
                ->whereColumn('stock_movements.product_id', 'products.id')
                ->where('stock_movements.store_id', $store->id),
        ]);

        if ($filter === 'out_of_stock') {
            $query->groupBy('products.id')->having('current_stock', '<=', 0);
        } elseif ($filter === 'low_stock') {
            $query->groupBy('products.id')->havingRaw('current_stock <= products.alert_threshold AND current_stock > 0');
        }

        return $query->orderBy('name')->paginate($perPage);
    }

    /**
     * Obtenir les alertes de stock bas pour une boutique (F-STK-04).
     */
    public function getLowStockAlerts(Store $store): Collection
    {
        return Product::where('tenant_id', $store->tenant_id)
            ->where('status', 'active')
            ->with(['category', 'storeProducts' => function ($q) use ($store) {
                $q->where('store_id', $store->id);
            }])
            ->addSelect([
                'products.*',
                'current_stock' => StockMovement::selectRaw('COALESCE(SUM(quantity), 0)')
                    ->whereColumn('stock_movements.product_id', 'products.id')
                    ->where('stock_movements.store_id', $store->id),
            ])
            ->get()
            ->filter(function (Product $product) use ($store) {
                $threshold = $product->getAlertThresholdForStore($store);
                $stock = (int) $product->current_stock;

                return $stock <= $threshold;
            })
            ->sortBy('current_stock')
            ->values()
            ->map(function (Product $product) use ($store) {
                $threshold = $product->getAlertThresholdForStore($store);
                $stock = (int) $product->current_stock;

                return [
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'category_name' => $product->category?->name,
                    'image_url' => $product->image_url,
                    'current_stock' => $stock,
                    'alert_threshold' => $threshold,
                    'is_out_of_stock' => $stock <= 0,
                    'deficit' => max(0, $threshold - $stock),
                ];
            });
    }

    /**
     * Démarrer une nouvelle session d'inventaire physique (F-STK-05).
     */
    public function createInventory(Store $store, User $user, ?string $notes = null): Inventory
    {
        return DB::transaction(function () use ($store, $user, $notes) {
            $countThisMonth = Inventory::where('store_id', $store->id)
                ->whereYear('created_at', now()->year)
                ->whereMonth('created_at', now()->month)
                ->count();

            $reference = sprintf('INV-%s-%04d', now()->format('Ym'), $countThisMonth + 1);

            $inventory = Inventory::create([
                'store_id' => $store->id,
                'user_id' => $user->id,
                'reference' => $reference,
                'status' => 'in_progress',
                'notes' => $notes,
                'total_items_counted' => 0,
                'total_gap_value' => 0,
                'started_at' => now(),
            ]);

            // Pré-remplir les lignes avec les produits du magasin
            $products = Product::where('tenant_id', $store->tenant_id)
                ->where('status', 'active')
                ->get();

            foreach ($products as $product) {
                $theoretical = $this->getCurrentStock($store, $product);
                $inventory->lines()->create([
                    'product_id' => $product->id,
                    'theoretical_quantity' => $theoretical,
                    'counted_quantity' => $theoretical, // par défaut égal au théorique jusqu'au comptage
                    'gap' => 0,
                    'unit_cost' => (int) $product->purchase_price,
                    'gap_value' => 0,
                ]);
            }

            return $inventory->load(['lines.product.category', 'user']);
        });
    }

    /**
     * Mettre à jour la quantité comptée d'une ligne d'inventaire (F-STK-05).
     */
    public function updateInventoryLine(
        Inventory $inventory,
        int $lineId,
        int $countedQuantity,
        ?string $notes = null
    ): InventoryLine {
        if ($inventory->status !== 'in_progress') {
            throw ValidationException::withMessages([
                'inventory' => 'Cette session d’inventaire est déjà clôturée ou annulée.',
            ]);
        }

        $line = $inventory->lines()->findOrFail($lineId);
        $gap = $countedQuantity - $line->theoretical_quantity;
        $gapValue = $gap * $line->unit_cost;

        $line->update([
            'counted_quantity' => $countedQuantity,
            'gap' => $gap,
            'gap_value' => $gapValue,
            'notes' => $notes,
        ]);

        return $line;
    }

    /**
     * Clôturer et valider l'inventaire : générer les mouvements de régularisation (F-STK-05).
     */
    public function completeInventory(Inventory $inventory, User $user): Inventory
    {
        if ($inventory->status !== 'in_progress') {
            throw ValidationException::withMessages([
                'inventory' => 'Cette session d’inventaire n’est plus en cours.',
            ]);
        }

        return DB::transaction(function () use ($inventory, $user) {
            $lines = $inventory->lines()->with('product')->get();

            $totalCounted = 0;
            $totalGapValue = 0;

            foreach ($lines as $line) {
                $totalCounted += $line->counted_quantity;
                $totalGapValue += $line->gap_value;

                // Si un écart existe, générer le mouvement d'inventaire automatique (RG-01)
                if ($line->gap !== 0) {
                    $this->recordMovement(
                        store: $inventory->store,
                        product: $line->product,
                        quantity: $line->gap,
                        type: 'inventory',
                        unitCost: $line->unit_cost,
                        reason: $line->gap > 0 ? 'Surplus inventaire physique' : 'Déficit inventaire physique',
                        referenceType: 'inventory',
                        referenceId: $inventory->id,
                        referenceNumber: $inventory->reference,
                        notes: "Régularisation inventaire {$inventory->reference}: compté {$line->counted_quantity} vs théorique {$line->theoretical_quantity}",
                        user: $user
                    );
                }
            }

            $inventory->update([
                'status' => 'completed',
                'total_items_counted' => $totalCounted,
                'total_gap_value' => $totalGapValue,
                'completed_at' => now(),
            ]);

            return $inventory->fresh(['lines.product', 'user']);
        });
    }
}
