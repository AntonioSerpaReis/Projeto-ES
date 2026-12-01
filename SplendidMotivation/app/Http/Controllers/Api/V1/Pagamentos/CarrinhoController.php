<?php

namespace App\Http\Controllers\Api\V1\Pagamentos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pagamentos\AdicionarItemCarrinhoRequest;
use App\Http\Requests\Pagamentos\AtualizarItemCarrinhoRequest;
use App\Http\Resources\Pagamentos\CartItemResource;
use App\Models\CartItem;
use App\Services\Reservas\CarrinhoService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET/POST /carrinho e PATCH/DELETE /carrinho/{id} (pagamentosopenapi_1.yaml). O carrinho é sempre o
 * do utilizador autenticado: os itens dos outros dão 404.
 */
class CarrinhoController extends Controller
{
    public function __construct(private readonly CarrinhoService $carrinho) {}

    public function index(Request $request): JsonResponse
    {
        $items = $this->carrinho->items($request->user());

        return response()->json(array_merge(
            [
                'total_items' => $items->count(),
                'items' => CartItemResource::collection($items)->resolve($request),
            ],
            CarrinhoService::financialSummary(CarrinhoService::linesFromCart($items)),
        ));
    }

    public function store(AdicionarItemCarrinhoRequest $request): JsonResponse
    {
        $item = $this->carrinho->add($request->user(), $request->validated());

        return response()->json([
            'message' => __('Item adicionado ao carrinho.'),
            'cart_item' => (new CartItemResource($item))->resolve($request),
        ], 201);
    }

    public function update(AtualizarItemCarrinhoRequest $request, int $id): CartItemResource
    {
        $item = $this->carrinho->update($request->user(), $this->ownedOrFail($request, $id), $request->validated());

        return new CartItemResource($item);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->carrinho->remove($this->ownedOrFail($request, $id));

        return response()->json(['message' => __('Item removido do carrinho com sucesso.')]);
    }

    private function ownedOrFail(Request $request, int $id): CartItem
    {
        return $this->carrinho->find($request->user(), $id)
            ?? throw new HttpResponseException(response()->json([
                'message' => __('Item não encontrado no carrinho.'),
            ], 404));
    }
}
