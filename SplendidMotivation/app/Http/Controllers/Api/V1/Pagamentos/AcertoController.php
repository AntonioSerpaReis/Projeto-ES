<?php

namespace App\Http\Controllers\Api\V1\Pagamentos;

use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Exceptions\Pagamentos\SettlementNotAllowedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pagamentos\ContestarAcertoRequest;
use App\Http\Requests\Pagamentos\PagarDividaRequest;
use App\Http\Resources\Pagamentos\DepositSettlementResource;
use App\Http\Resources\Pagamentos\PaymentResource;
use App\Models\DepositSettlement;
use App\Services\Pagamentos\AcertoCaucaoService;
use App\Services\Pagamentos\DividaService;
use App\Support\Pagamentos\PaymentResult;
use App\Support\Pagamentos\SettlementPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Acerto da caução do cliente (pagamentosopenapi_1.yaml): GET /acertos/{id}, POST /acertos/{id}/contestacao e
 * POST /acertos/{id}/pagamento. `{id}` é a reserva. 404 sem acerto; 403 se a reserva for de outro cliente.
 */
class AcertoController extends Controller
{
    public function __construct(
        private readonly AcertoCaucaoService $acertos,
        private readonly DividaService $dividas,
        private readonly SettlementPresenter $presenter,
    ) {}

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->resource($request, $this->ownedOrFail($request, $id))]);
    }

    public function contest(ContestarAcertoRequest $request, int $id): JsonResponse
    {
        $settlement = $this->ownedOrFail($request, $id);

        try {
            $settlement = $this->acertos->contest($settlement, $request->validated('reason'));
        } catch (SettlementNotAllowedException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json([
            'message' => __('Contestação registada. A cobrança fica suspensa até a equipa rever.'),
            'data' => $this->resource($request, $settlement),
        ]);
    }

    public function pay(PagarDividaRequest $request, int $id): JsonResponse
    {
        $settlement = $this->ownedOrFail($request, $id);

        try {
            ['result' => $result, 'payment' => $payment, 'settlement' => $settlement] = $this->dividas->pay($request->user(), $settlement, $request->validated());
        } catch (SettlementNotAllowedException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (PaymentGatewayException) {
            return response()->json([
                'message' => __('O serviço de pagamentos está indisponível. Tente novamente dentro de momentos.'),
            ], 503);
        }

        return response()->json([
            'message' => match (true) {
                $result->status === PaymentResult::FAILED => $result->failureMessage ?? __('O pagamento foi recusado.'),
                $result->status === PaymentResult::COMPLETED => __('Pagamento recebido. Obrigado!'),
                $request->validated('payment_method') === 'mbway' => __('Pedido MB WAY enviado. Aceite o pagamento na app MB WAY nos próximos minutos.'),
                $request->validated('payment_method') === 'reference' => __('Referência Multibanco gerada. O valor fica pago assim que o pagamento for recebido.'),
                default => __('Pagamento em processamento.'),
            },
            'payment' => (new PaymentResource($payment))->resolve($request),
            'multibanco' => $result->multibanco,
            'data' => $this->resource($request, $settlement),
        ], $result->status === PaymentResult::FAILED ? 402 : 200);
    }

    /** @return array<string, mixed> */
    private function resource(Request $request, DepositSettlement $settlement): array
    {
        return (new DepositSettlementResource($this->presenter->present($settlement)))->resolve($request);
    }

    private function ownedOrFail(Request $request, int $id): DepositSettlement
    {
        $settlement = $this->acertos->forReservation($id);

        abort_if($settlement === null, 404, __('Esta reserva ainda não tem acerto da caução.'));
        abort_unless((int) $settlement->user_id === (int) $request->user()->id, 403);

        return $settlement;
    }
}
