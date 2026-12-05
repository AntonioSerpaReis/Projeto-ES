<?php

namespace App\Http\Controllers\Api\V1\Logistica;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\PainelEntregasRequest;
use App\Services\Logistica\EntregasStaffService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Painel de entregas do Staff (logisticaopenapi_2.yaml: GET /staff/entregas e /staff/entregas/{id}).
 * Ordem das paragens em `?order=`: hora (por omissão), otimizada (mais curto respeitando horários) ou distancia.
 */
class EntregasStaffController extends Controller
{
    public function __construct(private readonly EntregasStaffService $entregas) {}

    public function index(PainelEntregasRequest $request): JsonResponse
    {
        return response()->json($this->entregas->dayPlan($request->user(), $request->day(), $request->order(), $request->boolean('refresh')));
    }

    public function show(PainelEntregasRequest $request, int $id): JsonResponse
    {
        try {
            return response()->json($this->entregas->detail($request->user(), $id, $request->order()));
        } catch (ModelNotFoundException) {
            return response()->json(['message' => __('Entrega não encontrada.')], 404);
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }
    }
}
