<?php

namespace App\Http\Controllers\Api\V1\Logistica;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\CalcularRotaEntregasRequest;
use App\Services\Logistica\RotaEntregaService;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class RotaEntregasController extends Controller
{
    public function __construct(
        private readonly RotaEntregaService $rotaService
    ) {}

    public function __invoke(CalcularRotaEntregasRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $resultado = $this->rotaService->calcularRota(
                deliveryIds: $validated['delivery_ids'],
                origin: $validated['origin'] ?? null,
                profile: $validated['profile'] ?? 'driving-car',
            );

            return response()->json([
                'data' => $resultado,
            ]);
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
