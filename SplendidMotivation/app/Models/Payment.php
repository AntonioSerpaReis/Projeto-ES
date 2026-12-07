<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'reservations_id',
        'type',
        'amount',
        'status',
        'payment_method',
        'card_brand',
        'card_last4',
        'transaction_reference',
        'gateway_customer_id',
        'gateway_payment_method_id',
        'authorize_on',
        'authorized_at',
        'captured_at',
        'terms_accepted_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'authorize_on' => 'date',
            'authorized_at' => 'datetime',
            'captured_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
        ];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class, 'reservations_id');
    }
}
