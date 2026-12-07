<?php

namespace App\Http\Controllers\Api\V1\Pagamentos;

use App\Exceptions\Pagamentos\CardInUseException;
use App\Exceptions\Pagamentos\CardNotFoundException;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pagamentos\SavedCardResource;
use App\Services\Pagamentos\CartaoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /pagamentos/cartoes e DELETE /pagamentos/cartoes/{id} (pagamentosopenapi_1.yaml).
 *
 * 404: cartão de outro cliente; 409: cartão em uso; 503: Stripe indisponível.
 */
class CartaoController extends Controller
{
    public function __construct(private readonly CartaoService $cartoes) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $cards = $this->cartoes->forUser($request->user());
        } catch (PaymentGatewayException) {
            return $this->unavailable();
        }

        return response()->json(['data' => SavedCardResource::collection($cards)->resolve($request)]);
    }

    public function destroy(Request $request, string $id): JsonResponse|Response
    {
        try {
            $this->cartoes->remove($request->user(), $id);
        } catch (CardNotFoundException $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        } catch (CardInUseException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (PaymentGatewayException) {
            return $this->unavailable();
        }

        return response()->noContent();
    }

    private function unavailable(): JsonResponse
    {
        return response()->json([
            'message' => __('O serviço de pagamentos está indisponível. Tente novamente dentro de momentos.'),
        ], 503);
    }
}
