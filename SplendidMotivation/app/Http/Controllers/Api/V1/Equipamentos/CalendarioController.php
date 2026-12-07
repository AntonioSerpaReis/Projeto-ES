<?php

namespace App\Http\Controllers\Api\V1\Equipamentos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Equipamentos\CalendarioRequest;
use App\Services\Equipamentos\CalendarioService;
use App\Services\Equipamentos\CatalogoService;
use Illuminate\Http\JsonResponse;

/**
 * GET /admin/equipamentos/{id}/calendario (equipamentosopenapi_1.yaml): ocupação dia a dia e eventos.
 */
class CalendarioController extends Controller
{
    public function __construct(
        private readonly CalendarioService $calendario,
        private readonly CatalogoService $catalogo,
    ) {}

    public function __invoke(CalendarioRequest $request, int $id): JsonResponse
    {
        $equipment = $this->catalogo->find($id);
        abort_if($equipment === null, 404, __('Equipamento não encontrado.'));

        return response()->json($this->calendario->forEquipment($equipment, $request->validated('from'), $request->validated('to')));
    }
}
