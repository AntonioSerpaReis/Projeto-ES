<?php

namespace App\Http\Controllers\Api\V1\Relatorios;

use App\Http\Controllers\Controller;
use App\Http\Requests\Relatorios\RelatorioRequest;
use App\Services\Relatorios\DashboardService;
use Illuminate\Http\JsonResponse;

/** GET /api/v1/dashboard (relatoriosopenapi_1.yaml): atividade do site no período. */
class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboard) {}

    public function __invoke(RelatorioRequest $request): JsonResponse
    {
        return response()->json($this->dashboard->build($request->periodo('6_months'), $request->equipmentId()));
    }
}
