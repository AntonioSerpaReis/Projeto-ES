<?php

namespace App\Http\Controllers\Api\V1\Pagamentos;

use App\Http\Controllers\Controller;
use App\Http\Resources\Pagamentos\BillResource;
use App\Services\Pagamentos\FaturaService;
use App\Services\Reservas\ReservaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /reservas/{id}/fatura (reservasopenapi_1.yaml): exposta junto das reservas, servida pela
 * Pagamentos API. Devolve JSON (schema `Bill`); o PDF no Object Storage entra na Fase 5.
 */
class FaturaController extends Controller
{
    public function __construct(
        private readonly ReservaService $reservas,
        private readonly FaturaService $faturas,
    ) {}

    public function show(Request $request, int $id): JsonResponse
    {
        $reservation = $this->reservas->find($id);

        if ($reservation === null) {
            return response()->json(['message' => __('Reserva não encontrada.')], 404);
        }

        if ((int) $reservation->user_id !== (int) $request->user()->id) {
            return response()->json(['message' => __('Não tem permissão para aceder a esta reserva.')], 403);
        }

        // Mostra também a fatura anulada (reserva cancelada): o `status` diz `cancelled`.
        $bill = $this->faturas->latestForReservation($reservation->id);

        if ($bill === null) {
            return response()->json(['message' => __('Fatura não encontrada.')], 404);
        }

        // Pedido só em PDF: o ficheiro ainda não é gerado (Fase 5).
        if ($request->prefers(['application/json', 'application/pdf']) === 'application/pdf') {
            return response()->json(['message' => __('O PDF da fatura ainda não está disponível.')], 404);
        }

        return response()->json((new BillResource($bill))->resolve($request));
    }
}
