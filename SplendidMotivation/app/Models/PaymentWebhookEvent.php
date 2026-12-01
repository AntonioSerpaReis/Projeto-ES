<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Webhook de um gateway de pagamentos já processado (idempotência). Domínio Pagamentos.
 */
class PaymentWebhookEvent extends Model
{
    protected $fillable = [
        'provider',
        'event_id',
        'type',
        'reservations_id',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'processed_at' => 'datetime',
        ];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class, 'reservations_id');
    }
}
