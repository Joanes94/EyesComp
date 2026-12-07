<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Purchases\StoreSupplierRequest;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    /**
     * Liste des fournisseurs avec recherche (F-PUR-01).
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('suppliers.manage');

        $search = $request->input('search');

        $query = Supplier::withCount('purchases')
            ->when($search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('contact_person', 'like', "%{$search}%")
                        ->orWhere('tax_number', 'like', "%{$search}%");
                });
            })
            ->orderBy('name');

        $suppliers = $request->has('all')
            ? $query->get()
            : $query->paginate($request->integer('per_page', 25));

        return response()->json([
            'status' => 'success',
            'data' => $suppliers,
        ]);
    }

    /**
     * Enregistrer un nouveau fournisseur.
     */
    public function store(StoreSupplierRequest $request): JsonResponse
    {
        $supplier = Supplier::create(array_merge(
            $request->validated(),
            ['tenant_id' => $request->user()->tenant_id]
        ));

        return response()->json([
            'status' => 'success',
            'message' => 'Fournisseur enregistré avec succès.',
            'data' => $supplier,
        ], 201);
    }

    /**
     * Détails d'un fournisseur avec historique de ses approvisionnements.
     */
    public function show(Supplier $supplier): JsonResponse
    {
        $this->authorize('suppliers.manage');

        $supplier->load(['purchases' => fn ($q) => $q->latest()->limit(15)]);

        return response()->json([
            'status' => 'success',
            'data' => $supplier,
        ]);
    }

    /**
     * Mettre à jour les informations d'un fournisseur.
     */
    public function update(StoreSupplierRequest $request, Supplier $supplier): JsonResponse
    {
        $supplier->update($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Fournisseur mis à jour avec succès.',
            'data' => $supplier,
        ]);
    }
}
