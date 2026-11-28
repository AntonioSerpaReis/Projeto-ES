<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Reservation extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'total_amount',
        'status',
        'delivery_method',
        'pickup_datetime',
        'delivery_address',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'pickup_datetime' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReservationItem::class);
    }

    public function rental(): HasOne
    {
        return $this->hasOne(Rental::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'reservations_id');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class, 'reservations_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'reservations_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class, 'reservations_id');
    }
}
