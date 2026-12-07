<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\CustomerPaymentAllocation;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DebtSettlementService
{
    /**
     * Enregistrer un remboursement de dette client avec imputation FIFO (RG-08).
     *
     * @throws ValidationException
     */
    public function settleDebt(
        Customer $customer,
        int $amount,
        string $paymentMethod,
        User $user,
        ?CashSession $cashSession = null,
        ?string $reference = null,
        ?string $notes = null
    ): CustomerPayment {
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Le montant du remboursement doit être strictement supérieur à 0 FCFA.',
            ]);
        }

        if ($customer->current_debt <= 0) {
            throw ValidationException::withMessages([
                'amount' => "Le client {$customer->name} n'a aucune dette en cours à régler.",
            ]);
        }

        if ($amount > $customer->current_debt) {
            throw ValidationException::withMessages([
                'amount' => "Le montant saisi ({$amount} FCFA) dépasse l'encours de dette actuel du client ({$customer->current_debt} FCFA).",
            ]);
        }

        return DB::transaction(function () use (
            $customer,
            $amount,
            $paymentMethod,
            $user,
            $cashSession,
            $reference,
            $notes
        ) {
            // 1. Référence unique de quittance / reçu
            $todayCount = CustomerPayment::where('tenant_id', $user->tenant_id)
                ->whereDate('created_at', today())
                ->count();
            $paymentNumber = sprintf('REMB-%s-%04d', now()->format('ymd'), $todayCount + 1);

            // 2. Création de l'enregistrement de paiement
            $payment = CustomerPayment::create([
                'tenant_id' => $user->tenant_id,
                'customer_id' => $customer->id,
                'user_id' => $user->id,
                'cash_session_id' => $cashSession?->id,
                'payment_number' => $paymentNumber,
                'amount' => $amount,
                'payment_method' => $paymentMethod,
                'reference' => $reference,
                'notes' => $notes,
            ]);

            // 3. Imputation FIFO sur les ventes à crédit impayées (RG-08)
            // On récupère les ventes du client avec dette restante, des plus anciennes aux plus récentes
            $unpaidSales = Sale::where('customer_id', $customer->id)
                ->where('status', 'completed')
                ->where(function ($q) {
                    $q->where('payment_method', 'credit')
                        ->orWhere('payment_method', 'mixed');
                })
                ->whereRaw('(total_amount - paid_amount - credit_settled_amount) > 0')
                ->orderBy('created_at', 'asc')
                ->get();

            $remainingToAllocate = $amount;

            foreach ($unpaidSales as $sale) {
                if ($remainingToAllocate <= 0) {
                    break;
                }

                $saleDebtRemaining = (int) ($sale->total_amount - $sale->paid_amount - $sale->credit_settled_amount);
                $allocatedAmount = min($remainingToAllocate, $saleDebtRemaining);

                CustomerPaymentAllocation::create([
                    'customer_payment_id' => $payment->id,
                    'sale_id' => $sale->id,
                    'amount' => $allocatedAmount,
                ]);

                $sale->increment('credit_settled_amount', $allocatedAmount);
                $remainingToAllocate -= $allocatedAmount;
            }

            // 4. Décrémentation de la dette du client
            $customer->decrement('current_debt', $amount);

            // 5. Impact en caisse si paiement en espèces et session active ouverte
            if ($paymentMethod === 'cash' && $cashSession && $cashSession->isOpen()) {
                CashMovement::create([
                    'cash_session_id' => $cashSession->id,
                    'user_id' => $user->id,
                    'type' => 'in',
                    'amount' => $amount,
                    'reason' => "Remboursement dette #{$paymentNumber} - {$customer->name}",
                ]);
                $cashSession->increment('total_cash_in', $amount);
            } elseif (str_starts_with($paymentMethod, 'momo') && $cashSession && $cashSession->isOpen()) {
                $cashSession->increment('total_momo_sales', $amount);
            }

            return $payment->load(['customer', 'user', 'allocations.sale']);
        });
    }
}
