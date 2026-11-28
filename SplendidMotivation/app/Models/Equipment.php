<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Equipment extends Model
{
    use HasFactory;

    protected $table = 'equipment';

    protected $fillable = [
        'category_id',
        'name',
        'slug',
        'image_url',
        'description',
        'daily_rate',
        'stock_total',
        'security_deposit',
        'is_active',
        'reference',
        'dimensions',
        'weight',
        'specs',
    ];

    protected function casts(): array
    {
        return [
            'daily_rate' => 'decimal:2',
            'stock_total' => 'integer',
            'security_deposit' => 'decimal:2',
            'is_active' => 'boolean',
            'weight' => 'decimal:2',
            'specs' => 'array',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function reservationItems(): HasMany
    {
        return $this->hasMany(ReservationItem::class);
    }

    public function maintenances(): HasMany
    {
        return $this->hasMany(Maintenance::class);
    }

    public function devolutionItems(): HasMany
    {
        return $this->hasMany(DevolutionItem::class);
    }
}
