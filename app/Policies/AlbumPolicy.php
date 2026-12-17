<?php

namespace App\Policies;

use App\Models\Album;
use App\Models\User;

class AlbumPolicy
{
    /** Habilitado en alguno de sus lugares (los admins ven todo). */
    public function view(User $user, Album $album): bool
    {
        return $album->esVisiblePara($user);
    }

    public function habilitar(User $user): bool
    {
        return $user->esAdmin();
    }
}
