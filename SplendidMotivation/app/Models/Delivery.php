<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Delivery extends Model
{
    /** Levar o equipamento ao local do evento. */
    public const TYPE_DELIVERY = 'delivery';

    /** Ir buscar o equipamento no fim do aluguer. */
    public const TYPE_COLLECTION = 'collection';

    use HasFactory;

    protected $table = 'deliveries';

    protected $fillable = [
        'reservations_id',
        'staff_id',
        'type',
        'is_delivered',
        'address',
        'postal_code',
        'city',
        'latitude',
        'longitude',
        'scheduled_at',
        'started_at',
        'completed_at',
        'delivery_fee',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_delivered' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'delivery_fee' => 'decimal:2',
        ];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class, 'reservations_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }
}
