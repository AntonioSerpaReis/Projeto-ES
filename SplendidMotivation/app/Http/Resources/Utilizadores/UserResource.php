<?php

namespace App\Http\Resources\Utilizadores;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schema `User` do contrato utilizadoresopenapi_1.yaml (sem auth0_id nem remember_token).
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /** O contrato devolve o objeto diretamente (sem "data"). */
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'nif' => $this->nif,
            'billing_name' => $this->billing_name,
            'address' => $this->address,
            'phone' => $this->phone,
            'avatar_url' => $this->avatar_url,
            'postal_code' => $this->postal_code,
            'city' => $this->city,
            'country' => $this->country,
            'notify_reservations' => (bool) $this->notify_reservations,
            'notify_reminders' => (bool) $this->notify_reminders,
            'notify_promotions' => (bool) $this->notify_promotions,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
