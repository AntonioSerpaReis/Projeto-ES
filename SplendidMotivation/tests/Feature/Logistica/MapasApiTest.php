<?php

namespace Tests\Feature\Logistica;

use App\Contracts\GeocodingProvider;
use App\Contracts\RouteProvider;
use App\Exceptions\Logistica\MapasUnavailableException;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/v1/mapas/moradas e /mapas/rota (logisticaopenapi_2.yaml), com fornecedores falsos.
 */
class MapasApiTest extends TestCase
{
    use RefreshDatabase;

    private object $geocoder;

    private object $router;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mapas.armazem' => ['nome' => 'Armazém', 'latitude' => 37.756228, 'longitude' => -25.704707]]);

        $this->geocoder = new class implements GeocodingProvider
        {
            public int $calls = 0;

            public bool $fail = false;

            public array $results = [];

            public function search(string $query, int $limit = 5): array
            {
                $this->calls++;
                if ($this->fail) {
                    throw new MapasUnavailableException('Nominatim: HTTP 503.');
                }

                return $this->results;
            }
        };

        $this->router = new class implements RouteProvider
        {
            public array $lastRoute = [];

            public bool $fail = false;

            public function route(array $from, array $to): array
            {
                if ($this->fail) {
                    throw new MapasUnavailableException('OpenRouteService: HTTP 500.');
                }
                $this->lastRoute = [$from, $to];

                return [
                    'distance_m' => 4917.3,
                    'duration_s' => 601.0,
                    'geometry' => [$from, [37.75, -25.69], $to],
                    'steps' => [['instruction' => 'Siga para oeste', 'distance_m' => 265.0]],
                ];
            }

            public function routeVia(array $points): array
            {
                return ['distance_m' => 0.0, 'duration_s' => 0.0, 'geometry' => $points, 'legs' => []];
            }

            public function optimize(array $start, array $stops, array $windows = [], int $serviceSeconds = 0): array
            {
                return ['order' => array_keys($stops), 'unassigned' => [], 'duration_s' => 0.0];
            }
        };

        $this->app->instance(GeocodingProvider::class, $this->geocoder);
        $this->app->instance(RouteProvider::class, $this->router);
    }

    private function place(array $overrides = []): array
    {
        return array_replace([
            'label' => 'Portas da Cidade', 'address' => 'Portas da Cidade', 'postal_code' => '9500-000',
            'city' => 'Ponta Delgada', 'latitude' => 37.7395091, 'longitude' => -25.6684646,
        ], $overrides);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/mapas/moradas?q=Portas')->assertUnauthorized();
        $this->getJson('/api/v1/mapas/rota?latitude=37.7&longitude=-25.6')->assertUnauthorized();
    }

    public function test_searches_addresses_with_cache(): void
    {
        $this->geocoder->results = [
            $this->place(),
            $this->place(), // repetida
            $this->place(['label' => 'Parque Urbano', 'address' => 'Parque Urbano', 'postal_code' => null]),
        ];
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/v1/mapas/moradas?q=Portas da Cidade')
            ->assertOk()
            ->assertJsonCount(2, 'results')
            ->assertJsonPath('results.0.label', 'Portas da Cidade')
            ->assertJsonPath('results.0.place', '9500-000 Ponta Delgada')
            ->assertJsonPath('results.0.latitude', 37.7395091)
            ->assertJsonPath('results.1.postal_code', null) // sem código postal: o checkout pede-o
            ->assertJsonPath('results.1.place', 'Ponta Delgada');

        // mesma pesquisa (maiúsculas e espaços diferentes) vem da cache
        $this->actingAs($user)->getJson('/api/v1/mapas/moradas?q='.urlencode('  PORTAS   da cidade '))->assertOk();
        $this->assertSame(1, $this->geocoder->calls);
    }

    public function test_route_starts_at_the_warehouse(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/mapas/rota?latitude=37.7395091&longitude=-25.6684646')
            ->assertOk()
            ->assertExactJson([
                'origin' => ['name' => 'Armazém', 'latitude' => 37.756228, 'longitude' => -25.704707],
                'destination' => ['latitude' => 37.73951, 'longitude' => -25.66846],
                'distance_km' => 4.9,
                'duration_min' => 10,
                'geometry' => [[37.756228, -25.704707], [37.75, -25.69], [37.73951, -25.66846]],
                'steps' => [['instruction' => 'Siga para oeste', 'distance_m' => 265]],
            ]);

        $this->assertSame([37.756228, -25.704707], $this->router->lastRoute[0]);
    }

    public function test_validation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/v1/mapas/moradas')->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->actingAs($user)->getJson('/api/v1/mapas/moradas?q=ab')->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->actingAs($user)->getJson('/api/v1/mapas/rota?latitude=91&longitude=-25')
            ->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->actingAs($user)->getJson('/api/v1/mapas/rota?latitude=37')
            ->assertUnprocessable()->assertJsonValidationErrors('longitude');

        $this->assertSame(0, $this->geocoder->calls);
    }

    public function test_provider_down_returns_503(): void
    {
        $this->geocoder->fail = true;
        $this->router->fail = true;
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/v1/mapas/moradas?q=Portas')
            ->assertStatus(503)
            ->assertJsonPath('message', 'A pesquisa de moradas está indisponível neste momento. Tenta dentro de momentos.');
        $this->actingAs($user)->getJson('/api/v1/mapas/rota?latitude=37.7&longitude=-25.6')
            ->assertStatus(503)
            ->assertJsonPath('message', 'Não foi possível calcular a rota agora. A entrega continua disponível.');
    }

    public function test_is_rate_limited(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($user)->getJson("/api/v1/mapas/moradas?q=morada {$i}")->assertOk();
        }

        $this->actingAs($user)->getJson('/api/v1/mapas/moradas?q=mais uma')->assertStatus(429);
    }
}
