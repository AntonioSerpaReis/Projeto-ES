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
        'name',
        'email',
        'password',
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
        'password_reset_tokens',
        'email_verified_at',
        'remember_token',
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
            'password_reset_tokens' => 'array',
            'email_verified_at' => 'datetime',
            'remember_token' => 'boolean',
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

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'users_id');
    }

    public function deliveriesAsStaff(): HasMany
    {
        return $this->hasMany(Delivery::class, 'staff_id');
    }
}