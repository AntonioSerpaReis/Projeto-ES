<?php

namespace App\Http\Controllers\Api\V1\Pagamentos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pagamentos\ProcessarCheckoutRequest;
use App\Http\Requests\Pagamentos\ResumoCheckoutRequest;
use App\Http\Resources\Pagamentos\CartItemResource;
use App\Http\Resources\Reservas\ReservationResource;
use App\Services\Reservas\CheckoutService;
use Illuminate\Http\JsonResponse;

/**
 * GET /checkout (resumo) e POST /checkout (cria a reserva a partir do carrinho)
 * (pagamentosopenapi_1.yaml). Web EAPI: orquestra Reservas, Equipamentos, Logística e Utilizadores
 * através do CheckoutService. O POST /checkout é o único endpoint que cria reservas.
 */
class CheckoutController extends Controller
{
    public function __construct(private readonly CheckoutService $checkout) {}

    public function show(ResumoCheckoutRequest $request): JsonResponse
    {
        $result = $this->checkout->summary($request->user(), $request->validated('delivery_method', 'pickup'));

        return response()->json(array_merge(
            ['items' => CartItemResource::collection($result['items'])->resolve($request)],
            $result['summary'],
        ));
    }

    public function store(ProcessarCheckoutRequest $request): JsonResponse
    {
        $result = $this->checkout->create($request->user(), $request->validated());

        return response()->json([
            'message' => __('Reserva criada com sucesso. Prossiga para o pagamento.'),
            'reservation' => (new ReservationResource($result['reservation']))->resolve($request),
            'financial_summary' => $result['summary'],
            'next_step' => 'payment',
        ], 201);
    }
}
