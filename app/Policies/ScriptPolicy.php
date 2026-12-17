<?php

namespace App\Policies;

use App\Models\Script;
use App\Models\User;

class ScriptPolicy
{
    /** Lo suyo, o lo habilitado en alguno de sus lugares (los admins ven todo). */
    public function view(User $user, Script $script): bool
    {
        return $script->esVisiblePara($user);
    }

    /** Su dueño, un admin, o un editor que lo puede ver. */
    public function update(User $user, Script $script): bool
    {
        return $script->laPuedeEditar($user);
    }

    public function delete(User $user, Script $script): bool
    {
        return $script->laPuedeEditar($user);
    }

    public function habilitar(User $user): bool
    {
        return $user->esAdmin();
    }
}
