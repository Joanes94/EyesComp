<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\StoreStoreRequest;
use App\Http\Requests\Organization\UpdateStoreRequest;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StoreController extends Controller
{
    /**
     * Liste des boutiques de l'entreprise (F-ORG-01).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->can('stores.view')) {
            $stores = Store::where('tenant_id', $user->tenant_id)
                ->withCount(['users', 'sales'])
                ->orderBy('name')
                ->get();
        } else {
            $stores = $user->stores()
                ->withCount(['users', 'sales'])
                ->orderBy('name')
                ->get();
        }

        return response()->json([
            'status' => 'success',
            'data' => $stores,
        ]);
    }

    /**
     * Créer une nouvelle boutique (point de vente).
     */
    public function store(StoreStoreRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $store = DB::transaction(function () use ($user, $validated) {
            $count = Store::where('tenant_id', $user->tenant_id)->count();
            $code = ! empty($validated['code'])
                ? strtoupper(trim($validated['code']))
                : sprintf('BOUTIQUE-%02d', $count + 1);

            $store = Store::create([
                'tenant_id' => $user->tenant_id,
                'name' => $validated['name'],
                'code' => $code,
                'phone' => $validated['phone'] ?? $user->tenant?->phone,
                'address' => $validated['address'] ?? null,
                'currency' => $user->tenant?->currency ?? 'XOF',
                'receipt_header' => $validated['receipt_header'] ?? $validated['name'],
                'receipt_footer' => $validated['receipt_footer'] ?? 'Merci pour votre confiance et à bientôt !',
                'allow_negative_stock' => (bool) ($validated['allow_negative_stock'] ?? false),
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            // Rattacher automatiquement le créateur et tous les propriétaires à la nouvelle boutique
            $owners = User::where('tenant_id', $user->tenant_id)
                ->role('owner')
                ->pluck('id')
                ->push($user->id)
                ->unique();

            foreach ($owners as $ownerId) {
                $store->users()->syncWithoutDetaching([$ownerId => ['is_default' => false]]);
            }

            return $store->loadCount(['users', 'sales']);
        });

        return response()->json([
            'status' => 'success',
            'message' => "Boutique « {$store->name} » créée avec succès.",
            'data' => $store,
        ], 201);
    }

    /**
     * Mettre à jour les paramètres d'une boutique.
     */
    public function update(UpdateStoreRequest $request, Store $store): JsonResponse
    {
        if ($store->tenant_id !== $request->user()->tenant_id) {
            abort(403, 'Accès non autorisé à cette boutique.');
        }

        $validated = $request->validated();

        $store->update([
            'name' => $validated['name'],
            'code' => ! empty($validated['code']) ? strtoupper(trim($validated['code'])) : $store->code,
            'phone' => $validated['phone'] ?? null,
            'address' => $validated['address'] ?? null,
            'receipt_header' => $validated['receipt_header'] ?? $validated['name'],
            'receipt_footer' => $validated['receipt_footer'] ?? $store->receipt_footer,
            'allow_negative_stock' => array_key_exists('allow_negative_stock', $validated)
                ? (bool) $validated['allow_negative_stock']
                : $store->allow_negative_stock,
            'is_active' => array_key_exists('is_active', $validated)
                ? (bool) $validated['is_active']
                : $store->is_active,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Boutique mise à jour avec succès.',
            'data' => $store->fresh()->loadCount(['users', 'sales']),
        ]);
    }

    /**
     * Changer la boutique active par défaut de l'utilisateur connecté.
     */
    public function switchStore(Request $request, Store $store): JsonResponse
    {
        $user = $request->user();

        if ($store->tenant_id !== $user->tenant_id) {
            abort(403, 'Accès non autorisé à cette boutique.');
        }

        if (! $store->is_active) {
            return response()->json([
                'message' => 'Cette boutique est actuellement désactivée.',
            ], 422);
        }

        $isAssigned = $user->stores()->where('stores.id', $store->id)->exists();
        if (! $isAssigned && ! $user->isOwner()) {
            abort(403, 'Vous n’êtes pas affecté à cette boutique.');
        }

        DB::transaction(function () use ($user, $store, $isAssigned) {
            if (! $isAssigned) {
                $user->stores()->attach($store->id, ['is_default' => false]);
            }

            DB::table('store_user')
                ->where('user_id', $user->id)
                ->update(['is_default' => false]);

            DB::table('store_user')
                ->where('user_id', $user->id)
                ->where('store_id', $store->id)
                ->update(['is_default' => true]);
        });

        return response()->json([
            'status' => 'success',
            'message' => "Boutique active changée vers « {$store->name} ».",
            'current_store' => $store,
        ]);
    }
}
