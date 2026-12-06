<?php

namespace Tests\Unit\Notificacoes;

use App\Integrations\Aws\SnsSmsSender;
use Aws\Command;
use Aws\CommandInterface;
use Aws\Exception\AwsException;
use Aws\MockHandler;
use Aws\Result;
use Aws\Sns\SnsClient;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * SMS pelo Amazon SNS (sem rede: MockHandler do SDK da AWS).
 */
class SnsSmsSenderTest extends TestCase
{
    private function client(MockHandler $mock): SnsClient
    {
        return new SnsClient([
            'version' => '2010-03-31',
            'region' => 'eu-west-1',
            'credentials' => ['key' => 'test', 'secret' => 'test'],
            'handler' => $mock,
        ]);
    }

    public function test_publishes_a_transactional_sms_with_sender_id(): void
    {
        $sent = null;
        $mock = new MockHandler;
        $mock->append(function (CommandInterface $command) use (&$sent) {
            $sent = $command;

            return new Result(['MessageId' => 'abc']);
        });

        (new SnsSmsSender($this->client($mock), 'Splendid'))->send('+351912345678', 'Ola');

        $this->assertSame('Publish', $sent->getName());
        $this->assertSame('+351912345678', $sent['PhoneNumber']);
        $this->assertSame('Ola', $sent['Message']);
        $this->assertSame('Transactional', $sent['MessageAttributes']['AWS.SNS.SMS.SMSType']['StringValue']);
        $this->assertSame('Splendid', $sent['MessageAttributes']['AWS.SNS.SMS.SenderID']['StringValue']);
    }

    public function test_errors_become_runtime_exceptions(): void
    {
        $mock = new MockHandler;
        $mock->append(fn (CommandInterface $c) => new AwsException('Phone number is opted out', new Command('Publish')));

        $this->expectException(RuntimeException::class);

        (new SnsSmsSender($this->client($mock)))->send('+351912345678', 'Ola');
    }
}
