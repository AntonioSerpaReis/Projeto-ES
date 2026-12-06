<?php

namespace App\Contracts;

/**
 * Envio de SMS (lembretes das reservas). Implementações: SnsSmsSender (Amazon SNS) e LogSmsSender (local).
 */
interface SmsSender
{
    /**
     * @param  string  $phone  número em formato E.164 (ex.: +351912345678)
     *
     * @throws \RuntimeException o fornecedor recusou ou não respondeu
     */
    public function send(string $phone, string $message): void;
}
