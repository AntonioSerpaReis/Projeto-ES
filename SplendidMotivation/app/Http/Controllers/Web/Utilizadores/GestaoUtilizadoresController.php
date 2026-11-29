<?php

namespace App\Http\Controllers\Web\Utilizadores;

use App\Http\Controllers\Controller;
use App\Http\Requests\Utilizadores\ListUsersRequest;
use App\Http\Resources\Utilizadores\UserResource;
use App\Services\Utilizadores\UserAdminService;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin · Gestão de utilizadores (ecrã 24, Figma 47:1859). Dados reais do UserAdminService;
 * editar e remover vão pela API (PUT/DELETE /api/v1/utilizadores/{id}).
 */
class GestaoUtilizadoresController extends Controller
{
    public function __invoke(ListUsersRequest $request, UserAdminService $users): Response
    {
        $filters = ['include_deleted' => true] + $request->validated();
        $page = $users->list($filters);

        return Inertia::render('Admin/Utilizadores', [
            'users' => [
                'items' => UserResource::collection($page->items())->resolve($request),
                'total' => $page->total(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
            'counts' => $users->roleCounts(),
            'filters' => [
                'role' => $filters['role'] ?? null,
                'search' => $filters['search'] ?? '',
            ],
        ]);
    }
}
