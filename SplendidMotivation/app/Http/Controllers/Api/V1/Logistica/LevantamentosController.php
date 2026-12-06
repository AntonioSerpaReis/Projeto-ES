<?php

namespace App\Http\Controllers\Api\V1\Logistica;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\RegistarLevantamentoRequest;
use App\Http\Resources\Logistica\RentalResource;
use App\Services\Logistica\LevantamentoService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

/** POST /api/v1/reservas/{id}/levantamento (logisticaopenapi_2.yaml): levantamento no armazém. */
class LevantamentosController extends Controller
{
    public function __construct(private readonly LevantamentoService $levantamentos) {}

    public function store(RegistarLevantamentoRequest $request, int $id): JsonResponse
    {
        try {
            $rental = $this->levantamentos->register($request->user(), $id, $request->validated());
        } catch (ModelNotFoundException) {
            return response()->json(['message' => __('Reserva não encontrada.')], 404);
        }

        return response()->json([
            'message' => __('Levantamento registado com sucesso.'),
            'rental' => new RentalResource($rental),
        ]);
    }
}
