<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Delivery extends Model
{
    use HasFactory;

    protected $table = 'deliveries';

    protected $fillable = [
        'reservations_id',
        'staff_id',
        'is_delivered',
        'address',
        'postal_code',
        'city',
        'latitude',
        'longitude',
        'scheduled_at',
        'completed_at',
        'delivery_fee',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_delivered' => 'boolean',
            'latitude' => 'decimal:2',
            'longitude' => 'decimal:2',
            'scheduled_at' => 'datetime',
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