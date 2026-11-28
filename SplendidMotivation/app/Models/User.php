<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'auth0_id',
        'name',
        'email',
        'password', // temporário: sai com o Breeze na Fase 1
        'role',
        'nif',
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
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'notify_reservations' => 'boolean',
            'notify_reminders' => 'boolean',
            'notify_promotions' => 'boolean',
            'terms_accepted_at' => 'datetime',
            'email_verified_at' => 'datetime',
        ];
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
