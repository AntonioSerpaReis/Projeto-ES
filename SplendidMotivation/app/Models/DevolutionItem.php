<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class DevolutionItem extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia;

    /** Fotografias da avaria (disco da medialibrary: MinIO/S3). A primeira é o `damage_photo_url`. */
    public const PHOTOS_COLLECTION = 'damage_photos';

    protected $fillable = [
        'equipment_id',
        'devolutions_id',
        'condition_status',
        'quantity',
        'damage_type',
        'damage_notes',
        'severity',
        'damage_photo_url',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PHOTOS_COLLECTION)
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function devolution(): BelongsTo
    {
        return $this->belongsTo(Devolution::class, 'devolutions_id');
    }
}
