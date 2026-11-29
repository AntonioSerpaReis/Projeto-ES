<?php

namespace App\Http\Controllers\Api\V1\Utilizadores;

use App\Http\Controllers\Controller;
use App\Http\Requests\Utilizadores\AdminUpdateUserRequest;
use App\Http\Requests\Utilizadores\ListUsersRequest;
use App\Http\Resources\Utilizadores\UserResource;
use App\Models\User;
use App\Services\Utilizadores\UserAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET/PUT/DELETE /api/v1/utilizadores (Admin) — utilizadoresopenapi_1.yaml.
 */
class UtilizadoresController extends Controller
{
    public function __construct(private readonly UserAdminService $users) {}

    public function index(ListUsersRequest $request): JsonResponse
    {
        $page = $this->users->list($request->validated());

        return response()->json([
            'total' => $page->total(),
            'current_page' => $page->currentPage(),
            'items' => UserResource::collection($page->items())->resolve($request),
        ]);
    }

    public function show(User $user): UserResource
    {
        abort_if($user->anonymized_at !== null, 404); // removido pelo Admin: já não existe

        return new UserResource($user);
    }

    public function update(AdminUpdateUserRequest $request, User $user): JsonResponse
    {
        abort_if($user->anonymized_at !== null, 404);

        $user = $this->users->update($request->user(), $user, $request->validated());

        return response()->json([
            'message' => __('Utilizador atualizado com sucesso.'),
            'user' => new UserResource($user),
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        abort_if($user->anonymized_at !== null, 404);

        $anonymized = $this->users->remove($request->user(), $user);

        return response()->json([
            'message' => __('Utilizador removido com sucesso.'),
            'anonymized' => $anonymized,
        ]);
    }
}
