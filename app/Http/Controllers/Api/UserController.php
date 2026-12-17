<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\StoreEmployeeRequest;
use App\Http\Requests\Organization\UpdateEmployeeRequest;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    /**
     * Liste des membres de l'équipe de l'entreprise (F-ORG-02).
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('users.view');

        $search = trim((string) $request->input('search', ''));
        $role = $request->input('role');
        $status = $request->input('status');
        $storeId = $request->input('store_id');

        $users = User::with(['roles:id,name', 'stores:id,name,code'])
            ->where('tenant_id', $request->user()->tenant_id)
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($status && in_array($status, ['active', 'inactive'], true), fn ($q) => $q->where('status', $status))
            ->when($role, fn ($q) => $q->role($role))
            ->when($storeId, fn ($q) => $q->whereHas('stores', fn ($s) => $s->where('stores.id', $storeId)))
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $users,
        ]);
    }

    /**
     * Enregistrer un nouvel employé (Caissier, Magasinier, Gérant) avec ses identifiants et code PIN.
     */
    public function store(StoreEmployeeRequest $request): JsonResponse
    {
        $authUser = $request->user();
        $validated = $request->validated();
        $roles = $this->extractEmployeeRoles($validated);

        if (empty($roles)) {
            return response()->json([
                'message' => 'Veuillez sélectionner au moins un rôle pour cet employé.',
            ], 422);
        }

        if (in_array('manager', $roles, true) && ! $authUser->isOwner()) {
            abort(403, 'Seul le propriétaire peut créer un compte Gérant.');
        }

        $employee = DB::transaction(function () use ($authUser, $validated, $roles) {
            $employee = User::create([
                'tenant_id' => $authUser->tenant_id,
                'name' => $validated['name'],
                'email' => ! empty($validated['email']) ? trim($validated['email']) : null,
                'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
                'password' => Hash::make($validated['password']),
                'pin_code' => ! empty($validated['pin_code']) ? Hash::make($validated['pin_code']) : null,
                'status' => $validated['status'] ?? 'active',
            ]);

            $employee->syncRoles($roles);

            $this->syncEmployeeStores(
                employee: $employee,
                tenantId: (int) $authUser->tenant_id,
                requestedStoreIds: $validated['store_ids'] ?? [],
                defaultStoreId: $validated['default_store_id'] ?? null,
                fallbackStoreId: $authUser->defaultStore()?->id
            );

            return $employee->load(['roles:id,name', 'stores:id,name,code']);
        });

        return response()->json([
            'status' => 'success',
            'message' => "Employé « {$employee->name} » enregistré avec succès. Il peut maintenant se connecter.",
            'data' => $employee,
        ], 201);
    }

    /**
     * Mettre à jour les informations, le rôle, le mot de passe ou le PIN d'un employé.
     */
    public function update(UpdateEmployeeRequest $request, User $user): JsonResponse
    {
        $authUser = $request->user();

        if ($user->tenant_id !== $authUser->tenant_id) {
            abort(403, 'Accès non autorisé à cet utilisateur.');
        }

        if ($user->isOwner() && ! $authUser->isOwner()) {
            abort(403, 'Seul le propriétaire peut modifier son propre compte.');
        }

        $validated = $request->validated();

        if ($user->id === $authUser->id && ($validated['status'] ?? 'active') === 'inactive') {
            return response()->json([
                'message' => 'Vous ne pouvez pas désactiver votre propre compte.',
            ], 422);
        }

        DB::transaction(function () use ($user, $authUser, $validated) {
            $updateData = [
                'name' => $validated['name'],
                'email' => ! empty($validated['email']) ? trim($validated['email']) : null,
                'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
            ];

            if (! empty($validated['status']) && ! $user->isOwner()) {
                $updateData['status'] = $validated['status'];
            }

            if (! empty($validated['password'])) {
                $updateData['password'] = Hash::make($validated['password']);
            }

            if (! empty($validated['pin_code'])) {
                $updateData['pin_code'] = Hash::make($validated['pin_code']);
            }

            $user->update($updateData);

            // Mise à jour du ou des rôles (impossible de rétrograder un propriétaire)
            $requestedRoles = $this->extractEmployeeRoles($validated);
            if (! empty($requestedRoles) && ! $user->isOwner() && ! in_array('owner', $requestedRoles, true)) {
                if (in_array('manager', $requestedRoles, true) && ! $authUser->isOwner()) {
                    abort(403, 'Seul le propriétaire peut attribuer le rôle de Gérant.');
                }
                $user->syncRoles($requestedRoles);
            }

            if (array_key_exists('store_ids', $validated)) {
                $this->syncEmployeeStores(
                    employee: $user,
                    tenantId: (int) $authUser->tenant_id,
                    requestedStoreIds: $validated['store_ids'] ?? [],
                    defaultStoreId: $validated['default_store_id'] ?? null,
                    fallbackStoreId: $authUser->defaultStore()?->id
                );
            }
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Compte employé mis à jour avec succès.',
            'data' => $user->fresh(['roles:id,name', 'stores:id,name,code']),
        ]);
    }

    /**
     * Supprimer un employé (impossible pour le propriétaire ou soi-même).
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorize('users.delete');

        $authUser = $request->user();

        if ($user->tenant_id !== $authUser->tenant_id) {
            abort(403, 'Accès non autorisé.');
        }

        if ($user->id === $authUser->id || $user->isOwner()) {
            return response()->json([
                'message' => 'Impossible de supprimer le propriétaire ou votre propre compte.',
            ], 422);
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Employé supprimé avec succès.',
        ]);
    }

    /**
     * Affecter les boutiques autorisées pour un employé avec sa boutique par défaut.
     *
     * @param  array<int, int|string>  $requestedStoreIds
     */
    protected function syncEmployeeStores(
        User $employee,
        int $tenantId,
        array $requestedStoreIds,
        ?int $defaultStoreId,
        ?int $fallbackStoreId
    ): void {
        $validStoreIds = Store::where('tenant_id', $tenantId)
            ->when(! empty($requestedStoreIds), fn ($q) => $q->whereIn('id', $requestedStoreIds))
            ->pluck('id')
            ->all();

        if (empty($requestedStoreIds) && $fallbackStoreId) {
            $validStoreIds = [$fallbackStoreId];
        } elseif (empty($validStoreIds) && $fallbackStoreId) {
            $validStoreIds = [$fallbackStoreId];
        }

        $chosenDefault = ($defaultStoreId && in_array($defaultStoreId, $validStoreIds, true))
            ? $defaultStoreId
            : ($validStoreIds[0] ?? null);

        $syncPayload = [];
        foreach ($validStoreIds as $sid) {
            $syncPayload[$sid] = ['is_default' => $sid === $chosenDefault];
        }

        $employee->stores()->sync($syncPayload);
    }

    /**
     * Extraire et normaliser la liste des rôles depuis `roles` (tableau) ou `role` (chaîne).
     *
     * @param  array<string, mixed>  $validated
     * @return array<int, string>
     */
    protected function extractEmployeeRoles(array $validated): array
    {
        if (! empty($validated['roles']) && is_array($validated['roles'])) {
            return array_values(array_unique(array_filter(
                array_map(fn ($r) => trim((string) $r), $validated['roles'])
            )));
        }

        if (! empty($validated['role'])) {
            return [trim((string) $validated['role'])];
        }

        return [];
    }
}
