<?php

namespace App\Events\Utilizadores;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Conta criada no primeiro login pelo Auth0.
 * Na Fase 6 passa a ser publicado no RabbitMQ como `user.registered`.
 */
class UserRegistered
{
    use Dispatchable, SerializesModels;

    public function __construct(public User $user) {}
}
