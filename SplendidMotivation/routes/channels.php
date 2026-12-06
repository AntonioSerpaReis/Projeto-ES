<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
| Canais privados do WebSocket (Laravel Reverb). Autorização em POST /broadcasting/auth, com a
| sessão do Auth0: cada utilizador só ouve o seu canal (notificações novas e estado das reservas).
*/

Broadcast::channel('App.Models.User.{id}', function (User $user, int $id) {
    return (int) $user->id === $id;
});
