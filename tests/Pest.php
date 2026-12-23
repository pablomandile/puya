<?php

use App\Models\Album;
use App\Models\Carpeta;
use App\Models\Lugar;
use App\Models\Playlist;
use App\Models\Script;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * El orden que manda la pantalla para ítems sueltos (sin bloques), en el
 * formato de PlaylistController::ordenar().
 *
 * @param  array<int|string>  $ids
 * @return array{orden: list<array{tipo: string, id: int, en: null}>}
 */
function ordenSuelto(array $ids): array
{
    return ['orden' => array_values(array_map(fn ($id) => ['tipo' => 'item', 'id' => (int) $id, 'en' => null], $ids))];
}

/**
 * Pone a las personas y el contenido en un mismo lugar de prueba: así un
 * coordinador ve esos álbumes, playlists y scripts. Lo crea la primera vez.
 */
function enLugar(User|Album|Playlist|Script|Carpeta ...$cosas): Lugar
{
    $lugar = Lugar::query()->firstOrCreate(
        ['nombre' => 'Lugar de prueba'],
        ['tipo' => Lugar::TIPO_CENTRO],
    );

    foreach ($cosas as $cosa) {
        $cosa->lugares()->syncWithoutDetaching([$lugar->id]);
    }

    return $lugar;
}
