<?php

namespace Tests\Feature\Logistica;

use App\Exceptions\Logistica\MapasUnavailableException;
use App\Integrations\OpenRouteService\OpenRouteServiceClient;
use App\Integrations\OpenStreetMap\NominatimGeocoder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Clientes do Nominatim e do OpenRouteService com respostas falsas (nunca chamam os serviços reais).
 */
class MapasProvidersTest extends TestCase
{
    private function nominatim(): NominatimGeocoder
    {
        return new NominatimGeocoder('https://nominatim.test', 'SplendidMotivation/1.0 (teste@exemplo.pt)', 'pt', '-31.6,40.0,-24.7,36.8', 5);
    }

    private function ors(?string $key = 'chave-ors'): OpenRouteServiceClient
    {
        return new OpenRouteServiceClient($key, 'https://ors.test/openrouteservice', 'https://ors.test/vroom/v0', 'driving-car', 5);
    }

    public function test_nominatim_request_and_parsing(): void
    {
        Http::fake(['nominatim.test/*' => Http::response([[
            'lat' => '37.7395091', 'lon' => '-25.6684646', 'name' => 'Portas da Cidade',
            'display_name' => 'Portas da Cidade, Praça Gonçalo Velho Cabral, Ponta Delgada',
            'address' => ['road' => 'Praça Gonçalo Velho Cabral', 'postcode' => '9545', 'city' => 'Ponta Delgada'],
        ]])]);

        $result = $this->nominatim()->search('portas da cidade', 3);

        $this->assertSame([[
            'label' => 'Portas da Cidade, Praça Gonçalo Velho Cabral',
            'address' => 'Portas da Cidade, Praça Gonçalo Velho Cabral',
            'postal_code' => '9545',
            'city' => 'Ponta Delgada',
            'latitude' => 37.7395091,
            'longitude' => -25.6684646,
        ]], $result);

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://nominatim.test/search?')
            && $r['q'] === 'portas da cidade'
            && $r['limit'] === 3
            && $r['countrycodes'] === 'pt'
            && $r['bounded'] === 1
            && $r->hasHeader('User-Agent', 'SplendidMotivation/1.0 (teste@exemplo.pt)'));
    }

    public function test_nominatim_errors_become_unavailable(): void
    {
        Http::fake(['nominatim.test/*' => Http::response('', 429)]);

        $this->expectException(MapasUnavailableException::class);
        $this->nominatim()->search('portas');
    }

    public function test_route_request_and_parsing(): void
    {
        Http::fake(['ors.test/openrouteservice/*' => Http::response([
            'features' => [[
                'geometry' => ['coordinates' => [[-25.7047, 37.7562], [-25.69, 37.75], [-25.6685, 37.7395]]],
                'properties' => [
                    'summary' => ['distance' => 4917.3, 'duration' => 601.2],
                    'segments' => [['steps' => [
                        ['instruction' => 'Siga para oeste', 'distance' => 265.0],
                        ['instruction' => 'Chegou ao destino', 'distance' => 0],
                    ]]],
                ],
            ]],
        ], 200, ['Content-Type' => 'application/geo+json'])]);

        $route = $this->ors()->route([37.7562, -25.7047], [37.7395, -25.6685]);

        $this->assertSame(4917.3, $route['distance_m']);
        $this->assertSame(601.2, $route['duration_s']);
        $this->assertSame([[37.7562, -25.7047], [37.75, -25.69], [37.7395, -25.6685]], $route['geometry']); // [lat, lng]
        $this->assertSame('Siga para oeste', $route['steps'][0]['instruction']);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://ors.test/openrouteservice/v2/directions/driving-car/geojson'
            && $r->hasHeader('Authorization', 'chave-ors')
            && str_contains($r->header('Accept')[0], 'application/geo+json')
            && $r['coordinates'] === [[-25.7047, 37.7562], [-25.6685, 37.7395]] // [lng, lat] para a API
            && $r['language'] === 'pt');
    }

    public function test_route_via_several_points_returns_one_leg_per_pair(): void
    {
        Http::fake(['ors.test/openrouteservice/*' => Http::response(['features' => [[
            'geometry' => ['coordinates' => [[-25.70, 37.75], [-25.66, 37.74], [-25.52, 37.82], [-25.70, 37.75]]],
            'properties' => [
                'summary' => ['distance' => 30000, 'duration' => 2400],
                'segments' => [
                    ['distance' => 4900, 'duration' => 600, 'steps' => [['instruction' => 'Siga para oeste', 'distance' => 4900]]],
                    ['distance' => 20100, 'duration' => 1440, 'steps' => [['instruction' => 'Vire à direita', 'distance' => 20100]]],
                    ['distance' => 5000, 'duration' => 360, 'steps' => []],
                ],
            ],
        ]]])]);

        $route = $this->ors()->routeVia([[37.75, -25.70], [37.74, -25.66], [37.82, -25.52], [37.75, -25.70]]);

        $this->assertSame(30000.0, $route['distance_m']);
        $this->assertCount(3, $route['legs']);
        $this->assertSame(20100.0, $route['legs'][1]['distance_m']);
        $this->assertSame('Vire à direita', $route['legs'][1]['steps'][0]['instruction']);
        Http::assertSent(fn (Request $r) => $r['coordinates'] === [[-25.70, 37.75], [-25.66, 37.74], [-25.52, 37.82], [-25.70, 37.75]]);
    }

    public function test_long_routes_are_simplified(): void
    {
        $line = array_map(fn ($i) => [-25.7 + $i / 10000, 37.7], range(0, 1999));
        Http::fake(['ors.test/*' => Http::response(['features' => [[
            'geometry' => ['coordinates' => $line],
            'properties' => ['summary' => ['distance' => 1, 'duration' => 1], 'segments' => []],
        ]]])]);

        $route = $this->ors()->route([37.7, -25.7], [37.7, -25.5]);

        $this->assertLessThanOrEqual(501, count($route['geometry']));
        $this->assertSame([37.7, -25.5001], $route['geometry'][array_key_last($route['geometry'])]); // último ponto mantido
    }

    public function test_optimize_returns_the_order_of_stops(): void
    {
        Http::fake(['ors.test/vroom/v0' => Http::response(['routes' => [[
            'duration' => 3600,
            'steps' => [['type' => 'start'], ['type' => 'job', 'id' => 2], ['type' => 'job', 'id' => 3], ['type' => 'job', 'id' => 1], ['type' => 'end']],
        ]]])]);

        $result = $this->ors()->optimize([37.756, -25.704], ['entrega-a' => [37.74, -25.67], 'entrega-b' => [37.74, -25.57], 'entrega-c' => [37.82, -25.52]]);

        $this->assertSame(['entrega-b', 'entrega-c', 'entrega-a'], $result['order']);
        $this->assertSame(3600.0, $result['duration_s']);
        Http::assertSent(fn (Request $r) => $r['vehicles'][0]['start'] === [-25.704, 37.756] && $r['jobs'][1]['location'] === [-25.57, 37.74]);
    }

    public function test_optimize_with_time_windows(): void
    {
        Http::fake(['ors.test/vroom/v0' => Http::response([
            'routes' => [['duration' => 1800, 'steps' => [['type' => 'start'], ['type' => 'job', 'id' => 1], ['type' => 'end']]]],
            'unassigned' => [['id' => 2, 'location' => [-25.52, 37.82]]],
        ])]);

        $result = $this->ors()->optimize(
            [37.756, -25.704],
            [10 => [37.74, -25.67], 11 => [37.82, -25.52]],
            [10 => [1000, 8200], 11 => [1000, 2000]],
            900,
        );

        $this->assertSame([10], $result['order']);
        $this->assertSame([11], $result['unassigned']); // não cabe na janela
        Http::assertSent(fn (Request $r) => $r['jobs'][0]['time_windows'] === [[1000, 8200]]
            && $r['jobs'][0]['service'] === 900
            && $r['vehicles'][0]['time_window'] === [1000 - 3 * 3600, 8200 + 6 * 3600]);
    }

    public function test_ors_errors_and_missing_key(): void
    {
        Http::fake(['ors.test/*' => Http::response(['error' => ['code' => 2010, 'message' => 'Could not find routable point']], 404)]);

        try {
            $this->ors()->route([37.7, -25.7], [38.9, -27.0]);
            $this->fail('Devia ter lançado MapasUnavailableException.');
        } catch (MapasUnavailableException $e) {
            $this->assertStringContainsString('Could not find routable point', $e->getMessage());
        }

        try {
            $this->ors(key: null)->route([37.7, -25.7], [37.7, -25.6]);
            $this->fail('Devia ter lançado MapasUnavailableException.');
        } catch (MapasUnavailableException $e) {
            $this->assertStringContainsString('OPENROUTESERVICE_API_KEY', $e->getMessage());
        }
    }
}
