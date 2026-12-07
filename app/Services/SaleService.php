<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(
        protected StockService $stockService
    ) {}

    /**
     * Enregistrer une vente complète avec déstockage automatique et mise à jour de caisse.
     *
     * @throws ValidationException
     */
    public function processSale(
        Store $store,
        User $user,
        array $itemsData,
        string $paymentMethod,
        int $paidAmount,
        ?CashSession $cashSession = null,
        ?int $customerId = null,
        ?array $splitPayments = null,
        ?string $notes = null
    ): Sale {
        if (empty($itemsData)) {
            throw ValidationException::withMessages([
                'items' => 'Le panier de vente est vide.',
            ]);
        }

        // 1. Vérification des stocks pour chaque produit (F-STK-08)
        foreach ($itemsData as $item) {
            $product = Product::findOrFail($item['product_id']);
            $qty = (int) $item['quantity'];

            if ($qty <= 0) {
                throw ValidationException::withMessages([
                    'items' => "Quantité invalide pour l'article {$product->name}.",
                ]);
            }

            if (! $this->stockService->canDeduct($store, $product, $qty)) {
                $currentStock = $this->stockService->getCurrentStock($store, $product);
                throw ValidationException::withMessages([
                    'items' => "Stock insuffisant pour [{$product->name}] ({$currentStock} disponibles) et les stocks négatifs sont désactivés pour cette boutique.",
                ]);
            }
        }

        // 2. Gestion et contrôle du client si vente à crédit
        $customer = $customerId ? Customer::findOrFail($customerId) : null;

        return DB::transaction(function () use (
            $store,
            $user,
            $itemsData,
            $paymentMethod,
            $paidAmount,
            $cashSession,
            $customer,
            $splitPayments,
            $notes
        ) {
            // Génération de la référence unique de ticket
            $countToday = Sale::where('store_id', $store->id)
                ->whereDate('created_at', today())
                ->count();
            $receiptNumber = sprintf('%s-%s-%04d', $store->code ?: 'ST01', now()->format('ymd'), $countToday + 1);

            // Calcul des totaux de vente
            $subtotal = 0;
            $discountTotal = 0;
            $preparedItems = [];

            foreach ($itemsData as $item) {
                $product = Product::findOrFail($item['product_id']);
                $qty = (int) $item['quantity'];
                $unitPrice = isset($item['unit_price']) ? (int) $item['unit_price'] : $product->getPriceForStore($store);
                $discount = isset($item['discount_amount']) ? (int) $item['discount_amount'] : 0;
                $itemSubtotal = $qty * $unitPrice;
                $itemTotal = max(0, $itemSubtotal - $discount);

                $subtotal += $itemSubtotal;
                $discountTotal += $discount;

                $preparedItems[] = [
                    'product' => $product,
                    'product_unit_id' => $item['product_unit_id'] ?? null,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'unit_cost' => (int) $product->purchase_price,
                    'subtotal' => $itemSubtotal,
                    'discount_amount' => $discount,
                    'total_price' => $itemTotal,
                ];
            }

            $totalAmount = max(0, $subtotal - $discountTotal);

            // Calcul du rendu de monnaie en espèces (FCFA)
            $changeAmount = 0;
            if ($paymentMethod === 'cash' && $paidAmount > $totalAmount) {
                $changeAmount = $paidAmount - $totalAmount;
            }

            // Vérification du crédit client si paiement par crédit
            if ($paymentMethod === 'credit') {
                if (! $customer) {
                    throw ValidationException::withMessages([
                        'customer_id' => 'Un client doit être sélectionné pour une vente à crédit.',
                    ]);
                }

                if (! $customer->canTakeCredit($totalAmount)) {
                    throw ValidationException::withMessages([
                        'customer_id' => "Le plafond de crédit du client {$customer->name} est dépassé (Dette actuelle: {$customer->current_debt} FCFA / Plafond: {$customer->credit_limit} FCFA).",
                    ]);
                }
            }

            // 3. Enregistrement de la Vente
            $sale = Sale::create([
                'store_id' => $store->id,
                'user_id' => $user->id,
                'cash_session_id' => $cashSession?->id,
                'customer_id' => $customer?->id,
                'receipt_number' => $receiptNumber,
                'subtotal' => $subtotal,
                'discount_amount' => $discountTotal,
                'total_amount' => $totalAmount,
                'paid_amount' => $paidAmount,
                'change_amount' => $changeAmount,
                'payment_method' => $paymentMethod,
                'payment_details' => $splitPayments,
                'status' => 'completed',
                'notes' => $notes,
            ]);

            // 4. Enregistrement des lignes d'articles et DÉSTOCKAGE AUTOMATIQUE (RG-01)
            foreach ($preparedItems as $prep) {
                $sale->items()->create([
                    'product_id' => $prep['product']->id,
                    'product_unit_id' => $prep['product_unit_id'],
                    'quantity' => $prep['quantity'],
                    'unit_price' => $prep['unit_price'],
                    'unit_cost' => $prep['unit_cost'],
                    'subtotal' => $prep['subtotal'],
                    'discount_amount' => $prep['discount_amount'],
                    'total_price' => $prep['total_price'],
                ]);

                // Sortie de stock événementielle immédiate
                $this->stockService->recordMovement(
                    store: $store,
                    product: $prep['product'],
                    quantity: -$prep['quantity'], // Déduction
                    type: 'sale',
                    unitCost: $prep['unit_cost'],
                    referenceType: 'sale',
                    referenceId: $sale->id,
                    referenceNumber: $sale->receipt_number,
                    notes: "Vente caisse #{$sale->receipt_number}",
                    user: $user
                );
            }

            // 5. Enregistrement des règlements (Paiement unique ou mixte)
            $cashReceivedNet = 0;

            if ($paymentMethod === 'mixed' && ! empty($splitPayments)) {
                foreach ($splitPayments as $p) {
                    $method = $p['method'] ?? 'cash';
                    $amount = (int) ($p['amount'] ?? 0);
                    $ref = $p['reference'] ?? null;

                    $sale->payments()->create([
                        'cash_session_id' => $cashSession?->id,
                        'payment_method' => $method,
                        'amount' => $amount,
                        'reference' => $ref,
                    ]);

                    if ($method === 'cash') {
                        $cashReceivedNet += $amount;
                    } elseif (str_starts_with($method, 'momo')) {
                        $cashSession?->increment('total_momo_sales', $amount);
                    } elseif ($method === 'credit' && $customer) {
                        $customer->increment('current_debt', $amount);
                        $cashSession?->increment('total_credit_sales', $amount);
                    }
                }
            } else {
                $sale->payments()->create([
                    'cash_session_id' => $cashSession?->id,
                    'payment_method' => $paymentMethod,
                    'amount' => $totalAmount,
                    'reference' => $notes,
                ]);

                if ($paymentMethod === 'cash') {
                    $cashReceivedNet = $totalAmount;
                } elseif (str_starts_with($paymentMethod, 'momo')) {
                    $cashSession?->increment('total_momo_sales', $totalAmount);
                } elseif ($paymentMethod === 'credit' && $customer) {
                    $customer->increment('current_debt', $totalAmount);
                    $cashSession?->increment('total_credit_sales', $totalAmount);
                } elseif ($paymentMethod === 'card') {
                    $cashSession?->increment('total_card_sales', $totalAmount);
                }
            }

            // 6. Mise à jour de la session de caisse active
            if ($cashSession) {
                $cashSession->increment('total_sales_amount', $totalAmount);
                if ($cashReceivedNet > 0) {
                    $cashSession->increment('total_cash_sales', $cashReceivedNet);
                }
            }

            return $sale->load(['items.product.category', 'payments', 'customer', 'user', 'store']);
        });
    }

    /**
     * Annuler une vente validée sans jamais la supprimer (RG-04).
     * Génère les écritures inverses : retour en stock, remboursement caisse ou annulation dette client.
     *
     * @throws ValidationException
     */
    public function cancelSale(
        Sale $sale,
        User $user,
        string $reason,
        ?CashSession $activeCashSession = null
    ): Sale {
        if ($sale->status === 'cancelled') {
            throw ValidationException::withMessages([
                'sale' => 'Cette vente a déjà été annulée.',
            ]);
        }

        if ($sale->credit_settled_amount > 0) {
            throw ValidationException::withMessages([
                'sale' => "Impossible d'annuler cette vente à crédit car {$sale->credit_settled_amount} FCFA ont déjà été remboursés par le client.",
            ]);
        }

        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw ValidationException::withMessages([
                'reason' => "Le motif d'annulation est obligatoire.",
            ]);
        }

        return DB::transaction(function () use ($sale, $user, $trimmedReason, $activeCashSession) {
            $sale->load(['items.product', 'payments', 'customer', 'store', 'cashSession']);

            // 1. Remise en stock automatique pour chaque ligne vendue (RG-01, RG-04)
            foreach ($sale->items as $item) {
                $this->stockService->recordMovement(
                    store: $sale->store,
                    product: $item->product,
                    quantity: (int) $item->quantity,
                    type: 'return',
                    unitCost: (int) $item->unit_cost,
                    reason: 'Annulation vente',
                    referenceType: 'sale_cancellation',
                    referenceId: $sale->id,
                    referenceNumber: $sale->receipt_number,
                    notes: "Retour stock suite annulation ticket #{$sale->receipt_number} : {$trimmedReason}",
                    user: $user
                );
            }

            // 2. Inversion des écritures financières (Espèces & Crédit client)
            $cashToRefund = 0;
            $creditToCancel = 0;

            if ($sale->payments->isNotEmpty()) {
                foreach ($sale->payments as $payment) {
                    if ($payment->payment_method === 'cash') {
                        $cashToRefund += (int) $payment->amount;
                    } elseif ($payment->payment_method === 'credit') {
                        $creditToCancel += (int) $payment->amount;
                    }
                }
            } else {
                if ($sale->payment_method === 'cash') {
                    $cashToRefund = (int) $sale->total_amount;
                } elseif ($sale->payment_method === 'credit') {
                    $creditToCancel = (int) $sale->total_amount;
                }
            }

            // Réduire la dette client si vente à crédit
            if ($creditToCancel > 0 && $sale->customer) {
                $deduct = min($creditToCancel, (int) $sale->customer->current_debt);
                if ($deduct > 0) {
                    $sale->customer->decrement('current_debt', $deduct);
                }
            }

            // Tracer le remboursement espèces dans la session de caisse ouverte (si disponible)
            if ($cashToRefund > 0) {
                $sessionToImpact = ($activeCashSession && $activeCashSession->isOpen())
                    ? $activeCashSession
                    : (($sale->cashSession && $sale->cashSession->isOpen()) ? $sale->cashSession : null);

                if ($sessionToImpact) {
                    CashMovement::create([
                        'cash_session_id' => $sessionToImpact->id,
                        'user_id' => $user->id,
                        'type' => 'out',
                        'amount' => $cashToRefund,
                        'reason' => "Annulation ticket #{$sale->receipt_number}",
                        'notes' => $trimmedReason,
                    ]);
                    $sessionToImpact->increment('total_cash_out', $cashToRefund);
                }
            }

            // 3. Marquer la vente comme annulée (sans jamais la supprimer - RG-04)
            $sale->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'cancellation_reason' => $trimmedReason,
            ]);

            return $sale->fresh(['items.product.category', 'payments', 'customer', 'user', 'cancelledBy', 'store']);
        });
    }
}
