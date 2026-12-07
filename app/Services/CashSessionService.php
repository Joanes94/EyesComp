<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashSessionService
{
    /**
     * Obtenir la session de caisse active pour une boutique (et éventuellement un caissier).
     */
    public function getActiveSession(Store $store, ?User $user = null): ?CashSession
    {
        $query = CashSession::where('store_id', $store->id)
            ->where('status', 'open');

        if ($user) {
            $query->where('user_id', $user->id);
        }

        return $query->latest('opened_at')->first();
    }

    /**
     * Ouvrir une nouvelle session de caisse avec fond de caisse initial (F-CSH-01).
     *
     * @throws ValidationException
     */
    public function openSession(Store $store, User $user, int $openingAmount, ?string $notes = null): CashSession
    {
        $existing = $this->getActiveSession($store, $user);

        if ($existing) {
            throw ValidationException::withMessages([
                'session' => 'Une session de caisse est déjà ouverte pour cet utilisateur dans cette boutique.',
            ]);
        }

        return CashSession::create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'opening_amount' => max(0, $openingAmount),
            'status' => 'open',
            'opened_at' => now(),
            'notes' => $notes,
        ]);
    }

    /**
     * Enregistrer un mouvement de caisse exceptionnel en cours de journée (F-CSH-03).
     *
     * @throws ValidationException
     */
    public function addMovement(
        CashSession $session,
        User $user,
        string $type,
        int $amount,
        string $reason,
        ?string $notes = null
    ): CashMovement {
        if (! $session->isOpen()) {
            throw ValidationException::withMessages([
                'session' => 'Impossible d’enregistrer un mouvement sur une session de caisse fermée.',
            ]);
        }

        if (! in_array($type, ['in', 'out'], true)) {
            throw ValidationException::withMessages([
                'type' => 'Type de mouvement de caisse invalide (doit être "in" ou "out").',
            ]);
        }

        return DB::transaction(function () use ($session, $user, $type, $amount, $reason, $notes) {
            $movement = CashMovement::create([
                'cash_session_id' => $session->id,
                'user_id' => $user->id,
                'type' => $type,
                'amount' => abs($amount),
                'reason' => $reason,
                'notes' => $notes,
            ]);

            if ($type === 'in') {
                $session->increment('total_cash_in', abs($amount));
            } else {
                $session->increment('total_cash_out', abs($amount));
            }

            return $movement;
        });
    }

    /**
     * Clôturer une session de caisse et calculer l'écart d'espèces (F-CSH-02).
     *
     * @throws ValidationException
     */
    public function closeSession(
        CashSession $session,
        User $user,
        int $closingAmountCash,
        ?string $notes = null
    ): CashSession {
        if (! $session->isOpen()) {
            throw ValidationException::withMessages([
                'session' => 'Cette session de caisse est déjà clôturée.',
            ]);
        }

        return DB::transaction(function () use ($session, $closingAmountCash, $notes) {
            $theoretical = (int) ($session->opening_amount + $session->total_cash_sales + $session->total_cash_in - $session->total_cash_out);
            $gap = (int) ($closingAmountCash - $theoretical);

            $session->update([
                'closing_amount_cash' => $closingAmountCash,
                'theoretical_amount_cash' => $theoretical,
                'cash_gap' => $gap,
                'status' => 'closed',
                'closed_at' => now(),
                'notes' => $notes ? ($session->notes ? $session->notes."\n".$notes : $notes) : $session->notes,
            ]);

            return $session->fresh(['movements', 'user', 'store']);
        });
    }
}
