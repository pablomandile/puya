<?php

namespace App\Policies;

use App\Models\Playlist;
use App\Models\User;

class PlaylistPolicy
{
    /** Lo suyo, o lo habilitado en alguno de sus lugares (los admins ven todo). */
    public function view(User $user, Playlist $playlist): bool
    {
        return $playlist->esVisiblePara($user);
    }

    /** Su dueño, un admin, o un editor que lo puede ver. */
    public function update(User $user, Playlist $playlist): bool
    {
        return $playlist->laPuedeEditar($user);
    }

    public function delete(User $user, Playlist $playlist): bool
    {
        return $playlist->laPuedeEditar($user);
    }

    public function habilitar(User $user): bool
    {
        return $user->esAdmin();
    }
}
