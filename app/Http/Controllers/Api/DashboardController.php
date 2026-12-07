<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        protected DashboardService $dashboardService
    ) {}

    /**
     * Retourner toutes les statistiques KPI du propriétaire
     * (générales, annuelles, mensuelles, hebdomadaires et journalières).
     */
    public function index(Request $request): JsonResponse
    {
        $storeId = $request->filled('store_id') ? $request->integer('store_id') : null;
        $period = (string) $request->input('period', 'day');

        $data = $this->dashboardService->getDashboardData(
            user: $request->user(),
            storeId: $storeId,
            period: $period
        );

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }
}
