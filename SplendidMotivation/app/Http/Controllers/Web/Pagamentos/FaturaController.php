<?php

namespace App\Http\Controllers\Web\Pagamentos;

use App\Http\Controllers\Controller;
use App\Services\Pagamentos\FaturaDocumentoService;
use App\Services\Reservas\ReservaService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fatura (ecrã 15, Figma 44:1103) de uma reserva paga. "Imprimir" usa a impressão do browser e
 * "Descarregar PDF" a API (/api/v1/reservas/{id}/fatura/pdf).
 */
class FaturaController extends Controller
{
    public function __construct(
        private readonly ReservaService $reservas,
        private readonly FaturaDocumentoService $documentos,
    ) {}

    public function __invoke(Request $request, int $reservation): Response
    {
        $order = $this->reservas->find($reservation);

        abort_if($order === null, 404);
        abort_unless((int) $order->user_id === (int) $request->user()->id, 403);

        // Mostra também a fatura anulada (reserva cancelada), com o aviso na página.
        $document = $this->documentos->build($order, $request->user());
        abort_if($document === null, 404);

        return Inertia::render('Cliente/Fatura', ['order' => $document]);
    }
}
