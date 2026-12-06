<?php

namespace App\Integrations\Sms;

use App\Contracts\SmsSender;
use Illuminate\Support\Facades\Log;

/**
 * SMS em desenvolvimento (SMS_DRIVER=log): não envia nada, só regista no log o número
 * (com os últimos 3 dígitos à vista) e o texto.
 */
class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        Log::info('SMS (não enviado: SMS_DRIVER=log)', [
            'to' => str_repeat('*', max(0, strlen($phone) - 3)).substr($phone, -3),
            'message' => $message,
        ]);
    }
}
