<?php

use App\Models\Lugar;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->admin = User::factory()->admin()->create();
    $this->lugar = Lugar::factory()->create(['nombre' => 'Centro Palermo']);
});

/** Un PNG de 2400×1200 con el fondo transparente y un cuadrado rojo en el medio. */
function pngTransparente(): UploadedFile
{
    $img = imagecreatetruecolor(2400, 1200);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, (int) imagecolorallocatealpha($img, 0, 0, 0, 127));
    imagefilledrectangle($img, 1000, 400, 1400, 800, (int) imagecolorallocate($img, 220, 0, 0));
    ob_start();
    imagepng($img);

    return UploadedFile::fake()->createWithContent('logo.png', (string) ob_get_clean());
}

test('el admin sube un logo: queda como PNG chico, con su transparencia', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.lugares.logo.subir', $this->lugar), ['logo' => pngTransparente()])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Logo actualizado.');

    $lugar = $this->lugar->fresh();
    expect($lugar->logo)->toBe("lugares/lugar-{$lugar->id}.png");

    $png = imagecreatefromstring(Storage::disk('local')->get($lugar->logo));
    // Achicado a 1024 de lado, sin deformar.
    expect([imagesx($png), imagesy($png)])->toBe([1024, 512]);
    // La esquina sigue transparente (en un JPG sería negra).
    expect((imagecolorat($png, 0, 0) >> 24) & 0x7F)->toBe(127);
});

test('el logo es público y se manda con los lugares para elegir', function () {
    $this->actingAs($this->admin)->post(route('admin.lugares.logo.subir', $this->lugar), ['logo' => pngTransparente()]);
    auth()->logout();

    $url = $this->lugar->fresh()->urlLogo();
    expect($url)->toStartWith(route('lugares.logo', $this->lugar).'?v=');

    // Sin sesión, como en el registro.
    $this->get(route('register'))
        ->assertInertia(fn ($p) => $p->where('lugares.0.logo', $url));

    $this->get($url)
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

test('sin logo, la ruta da 404 y el lugar manda null', function () {
    $this->get(route('lugares.logo', $this->lugar))->assertNotFound();

    expect(Lugar::paraElegir()[0]['logo'])->toBeNull();
});

test('quitar el logo borra el archivo', function () {
    $this->actingAs($this->admin)->post(route('admin.lugares.logo.subir', $this->lugar), ['logo' => pngTransparente()]);
    $ruta = $this->lugar->fresh()->logo;

    $this->actingAs($this->admin)->delete(route('admin.lugares.logo.quitar', $this->lugar))->assertRedirect();

    expect($this->lugar->fresh()->logo)->toBeNull();
    Storage::disk('local')->assertMissing($ruta);
});

test('borrar el lugar borra su logo', function () {
    $this->actingAs($this->admin)->post(route('admin.lugares.logo.subir', $this->lugar), ['logo' => pngTransparente()]);
    $ruta = $this->lugar->fresh()->logo;

    $this->actingAs($this->admin)->delete(route('admin.lugares.destroy', $this->lugar));

    Storage::disk('local')->assertMissing($ruta);
});

test('sólo acepta imágenes que se puedan leer', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.lugares.logo.subir', $this->lugar), ['logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')])
        ->assertSessionHasErrors('logo');

    // Dice ser un png pero no lo es: GD no la puede rehacer y no se guarda.
    $this->actingAs($this->admin)
        ->post(route('admin.lugares.logo.subir', $this->lugar), ['logo' => UploadedFile::fake()->createWithContent('logo.png', "\x89PNG\r\n\x1a\nbasura")])
        ->assertSessionHasErrors('logo');

    expect($this->lugar->fresh()->logo)->toBeNull();
});

test('quien no es admin no puede cambiar el logo (ni sabe que la ruta existe)', function () {
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)
        ->post(route('admin.lugares.logo.subir', $this->lugar), ['logo' => pngTransparente()])
        ->assertNotFound();
    $this->actingAs($editor)
        ->delete(route('admin.lugares.logo.quitar', $this->lugar))
        ->assertNotFound();
});
