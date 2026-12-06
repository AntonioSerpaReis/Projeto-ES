<?php

namespace App\Support\Eventos;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use Ramsey\Uuid\Uuid;

/**
 * Evento de domínio tal como circula no RabbitMQ (exchange `splendid.events`):
 * { "id": uuid, "type": "reservation.confirmed", "occurred_at": ISO8601, "data": {...} }.
 * O `type` é também a routing key. Os dados levam só identificadores e valores, nunca moradas.
 */
final class DomainEvent
{
    /** Espaço de nomes dos UUID v5 dos eventos com id fixo. */
    private const NAMESPACE = '6f1d3c7e-5a2b-4c1e-9d3f-8a7b6c5d4e3f';

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly Carbon $occurredAt,
        public readonly array $data,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  string|null  $id  fixo quando o mesmo facto pode ser publicado mais de uma vez (ex.: lembretes)
     */
    public static function make(string $type, array $data, ?string $id = null): self
    {
        return new self($id ?? (string) Str::uuid(), $type, now()->utc(), $data);
    }

    /** UUID estável a partir de uma chave (ex.: "schedule.reservation_starting:12:2026-12-12"). */
    public static function stableId(string $key): string
    {
        return Uuid::uuid5(self::NAMESPACE, $key)->toString();
    }

    /** @return array{id: string, type: string, occurred_at: string, data: array<string, mixed>} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'occurred_at' => $this->occurredAt->toIso8601ZuluString(),
            'data' => $this->data,
        ];
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws InvalidArgumentException mensagem sem id, type ou data
     */
    public static function fromArray(array $payload): self
    {
        $id = $payload['id'] ?? null;
        $type = $payload['type'] ?? null;
        $data = $payload['data'] ?? null;

        if (! is_string($id) || ! Str::isUuid($id) || ! is_string($type) || $type === '' || ! is_array($data)) {
            throw new InvalidArgumentException('Evento de domínio inválido.');
        }

        $occurredAt = is_string($payload['occurred_at'] ?? null) ? Carbon::parse($payload['occurred_at']) : now();

        return new self($id, $type, $occurredAt->utc(), $data);
    }

    /** @throws InvalidArgumentException */
    public static function fromJson(string $json): self
    {
        try {
            $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('Evento de domínio com JSON inválido.');
        }

        if (! is_array($payload)) {
            throw new InvalidArgumentException('Evento de domínio inválido.');
        }

        return self::fromArray($payload);
    }

    /** Valor inteiro dos dados (ids), ou null. */
    public function int(string $key): ?int
    {
        $value = $this->data[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    public function string(string $key): ?string
    {
        $value = $this->data[$key] ?? null;

        return is_scalar($value) ? (string) $value : null;
    }
}
