<?php

namespace App\Http\Controllers\Api\V1\Equipamentos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Equipamentos\ListCatalogoRequest;
use App\Http\Requests\Equipamentos\ShowCatalogoRequest;
use App\Http\Requests\Equipamentos\StoreEquipmentRequest;
use App\Http\Requests\Equipamentos\UpdateEquipmentRequest;
use App\Http\Resources\Equipamentos\EquipmentResource;
use App\Models\Equipment;
use App\Services\Equipamentos\CatalogoService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;

/**
 * GET/POST /api/v1/catalogo e GET/PUT/DELETE /api/v1/catalogo/{id} (equipamentosopenapi_1.yaml).
 * Leitura pública; escrita só para Admin (role:admin nas rotas).
 */
class CatalogoController extends Controller
{
    public function __construct(private readonly CatalogoService $catalogo) {}

    public function index(ListCatalogoRequest $request): JsonResponse
    {
        $page = $this->catalogo->list($request->validated());

        return response()->json([
            'total_found' => $page->total(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'items' => EquipmentResource::collection($page->items())->resolve($request),
        ]);
    }

    public function show(ShowCatalogoRequest $request, int $id): EquipmentResource
    {
        $equipment = $this->catalogo->findPublic($id, $request->validated('start_date'), $request->validated('end_date'));

        return new EquipmentResource($this->orNotFound($equipment));
    }

    public function store(StoreEquipmentRequest $request): JsonResponse
    {
        $equipment = $this->catalogo->create($request->validated());

        return (new EquipmentResource($equipment))->response()->setStatusCode(201);
    }

    public function update(UpdateEquipmentRequest $request, int $id): EquipmentResource
    {
        $equipment = $this->orNotFound($this->catalogo->find($id));

        return new EquipmentResource($this->catalogo->update($equipment, $request->validated()));
    }

    public function destroy(int $id): JsonResponse
    {
        $this->catalogo->deactivate($this->orNotFound($this->catalogo->find($id)));

        return response()->json(['message' => __('Equipamento desativado com sucesso.')]);
    }

    /** 404 com a mensagem do contrato (o handler genérico da API trocaria por "Não encontrado."). */
    private function orNotFound(?Equipment $equipment): Equipment
    {
        if ($equipment === null) {
            throw new HttpResponseException(response()->json(['message' => __('Equipamento não encontrado.')], 404));
        }

        return $equipment;
    }
}
