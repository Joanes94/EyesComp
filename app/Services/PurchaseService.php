<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    public function __construct(
        protected StockService $stockService
    ) {}

    /**
     * Créer et enregistrer un achat / bon d'approvisionnement avec calcul CMUP et entrée en stock (F-PUR-01 à F-PUR-04).
     *
     * @throws ValidationException
     */
    public function createPurchase(
        Store $store,
        Supplier $supplier,
        User $user,
        array $itemsData,
        int $paidAmount = 0,
        string $paymentMethod = 'cash',
        string $status = 'received',
        ?string $deliveryDate = null,
        ?string $notes = null
    ): Purchase {
        if (empty($itemsData)) {
            throw ValidationException::withMessages([
                'items' => "L'achat doit comporter au moins un article.",
            ]);
        }

        // Vérification de base des lignes
        $totalAmount = 0;
        foreach ($itemsData as $idx => $it) {
            $qty = (int) ($it['quantity'] ?? 0);
            $unitCost = (int) ($it['unit_cost'] ?? 0);

            if ($qty <= 0) {
                throw ValidationException::withMessages([
                    "items.{$idx}.quantity" => 'La quantité achetée doit être supérieure à 0.',
                ]);
            }

            if ($unitCost < 0) {
                throw ValidationException::withMessages([
                    "items.{$idx}.unit_cost" => 'Le coût unitaire ne peut pas être négatif.',
                ]);
            }

            $totalAmount += ($qty * $unitCost);
        }

        if ($paidAmount < 0) {
            throw ValidationException::withMessages([
                'paid_amount' => 'Le montant réglé ne peut pas être négatif.',
            ]);
        }

        // Statut de paiement
        $paymentStatus = 'unpaid';
        if ($paidAmount >= $totalAmount) {
            $paymentStatus = 'paid';
        } elseif ($paidAmount > 0) {
            $paymentStatus = 'partial';
        }

        return DB::transaction(function () use (
            $store,
            $supplier,
            $user,
            $itemsData,
            $totalAmount,
            $paidAmount,
            $paymentStatus,
            $paymentMethod,
            $status,
            $deliveryDate,
            $notes
        ) {
            // 1. Référence unique de commande / bon d'achat
            $todayCount = Purchase::where('tenant_id', $user->tenant_id)
                ->whereDate('created_at', today())
                ->count();
            $purchaseNumber = sprintf('ACH-%s-%04d', now()->format('ymd'), $todayCount + 1);

            // 2. Création de la commande d'achat
            $purchase = Purchase::create([
                'tenant_id' => $user->tenant_id,
                'store_id' => $store->id,
                'supplier_id' => $supplier->id,
                'user_id' => $user->id,
                'purchase_number' => $purchaseNumber,
                'status' => $status,
                'total_amount' => $totalAmount,
                'paid_amount' => $paidAmount,
                'payment_status' => $paymentStatus,
                'payment_method' => $paymentMethod,
                'delivery_date' => $deliveryDate,
                'notes' => $notes,
            ]);

            // 3. Traitement des lignes d'achat
            foreach ($itemsData as $it) {
                $qty = (int) $it['quantity'];
                $unitCost = (int) $it['unit_cost'];
                $lineTotal = $qty * $unitCost;

                $product = Product::findOrFail($it['product_id']);

                PurchaseItem::create([
                    'purchase_id' => $purchase->id,
                    'product_id' => $product->id,
                    'product_unit_id' => $it['product_unit_id'] ?? null,
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'total_cost' => $lineTotal,
                ]);

                // 4. Si la marchandise est réceptionnée, mise à jour du CMUP (RG-02) et ENTRÉE EN STOCK (RG-01)
                if ($status === 'received') {
                    $this->applyStockAndCmup($store, $product, $qty, $unitCost, $purchase, $user);
                }
            }

            // 5. Suivi de la dette fournisseur si achat à crédit / partiellement payé
            if ($totalAmount > $paidAmount) {
                $unpaid = $totalAmount - $paidAmount;
                $supplier->increment('current_debt', $unpaid);
            }

            return $purchase->load(['store', 'supplier', 'user', 'items.product']);
        });
    }

    /**
     * Marquer un bon d'achat comme réceptionné ultérieurement (F-PUR-03).
     *
     * @throws ValidationException
     */
    public function receivePurchase(Purchase $purchase, User $user): Purchase
    {
        if ($purchase->status === 'received') {
            throw ValidationException::withMessages([
                'status' => 'Cette commande a déjà été réceptionnée.',
            ]);
        }

        if ($purchase->status === 'cancelled') {
            throw ValidationException::withMessages([
                'status' => 'Impossible de réceptionner un bon d’achat annulé.',
            ]);
        }

        return DB::transaction(function () use ($purchase, $user) {
            $purchase->load(['items.product', 'store']);

            foreach ($purchase->items as $item) {
                $this->applyStockAndCmup(
                    $purchase->store,
                    $item->product,
                    $item->quantity,
                    $item->unit_cost,
                    $purchase,
                    $user
                );
            }

            $purchase->update(['status' => 'received']);

            return $purchase;
        });
    }

    /**
     * Application du calcul CMUP (RG-02) et enregistrement du mouvement de stock (RG-01).
     */
    protected function applyStockAndCmup(
        Store $store,
        Product $product,
        int $incomingQty,
        int $incomingCost,
        Purchase $purchase,
        User $user
    ): void {
        $currentStock = $this->stockService->getCurrentStock($store, $product);
        $currentCost = (int) $product->purchase_price;

        // Formule CMUP : Nouveau CMUP = ((Ancien Stock * Ancien Coût) + (Qté Achetée * Coût Achat)) / (Nouveau Stock Total)
        if ($currentStock <= 0) {
            $newCmup = $incomingCost;
        } else {
            $totalQty = $currentStock + $incomingQty;
            $newCmup = (int) round((($currentStock * $currentCost) + ($incomingQty * $incomingCost)) / $totalQty);
        }

        // Mise à jour du prix de revient CMUP sur le produit
        $product->update([
            'purchase_price' => $newCmup,
        ]);

        // Entrée en stock événementielle positive
        $this->stockService->recordMovement(
            store: $store,
            product: $product,
            quantity: $incomingQty, // Positif
            type: 'purchase',
            unitCost: $incomingCost,
            referenceType: 'purchase',
            referenceId: $purchase->id,
            referenceNumber: $purchase->purchase_number,
            notes: "Réception approvisionnement #{$purchase->purchase_number}",
            user: $user
        );
    }
}
