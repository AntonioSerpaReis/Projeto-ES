<?php

namespace App\Listeners\Utilizadores;

use Auth0\Laravel\Events\LoginAttempting;

/**
 * O botão "Criar conta" abre /login?screen_hint=signup: o Universal Login abre no ecrã de registo.
 */
class AddSignupHintToLogin
{
    public function handle(LoginAttempting $event): void
    {
        if (request()->query('screen_hint') === 'signup') {
            $event->parameters['screen_hint'] = 'signup';
        }
    }
}
