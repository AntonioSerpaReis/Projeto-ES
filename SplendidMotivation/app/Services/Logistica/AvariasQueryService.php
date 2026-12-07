<?php

namespace App\Services\Logistica;

use App\Models\DevolutionItem;
use App\Models\Rental;
use App\Services\Equipamentos\EquipmentLookupService;

/**
 * Avarias registadas na devolução de uma reserva, para a Pagamentos API mostrar ao cliente e ao Admin
 * o que justifica o acerto da caução (sem ler as tabelas da Logística diretamente).
 */
class AvariasQueryService
{
    public function __construct(private readonly EquipmentLookupService $equipamentos) {}

    /**
     * @return list<array{equipment_name: string, quantity: int, damage_type: string|null, notes: string|null, severity: string|null, photos: list<string>}>
     */
    public function forReservation(int $reservationId): array
    {
        $rental = Rental::query()->with('devolution.items.media')->where('reservation_id', $reservationId)->first();
        $items = $rental?->devolution?->items->where('condition_status', 'damaged')->values() ?? collect();

        if ($items->isEmpty()) {
            return [];
        }

        $names = $this->equipamentos->namesByIds($items->pluck('equipment_id')->map(fn ($id) => (int) $id)->all());

        return $items->map(function (DevolutionItem $item) use ($names) {
            $photos = $item->getMedia(DevolutionItem::PHOTOS_COLLECTION)->map(fn ($media) => $media->getUrl())->values()->all();

            if ($photos === [] && filled($item->damage_photo_url)) {
                $photos = [(string) $item->damage_photo_url];
            }

            return [
                'equipment_name' => $names[(int) $item->equipment_id] ?? __('Equipamento'),
                'quantity' => (int) $item->quantity,
                'damage_type' => $item->damage_type,
                'notes' => $item->damage_notes,
                'severity' => $item->severity,
                'photos' => $photos,
            ];
        })->all();
    }
}
