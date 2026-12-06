<?php

namespace Tests\Unit\Eventos;

use App\Support\Eventos\TopicMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Routing keys de uma exchange topic: `*` = uma palavra, `#` = zero ou mais.
 */
class TopicMatcherTest extends TestCase
{
    /** @return array<string, array{string, string, bool}> */
    public static function cases(): array
    {
        return [
            'igual' => ['reservation.confirmed', 'reservation.confirmed', true],
            'asterisco' => ['reservation.*', 'reservation.confirmed', true],
            'asterisco outro domínio' => ['reservation.*', 'payment.confirmed', false],
            'asterisco não apanha duas palavras' => ['reservation.*', 'reservation.item.added', false],
            'asterisco exige uma palavra' => ['reservation.*', 'reservation', false],
            'cardinal zero palavras' => ['reservation.#', 'reservation', true],
            'cardinal várias palavras' => ['reservation.#', 'reservation.item.added', true],
            'cardinal sozinho' => ['#', 'schedule.reservation_ending', true],
            'cardinal no meio' => ['schedule.#.ending', 'schedule.reservation.ending', true],
        ];
    }

    #[DataProvider('cases')]
    public function test_matches(string $binding, string $key, bool $expected): void
    {
        $this->assertSame($expected, TopicMatcher::matches($binding, $key));
    }

    public function test_matches_any(): void
    {
        $this->assertTrue(TopicMatcher::matchesAny(['payment.*', 'schedule.*'], 'schedule.reservation_starting'));
        $this->assertFalse(TopicMatcher::matchesAny(['payment.*', 'schedule.*'], 'user.registered'));
    }
}
