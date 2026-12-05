<?php

namespace App\Http\Controllers\Api\V1\Logistica;

use App\Exceptions\Logistica\MapasUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\CalcularRotaRequest;
use App\Http\Requests\Logistica\PesquisarMoradaRequest;
use App\Services\Logistica\MapasService;
use Illuminate\Http\JsonResponse;

/**
 * Moradas e rota de entrega (logisticaopenapi_2.yaml: /mapas/*). O browser nunca fala com o
 * Nominatim nem com o OpenRouteService: a chave fica no servidor. Se o serviço de mapas falhar,
 * responde 503 e o checkout continua (a entrega não depende do mapa).
 */
class MapasController extends Controller
{
    public function __construct(private readonly MapasService $mapas) {}

    public function moradas(PesquisarMoradaRequest $request): JsonResponse
    {
        try {
            return response()->json(['results' => $this->mapas->searchAddresses($request->validated('q'))]);
        } catch (MapasUnavailableException $e) {
            return $this->unavailable($e, __('A pesquisa de moradas está indisponível neste momento. Tenta dentro de momentos.'));
        }
    }

    public function rota(CalcularRotaRequest $request): JsonResponse
    {
        try {
            return response()->json($this->mapas->routeFromWarehouse(
                (float) $request->validated('latitude'),
                (float) $request->validated('longitude'),
            ));
        } catch (MapasUnavailableException $e) {
            return $this->unavailable($e, __('Não foi possível calcular a rota agora. A entrega continua disponível.'));
        }
    }

    private function unavailable(MapasUnavailableException $e, string $message): JsonResponse
    {
        report($e);

        return response()->json(['message' => $message], 503);
    }
}
