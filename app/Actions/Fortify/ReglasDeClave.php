<?php

namespace App\Actions\Fortify;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Validation\Rules\Password;

trait ReglasDeClave
{
    /**
     * @return array<int, Rule|array<mixed>|string|Password>
     */
    protected function reglasDeClave(): array
    {
        return ['required', 'string', Password::default(), 'confirmed'];
    }
}
