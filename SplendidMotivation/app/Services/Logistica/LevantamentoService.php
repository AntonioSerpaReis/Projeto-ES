<?php

namespace App\Services\Logistica;

use App\Models\Rental;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Pagamentos\PagamentoQueryService;
use App\Services\Reservas\ReservaService;
use App\Services\Utilizadores\ProfileService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Levantamento no armazém (logisticaopenapi_2.yaml: POST /reservas/{id}/levantamento, ecrãs 25 e 26).
 *
 * O Staff confirma cada item e o documento do cliente; cria-se o aluguer (`rentals`) e a reserva passa a
 * `in_progress` (Reservas API), o que publica `reservation.picked_up`. As entregas ao local criam o aluguer
 * ao concluir a entrega (EntregasStaffService).
 */
class LevantamentoService
{
    public function __construct(
        private readonly ReservaService $reservas,
        private readonly PagamentoQueryService $pagamentos,
        private readonly ProfileService $perfis,
    ) {}

    /**
     * Dados do ecrã Registar levantamento.
     *
     * @return array<string, mixed>
     *
     * @throws ModelNotFoundException
     */
    public function details(int $reservationId): array
    {
        $reservation = $this->pickupReservation($reservationId);
        $rental = Rental::query()->where('reservation_id', $reservationId)->first();
        $deposit = $this->pagamentos->depositState($reservationId);

        return [
            'reservation' => $reservation,
            'rental' => $rental,
            'pickup_day' => ReservaService::pickupDay($reservation),
            'end_day' => ReservaService::endDay($reservation),
            'deposit' => $deposit,
            'payment_method' => $this->pagamentos->paymentMethod($reservationId),
            'blocker' => $rental === null ? $this->blocker($reservation) : null,
        ];
    }

    /**
     * @param  array{items_verification: array<int, array{equipment_id: int, checked: bool}>, id_document_type: string, id_document_number: string, client_nif: string, pickup_notes?: string|null}  $data
     *
     * @throws ModelNotFoundException reserva inexistente (404)
     * @throws ValidationException reserva que não se pode levantar ou itens por verificar (422)
     */
    public function register(User $staff, int $reservationId, array $data): Rental
    {
        $reservation = $this->pickupReservation($reservationId);

        if (($blocker = $this->blocker($reservation)) !== null) {
            throw ValidationException::withMessages(['reservation' => $blocker]);
        }

        // Identificação: o NIF dito pelo cliente tem de ser o da conta (não se mostra o da conta ao Staff).
        $accountNif = (string) ($this->perfis->nifFor((int) $reservation->user_id) ?? '');
        if ($accountNif !== '' && $accountNif !== (string) ($data['client_nif'] ?? '')) {
            throw ValidationException::withMessages(['client_nif' => __('O NIF não corresponde ao da conta de :name. Confirma a identidade do cliente.', [
                'name' => $reservation->user?->name ?? __('cliente'),
            ])]);
        }

        $checked = collect($data['items_verification'])
            ->filter(fn (array $i) => (bool) $i['checked'])
            ->pluck('equipment_id')
            ->map(fn ($id) => (int) $id);

        if ($reservation->items->pluck('equipment_id')->map(fn ($id) => (int) $id)->diff($checked)->isNotEmpty()) {
            throw ValidationException::withMessages(['items_verification' => __('Confirma todos os itens antes de entregar o equipamento ao cliente.')]);
        }

        return DB::transaction(function () use ($staff, $reservation, $data) {
            $rental = Rental::query()->create([
                'staff_id' => $staff->id,
                'reservation_id' => $reservation->id,
                'picked_up_at' => now(),
                'status' => 'active',
                'id_document_type' => $data['id_document_type'],
                'id_document_number' => trim($data['id_document_number']),
                'pickup_notes' => isset($data['pickup_notes']) && trim((string) $data['pickup_notes']) !== '' ? trim($data['pickup_notes']) : null,
            ]);

            // Pedido em simultâneo: só um dos dois passa de `confirmed` a `in_progress`.
            if (! $this->reservas->markPickedUp($reservation->id, $staff->id)) {
                throw ValidationException::withMessages(['reservation' => __('O equipamento desta reserva já foi levantado.')]);
            }

            return $rental;
        });
    }

    /** @throws ModelNotFoundException */
    private function pickupReservation(int $reservationId): Reservation
    {
        $reservation = $this->reservas->findWithClient($reservationId);

        if ($reservation === null) {
            throw (new ModelNotFoundException)->setModel(Reservation::class, [$reservationId]);
        }

        return $reservation;
    }

    /** Motivo para não se poder registar o levantamento, ou null. */
    private function blocker(Reservation $reservation): ?string
    {
        if ($reservation->delivery_method !== 'pickup') {
            return __('Esta reserva tem entrega no local: o equipamento sai pela aba Entregas.');
        }

        if (in_array($reservation->status, ['in_progress', 'completed'], true)) {
            return __('O equipamento desta reserva já foi levantado.');
        }

        if ($reservation->status !== 'confirmed') {
            return __('Esta reserva não está paga ou foi cancelada: o equipamento não sai do armazém.');
        }

        $day = ReservaService::pickupDay($reservation);
        if ($day !== null && $day->isAfter(MovimentosService::today())) {
            return __('O levantamento está marcado para :date: ainda não pode ser registado.', ['date' => $day->format('d/m/Y')]);
        }

        return null;
    }
}
