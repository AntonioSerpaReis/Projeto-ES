<?php

namespace App\Http\Controllers\Api\V1\Equipamentos;

use App\Exceptions\Equipamentos\CategoryHasEquipmentException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Equipamentos\StoreCategoryRequest;
use App\Http\Requests\Equipamentos\UpdateCategoryRequest;
use App\Http\Resources\Equipamentos\CategoryResource;
use App\Models\Category;
use App\Models\User;
use App\Services\Equipamentos\CategoriaService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * GET/POST /api/v1/categorias e PUT/DELETE /api/v1/categorias/{id} (equipamentosopenapi_1.yaml).
 * Leitura pública (o Admin vê também as ocultas); escrita só para Admin.
 */
class CategoriaController extends Controller
{
    public function __construct(private readonly CategoriaService $categorias) {}

    public function index(Request $request): JsonResponse
    {
        $user = Auth::guard('web')->user() ?? Auth::guard('api')->user();
        $isAdmin = $user instanceof User && $user->role === 'admin';

        return response()->json(CategoryResource::collection($this->categorias->list($isAdmin))->resolve($request));
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        return (new CategoryResource($this->categorias->create($request->validated())))
            ->response()->setStatusCode(201);
    }

    public function update(UpdateCategoryRequest $request, int $id): CategoryResource
    {
        return new CategoryResource($this->categorias->update($this->orNotFound($id), $request->validated()));
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->categorias->delete($this->orNotFound($id));
        } catch (CategoryHasEquipmentException) {
            return response()->json([
                'message' => __('A categoria tem equipamentos associados. Move-os para outra categoria antes de a eliminar.'),
            ], 409);
        }

        return response()->json(['message' => __('Categoria eliminada com sucesso.')]);
    }

    private function orNotFound(int $id): Category
    {
        $category = $this->categorias->find($id);
        if ($category === null) {
            throw new HttpResponseException(response()->json(['message' => __('Categoria não encontrada.')], 404));
        }

        return $category;
    }
}
