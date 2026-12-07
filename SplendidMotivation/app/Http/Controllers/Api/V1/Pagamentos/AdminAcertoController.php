<?php

namespace App\Http\Controllers\Api\V1\Pagamentos;

use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Exceptions\Pagamentos\SettlementNotAllowedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pagamentos\DecidirAcertoRequest;
use App\Http\Resources\Pagamentos\DepositSettlementResource;
use App\Models\DepositSettlement;
use App\Services\Pagamentos\AcertoCaucaoService;
use App\Support\Pagamentos\SettlementPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Acertos da caução para o Admin (pagamentosopenapi_1.yaml): GET /admin/acertos e
 * POST /admin/acertos/{id}/decisao. `{id}` é a reserva.
 */
class AdminAcertoController extends Controller
{
    public function __construct(
        private readonly AcertoCaucaoService $acertos,
        private readonly SettlementPresenter $presenter,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $status = $request->validate([
            'status' => ['nullable', Rule::in([DepositSettlement::REVIEW, DepositSettlement::PROPOSED, DepositSettlement::DISPUTED, DepositSettlement::SETTLED])],
        ])['status'] ?? null;

        $data = $this->acertos->forAdmin($status)
            ->map(fn (DepositSettlement $s) => (new DepositSettlementResource($this->presenter->present($s, withClient: true)))->resolve($request))
            ->values();

        return response()->json(['data' => $data]);
    }

    public function decide(DecidirAcertoRequest $request, int $id): JsonResponse
    {
        $settlement = $this->acertos->forReservation($id);
        abort_if($settlement === null, 404, __('Esta reserva não tem acerto da caução.'));

        try {
            $settlement = $this->acertos->decide(
                $settlement,
                $request->user(),
                (float) $request->validated('late_fee'),
                (float) $request->validated('damage_fee'),
                $request->validated('note'),
            );
        } catch (SettlementNotAllowedException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (PaymentGatewayException) {
            return response()->json([
                'message' => __('O serviço de pagamentos está indisponível. Tente novamente dentro de momentos.'),
            ], 503);
        }

        return response()->json(['data' => (new DepositSettlementResource($this->presenter->present($settlement->fresh(), withClient: true)))->resolve($request)]);
    }
}
