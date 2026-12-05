<?php

namespace Tests\Fakes;

use App\Contracts\RouteProvider;
use App\Exceptions\Logistica\MapasUnavailableException;

/**
 * Fornecedor de rotas falso: cada troço mede 1 km por cada 0,01° de distância (em linha reta) e
 * a "otimização" ordena as paragens da mais próxima para a mais afastada do ponto de partida.
 */
class FakeRouteProvider implements RouteProvider
{
    public bool $fail = false;

    public int $optimizeCalls = 0;

    public function route(array $from, array $to): array
    {
        $leg = $this->routeVia([$from, $to]);

        return ['distance_m' => $leg['distance_m'], 'duration_s' => $leg['duration_s'], 'geometry' => $leg['geometry'], 'steps' => $leg['legs'][0]['steps']];
    }

    public function routeVia(array $points): array
    {
        $this->guard();
        $points = array_values($points);
        $legs = [];
        for ($i = 1; $i < count($points); $i++) {
            $m = self::meters($points[$i - 1], $points[$i]);
            $legs[] = ['distance_m' => $m, 'duration_s' => $m / 10, 'steps' => [
                ['instruction' => 'Siga em frente', 'distance_m' => $m],
                ['instruction' => 'Chegou ao destino', 'distance_m' => 0.0],
            ]];
        }

        return [
            'distance_m' => array_sum(array_column($legs, 'distance_m')),
            'duration_s' => array_sum(array_column($legs, 'duration_s')),
            'geometry' => $points,
            'legs' => $legs,
        ];
    }

    public function optimize(array $start, array $stops): array
    {
        $this->guard();
        $this->optimizeCalls++;
        uasort($stops, fn ($a, $b) => self::meters($start, $a) <=> self::meters($start, $b));

        return ['order' => array_keys($stops), 'duration_s' => 0.0];
    }

    private static function meters(array $a, array $b): float
    {
        return round(hypot($a[0] - $b[0], $a[1] - $b[1]) * 100_000, 1);
    }

    private function guard(): void
    {
        if ($this->fail) {
            throw new MapasUnavailableException('OpenRouteService: HTTP 503.');
        }
    }
}
