<?php

use App\Http\Controllers\ManualController;
use App\Models\User;
use Database\Seeders\ManualSeeder;

test('el manual es público y no se indexa', function () {
    $this->get(route('manual'))
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertSee('Manual de uso')
        ->assertSee('id="primeros-pasos"', false)
        ->assertSee('id="bloqueo"', false)
        ->assertSee('id="admins"', false);
});

test('una cuenta en espera también puede leerlo', function () {
    $this->actingAs(User::factory()->pendiente()->sinConfirmar()->create())
        ->get(route('manual'))
        ->assertOk();
});

test('cada captura que nombra el manual existe', function () {
    preg_match_all('/archivo="([^"]+)"/', file_get_contents(resource_path('views/manual.blade.php')), $m);

    expect($m[1])->not->toBeEmpty();

    $faltan = array_filter($m[1], fn (string $a) => ! is_file(public_path("manual-de-uso/capturas/{$a}.jpg")));

    expect($faltan)->toBe([], 'Faltan capturas: corré npm run manual');
});

test('ofrece el PDF para descargar', function () {
    expect(public_path(ManualController::PDF))->toBeFile();

    $this->get(route('manual'))
        ->assertSee('manual-de-uso/manual-de-uso.pdf?v=', false)
        ->assertSee('download="'.ManualController::NOMBRE_PDF.'"', false);
});

test('la carpeta de los archivos no tapa la ruta del manual', function () {
    // Con una carpeta public/manual, Apache y php -S la sirven a ella y /manual da 404.
    expect(public_path('manual'))->not->toBeDirectory();
});

test('el ManualSeeder se niega a correr contra otra base', function () {
    $this->seed(ManualSeeder::class);
})->throws(RuntimeException::class, 'sólo contra la base puya_manual');
