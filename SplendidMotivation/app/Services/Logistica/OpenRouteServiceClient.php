<?php

namespace App\Services\Logistica;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenRouteServiceClient
{
    /**
     * Calcula uma rota entre 2 ou mais pontos ['lat' => float, 'lng' => float].
     * Recebe uma lista ordenada de pontos ['lat' => ..., 'lng' => ...],
     * converte para o formato [lng, lat] exigido pelo OpenRouteService
     * e devolve a geometria GeoJSON, distância total e duração estimada.
     *
     * @param  array<int, array{lat: float, lng: float}>  $points
     */
    public function directions(array $points, string $profile = 'driving-car'): array
    {
        if (count($points) < 2) {
            throw new RuntimeException('São necessários pelo menos 2 pontos para calcular uma rota.');
        }

        $apiKey = (string) config('services.openrouteservice.key');
        if ($apiKey === '') {
            throw new RuntimeException('Chave OPENROUTESERVICE_API_KEY não configurada.');
        }

        $baseUrl = rtrim((string) config('services.openrouteservice.base_url'), '/');

        // O OpenRouteService exige [longitude, latitude]
        $coordinates = array_map(
            static fn (array $point): array => [(float) $point['lng'], (float) $point['lat']],
            array_values($points)
        );

        $response = Http::withHeaders([
            'Authorization' => $apiKey,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json, application/geo+json',
        ])
            ->timeout(15)
            ->post("{$baseUrl}/v2/directions/{$profile}/geojson", [
                'coordinates' => $coordinates,
            ]);

        if ($response->failed()) {
            $message = $response->json('error.message') ?? "Erro HTTP {$response->status()}";
            throw new RuntimeException("OpenRouteService falhou: {$message}");
        }

        $feature = $response->json('features.0');

        if (! is_array($feature) || empty($feature['geometry']['coordinates'])) {
            throw new RuntimeException('O OpenRouteService não devolveu uma geometria de rota válida.');
        }

        $summary = $feature['properties']['summary'] ?? [];

        // Converter também para [lat, lng] para uso direto no Leaflet/OpenStreetMap
        $polylineLatLng = array_map(
            static fn (array $coord): array => [(float) $coord[1], (float) $coord[0]],
            $feature['geometry']['coordinates']
        );

        return [
            'distance_meters' => (float) ($summary['distance'] ?? 0),
            'duration_seconds' => (float) ($summary['duration'] ?? 0),
            'geometry' => $feature['geometry'],
            'polyline' => $polylineLatLng,
        ];
    }
}
