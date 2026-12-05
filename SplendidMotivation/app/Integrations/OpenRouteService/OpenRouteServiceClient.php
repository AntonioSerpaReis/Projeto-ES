<?php

namespace App\Integrations\OpenRouteService;

use App\Contracts\RouteProvider;
use App\Exceptions\Logistica\MapasUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * OpenRouteService (HeiGIT). Desde 2026-11 os endpoints estão em api.heigit.org:
 * rotas em /openrouteservice/v2/directions e ordem das entregas em /vroom/v0.
 * A API usa [longitude, latitude]; para o resto da aplicação os pontos são [latitude, longitude].
 */
class OpenRouteServiceClient implements RouteProvider
{
    /** Pontos máximos da linha devolvida ao browser (rotas longas são simplificadas). */
    private const MAX_GEOMETRY_POINTS = 500;

    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $baseUrl,
        private readonly string $optimizationUrl,
        private readonly string $profile,
        private readonly int $timeout,
    ) {}

    public function route(array $from, array $to): array
    {
        $route = $this->routeVia([$from, $to]);

        return [
            'distance_m' => $route['distance_m'],
            'duration_s' => $route['duration_s'],
            'geometry' => $route['geometry'],
            'steps' => $route['legs'][0]['steps'] ?? [],
        ];
    }

    public function routeVia(array $points): array
    {
        if (count($points) < 2) {
            throw new MapasUnavailableException('OpenRouteService: são precisos pelo menos 2 pontos.');
        }

        $response = $this->post(rtrim($this->baseUrl, '/')."/v2/directions/{$this->profile}/geojson", [
            'coordinates' => array_map(fn (array $p) => [$p[1], $p[0]], array_values($points)),
            'language' => 'pt',
            'instructions' => true,
        ]);

        $feature = $response->json('features.0');
        if ($feature === null) {
            throw new MapasUnavailableException('OpenRouteService: resposta sem rota.');
        }

        $line = array_map(fn (array $p) => [(float) $p[1], (float) $p[0]], $feature['geometry']['coordinates'] ?? []);

        // Um "segment" por troço entre pontos consecutivos.
        $legs = array_map(fn (array $segment) => [
            'distance_m' => (float) ($segment['distance'] ?? 0),
            'duration_s' => (float) ($segment['duration'] ?? 0),
            'steps' => array_map(fn (array $step) => [
                'instruction' => (string) $step['instruction'],
                'distance_m' => (float) $step['distance'],
            ], $segment['steps'] ?? []),
        ], $feature['properties']['segments'] ?? []);

        return [
            'distance_m' => (float) ($feature['properties']['summary']['distance'] ?? 0),
            'duration_s' => (float) ($feature['properties']['summary']['duration'] ?? 0),
            'geometry' => self::simplify($line),
            'legs' => $legs,
        ];
    }

    public function optimize(array $start, array $stops, array $windows = [], int $serviceSeconds = 0): array
    {
        $ids = array_keys($stops);
        $jobs = [];
        foreach ($ids as $i => $id) {
            $job = ['id' => $i + 1, 'location' => [$stops[$id][1], $stops[$id][0]], 'service' => $serviceSeconds];
            if (isset($windows[$id])) {
                $job['time_windows'] = [[(int) $windows[$id][0], (int) $windows[$id][1]]];
            }
            $jobs[] = $job;
        }

        $vehicle = [
            'id' => 1,
            'profile' => $this->profile,
            'start' => [$start[1], $start[0]],
            'end' => [$start[1], $start[0]],
        ];
        if ($windows !== []) {
            // A carrinha pode sair até 3 h antes da primeira janela e voltar até 6 h depois da última.
            $vehicle['time_window'] = [min(array_column($windows, 0)) - 3 * 3600, max(array_column($windows, 1)) + 6 * 3600];
        }

        $response = $this->post($this->optimizationUrl, ['jobs' => $jobs, 'vehicles' => [$vehicle]]);

        $order = [];
        foreach ($response->json('routes.0.steps') ?? [] as $step) {
            if (($step['type'] ?? null) === 'job') {
                $order[] = $ids[$step['id'] - 1];
            }
        }
        $unassigned = array_map(fn (array $u) => $ids[$u['id'] - 1], $response->json('unassigned') ?? []);

        if ($order === [] && $unassigned === []) {
            throw new MapasUnavailableException('OpenRouteService: sem solução para as paragens.');
        }

        return ['order' => $order, 'unassigned' => $unassigned, 'duration_s' => (float) ($response->json('routes.0.duration') ?? 0)];
    }

    /**
     * @param  array<string, mixed>  $body
     *
     * @throws MapasUnavailableException
     */
    private function post(string $url, array $body): Response
    {
        if (blank($this->apiKey)) {
            throw new MapasUnavailableException('Falta OPENROUTESERVICE_API_KEY no .env.');
        }

        try {
            // As rotas vêm em GeoJSON (application/geo+json); pedir só application/json dá 406.
            $response = Http::withHeaders([
                'Authorization' => (string) $this->apiKey,
                'Accept' => 'application/json, application/geo+json',
            ])
                ->asJson()
                ->timeout($this->timeout)
                ->post($url, $body);
        } catch (ConnectionException $e) {
            throw new MapasUnavailableException('OpenRouteService: sem ligação.', 0, $e);
        }

        if ($response->failed()) {
            throw new MapasUnavailableException(sprintf(
                'OpenRouteService: HTTP %d (%s).',
                $response->status(),
                is_string($response->json('error')) ? $response->json('error') : ($response->json('error.message') ?? 'sem detalhe'),
            ));
        }

        return $response;
    }

    /**
     * @param  array<int, array{0: float, 1: float}>  $line
     * @return array<int, array{0: float, 1: float}>
     */
    private static function simplify(array $line): array
    {
        $count = count($line);
        if ($count <= self::MAX_GEOMETRY_POINTS) {
            return $line;
        }

        $step = (int) ceil($count / self::MAX_GEOMETRY_POINTS);
        $kept = [];
        for ($i = 0; $i < $count; $i += $step) {
            $kept[] = $line[$i];
        }
        $kept[] = $line[$count - 1];

        return $kept;
    }
}
