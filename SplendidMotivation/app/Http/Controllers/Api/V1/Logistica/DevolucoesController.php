<?php

namespace App\Http\Controllers\Api\V1\Logistica;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\RegistarDevolucaoRequest;
use App\Http\Resources\Logistica\DevolutionResource;
use App\Services\Logistica\DevolucaoService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/reservas/{id}/devolucao (logisticaopenapi_2.yaml): devolução, avarias e manutenção.
 * O acerto da caução segue pela Pagamentos API (evento `reservation.completed`).
 */
class DevolucoesController extends Controller
{
    public function __construct(private readonly DevolucaoService $devolucoes) {}

    public function store(RegistarDevolucaoRequest $request, int $id): JsonResponse
    {
        $data = $request->validated();

        // Fotografias da avaria (multipart): `items[n][damage_photos][]`.
        foreach (array_keys($data['items']) as $i) {
            $data['items'][$i]['damage_photos'] = $request->file("items.{$i}.damage_photos", []);
        }

        try {
            $devolution = $this->devolucoes->register($request->user(), $id, $data);
        } catch (ModelNotFoundException) {
            return response()->json(['message' => __('Reserva ou aluguer não encontrado.')], 404);
        }

        return response()->json([
            'message' => __('Devolução registada com sucesso.'),
            'devolution' => new DevolutionResource($devolution),
        ]);
    }
}
