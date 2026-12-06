<?php

namespace App\Contracts;

use App\Support\Eventos\DomainEvent;

/**
 * Consumidor de eventos de domínio (ex.: "Alertar Utilizador"). Recebe cada evento uma só vez:
 * o job ProcessarEvento guarda o `id` em `processed_events` na mesma transação.
 */
interface EventHandler
{
    public function consume(DomainEvent $event): void;
}
