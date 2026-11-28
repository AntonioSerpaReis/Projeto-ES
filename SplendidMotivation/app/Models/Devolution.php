<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Devolution extends Model
{
    use HasFactory;

    protected $fillable = [
        'staff_id',
        'rental_id',
        'returned_at',
        'late_fee',
        'deposit_returned',
        'damage_fee',
        'deposit_retained_amount',
    ];

    protected function casts(): array
    {
        return [
            'returned_at' => 'datetime',
            'late_fee' => 'decimal:2',
            'deposit_returned' => 'boolean',
            'damage_fee' => 'decimal:2',
            'deposit_retained_amount' => 'decimal:2',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DevolutionItem::class, 'devolutions_id');
    }
}
