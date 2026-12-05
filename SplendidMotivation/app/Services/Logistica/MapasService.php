<?php

namespace App\Services\Logistica;

use App\Contracts\GeocodingProvider;
use App\Contracts\RouteProvider;
use App\Exceptions\Logistica\MapasUnavailableException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Moradas e rotas de entrega (logisticaopenapi_2.yaml: /mapas/moradas, /mapas/rota).
 * As respostas ficam em cache para poupar a quota e respeitar as regras do Nominatim.
 * Se o fornecedor falhar, lança MapasUnavailableException (a API responde 503 e o checkout continua).
 */
class MapasService
{
    public function __construct(
        private readonly GeocodingProvider $geocoding,
        private readonly RouteProvider $routes,
    ) {}

    /**
     * Moradas para o texto pesquisado (até 5). Alguns locais do OpenStreetMap não têm código postal
     * (`postal_code` null): o checkout pede-o ao cliente, porque a entrega exige-o.
     *
     * @return array<int, array{label: string, place: string, address: string, postal_code: string|null, city: string|null, latitude: float, longitude: float}>
     *
     * @throws MapasUnavailableException
     */
    public function searchAddresses(string $query): array
    {
        $normalized = Str::of($query)->squish()->lower()->toString();

        $results = Cache::remember(
            'mapas:moradas:'.md5($normalized),
            now()->addMinutes((int) config('mapas.cache_minutes')),
            fn () => $this->geocoding->search($normalized, 8),
        );

        return collect($results)
            ->unique(fn (array $place) => $place['address'].'|'.$place['postal_code'].'|'.$place['city'])
            ->take(5)
            ->map(fn (array $place) => [
                ...$place,
                'label' => $place['address'],
                'place' => trim(implode(' ', array_filter([$place['postal_code'], $place['city']]))),
            ])
            ->values()
            ->all();
    }

    /**
     * Melhor percurso de carro desde o armazém até ao local de entrega.
     *
     * @return array<string, mixed>
     *
     * @throws MapasUnavailableException
     */
    public function routeFromWarehouse(float $latitude, float $longitude): array
    {
        $origin = config('mapas.armazem');
        $from = [(float) $origin['latitude'], (float) $origin['longitude']];
        $to = [round($latitude, 5), round($longitude, 5)];

        $route = Cache::remember(
            sprintf('mapas:rota:%s:%s:%s:%s', $from[0], $from[1], $to[0], $to[1]),
            now()->addMinutes((int) config('mapas.cache_minutes')),
            fn () => $this->routes->route($from, $to),
        );

        return [
            'origin' => ['name' => (string) $origin['nome'], 'latitude' => $from[0], 'longitude' => $from[1]],
            'destination' => ['latitude' => $to[0], 'longitude' => $to[1]],
            'distance_km' => round($route['distance_m'] / 1000, 1),
            'duration_min' => (int) max(1, round($route['duration_s'] / 60)),
            'geometry' => $route['geometry'],
            'steps' => $route['steps'],
        ];
    }
}
