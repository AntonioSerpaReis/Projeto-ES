<?php

namespace App\Http\Controllers\Api\V1\Pagamentos;

use App\Http\Controllers\Controller;
use App\Http\Resources\Pagamentos\BillResource;
use App\Models\Reservation;
use App\Services\Pagamentos\FaturaDocumentoService;
use App\Services\Pagamentos\FaturaService;
use App\Services\Reservas\ReservaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /reservas/{id}/fatura (reservasopenapi_1.yaml): exposta junto das reservas, servida pela Pagamentos API.
 * JSON (schema `Bill`) ou PDF conforme o `Accept`; GET /reservas/{id}/fatura/pdf descarrega sempre o PDF
 * (link direto do botão "Descarregar PDF"). O PDF é gerado na hora.
 */
class FaturaController extends Controller
{
    public function __construct(
        private readonly ReservaService $reservas,
        private readonly FaturaService $faturas,
        private readonly FaturaDocumentoService $documentos,
    ) {}

    public function show(Request $request, int $id): JsonResponse|Response
    {
        $reservation = $this->reservas->find($id);
        if (($denied = $this->deny($request, $reservation)) !== null) {
            return $denied;
        }

        if ($request->prefers(['application/json', 'application/pdf']) === 'application/pdf') {
            return $this->pdfResponse($request, $reservation);
        }

        // Mostra também a fatura anulada (reserva cancelada): o `status` diz `cancelled`.
        $bill = $this->faturas->latestForReservation($reservation->id);

        if ($bill === null) {
            return response()->json(['message' => __('Fatura não encontrada.')], 404);
        }

        return response()->json((new BillResource($bill))->resolve($request));
    }

    public function pdf(Request $request, int $id): JsonResponse|Response
    {
        $reservation = $this->reservas->find($id);

        return $this->deny($request, $reservation) ?? $this->pdfResponse($request, $reservation);
    }

    private function pdfResponse(Request $request, Reservation $reservation): JsonResponse|Response
    {
        $document = $this->documentos->build($reservation, $request->user());

        if ($document === null) {
            return response()->json(['message' => __('Fatura não encontrada.')], 404);
        }

        return response($this->documentos->pdf($document), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.FaturaDocumentoService::filename($document).'"',
        ]);
    }

    /** 404 se a reserva não existir, 403 se for de outro utilizador. */
    private function deny(Request $request, ?Reservation $reservation): ?JsonResponse
    {
        if ($reservation === null) {
            return response()->json(['message' => __('Reserva não encontrada.')], 404);
        }

        if ((int) $reservation->user_id !== (int) $request->user()->id) {
            return response()->json(['message' => __('Não tem permissão para aceder a esta reserva.')], 403);
        }

        return null;
    }
}
