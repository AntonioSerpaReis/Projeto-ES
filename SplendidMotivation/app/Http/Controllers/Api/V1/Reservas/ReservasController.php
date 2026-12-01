<?php

namespace App\Http\Controllers\Api\V1\Reservas;

use App\Exceptions\Reservas\ReservationNotCancellableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservas\CancelarReservaRequest;
use App\Http\Requests\Reservas\ListReservasRequest;
use App\Http\Resources\Pagamentos\PaymentResource;
use App\Http\Resources\Reservas\ReservationResource;
use App\Models\Reservation;
use App\Services\Pagamentos\ReembolsoService;
use App\Services\Reservas\ReservaService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * GET /reservas, GET /reservas/{id}, POST /reservas/{id}/cancelar e GET /reservas/{id}/levantamento
 * (reservasopenapi_1.yaml). Cada cliente só vê e altera as suas reservas (403 nas dos outros).
 */
class ReservasController extends Controller
{
    public function __construct(
        private readonly ReservaService $reservas,
        private readonly ReembolsoService $reembolsos,
    ) {}

    public function index(ListReservasRequest $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'metrics' => $this->reservas->metricsForUser($user),
            'reservations' => ReservationResource::collection($this->reservas->listForUser($user, $request->validated()))
                ->resolve($request),
        ]);
    }

    public function show(Request $request, int $id): ReservationResource
    {
        return new ReservationResource($this->ownedOrFail($request, $id));
    }

    public function cancel(CancelarReservaRequest $request, int $id): JsonResponse
    {
        $reservation = $this->ownedOrFail($request, $id);

        try {
            // Web EAPI: cancela na Reservas API e pede o reembolso à Pagamentos API, tudo ou nada.
            $refund = DB::transaction(function () use ($reservation, $request) {
                $this->reservas->cancel($reservation, $request->validated('reason'), $request->validated('comment'));

                return $this->reembolsos->refundReservation($reservation->id);
            });
        } catch (ReservationNotCancellableException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        $message = $refund === null
            ? __('Reserva cancelada com sucesso.')
            : __('Reserva cancelada com sucesso. Reembolso de €:amount em processamento.', [
                'amount' => number_format((float) $refund->amount, 2, ',', '.'),
            ]);

        return response()->json([
            'message' => $message,
            'refund' => $refund === null ? null : (new PaymentResource($refund))->resolve($request),
        ]);
    }

    public function pickup(Request $request, int $id): JsonResponse
    {
        $reservation = $this->ownedOrFail($request, $id);

        if ($reservation->delivery_method !== 'pickup') {
            return response()->json([
                'message' => __('Esta reserva é com entrega no local, não com levantamento no armazém.'),
            ], 409);
        }

        $reservation->loadMissing('rental');

        return response()->json($this->reservas->pickupDetails($reservation));
    }

    /** 404 se não existir, 403 se for de outro utilizador. */
    private function ownedOrFail(Request $request, int $id): Reservation
    {
        $reservation = $this->reservas->find($id);

        if ($reservation === null) {
            throw new HttpResponseException(response()->json(['message' => __('Reserva não encontrada.')], 404));
        }

        if ((int) $reservation->user_id !== (int) $request->user()->id) {
            throw new HttpResponseException(response()->json([
                'message' => __('Não tem permissão para aceder a esta reserva.'),
            ], 403));
        }

        return $reservation;
    }
}
