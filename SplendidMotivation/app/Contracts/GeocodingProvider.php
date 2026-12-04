<?php

namespace App\Contracts;

use App\Exceptions\Logistica\MapasUnavailableException;

/**
 * Moradas → coordenadas (Nominatim em app/Integrations/OpenStreetMap; falso nos testes).
 */
interface GeocodingProvider
{
    /**
     * @return array<int, array{label: string, address: string, postal_code: string|null, city: string|null, latitude: float, longitude: float}>
     *
     * @throws MapasUnavailableException
     */
    public function search(string $query, int $limit = 5): array;
}
