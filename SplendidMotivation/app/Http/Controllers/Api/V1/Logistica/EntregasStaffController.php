<?php

namespace App\Http\Controllers\Api\V1\Logistica;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\PainelEntregasRequest;
use App\Services\Logistica\EntregasStaffService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Painel de entregas do Staff (logisticaopenapi_2.yaml: GET /staff/entregas e /staff/entregas/{id}).
 * As paragens vêm pela ordem do caminho mais curto a partir do armazém.
 */
class EntregasStaffController extends Controller
{
    public function __construct(private readonly EntregasStaffService $entregas) {}

    public function index(PainelEntregasRequest $request): JsonResponse
    {
        return response()->json($this->entregas->dayPlan($request->user(), $request->day(), $request->boolean('refresh')));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            return response()->json($this->entregas->detail($request->user(), $id));
        } catch (ModelNotFoundException) {
            return response()->json(['message' => __('Entrega não encontrada.')], 404);
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }
    }
}
