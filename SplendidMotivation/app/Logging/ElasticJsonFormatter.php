<?php

namespace App\Logging;

use DateTimeZone;
use Monolog\Formatter\JsonFormatter;
use Monolog\LogRecord;

class ElasticJsonFormatter extends JsonFormatter
{
    public function format(LogRecord $record): string
    {
        $payload = array_merge([
            '@timestamp' => $record->datetime
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s.v\Z'),
            'service' => 'splendid-motivation',
            'level' => strtolower($record->level->name),
            'msg' => $record->message,
        ], $record->context);

        return $this->toJson($this->normalize($payload), true) . "\n";
    }
}