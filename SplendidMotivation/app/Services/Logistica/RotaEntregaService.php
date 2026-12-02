<?php

namespace App\Services\Logistica;

use App\Models\Delivery;
use RuntimeException;

class RotaEntregaService
{
    public function __construct(
        private readonly GeocodingService $geocoding,
        private readonly OpenRouteServiceClient $orsClient,
    ) {}

    /**
     * Constrói o percurso entre as entregas selecionadas pelo staff.
     * Cruza as entregas selecionadas pelo staff, usa coordenadas já guardadas (se existirem)
     * ou chama o GeocodingService, e calcula a rota final via OpenRouteServiceClient.
     *
     * @param  array<int, int|string>  $deliveryIds
     * @param  array{lat: float, lng: float, label?: string}|null  $origin
     */
    public function calcularRota(array $deliveryIds, ?array $origin = null, string $profile = 'driving-car'): array
    {
        $deliveriesById = Delivery::with('reservation.user')
            ->whereIn('id', $deliveryIds)
            ->get()
            ->keyBy('id');

        $waypoints = [];
        $order = 0;

        if ($origin !== null) {
            $waypoints[] = [
                'id' => 'origin',
                'label' => $origin['label'] ?? 'Ponto de Partida',
                'address' => null,
                'lat' => (float) $origin['lat'],
                'lng' => (float) $origin['lng'],
                'order' => $order++,
            ];
        }

        // Preserva exatamente a ordem em que o staff selecionou/ordenou os IDs
        foreach ($deliveryIds as $id) {
            /** @var Delivery|null $delivery */
            $delivery = $deliveriesById->get($id);

            if (! $delivery) {
                throw new RuntimeException("Entrega #{$id} não encontrada.");
            }

            $address = $this->extrairMorada($delivery);
            $coords = $this->resolverCoordenadas($delivery, $address);

            $waypoints[] = [
                'id' => $delivery->id,
                'label' => "Entrega #{$delivery->id}",
                'address' => $address,
                'lat' => $coords['lat'],
                'lng' => $coords['lng'],
                'order' => $order++,
            ];
        }

        if (count($waypoints) < 2) {
            throw new RuntimeException('Seleciona pelo menos duas paragens (ou uma origem e uma entrega) para traçar o mapa.');
        }

        $route = $this->orsClient->directions($waypoints, $profile);

        return [
            'profile' => $profile,
            'distance_meters' => $route['distance_meters'],
            'duration_seconds' => $route['duration_seconds'],
            'waypoints' => $waypoints,
            'geometry' => $route['geometry'],
            'polyline' => $route['polyline'],
        ];
    }

    private function extrairMorada(Delivery $delivery): string
    {
        // Adapta os nomes das colunas caso o teu modelo Delivery/Reservation use nomes específicos
        $address = $delivery->delivery_address
            ?? $delivery->address
            ?? $delivery->reservation?->delivery_address
            ?? $delivery->reservation?->user?->address
            ?? '';

        if (trim((string) $address) === '') {
            throw new RuntimeException("A entrega #{$delivery->id} não tem morada associada.");
        }

        return (string) $address;
    }

    private function resolverCoordenadas(Delivery $delivery, string $address): array
    {
        if (! empty($delivery->latitude) && ! empty($delivery->longitude)) {
            return [
                'lat' => (float) $delivery->latitude,
                'lng' => (float) $delivery->longitude,
            ];
        }

        return $this->geocoding->geocode($address);
    }
}
