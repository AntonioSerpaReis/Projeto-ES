<?php

namespace App\Integrations\Llm;

use App\Contracts\LlmClient;
use App\Exceptions\Orcamento\LlmUnavailableException;
use App\Support\Llm\LlmResponse;
use App\Support\Llm\LlmToolCall;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google Gemini (API REST `generateContent`, function calling), sem SDK: não há SDK oficial para PHP.
 *
 * Os turnos do modelo com chamadas a ferramentas voltam a ser enviados tal e qual (`LlmResponse::$turn`):
 * os modelos Gemini 3 exigem as `thoughtSignature` intactas no pedido seguinte.
 *
 * Se o modelo principal estiver sobrecarregado (503) ou sem quota (429), tenta o modelo de reserva.
 * Uma conversa com turnos de ferramentas de um modelo não muda de modelo a meio (as assinaturas são do modelo).
 */
class GeminiLlmClient implements LlmClient
{
    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly ?string $fallbackModel,
        private readonly string $baseUrl,
        private readonly int $timeout,
        private readonly string $thinkingLevel = 'low',
    ) {}

    public function generate(string $system, array $messages, array $tools): LlmResponse
    {
        if (blank($this->apiKey)) {
            throw new LlmUnavailableException('Falta GEMINI_API_KEY no .env.');
        }

        $body = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => array_map($this->content(...), $messages),
            // Respostas curtas de chat: pouco raciocínio torna cada pedido muito mais rápido.
            'generationConfig' => ['thinkingConfig' => ['thinkingLevel' => $this->thinkingLevel]],
        ];

        if ($tools !== []) {
            $body['tools'] = [['functionDeclarations' => $tools]];
            $body['toolConfig'] = ['functionCallingConfig' => ['mode' => 'AUTO']];
        }

        $hasToolTurns = in_array('model_turn', array_column($messages, 'role'), true);
        $models = $this->fallbackModel !== null && ! $hasToolTurns ? [$this->model, $this->fallbackModel] : [$this->model];

        foreach ($models as $i => $model) {
            $response = $this->send($model, $body);

            $overloaded = in_array($response->status(), [429, 503], true);
            if (! $overloaded || $i === count($models) - 1) {
                break;
            }

            Log::info('Gemini sobrecarregado: a tentar o modelo de reserva.', ['model' => $model, 'status' => $response->status()]);
        }

        if ($response->failed()) {
            throw new LlmUnavailableException(sprintf(
                'Gemini: HTTP %d (%s).',
                $response->status(),
                $response->json('error.message') ?? 'sem detalhe',
            ));
        }

        return $this->parse($response->json() ?? []);
    }

    /**
     * @param  array<string, mixed>  $body
     *
     * @throws LlmUnavailableException
     */
    private function send(string $model, array $body): Response
    {
        try {
            return Http::baseUrl(rtrim($this->baseUrl, '/'))
                ->withHeaders(['x-goog-api-key' => (string) $this->apiKey])
                ->acceptJson()
                ->asJson()
                ->timeout($this->timeout)
                // 429 e 5xx: mais uma tentativa curta (o cliente está à espera da resposta)
                ->retry(2, 800, fn ($e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && ($e->response->status() === 429 || $e->response->serverError())), throw: false)
                ->post("models/{$model}:generateContent", $body);
        } catch (ConnectionException $e) {
            throw new LlmUnavailableException('Gemini: sem ligação ('.$e->getMessage().').', 0, $e);
        }
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private function content(array $message): array
    {
        return match ($message['role']) {
            'user' => ['role' => 'user', 'parts' => [['text' => (string) $message['text']]]],
            'assistant' => ['role' => 'model', 'parts' => [['text' => (string) $message['text']]]],
            'model_turn' => $message['turn'],
            'tool_results' => [
                'role' => 'user',
                'parts' => array_map(fn (array $r) => [
                    'functionResponse' => ['name' => $r['name'], 'response' => $r['response']],
                ], $message['results']),
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $json
     */
    private function parse(array $json): LlmResponse
    {
        $candidate = $json['candidates'][0] ?? null;

        if ($candidate === null || ! isset($candidate['content']['parts'])) {
            // Ex.: pedido bloqueado pelos filtros de segurança da Google (promptFeedback.blockReason).
            Log::warning('Gemini sem resposta utilizável.', [
                'finish_reason' => $candidate['finishReason'] ?? null,
                'block_reason' => $json['promptFeedback']['blockReason'] ?? null,
            ]);

            return new LlmResponse(null);
        }

        $text = [];
        $calls = [];

        foreach ($candidate['content']['parts'] as $part) {
            if (isset($part['functionCall'])) {
                $calls[] = new LlmToolCall((string) $part['functionCall']['name'], (array) ($part['functionCall']['args'] ?? []));
            } elseif (isset($part['text']) && empty($part['thought'])) {
                $text[] = $part['text'];
            }
        }

        $content = $candidate['content'];
        $content['role'] = 'model';

        return new LlmResponse(
            $text === [] ? null : trim(implode('', $text)),
            $calls,
            $calls === [] ? null : $content,
        );
    }
}
