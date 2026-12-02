<?php

namespace App\Services\Logistica;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeocodingService
{
    /**
     * Converte uma morada textual em coordenadas ['lat' => float, 'lng' => float].
     * Guarda o resultado em cache durante 30 dias para evitar rate limits e chamadas duplicadas.
     */
    public function geocode(string $address): array
    {
        $normalized = trim(mb_strtolower($address));

        if ($normalized === '') {
            throw new RuntimeException('A morada fornecida para geocoding está vazia.');
        }

        $cacheKey = 'logistics:geocode:' . sha1($normalized);

        return Cache::remember($cacheKey, now()->addDays(30), function () use ($address) {
            $baseUrl = rtrim((string) config('services.geocoding.base_url'), '/');
            $userAgent = (string) config('services.geocoding.user_agent', 'SplendidMotivation/1.0');

            $response = Http::withHeaders([
                'User-Agent' => $userAgent,
                'Accept' => 'application/json',
            ])
                ->timeout(10)
                ->get("{$baseUrl}/search", [
                    'q' => $address,
                    'format' => 'json',
                    'limit' => 1,
                ]);

            if ($response->failed()) {
                throw new RuntimeException("Falha ao contactar o serviço de geocoding (HTTP {$response->status()}).");
            }

            $results = $response->json();

            if (! is_array($results) || empty($results[0]['lat']) || empty($results[0]['lon'])) {
                throw new RuntimeException("Não foi possível encontrar coordenadas para a morada: {$address}");
            }

            return [
                'lat' => (float) $results[0]['lat'],
                'lng' => (float) $results[0]['lon'],
            ];
        });
    }
}
