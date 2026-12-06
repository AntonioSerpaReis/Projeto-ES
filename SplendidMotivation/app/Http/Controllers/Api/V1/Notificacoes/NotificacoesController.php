<?php

namespace App\Http\Controllers\Api\V1\Notificacoes;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notificacoes\ListNotificacoesRequest;
use App\Http\Resources\Notificacoes\NotificationResource;
use App\Models\Notification;
use App\Services\Notificacoes\NotificacaoService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Notificações do utilizador autenticado (auth_notificacoesopenapi_1.yaml), para clientes e Staff.
 */
class NotificacoesController extends Controller
{
    public function __construct(private readonly NotificacaoService $notificacoes) {}

    public function index(ListNotificacoesRequest $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'unread_count' => $this->notificacoes->unreadCount($user),
            'items' => NotificationResource::collection($this->notificacoes->listFor($user, $request->filters())),
        ]);
    }

    public function markRead(Request $request, int $id): NotificationResource
    {
        return new NotificationResource($this->notificacoes->markRead($this->ownedOrFail($request, $id)));
    }

    public function markAllRead(Request $request): JsonResponse
    {
        return response()->json([
            'message' => __('Todas as notificações foram marcadas como lidas.'),
            'updated_count' => $this->notificacoes->markAllRead($request->user()),
        ]);
    }

    private function ownedOrFail(Request $request, int $id): Notification
    {
        $notification = $this->notificacoes->find($id);

        if ($notification === null) {
            throw new HttpResponseException(response()->json(['message' => __('Notificação não encontrada.')], 404));
        }

        if ((int) $notification->users_id !== (int) $request->user()->id) {
            throw new HttpResponseException(response()->json([
                'message' => __('Não tem permissão para aceder a esta notificação.'),
            ], 403));
        }

        return $notification;
    }
}
