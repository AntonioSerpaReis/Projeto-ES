<?php

namespace App\Services\Utilizadores;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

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

    /**
     * Atualiza os dados pessoais, de faturação e as preferências (só os campos recebidos).
     * O email e o papel não passam por aqui (Auth0 / administrador).
     *
     * @param  array<string, mixed>  $data  dados já validados (UpdatePerfilRequest)
     */
    public function update(User $user, array $data): User
    {
        $user->fill(collect($data)->only([
            'name', 'phone', 'avatar_url',
            'nif', 'billing_name', 'address', 'postal_code', 'city', 'country',
            'notify_reservations', 'notify_reminders', 'notify_promotions',
        ])->all());

        $user->save();

        return $user;
    }

    /**
     * Guarda a nova fotografia de perfil (substitui a anterior) e atualiza o avatar_url.
     */
    public function updateAvatar(User $user, UploadedFile $file): User
    {
        $media = $user->addMedia($file)
            ->usingFileName(Str::uuid().'.'.$file->extension())
            ->toMediaCollection(User::AVATAR_COLLECTION);

        $user->avatar_url = $media->getUrl();
        $user->save();

        return $user;
    }
}
