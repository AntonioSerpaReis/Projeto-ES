<?php

namespace App\Http\Controllers\Api\V1\Orcamento;

use App\Exceptions\Orcamento\LlmUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orcamento\AdicionarPacoteRequest;
use App\Http\Requests\Orcamento\ConversarRequest;
use App\Services\Orcamento\AssistenteOrcamentoService;
use Illuminate\Http\JsonResponse;

/**
 * Chatbot IA - Assistente de Orçamento (orcamentoiaopenapi_1.yaml).
 * Se o serviço de IA falhar, responde 503 e o catálogo e o checkout continuam a funcionar.
 */
class AssistenteController extends Controller
{
    public function __construct(private readonly AssistenteOrcamentoService $assistente) {}

    public function conversar(ConversarRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $reply = $this->assistente->converse(
                $data['message'],
                $data['history'] ?? [],
                $data['start_date'] ?? null,
                $data['end_date'] ?? ($data['start_date'] ?? null),
                isset($data['budget']) ? (float) $data['budget'] : null,
            );
        } catch (LlmUnavailableException $e) {
            report($e);

            return response()->json([
                'message' => __('O assistente está indisponível neste momento. Tenta dentro de momentos ou explora o catálogo.'),
            ], 503);
        }

        return response()->json($reply);
    }

    public function adicionarCarrinho(AdicionarPacoteRequest $request): JsonResponse
    {
        $count = $this->assistente->addPackageToCart($request->user(), $request->validated('package_items'));

        return response()->json([
            'message' => __('Pacote adicionado ao carrinho com sucesso.'),
            'cart_total_items' => $count,
        ], 201);
    }
}
