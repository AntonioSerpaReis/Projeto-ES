<?php

namespace App\Services\Notificacoes;

use App\Models\Notification;
use App\Models\User;

/**
 * Limpeza das notificações de um utilizador removido pelo Admin (dados pessoais, não são histórico).
 */
class NotificationCleanupService
{
    public function deleteForUser(User $user): void
    {
        Notification::query()->where('users_id', $user->id)->delete();
    }
}
