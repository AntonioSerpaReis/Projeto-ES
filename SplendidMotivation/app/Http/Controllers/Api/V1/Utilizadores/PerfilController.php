<?php

namespace App\Http\Controllers\Api\V1\Utilizadores;

use App\Http\Controllers\Controller;
use App\Http\Requests\Utilizadores\UpdatePerfilRequest;
use App\Http\Resources\Utilizadores\UserResource;
use App\Services\Utilizadores\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET/PUT /api/v1/perfil (utilizadoresopenapi_1.yaml).
 */
class PerfilController extends Controller
{
    public function __construct(private readonly ProfileService $profiles) {}

    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function update(UpdatePerfilRequest $request): JsonResponse
    {
        $user = $this->profiles->update($request->user(), $request->validated());

        return response()->json([
            'message' => __('Perfil atualizado com sucesso.'),
            'user' => new UserResource($user),
        ]);
    }
}
