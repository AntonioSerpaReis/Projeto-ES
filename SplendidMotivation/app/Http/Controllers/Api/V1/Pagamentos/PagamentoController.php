<?php

namespace App\Http\Controllers\Api\V1\Pagamentos;

use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Exceptions\Pagamentos\PaymentNotAllowedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pagamentos\ProcessarPagamentoRequest;
use App\Http\Resources\Pagamentos\PaymentResource;
use App\Http\Resources\Reservas\ReservationResource;
use App\Models\Reservation;
use App\Services\Pagamentos\PagamentoService;
use App\Services\Reservas\ReservaService;
use App\Support\Pagamentos\PaymentResult;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /checkout/pagamento e GET /checkout/sucesso/{id} (pagamentosopenapi_1.yaml).
 *
 * 402: recusado pelo gateway; 422: reserva já paga, cancelada, expirada ou com pagamento em curso;
 * 503: gateway indisponível (o catálogo e o resto do site continuam a funcionar).
 */
class PagamentoController extends Controller
{
    public function __construct(
        private readonly PagamentoService $pagamentos,
        private readonly ReservaService $reservas,
    ) {}

    public function pay(ProcessarPagamentoRequest $request): JsonResponse
    {
        // Reservas de outros utilizadores dão 404 (o contrato não tem 403 aqui e não se revela que existem).
        $reservation = $this->reservas->find((int) $request->validated('reservations_id'));

        if ($reservation === null || (int) $reservation->user_id !== (int) $request->user()->id) {
            return response()->json(['message' => __('Reserva não encontrada.')], 404);
        }

        try {
            ['result' => $result, 'payments' => $payments] = $this->pagamentos->pay($request->user(), $reservation, $request->validated());
        } catch (PaymentNotAllowedException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (PaymentGatewayException) {
            return response()->json([
                'message' => __('O serviço de pagamentos está indisponível. Tente novamente dentro de momentos.'),
            ], 503);
        }

        $body = [
            'message' => match (true) {
                $result->status === PaymentResult::FAILED => $result->failureMessage ?? __('O pagamento foi recusado.'),
                $result->status === PaymentResult::COMPLETED => __('Pagamento processado com sucesso.'),
                $request->validated('payment_method') === 'mbway' => __('Pedido MB WAY enviado. Aceite o pagamento na app MB WAY nos próximos minutos.'),
                $request->validated('payment_method') === 'reference' => __('Referência Multibanco gerada. A reserva fica confirmada assim que o pagamento for recebido.'),
                default => __('Pagamento em processamento.'),
            },
            'payments' => PaymentResource::collection($payments)->resolve($request),
            'multibanco' => $result->multibanco,
        ];

        return response()->json($body, $result->status === PaymentResult::FAILED ? 402 : 200);
    }

    public function success(Request $request, int $id): JsonResponse
    {
        $reservation = $this->ownedOrFail($request, $id);

        return response()->json(array_merge(
            $this->pagamentos->receipt($reservation, $request->user()),
            ['reservation' => (new ReservationResource($reservation))->resolve($request)],
        ));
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
