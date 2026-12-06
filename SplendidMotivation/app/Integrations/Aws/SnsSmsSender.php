<?php

namespace App\Integrations\Aws;

use App\Contracts\SmsSender;
use Aws\Exception\AwsException;
use Aws\Sns\SnsClient;
use RuntimeException;

/**
 * SMS pelo Amazon SNS (publish direto para o número, tipo Transactional: entregue mesmo fora de horas
 * e com prioridade). Enquanto a conta SNS estiver em sandbox, só chega a números verificados.
 */
class SnsSmsSender implements SmsSender
{
    public function __construct(
        private readonly SnsClient $client,
        private readonly ?string $senderId = null,
    ) {}

    public function send(string $phone, string $message): void
    {
        $attributes = [
            'AWS.SNS.SMS.SMSType' => ['DataType' => 'String', 'StringValue' => 'Transactional'],
        ];

        if ($this->senderId !== null && $this->senderId !== '') {
            $attributes['AWS.SNS.SMS.SenderID'] = ['DataType' => 'String', 'StringValue' => $this->senderId];
        }

        try {
            $this->client->publish([
                'PhoneNumber' => $phone,
                'Message' => $message,
                'MessageAttributes' => $attributes,
            ]);
        } catch (AwsException $e) {
            throw new RuntimeException('O Amazon SNS não enviou o SMS: '.($e->getAwsErrorMessage() ?: $e->getMessage()), previous: $e);
        }
    }
}
