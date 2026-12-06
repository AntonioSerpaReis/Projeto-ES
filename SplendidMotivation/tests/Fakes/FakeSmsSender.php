<?php

namespace Tests\Fakes;

use App\Contracts\SmsSender;
use RuntimeException;

/**
 * SMS falso: guarda as mensagens em memória. Com `$fail = true` simula o SNS em baixo.
 */
class FakeSmsSender implements SmsSender
{
    /** @var array<int, array{phone: string, message: string}> */
    public array $sent = [];

    public bool $fail = false;

    public function send(string $phone, string $message): void
    {
        if ($this->fail) {
            throw new RuntimeException('SNS indisponível');
        }

        $this->sent[] = ['phone' => $phone, 'message' => $message];
    }
}
