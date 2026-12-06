<?php

namespace App\Http\Controllers\Api\V1\Logistica;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\AgendarManutencaoRequest;
use App\Http\Requests\Logistica\ConcluirManutencaoRequest;
use App\Http\Requests\Logistica\ListarManutencoesRequest;
use App\Http\Resources\Logistica\MaintenanceResource;
use App\Services\Equipamentos\ManutencaoService;
use App\Services\Logistica\DevolucaoService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

/** /api/v1/manutencoes (logisticaopenapi_2.yaml): listar, agendar e concluir manutenções. */
class ManutencoesController extends Controller
{
    public function __construct(
        private readonly ManutencaoService $manutencoes,
        private readonly DevolucaoService $devolucoes,
    ) {}

    public function index(ListarManutencoesRequest $request): JsonResponse
    {
        $metrics = $this->manutencoes->metrics($this->devolucoes->damagedItemIds());

        return response()->json([
            'metrics' => [
                'under_maintenance' => $metrics['under_maintenance'],
                'scheduled' => $metrics['scheduled'],
                'unresolved_breakdowns' => $metrics['unresolved_breakdowns'],
                'cost_this_month' => $metrics['cost_this_month'],
            ],
            'maintenance_list' => MaintenanceResource::collection($this->manutencoes->list($request->filters())),
        ]);
    }

    public function store(AgendarManutencaoRequest $request): JsonResponse
    {
        $maintenance = $this->manutencoes->schedule($request->user(), $request->validated());

        return response()->json([
            'message' => __('Manutenção agendada com sucesso.'),
            'maintenance' => new MaintenanceResource($maintenance),
        ], 201);
    }

    public function concluir(ConcluirManutencaoRequest $request, int $id): JsonResponse
    {
        try {
            $cost = $request->validated('cost');
            $maintenance = $this->manutencoes->complete($request->user(), $id, $request->validated('completed_at'), $cost !== null ? (float) $cost : null);
        } catch (ModelNotFoundException) {
            return response()->json(['message' => __('Registo de manutenção não encontrado.')], 404);
        }

        return response()->json([
            'message' => __('Manutenção concluída com sucesso. Equipamento disponível.'),
            'maintenance' => new MaintenanceResource($maintenance),
        ]);
    }
}
