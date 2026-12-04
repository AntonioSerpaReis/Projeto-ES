<?php

namespace App\Integrations\OpenStreetMap;

use App\Contracts\GeocodingProvider;
use App\Exceptions\Logistica\MapasUnavailableException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Nominatim (OpenStreetMap). Regras de uso: no máximo 1 pedido por segundo para toda a aplicação
 * e User-Agent identificável. O limite é um cadeado de 1 s na cache que nunca se liberta:
 * o pedido seguinte espera que expire.
 */
class NominatimGeocoder implements GeocodingProvider
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $userAgent,
        private readonly string $countryCodes,
        private readonly ?string $viewbox,
        private readonly int $timeout,
        private readonly bool $bounded = true,
    ) {}

    public function search(string $query, int $limit = 5): array
    {
        try {
            Cache::lock('mapas:nominatim:1s', 1)->block(5);
        } catch (LockTimeoutException $e) {
            throw new MapasUnavailableException('Nominatim: demasiados pedidos em simultâneo.', 0, $e);
        }

        try {
            $response = Http::baseUrl(rtrim($this->baseUrl, '/'))
                ->withHeaders(['User-Agent' => $this->userAgent, 'Accept-Language' => 'pt-PT'])
                ->acceptJson()
                ->timeout($this->timeout)
                ->get('search', array_filter([
                    'q' => $query,
                    'format' => 'jsonv2',
                    'addressdetails' => 1,
                    'limit' => $limit,
                    'countrycodes' => $this->countryCodes,
                    'viewbox' => $this->viewbox,
                    'bounded' => $this->viewbox !== null && $this->bounded ? 1 : null,
                ]));
        } catch (ConnectionException $e) {
            throw new MapasUnavailableException('Nominatim: sem ligação.', 0, $e);
        }

        if ($response->failed()) {
            throw new MapasUnavailableException("Nominatim: HTTP {$response->status()}.");
        }

        return collect($response->json() ?? [])
            ->map(fn (array $hit) => $this->place($hit))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $hit
     * @return array{label: string, address: string, postal_code: string|null, city: string|null, latitude: float, longitude: float}
     */
    private function place(array $hit): array
    {
        $a = $hit['address'] ?? [];
        $street = trim(implode(' ', array_filter([$a['road'] ?? null, $a['house_number'] ?? null])));
        $name = $hit['name'] ?? null;
        $city = $a['city'] ?? $a['town'] ?? $a['village'] ?? $a['municipality'] ?? $a['county'] ?? null;

        // "Portas da Cidade, Praça Gonçalo Velho Cabral" em vez do display_name inteiro.
        $address = implode(', ', array_values(array_unique(array_filter([
            $name !== null && $name !== ($a['road'] ?? null) ? $name : null,
            $street !== '' ? $street : null,
        ])))) ?: (string) strtok((string) ($hit['display_name'] ?? ''), ',');

        return [
            'label' => $address,
            'address' => $address,
            'postal_code' => $a['postcode'] ?? null,
            'city' => $city,
            'latitude' => (float) $hit['lat'],
            'longitude' => (float) $hit['lon'],
        ];
    }
}
