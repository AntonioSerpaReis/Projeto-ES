<?php

namespace App\Http\Controllers\Api\V1\Logistica;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\PainelEntregasRequest;
use App\Http\Requests\Logistica\ReportarProblemaRequest;
use App\Services\Logistica\EntregasStaffService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Painel de entregas do Staff (logisticaopenapi_2.yaml: GET /staff/entregas e /staff/entregas/{id}).
 * Ordem das paragens em `?order=`: hora (por omissão), otimizada (mais curto respeitando horários) ou distancia.
 */
class EntregasStaffController extends Controller
{
    public function __construct(private readonly EntregasStaffService $entregas) {}

    /** O Staff vê o seu painel; o Admin, só para consulta, o do colaborador em `staff_id` (por omissão, o primeiro com paragens). */
    public function index(PainelEntregasRequest $request): JsonResponse
    {
        try {
            $collaborator = $this->entregas->collaboratorFor($request->user(), $request->collaboratorId(), $request->day());
        } catch (ModelNotFoundException) {
            return response()->json(['message' => __('Colaborador não encontrado.')], 404);
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json($this->entregas->dayPlan($collaborator['id'] ?? null, $request->day(), $request->order(), $request->boolean('refresh'), $request->type()) + [
            'read_only' => EntregasStaffService::isReadOnly($request->user()),
        ]);
    }

    public function inicio(Request $request, int $id): JsonResponse
    {
        return $this->guarded(function () use ($request, $id) {
            $delivery = $this->entregas->start($request->user(), $id);

            return response()->json([
                'message' => $delivery->type === 'collection' ? __('Recolha iniciada.') : __('Entrega iniciada.'),
                'delivery' => $delivery->only(['id', 'reservations_id', 'staff_id', 'type', 'is_delivered', 'address', 'postal_code', 'city', 'latitude', 'longitude', 'scheduled_at', 'started_at', 'completed_at', 'notes']),
            ]);
        });
    }

    public function concluido(Request $request, int $id): JsonResponse
    {
        return $this->guarded(function () use ($request, $id) {
            $delivery = $this->entregas->complete($request->user(), $id);

            return response()->json([
                'message' => $delivery->type === 'collection' ? __('Recolha concluída.') : __('Entrega concluída.'),
                'delivery' => $delivery->only(['id', 'reservations_id', 'staff_id', 'type', 'is_delivered', 'address', 'postal_code', 'city', 'latitude', 'longitude', 'scheduled_at', 'started_at', 'completed_at', 'notes']),
            ]);
        });
    }

    public function problema(ReportarProblemaRequest $request, int $id): JsonResponse
    {
        return $this->guarded(function () use ($request, $id) {
            $this->entregas->reportProblem($request->user(), $id, $request->validated('issue_description'));

            return response()->json(['message' => __('Problema registado. O administrador vai ser avisado.')]);
        });
    }

    /** 404 se a paragem não existir, 403 se for de outro colaborador ou se quem pede for o Admin (só consulta). */
    private function guarded(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (ModelNotFoundException) {
            return response()->json(['message' => __('Entrega não encontrada.')], 404);
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }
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
