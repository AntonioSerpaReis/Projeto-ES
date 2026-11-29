<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class User extends Authenticatable implements HasMedia
{
    use HasFactory, InteractsWithMedia, Notifiable, SoftDeletes;

    public const AVATAR_COLLECTION = 'avatar';

    protected $fillable = [
        'auth0_id',
        'name',
        'email',
        'role',
        'nif',
        'billing_name',
        'address',
        'phone',
        'avatar_url',
        'postal_code',
        'city',
        'country',
        'notify_reservations',
        'notify_reminders',
        'notify_promotions',
        'terms_accepted_at',
    ];

    protected $hidden = [
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'notify_reservations' => 'boolean',
            'notify_reminders' => 'boolean',
            'notify_promotions' => 'boolean',
            'terms_accepted_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'anonymized_at' => 'datetime',
        ];
    }

    /**
     * Perfil completo = NIF, telemóvel e Termos aceites (pedido em /completar-perfil).
     */
    public function hasCompletedProfile(): bool
    {
        return filled($this->nif) && filled($this->phone) && $this->terms_accepted_at !== null;
    }

    /**
     * Fotografia de perfil: um só ficheiro (o novo substitui o anterior), no disco da medialibrary (MinIO/S3).
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::AVATAR_COLLECTION)
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png']);
    }

    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function rentalsAsStaff(): HasMany
    {
        return $this->hasMany(Rental::class, 'staff_id');
    }

    public function devolutionsAsStaff(): HasMany
    {
        return $this->hasMany(Devolution::class, 'staff_id');
    }

    public function maintenancesAsStaff(): HasMany
    {
        return $this->hasMany(Maintenance::class, 'staff_id');
    }

    /**
     * Notificações do domínio Notificacoes (tabela própria `notifications`).
     * Substitui de propósito a relação do trait Notifiable: não usamos o canal
     * `database` do Laravel, as notificações chegam por eventos do RabbitMQ.
     */
    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'users_id');
    }

    public function deliveriesAsStaff(): HasMany
    {
        return $this->hasMany(Delivery::class, 'staff_id');
    }
}
