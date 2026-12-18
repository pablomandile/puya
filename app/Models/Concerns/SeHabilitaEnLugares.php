<?php

namespace App\Models\Concerns;

use App\Models\Lugar;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Álbumes, playlists y scripts: los ve quien está (eligió al entrar) en un
 * lugar donde están habilitados. El superadmin ve todo, y una playlist o un
 * script también los ve quien los creó.
 */
trait SeHabilitaEnLugares
{
    /** @return BelongsToMany<Lugar, $this> */
    public function lugares(): BelongsToMany
    {
        return $this->belongsToMany(Lugar::class);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeVisiblesPara(Builder $query, User $usuario): void
    {
        if ($usuario->esSuperadmin()) {
            return;
        }

        $lugares = $usuario->idsDeLugaresQueVe();
        $conDueno = $this->tieneDueno();

        $query->where(function (Builder $w) use ($lugares, $usuario, $conDueno) {
            $w->whereHas('lugares', fn (Builder $l) => $l->whereIn('lugares.id', $lugares));

            if ($conDueno) {
                $w->orWhere($this->qualifyColumn('user_id'), $usuario->id);
            }
        });
    }

    public function esVisiblePara(User $usuario): bool
    {
        if ($usuario->esSuperadmin()) {
            return true;
        }

        if ($this->tieneDueno() && $this->getAttribute('user_id') === $usuario->id) {
            return true;
        }

        return $this->lugares()->whereIn('lugares.id', $usuario->idsDeLugaresQueVe())->exists();
    }

    /** Las playlists y los scripts tienen dueño; los álbumes no. */
    private function tieneDueno(): bool
    {
        return $this->isFillable('user_id');
    }
}
