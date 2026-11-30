<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Equipment extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia;

    /** Fotos do equipamento (disco da medialibrary: MinIO/S3). A primeira é a `image_url`. */
    public const PHOTOS_COLLECTION = 'photos';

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

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PHOTOS_COLLECTION)
            ->acceptsMimeTypes(['image/jpeg', 'image/png']);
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
