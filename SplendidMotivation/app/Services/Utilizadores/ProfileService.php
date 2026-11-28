<?php

namespace App\Services\Utilizadores;

use App\Models\User;

/**
 * Dados de perfil guardados localmente (o Auth0 guarda só a identidade).
 */
class ProfileService
{
    /**
     * Completa o perfil depois do primeiro login: NIF, telemóvel e aceitação dos termos.
     *
     * @param  array{nif: string, phone: string}  $data
     */
    public function complete(User $user, array $data): User
    {
        $user->fill([
            'nif' => $data['nif'],
            'phone' => $data['phone'],
        ]);
        $user->terms_accepted_at ??= now();
        $user->save();

        return $user;
    }
}
